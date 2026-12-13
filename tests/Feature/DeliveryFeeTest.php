<?php

namespace Tests\Feature;

use App\Libraries\Mobile\CustomerAuth;
use App\Libraries\Mobile\DeliveryFee;
use App\Libraries\Mobile\GeoPoint;
use App\Services\DeliveryService;
use App\Services\PickupService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\StatusTransaksi;

/** Ongkir antar jemput per km, masuk grand_total (Desember 2026). */
final class DeliveryFeeTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace = null;
    protected $DBGroup = 'tests';
    protected $migrateOnce = true;
    protected $seed = '\Tests\Support\Database\Seeds\TestDataSeeder';
    private string $token;

    // Outlet di (-6.4, 106.8); pelanggan ~3,3 km ke utara.
    private const OUTLET = ['-6.400000', '106.800000'];
    private const HOME = [-6.370000, 106.800000];

    protected function setUp(): void
    {
        parent::setUp();
        GeoPoint::forgetColumns();
        DeliveryService::forgetSchema();
        $this->db->table('tb_pengantaran')->truncate();
        [$lat, $lng] = self::OUTLET;
        config('Outlet')->latitude = $lat;
        config('Outlet')->longitude = $lng;
        $this->token = (new CustomerAuth())->issue($this->db->table('tb_pelanggan')->where('id_pelanggan', 1)->get()->getRowArray())['token'];
    }

    protected function tearDown(): void
    {
        config('Outlet')->latitude = config('Outlet')->longitude = '';
        parent::tearDown();
    }

    private function api(string $method, string $path, array $body = [])
    {
        return $this->withHeaders(['Authorization' => 'Bearer ' . $this->token, 'Accept' => 'application/json'])->withBodyFormat('json')->call($method, 'api/v1/' . $path, $body);
    }

    private function data($r): array
    {
        return json_decode($r->getJSON(), true)['data'];
    }

    private function staff(string $path, array $data = [])
    {
        return $this->withSession(['isLoggedIn' => true, 'id_karyawan' => 1, 'level' => 'kasir'])
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->withBodyFormat('')
            ->call('POST', $path, [csrf_token() => csrf_hash()] + $data);
    }

    private function address(?array $point = self::HOME): int
    {
        $body = ['label' => 'Rumah', 'alamat' => 'Jl. Kenanga Nomor 3, Depok'];
        if ($point) $body += ['latitude' => $point[0], 'longitude' => $point[1]];
        $r = $this->api('POST', 'alamat', $body);
        $r->assertStatus(201);
        return $this->data($r)['id_alamat'];
    }

    private function pickup(string $mode, int $addressId): array
    {
        $r = $this->api('POST', 'permintaan', ['id_layanan' => 1, 'berat_perkiraan' => 3, 'id_alamat' => $addressId, 'jenis_antar' => $mode,
            'tgl_jemput' => (new \DateTimeImmutable('tomorrow', new \DateTimeZone('Asia/Jakarta')))->format('Y-m-d'), 'slot_jemput' => 'pagi',
            'jarak_km' => 99, 'ongkir' => 1]);
        $r->assertStatus(201);
        return $this->data($r);
    }

    private function order(int $id): array
    {
        return $this->db->table('tb_transaksi')->where('id_transaksi', $id)->get()->getRowArray();
    }

    /** Pesanan pelanggan 1 yang belum diambil. */
    private function walkInOrder(): int
    {
        $row = $this->db->table('tb_transaksi')->where('id_pelanggan', 1)->where('deleted_at', null)->orderBy('id_transaksi', 'DESC')->get(1)->getRowArray();
        $this->db->table('tb_transaksi')->where('id_transaksi', $row['id_transaksi'])->update(['id_status_transaksi' => StatusTransaksi::SELESAI]);
        $this->db->table('tb_pengantaran')->where('id_transaksi', $row['id_transaksi'])->delete();
        return (int) $row['id_transaksi'];
    }

    public function testRoundingMatchesApp(): void
    {
        $this->assertSame(1, DeliveryFee::billedKm(0.6));
        $this->assertSame(2, DeliveryFee::billedKm(2.8));
        $this->assertSame(3, DeliveryFee::billedKm(2.9999999));
        $this->assertSame(6000, DeliveryFee::amount('jemput_antar', 2.8));
        $this->assertSame(4000, DeliveryFee::amount('jemput', 2.8));
        $km = DeliveryFee::distanceKm(-6.4, 106.8, -6.37, 106.8);
        $this->assertEqualsWithDelta(3.318, $km, 0.01);
    }

    public function testPickupFeeIsComputedByServerAndBilledOnConfirm(): void
    {
        $pickup = $this->pickup('jemput_antar', $this->address());
        $this->assertSame('jemput_antar', $pickup['jenis_antar']);
        $this->assertSame(9000, $pickup['ongkir']);
        $this->assertEqualsWithDelta(3.32, $pickup['jarak_km'], 0.01);

        $id = $pickup['id_permintaan'];
        (new PickupService())->act($id, 1, 'proses');
        $this->staff('penjemputan/' . $id . '/konfirmasi', ['berat_aktual' => '2', 'ongkir' => ''])->assertStatus(302);
        $orderId = (new PickupService())->get($id)['id_transaksi'];
        $order = $this->order($orderId);
        $this->assertEqualsWithDelta(9000, (float) $order['ongkir'], 0.01);
        $this->assertEqualsWithDelta((float) $order['total_biaya'] - (float) $order['diskon'] + 9000, (float) $order['grand_total'], 0.01);

        $detail = $this->data($this->api('GET', 'transaksi/' . $orderId));
        $this->assertSame(9000, $detail['ongkir']);
        $this->assertSame('jemput_antar', $detail['antar']['jenis_antar']);
        $this->assertSame('menunggu', $detail['antar']['status']);
        $this->assertSame(9000, $detail['antar']['ongkir']);
        $this->assertSame($detail['grand_total'], $detail['sisa_tagihan']);
        $this->assertSame(9000, $this->data($this->api('GET', 'transaksi/' . $orderId . '/nota'))['ongkir']);

        // Kasir menolak pengantaran: bagian antar (Rp1.000/km) dikembalikan.
        $delivery = $detail['antar']['id_pengantaran'];
        $this->staff('pengantaran/' . $delivery . '/tolak', ['alasan_penolakan' => 'Kurir sedang cuti'])->assertRedirectTo(site_url('pengantaran'));
        $this->assertEqualsWithDelta(6000, (float) $this->order($orderId)['ongkir'], 0.01);
    }

    public function testPickupOnlyHasNoDeliveryAndCashierCanOverrideFee(): void
    {
        $pickup = $this->pickup('jemput', $this->address());
        $this->assertSame(6000, $pickup['ongkir']);
        (new PickupService())->act($pickup['id_permintaan'], 1, 'proses');
        $this->staff('penjemputan/' . $pickup['id_permintaan'] . '/konfirmasi', ['berat_aktual' => '2', 'ongkir' => '5.000']);
        $orderId = (new PickupService())->get($pickup['id_permintaan'])['id_transaksi'];
        $this->assertEqualsWithDelta(5000, (float) $this->order($orderId)['ongkir'], 0.01);
        $this->assertNull($this->data($this->api('GET', 'transaksi/' . $orderId))['antar']);
    }

    public function testUnknownMode(): void
    {
        $this->api('POST', 'permintaan', ['id_layanan' => 1, 'berat_perkiraan' => 3, 'alamat_jemput' => 'Jl. Kenanga Nomor 3, Depok', 'jenis_antar' => 'terbang',
            'tgl_jemput' => (new \DateTimeImmutable('tomorrow', new \DateTimeZone('Asia/Jakarta')))->format('Y-m-d'), 'slot_jemput' => 'pagi'])->assertStatus(422);
    }

    public function testWalkInDeliveryRequestFlow(): void
    {
        $orderId = $this->walkInOrder();
        $before = $this->order($orderId);
        $addressId = $this->address();

        $r = $this->api('POST', 'transaksi/' . $orderId . '/antar', ['id_alamat' => $addressId, 'jenis_antar' => 'antar', 'jarak_km' => 3.32, 'ongkir' => 1]);
        $r->assertStatus(201);
        $detail = $this->data($r);
        $this->assertSame('antar', $detail['antar']['jenis_antar']);
        $this->assertSame(6000, $detail['antar']['ongkir']);
        $this->assertEqualsWithDelta((float) $before['grand_total'] + 6000, (float) $this->order($orderId)['grand_total'], 0.01);

        $again = $this->api('POST', 'transaksi/' . $orderId . '/antar', ['id_alamat' => $addressId]);
        $again->assertStatus(409);
        $this->assertSame('DELIVERY_EXISTS', json_decode($again->getJSON(), true)['error']['code']);

        $id = $detail['antar']['id_pengantaran'];
        foreach (['jadwalkan' => 'dijadwalkan', 'kirim' => 'diantar', 'selesai' => 'selesai'] as $action => $status) {
            $this->staff('pengantaran/' . $id . '/' . $action)->assertRedirectTo(site_url('pengantaran'));
            $this->assertSame($status, DeliveryService::forOrder($orderId)['status']);
        }
        $page = $this->withSession(['isLoggedIn' => true, 'id_karyawan' => 1, 'level' => 'kasir'])->call('GET', 'pengantaran?status=semua');
        $page->assertStatus(200);
        $page->assertSee('Antrean Pengantaran');
        $page->assertSee('Buka di Google Maps');
    }

    public function testWalkInDeliveryWithoutPinNeedsCashierFeeAndRejectionsRefund(): void
    {
        $orderId = $this->walkInOrder();
        $before = (float) $this->order($orderId)['grand_total'];
        $detail = $this->data($this->api('POST', 'transaksi/' . $orderId . '/antar', ['id_alamat' => $this->address(null)]));
        $this->assertNull($detail['antar']['ongkir']);
        $id = $detail['antar']['id_pengantaran'];

        $this->staff('pengantaran/' . $id . '/jadwalkan');
        $this->assertSame('menunggu', DeliveryService::forOrder($orderId)['status']);
        $this->staff('pengantaran/' . $id . '/jadwalkan', ['ongkir' => '7.000']);
        $this->assertSame('dijadwalkan', DeliveryService::forOrder($orderId)['status']);
        $this->assertEqualsWithDelta($before + 7000, (float) $this->order($orderId)['grand_total'], 0.01);

        $this->staff('pengantaran/' . $id . '/tolak', ['alasan_penolakan' => 'Di luar area antar']);
        $this->assertSame('ditolak', DeliveryService::forOrder($orderId)['status']);
        $this->assertEqualsWithDelta($before, (float) $this->order($orderId)['grand_total'], 0.01);

        // Setelah ditolak boleh minta lagi.
        $this->api('POST', 'transaksi/' . $orderId . '/antar', ['id_alamat' => $this->address()])->assertStatus(201);
    }

    public function testCollectedOrdersAndOtherCustomersAreRejected(): void
    {
        $orderId = $this->walkInOrder();
        $addressId = $this->address();
        $this->db->table('tb_transaksi')->where('id_transaksi', $orderId)->update(['id_status_transaksi' => StatusTransaksi::DIAMBIL]);
        $this->api('POST', 'transaksi/' . $orderId . '/antar', ['id_alamat' => $addressId])->assertStatus(409);
        $other = $this->db->table('tb_transaksi')->where('id_pelanggan !=', 1)->get(1)->getRowArray();
        if ($other) {
            $this->api('POST', 'transaksi/' . $other['id_transaksi'] . '/antar', ['id_alamat' => $addressId])->assertStatus(404);
        }
        $this->api('POST', 'transaksi/' . $orderId . '/antar', ['id_alamat' => 999999])->assertStatus(404);
    }
}
