<?php

namespace App\Services;

use App\Libraries\Mobile\ApiProblem;
use App\Libraries\Mobile\DeliveryFee;
use App\Libraries\Mobile\GeoPoint;
use Config\StatusPembayaran;
use Config\StatusTransaksi;

/**
 * Pengantaran cucian ke pelanggan (Jemput + antar / Antar saja).
 *
 * Ongkir ditambahkan ke tb_transaksi.ongkir dan grand_total, jadi pelanggan
 * membayar satu tagihan (kasir atau Smart Pay). Pengantaran yang ditolak
 * mengurangi kembali bagian ongkir yang belum dibayar.
 */
final class DeliveryService
{
    public const ACTIVE = ['menunggu', 'dijadwalkan', 'diantar'];
    public const LABELS = ['menunggu' => 'Menunggu', 'dijadwalkan' => 'Dijadwalkan', 'diantar' => 'Sedang diantar',
        'selesai' => 'Sudah diantar', 'ditolak' => 'Ditolak', 'dibatalkan' => 'Dibatalkan'];

    private static ?bool $ready = null;

    /** Migration 2026-12-13-000002 sudah dijalankan? */
    public static function ready(): bool
    {
        if (self::$ready === null) {
            $db = db_connect();
            self::$ready = $db->tableExists('tb_pengantaran') && $db->fieldExists('ongkir', 'tb_transaksi')
                && $db->fieldExists('jenis_antar', 'tb_permintaan_jemput');
        }
        return self::$ready;
    }

    public static function forgetSchema(): void
    {
        self::$ready = null;
    }

    private function invalid(string $field, string $message): never
    {
        throw new ApiProblem('VALIDATION_ERROR', 'Periksa data pengantaran.', 422, [$field => [$message]]);
    }

    /** Pelanggan meminta cucian yang dibawa sendiri ke outlet diantar pulang (Antar saja). */
    /** @return int id_pengantaran */
    public function request(int $customerId, int $orderId, array $data): int
    {
        if (!self::ready()) {
            throw new ApiProblem('NOT_FOUND', 'Outlet belum membuka permintaan antar dari aplikasi.', 404);
        }
        if (($data['jenis_antar'] ?? 'antar') !== 'antar') {
            $this->invalid('jenis_antar', 'Untuk pesanan yang sudah di outlet, gunakan antar.');
        }
        $addressId = $data['id_alamat'] ?? null;
        if (!is_int($addressId) || $addressId < 1) {
            $this->invalid('id_alamat', 'Pilih alamat pengantaran.');
        }
        return $this->atomic(function ($db) use ($customerId, $orderId, $addressId) {
            $customer = $db->query('SELECT * FROM tb_pelanggan WHERE id_pelanggan = ? FOR UPDATE', [$customerId])->getRowArray();
            if (!$customer || !(int) $customer['is_aktif']) {
                throw new ApiProblem('AUTH_INVALID_TOKEN', 'Akun tidak aktif.', 401);
            }
            $order = $db->query('SELECT * FROM tb_transaksi WHERE id_transaksi = ? AND id_pelanggan = ? AND deleted_at IS NULL FOR UPDATE', [$orderId, $customerId])->getRowArray();
            if (!$order) {
                throw new ApiProblem('NOT_FOUND', 'Pesanan tidak ditemukan.', 404);
            }
            $address = $db->table('tb_alamat_pelanggan')->where('id_alamat', $addressId)->where('id_pelanggan', $customerId)->get()->getRowArray();
            if (!$address) {
                throw new ApiProblem('NOT_FOUND', 'Alamat tidak ditemukan.', 404);
            }
            if ((int) $order['id_status_transaksi'] === StatusTransaksi::DIAMBIL) {
                throw new ApiProblem('ALREADY_COLLECTED', 'Cucian sudah diambil.', 409);
            }
            if ($db->query('SELECT id_pengantaran FROM tb_pengantaran WHERE active_transaksi_id = ? FOR UPDATE', [$orderId])->getRowArray()) {
                throw new ApiProblem('DELIVERY_EXISTS', 'Pengantaran untuk pesanan ini sudah diminta.', 409);
            }
            $this->assertNoOnlinePayment($db, $orderId);
            $point = GeoPoint::fromRow($address, 'patokan');
            // Diantar dari cabang tempat cucian berada.
            $quote = DeliveryFee::quote('antar', $point, \App\Libraries\Outlets::find(isset($order['id_outlet']) ? (int) $order['id_outlet'] : null));
            $id = $this->insert($db, [
                'id_transaksi' => $orderId, 'id_pelanggan' => $customerId, 'jenis_antar' => 'antar',
                'alamat' => $address['alamat'], 'patokan' => $address['patokan'], 'point' => $point,
                'jarak_km' => $quote['jarak_km'], 'ongkir' => $quote['ongkir'], 'ongkir_ditagih' => $quote['ongkir'] ?? 0,
            ]);
            if ($quote['ongkir']) {
                $this->adjustBill($db, $order, $quote['ongkir']);
            }
            (new CustomerNotificationService())->publish($customerId, 'delivery:' . $id . ':menunggu', 'order', 'Permintaan antar diterima',
                'Outlet akan menjadwalkan pengantaran nota ' . $order['no_nota'] . '.', 'order', $orderId);
            return $id;
        });
    }

