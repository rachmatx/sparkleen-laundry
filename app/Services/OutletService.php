<?php

namespace App\Services;

use App\Libraries\Mobile\GeoPoint;
use App\Libraries\Outlets;

/**
 * Kelola data outlet & cabang dari dashboard (pemilik: semua; admin: ubah data/titik).
 */
final class OutletService
{
    /** @var array<string, string> */
    private array $errors = [];

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * Validasi & rapikan isian form. Mengembalikan null bila ada error (lihat errors()).
     */
    public function clean(array $post, ?int $id = null): ?array
    {
        $this->errors = [];
        $text = static fn (string $key): string => trim((string) ($post[$key] ?? ''));

        $nama = preg_replace('/\s+/u', ' ', $text('nama'));
        if (mb_strlen($nama) < 3 || mb_strlen($nama) > 100) {
            $this->errors['nama'] = 'Nama outlet 3–100 karakter.';
        }

        $kode = strtoupper(preg_replace('/\s+/', '-', $text('kode')));
        if ($kode === '') {
            $kode = $this->nextCode();
        } elseif (!preg_match('/^[A-Z0-9][A-Z0-9-]{1,19}$/', $kode)) {
            $this->errors['kode'] = 'Kode 2–20 huruf/angka/tanda minus, mis. CBG-DEPOK.';
        } else {
            $query = db_connect()->table('tb_outlet')->where('kode', $kode);
            if ($id !== null) {
                $query->where('id_outlet !=', $id);
            }
            if ($query->countAllResults() > 0) {
                $this->errors['kode'] = 'Kode sudah dipakai outlet lain.';
            }
        }

        $alamat = $text('alamat');
        if (mb_strlen($alamat) > 1000) {
            $this->errors['alamat'] = 'Alamat maksimal 1000 karakter.';
        }

        $wa = preg_replace('/[\s\-().]/', '', $text('no_wa'));
        if ($wa !== '' && !preg_match('/^\+?\d{8,16}$/', $wa)) {
            $this->errors['no_wa'] = 'Nomor WhatsApp 8–16 digit, mis. 081234567890 atau +6281234567890.';
        }

        $hours = [];
        foreach (['jam_buka', 'jam_tutup'] as $key) {
            $value = $text($key);
            if ($value !== '' && !preg_match('/^([01]\d|2[0-3])[:.][0-5]\d$/', $value)) {
                $this->errors[$key] = 'Format jam HH:MM, mis. 07:00.';
            }
            $hours[$key] = $value === '' ? null : str_replace('.', ':', $value);
        }
        if (($hours['jam_buka'] === null) !== ($hours['jam_tutup'] === null)) {
            $this->errors['jam_tutup'] = 'Isi jam buka dan jam tutup, atau kosongkan keduanya.';
        }

        $lat = str_replace(',', '.', $text('latitude'));
        $lng = str_replace(',', '.', $text('longitude'));
        $point = null;
        if ($lat !== '' || $lng !== '') {
            $point = GeoPoint::of($lat, $lng);
            if ($point === null) {
                $this->errors['latitude'] = 'Titik tidak valid. Latitude -90..90 dan longitude -180..180, isi berpasangan (contoh -6.359488, 106.833117).';
            }
        }

        if ($this->errors !== []) {
            return null;
        }
        return ['kode' => $kode, 'nama' => $nama, 'alamat' => $alamat === '' ? null : $alamat, 'no_wa' => $wa === '' ? null : $wa,
            'jam_buka' => $hours['jam_buka'], 'jam_tutup' => $hours['jam_tutup'],
            'latitude' => $point['latitude'] ?? null, 'longitude' => $point['longitude'] ?? null];
    }

