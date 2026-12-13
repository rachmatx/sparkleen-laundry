<?php

namespace Tests\Feature;

use App\Libraries\Mobile\CustomerAuth;
use App\Libraries\Mobile\GeoPoint;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/** Titik peta alamat/jemput/outlet dan status bayar di daftar pesanan (Desember 2026). */
final class CustomerLocationAndListTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace = null;
    protected $DBGroup = 'tests';
    protected $migrateOnce = true;
    protected $seed = '\Tests\Support\Database\Seeds\TestDataSeeder';
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        GeoPoint::forgetColumns();
        $this->token = (new CustomerAuth())->issue($this->db->table('tb_pelanggan')->where('id_pelanggan', 1)->get()->getRowArray())['token'];
    }

    private function api(string $method, string $path, array $body = [])
    {
        return $this->withHeaders(['Authorization' => 'Bearer ' . $this->token, 'Accept' => 'application/json'])->withBodyFormat('json')->call($method, 'api/v1/' . $path, $body);
    }

    private function data($r): array
    {
        return json_decode($r->getJSON(), true)['data'];
    }

    private function address(array $patch = []): array
    {
        $r = $this->api('POST', 'alamat', array_replace(['label' => 'Rumah', 'alamat' => 'Jl. Melati Nomor 12, Depok', 'patokan' => 'Pagar biru', 'latitude' => -6.402484, 'longitude' => 106.794243], $patch));
        $r->assertStatus(201);
        return $this->data($r);
    }

    public function testAddressStoresUpdatesAndClearsPoint(): void
    {
        $a = $this->address();
        $this->assertSame([-6.402484, 106.794243], [$a['latitude'], $a['longitude']]);

        $kept = $this->data($this->api('PATCH', 'alamat/' . $a['id_alamat'], ['patokan' => 'Pagar hijau']));
        $this->assertSame('Pagar hijau', $kept['patokan']);
        $this->assertSame(-6.402484, $kept['latitude']);

        $moved = $this->data($this->api('PATCH', 'alamat/' . $a['id_alamat'], ['latitude' => -6.2, 'longitude' => 106.8]));
        $this->assertSame([-6.2, 106.8], [$moved['latitude'], $moved['longitude']]);

        $cleared = $this->data($this->api('PATCH', 'alamat/' . $a['id_alamat'], ['latitude' => null, 'longitude' => null]));
        $this->assertNull($cleared['latitude']);
        $this->assertNull($cleared['longitude']);
    }

    public function testInvalidOrUnpairedPointIsRejected(): void
    {
        foreach ([['latitude' => -6.4, 'longitude' => null], ['latitude' => 91, 'longitude' => 106.0], ['latitude' => '-6.4', 'longitude' => '106.7'], ['latitude' => 0, 'longitude' => 0]] as $bad) {
            $this->api('POST', 'alamat', ['label' => 'X', 'alamat' => 'Jl. Melati Nomor 12, Depok'] + $bad)->assertStatus(422);
        }
    }

    public function testLegacyMapLinkInLandmarkIsReadAsPoint(): void
    {
        $a = $this->address(['patokan' => 'Pagar biru · Peta: https://maps.google.com/?q=-6.300000,106.700000', 'latitude' => null, 'longitude' => null]);
        $this->assertSame([-6.3, 106.7], [$a['latitude'], $a['longitude']]);
        $this->assertSame('Pagar biru', GeoPoint::stripLandmark($a['patokan']));
    }

    public function testPickupSnapshotsPointAndCashierGetsMapsButton(): void
    {
        $a = $this->address();
        $r = $this->api('POST', 'permintaan', ['id_layanan' => 1, 'berat_perkiraan' => 3, 'id_alamat' => $a['id_alamat'],
            'tgl_jemput' => (new \DateTimeImmutable('tomorrow', new \DateTimeZone('Asia/Jakarta')))->format('Y-m-d'), 'slot_jemput' => 'siang',
            'jenis_antar' => 'jemput_antar', 'jarak_km' => 3.2, 'ongkir' => 9000]);
        $r->assertStatus(201);
        $pickup = $this->data($r);
        $this->assertSame([-6.402484, 106.794243], [$pickup['latitude'], $pickup['longitude']]);
        $row = $this->db->table('tb_permintaan_jemput')->where('id_permintaan', $pickup['id_permintaan'])->get()->getRowArray();
        $this->assertEqualsWithDelta(-6.402484, (float) $row['latitude'], 1e-6);

        $page = $this->withSession(['isLoggedIn' => true, 'id_karyawan' => 1, 'level' => 'kasir'])->call('GET', 'penjemputan');
        $page->assertStatus(200);
        $page->assertSee('https://maps.google.com/?q=-6.402484,106.794243');
        $page->assertSee('Buka di Google Maps');
    }

    public function testOutletReturnsCoordinatesOnlyWhenConfigured(): void
    {
        $config = config('Outlet');
        $this->assertNull($this->data($this->api('GET', 'outlet'))['latitude']);
        $config->latitude = '-6.402484';
        $config->longitude = '106.794243';
        $outlet = $this->data($this->api('GET', 'outlet'));
        $this->assertSame([-6.402484, 106.794243], [$outlet['latitude'], $outlet['longitude']]);
        $config->latitude = $config->longitude = '';
    }

    public function testOrderListIncludesPaymentStatusAndRemainingBill(): void
    {
        $items = $this->data($this->api('GET', 'transaksi?status=semua'));
        $this->assertNotEmpty($items);
        foreach ($items as $item) {
            $this->assertArrayHasKey('status_pembayaran', $item);
            $detail = $this->data($this->api('GET', 'transaksi/' . $item['id_transaksi']));
            $this->assertSame($detail['sisa_tagihan'], $item['sisa_tagihan']);
            $this->assertSame($detail['status_pembayaran'], $item['status_pembayaran']);
        }
    }
}