    /**
     * Dipanggil saat kasir menerima cucian dari permintaan "Jemput + antar".
     * $ongkir sudah termasuk di grand_total transaksi baru.
     */
    public function createForPickup($db, array $pickup, int $orderId, int $ongkir): void
    {
        $point = GeoPoint::fromRow($pickup, 'patokan_jemput');
        $this->insert($db, [
            'id_transaksi' => $orderId, 'id_pelanggan' => (int) $pickup['id_pelanggan'], 'id_permintaan' => (int) $pickup['id_permintaan'],
            'jenis_antar' => 'jemput_antar', 'alamat' => $pickup['alamat_jemput'], 'patokan' => $pickup['patokan_jemput'] ?? null,
            'point' => $point, 'jarak_km' => $pickup['jarak_km'] ?? null, 'ongkir' => $ongkir,
            // Tarif jemput+antar 3.000/km = jemput 2.000/km + antar 1.000/km; bagian antar bisa dikembalikan bila ditolak.
            'ongkir_ditagih' => intdiv($ongkir, 3),
        ]);
    }

    private function insert($db, array $d): int
    {
        $now = date('Y-m-d H:i:s');
        $db->table('tb_pengantaran')->insert([
            'id_transaksi' => $d['id_transaksi'], 'id_pelanggan' => $d['id_pelanggan'], 'active_transaksi_id' => $d['id_transaksi'],
            'id_permintaan' => $d['id_permintaan'] ?? null, 'jenis_antar' => $d['jenis_antar'],
            'alamat' => trim((string) $d['alamat']), 'patokan' => $d['patokan'],
            'latitude' => $d['point']['latitude'] ?? null, 'longitude' => $d['point']['longitude'] ?? null,
            'jarak_km' => $d['jarak_km'], 'ongkir' => $d['ongkir'], 'ongkir_ditagih' => $d['ongkir_ditagih'],
            'status' => 'menunggu', 'created_at' => $now, 'updated_at' => $now,
        ]);
        return (int) $db->insertID();
    }