    public function create(array $data): int
    {
        $db = db_connect();
        $now = date('Y-m-d H:i:s');
        $first = $db->table('tb_outlet')->countAllResults() === 0;
        $db->table('tb_outlet')->insert($data + ['is_utama' => $first ? 1 : 0, 'is_aktif' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $id = (int) $db->insertID();
        log_aktivitas('outlet', 'tambah', $id, $data['nama'], $this->logDetail($data));
        return $id;
    }

    public function update(int $id, array $data): void
    {
        db_connect()->table('tb_outlet')->where('id_outlet', $id)->update($data + ['updated_at' => date('Y-m-d H:i:s')]);
        log_aktivitas('outlet', 'ubah', $id, $data['nama'], $this->logDetail($data));
    }

    /** @return string|null pesan error */
    public function toggle(int $id): ?string
    {
        $outlet = Outlets::find($id);
        if (!$outlet) {
            return 'Outlet tidak ditemukan.';
        }
        if ($outlet['is_aktif'] && $outlet['is_utama']) {
            return 'Outlet utama tidak bisa dinonaktifkan. Jadikan cabang lain sebagai utama dulu.';
        }
        db_connect()->table('tb_outlet')->where('id_outlet', $id)->update(['is_aktif' => $outlet['is_aktif'] ? 0 : 1, 'updated_at' => date('Y-m-d H:i:s')]);
        log_aktivitas('outlet', $outlet['is_aktif'] ? 'nonaktifkan' : 'aktifkan', $id, $outlet['nama']);
        return null;
    }

    /** @return string|null pesan error */
    public function makeMain(int $id): ?string
    {
        $outlet = Outlets::find($id);
        if (!$outlet) {
            return 'Outlet tidak ditemukan.';
        }
        if (!$outlet['is_aktif']) {
            return 'Aktifkan outlet sebelum dijadikan utama.';
        }
        $db = db_connect();
        $db->transStart();
        $db->table('tb_outlet')->where('is_utama', 1)->update(['is_utama' => 0, 'updated_at' => date('Y-m-d H:i:s')]);
        $db->table('tb_outlet')->where('id_outlet', $id)->update(['is_utama' => 1, 'updated_at' => date('Y-m-d H:i:s')]);
        $db->transComplete();
        log_aktivitas('outlet', 'jadikan utama', $id, $outlet['nama']);
        return $db->transStatus() ? null : 'Outlet utama belum berubah. Coba lagi.';
    }

    /**
     * Statistik singkat per outlet untuk daftar outlet & dashboard pemilik.
     *
     * @return array<int|string, array{transaksi_bulan_ini: int, omzet_bulan_ini: int, transaksi_hari_ini: int, pesanan_aktif: int, jemput_aktif: int, karyawan: int}>
     */
    public static function stats(): array
    {
        $db = db_connect();
        $stats = [];
        $blank = ['transaksi_bulan_ini' => 0, 'omzet_bulan_ini' => 0, 'transaksi_hari_ini' => 0, 'pesanan_aktif' => 0, 'jemput_aktif' => 0, 'karyawan' => 0];
        if (!Outlets::linked('tb_transaksi')) {
            return $stats;
        }
        $main = Outlets::main()['id_outlet'];
        $key = static fn ($id) => $id === null ? ($main ?? 0) : (int) $id;
        $done = [\Config\StatusTransaksi::SELESAI, \Config\StatusTransaksi::DIAMBIL];
        $rows = $db->table('tb_transaksi')->select("id_outlet,
                SUM(DATE_FORMAT(tgl_masuk, '%Y-%m') = " . $db->escape(date('Y-m')) . ") AS transaksi_bulan_ini,
                SUM(CASE WHEN DATE_FORMAT(tgl_masuk, '%Y-%m') = " . $db->escape(date('Y-m')) . " THEN grand_total ELSE 0 END) AS omzet_bulan_ini,
                SUM(DATE(tgl_masuk) = " . $db->escape(date('Y-m-d')) . ") AS transaksi_hari_ini,
                SUM(id_status_transaksi NOT IN (" . implode(',', array_map('intval', $done)) . ")) AS pesanan_aktif", false)
            ->where('deleted_at IS NULL')->groupBy('id_outlet')->get()->getResultArray();
        foreach ($rows as $row) {
            $k = $key($row['id_outlet']);
            $stats[$k] ??= $blank;
            foreach (['transaksi_bulan_ini', 'omzet_bulan_ini', 'transaksi_hari_ini', 'pesanan_aktif'] as $field) {
                $stats[$k][$field] += (int) round((float) $row[$field]);
            }
        }
        if (Outlets::linked('tb_permintaan_jemput')) {
            $rows = $db->table('tb_permintaan_jemput')->select('id_outlet, COUNT(*) AS n')->whereIn('status', PickupService::ACTIVE)->groupBy('id_outlet')->get()->getResultArray();
            foreach ($rows as $row) {
                $k = $key($row['id_outlet']);
                $stats[$k] ??= $blank;
                $stats[$k]['jemput_aktif'] += (int) $row['n'];
            }
        }
        if (Outlets::linked('tb_karyawan')) {
            $rows = $db->table('tb_karyawan')->select('id_outlet, COUNT(*) AS n')->where('is_aktif', 1)->groupBy('id_outlet')->get()->getResultArray();
            foreach ($rows as $row) {
                $k = $key($row['id_outlet']);
                $stats[$k] ??= $blank;
                $stats[$k]['karyawan'] += (int) $row['n'];
            }
        }
        return $stats;
    }

    private function nextCode(): string
    {
        $db = db_connect();
        for ($n = $db->table('tb_outlet')->countAllResults() + 1; ; $n++) {
            $code = sprintf('CBG-%02d', $n);
            if ($db->table('tb_outlet')->where('kode', $code)->countAllResults() === 0) {
                return $code;
            }
        }
    }

    private function logDetail(array $data): array
    {
        return array_intersect_key($data, array_flip(['kode', 'alamat', 'no_wa', 'jam_buka', 'jam_tutup', 'latitude', 'longitude']));
    }
}