    /** Tindakan kasir: jadwalkan, kirim, selesai, tolak. */
    /** @return string|null catatan untuk kasir (mis. ongkir yang perlu dikembalikan manual) */
    public function act(int $id, int $employeeId, string $action, array $data = []): ?string
    {
        if (!in_array($action, ['jadwalkan', 'kirim', 'selesai', 'tolak'], true)) {
            throw new ApiProblem('VALIDATION_ERROR', 'Tindakan tidak dikenal.', 422);
        }
        return $this->atomic(function ($db) use ($id, $employeeId, $action, $data) {
            $row = $db->query('SELECT * FROM tb_pengantaran WHERE id_pengantaran = ? FOR UPDATE', [$id])->getRowArray();
            if (!$row) {
                throw new ApiProblem('NOT_FOUND', 'Pengantaran tidak ditemukan.', 404);
            }
            $order = $db->query('SELECT * FROM tb_transaksi WHERE id_transaksi = ? FOR UPDATE', [$row['id_transaksi']])->getRowArray();
            $employee = $db->table('tb_karyawan k')->select('k.*, l.nama_level')->join('tb_master_level_karyawan l', 'l.id = k.id_level')->where('k.id_karyawan', $employeeId)->get()->getRowArray();
            if (!$employee || !(int) $employee['is_aktif'] || !in_array($employee['nama_level'], ['admin', 'kasir'], true)) {
                throw new ApiProblem('FORBIDDEN', 'Tindakan hanya untuk kasir atau admin aktif.', 403);
            }
            $from = ['jadwalkan' => ['menunggu'], 'kirim' => ['dijadwalkan'], 'selesai' => ['diantar'], 'tolak' => ['menunggu', 'dijadwalkan']][$action];
            if (!in_array($row['status'], $from, true)) {
                throw new ApiProblem('INVALID_DELIVERY_STATE', 'Status pengantaran sudah berubah. Muat ulang halaman.', 409);
            }
            $updates = ['id_karyawan' => $employeeId, 'updated_at' => date('Y-m-d H:i:s')];
            $message = null;
            if ($action === 'jadwalkan') {
                $updates['status'] = 'dijadwalkan';
                if ($row['ongkir'] === null) {
                    $fee = $data['ongkir'] ?? null;
                    if ($fee === null) {
                        // Titik outlet mungkin baru diatur setelah permintaan dibuat: coba hitung ulang.
                        $point = GeoPoint::of($row['latitude'], $row['longitude']);
                        $quote = DeliveryFee::quote($row['jenis_antar'] === 'jemput_antar' ? 'antar' : $row['jenis_antar'], $point,
                            \App\Libraries\Outlets::find(isset($order['id_outlet']) ? (int) $order['id_outlet'] : null));
                        $fee = $quote['ongkir'];
                        if ($fee !== null) $updates['jarak_km'] = $quote['jarak_km'];
                    }
                    if (!is_int($fee) || $fee < 0 || $fee > 1000000) {
                        $this->invalid('ongkir', 'Isi ongkir antar (Rp) karena titik lokasi pelanggan/outlet belum ada.');
                    }
                    if ($fee > 0) {
                        $this->assertNoOnlinePayment($db, (int) $row['id_transaksi']);
                        $this->adjustBill($db, $order, $fee);
                    }
                    $updates += ['ongkir' => $fee, 'ongkir_ditagih' => $fee];
                }
            } elseif ($action === 'kirim') {
                $updates['status'] = 'diantar';
            } elseif ($action === 'selesai') {
                $updates += ['status' => 'selesai', 'active_transaksi_id' => null];
            } else {
                $reason = $data['alasan_penolakan'] ?? null;
                if (!is_string($reason) || mb_strlen(trim($reason)) < 3 || mb_strlen(trim($reason)) > 255) {
                    $this->invalid('alasan_penolakan', 'Isi alasan penolakan 3–255 karakter.');
                }
                $updates += ['status' => 'ditolak', 'active_transaksi_id' => null, 'alasan_penolakan' => trim($reason)];
                $refund = (int) $row['ongkir_ditagih'];
                if ($refund > 0) {
                    $this->assertNoOnlinePayment($db, (int) $row['id_transaksi']);
                    $remaining = (int) round((float) $order['grand_total']) - $this->paid($db, (int) $row['id_transaksi']);
                    $refund = min($refund, max(0, $remaining));
                    if ($refund > 0) {
                        $this->adjustBill($db, $order, -$refund);
                    }
                    if ($refund < (int) $row['ongkir_ditagih']) {
                        $message = 'Sebagian ongkir sudah dibayar pelanggan; kembalikan Rp ' . number_format((int) $row['ongkir_ditagih'] - $refund, 0, ',', '.') . ' secara manual.';
                    }
                    $updates['ongkir_ditagih'] = (int) $row['ongkir_ditagih'] - $refund;
                }
            }
            $db->table('tb_pengantaran')->where('id_pengantaran', $id)->update($updates);
            $db->table('tb_log_aktivitas')->insert([
                'id_karyawan' => $employeeId, 'nama_karyawan' => $employee['nama_karyawan'], 'level_karyawan' => $employee['nama_level'],
                'modul' => 'Pengantaran', 'aksi' => $action, 'id_referensi' => $id, 'nama_referensi' => 'Pengantaran #' . $id,
                'detail' => 'Pengantaran #' . $id . ': ' . $updates['status'] . ($message ? ' (' . $message . ')' : ''), 'created_at' => date('Y-m-d H:i:s'),
            ]);
            $title = ['dijadwalkan' => 'Pengantaran dijadwalkan', 'diantar' => 'Cucian sedang diantar', 'selesai' => 'Cucian sudah diantar', 'ditolak' => 'Permintaan antar ditolak'][$updates['status']];
            (new CustomerNotificationService())->publish((int) $row['id_pelanggan'], 'delivery:' . $id . ':' . $updates['status'], 'order', $title,
                'Nota ' . ($order['no_nota'] ?? '') . ': ' . strtolower(self::LABELS[$updates['status']]) . '.', 'order', (int) $row['id_transaksi']);
            return $message;
        });
    }

    /** Objek `antar` untuk detail transaksi (pengantaran terbaru), atau null. */
    public static function forOrder(int $orderId): ?array
    {
        if (!self::ready()) {
            return null;
        }
        $row = db_connect()->table('tb_pengantaran')->where('id_transaksi', $orderId)->orderBy('id_pengantaran', 'DESC')->get(1)->getRowArray();
        if (!$row) {
            return null;
        }
        return ['id_pengantaran' => (int) $row['id_pengantaran'], 'status' => $row['status'], 'status_label' => self::LABELS[$row['status']] ?? $row['status'],
            'jenis_antar' => $row['jenis_antar'], 'alamat' => $row['alamat'], 'patokan' => $row['patokan'],
            'latitude' => $row['latitude'] === null ? null : (float) $row['latitude'], 'longitude' => $row['longitude'] === null ? null : (float) $row['longitude'],
            'jarak_km' => $row['jarak_km'] === null ? null : (float) $row['jarak_km'], 'ongkir' => $row['ongkir'] === null ? null : (int) $row['ongkir'],
            'alasan_penolakan' => $row['alasan_penolakan']];
    }

    private function paid($db, int $orderId): int
    {
        $rows = $db->query('SELECT nominal_bayar FROM tb_pembayaran WHERE id_transaksi = ? FOR UPDATE', [$orderId])->getResultArray();
        return (int) array_sum(array_map(static fn ($r) => (int) round((float) $r['nominal_bayar']), $rows));
    }

    /** Tagihan online yang sedang berjalan memakai nominal lama; jangan ubah grand_total di tengahnya. */
    private function assertNoOnlinePayment($db, int $orderId): void
    {
        if (!$db->tableExists('tb_payment_intent')) {
            return;
        }
        $active = $db->query("SELECT i.id_intent FROM tb_payment_intent i JOIN tb_transaksi t ON t.id_transaksi = i.id_transaksi
            WHERE i.id_transaksi = ? AND i.status IN ('CREATING','PENDING') AND (i.active_order_id = ? OR i.gateway_ref = t.payment_ref) LIMIT 1", [$orderId, $orderId])->getRowArray();
        if ($active) {
            throw new ApiProblem('PAYMENT_IN_PROGRESS', 'Masih ada tagihan Smart Pay yang aktif. Batalkan atau selesaikan dulu pembayarannya.', 409);
        }
    }

    /** Tambah/kurangi ongkir di transaksi dan sesuaikan status bayar. */
    private function adjustBill($db, array $order, int $delta): void
    {
        $orderId = (int) $order['id_transaksi'];
        $grand = max(0, (int) round((float) $order['grand_total']) + $delta);
        $ongkir = max(0, (int) round((float) ($order['ongkir'] ?? 0)) + $delta);
        $paid = $this->paid($db, $orderId);
        $status = $paid >= $grand ? StatusPembayaran::LUNAS : ($paid > 0 ? StatusPembayaran::CICIL : StatusPembayaran::BELUM);
        $db->table('tb_transaksi')->where('id_transaksi', $orderId)->update(['grand_total' => $grand, 'ongkir' => $ongkir, 'id_status_pembayaran' => $status]);
        $db->query('UPDATE tb_pelanggan SET total_transaksi = GREATEST(0, COALESCE(total_transaksi, 0) + ?) WHERE id_pelanggan = ?', [$delta, $order['id_pelanggan']]);
    }

    private function atomic(callable $action): mixed
    {
        $db = db_connect();
        if (!$db->transBegin()) {
            throw new \RuntimeException('Unable to begin delivery operation.');
        }
        try {
            $result = $action($db);
            if (!$db->transStatus() || !$db->transCommit()) {
                throw new \RuntimeException('Delivery commit failed.');
            }
            return $result;
        } catch (\Throwable $error) {
            $db->transRollback();
            $db->resetTransStatus();
            throw $error;
        }
    }
}
