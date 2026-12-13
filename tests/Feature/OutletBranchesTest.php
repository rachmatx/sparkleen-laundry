<?php

namespace Tests\Feature;

use App\Libraries\Mobile\CustomerAuth;
use App\Libraries\Mobile\GeoPoint;
use App\Libraries\Outlets;
use App\Services\DeliveryService;
use App\Services\PickupService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/** Outlet & cabang dikelola dari dashboard (tb_outlet), Desember 2026. */
final class OutletBranchesTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace = null;
    protected $DBGroup = 'tests';
    protected $migrateOnce = true;
    protected $seed = '\Tests\Support\Database\Seeds\TestDataSeeder';
    private string $token;

    // Rumah pelanggan; outlet utama ~3,3 km ke selatan, cabang ~1,1 km ke utara.
    private const HOME = [-6.370000, 106.800000];

    protected function setUp(): void
    {
        parent::setUp();
        GeoPoint::forgetColumns();
        DeliveryService::forgetSchema();
        Outlets::forgetSchema();
        $this->db->table('tb_pengantaran')->truncate();
        $this->db->table('tb_outlet')->truncate();
        $this->db->table('tb_outlet')->insert(['id_outlet' => 1, 'kode' => 'PUSAT', 'nama' => 'Sparkleen Pusat', 'is_utama' => 1, 'is_aktif' => 1]);
        config('Outlet')->latitude = config('Outlet')->longitude = '';
        $this->token = (new CustomerAuth())->issue($this->db->table('tb_pelanggan')->where('id_pelanggan', 1)->get()->getRowArray())['token'];
    }

    protected function tearDown(): void
    {
        config('Outlet')->latitude = config('Outlet')->longitude = '';
        putenv('OUTLET_LATITUDE');
        putenv('OUTLET_LONGITUDE');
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

    private function as(string $level, int $id, string $method, string $path, array $data = [])
    {
        return $this->withSession(['isLoggedIn' => true, 'id_karyawan' => $id, 'level' => $level, 'nama_karyawan' => $level])
            ->withBodyFormat('')->call($method, $path, $method === 'POST' ? [csrf_token() => csrf_hash()] + $data : $data);
    }

    private function setMainPoint(?float $lat, ?float $lng): void
    {
        $this->db->table('tb_outlet')->where('id_outlet', 1)->update(['latitude' => $lat, 'longitude' => $lng]);
    }

    private function pickup(string $mode = 'jemput'): array
    {
        $r = $this->api('POST', 'alamat', ['label' => 'Rumah', 'alamat' => 'Jl. Kenanga Nomor 3, Depok', 'latitude' => self::HOME[0], 'longitude' => self::HOME[1]]);
        $address = $this->data($r)['id_alamat'];
        $r = $this->api('POST', 'permintaan', ['id_layanan' => 1, 'berat_perkiraan' => 3, 'id_alamat' => $address, 'jenis_antar' => $mode,
            'tgl_jemput' => (new \DateTimeImmutable('tomorrow', new \DateTimeZone('Asia/Jakarta')))->format('Y-m-d'), 'slot_jemput' => 'pagi']);
        $r->assertStatus(201);
        return $this->data($r);
    }

    public function testOutletEndpointReadsDatabaseAndKeepsOldShape(): void
    {
        $this->setMainPoint(-6.4, 106.8);
        $this->db->table('tb_outlet')->insert(['kode' => 'CBG-02', 'nama' => 'Cabang Margonda', 'latitude' => -6.36, 'longitude' => 106.8, 'is_utama' => 0, 'is_aktif' => 1]);
        $this->db->table('tb_outlet')->insert(['kode' => 'CBG-03', 'nama' => 'Cabang Tutup', 'is_utama' => 0, 'is_aktif' => 0]);

        $outlet = $this->data($this->api('GET', 'outlet'));
        foreach (['nama', 'no_wa', 'alamat', 'jam_buka', 'jam_tutup', 'latitude', 'longitude'] as $key) {
            $this->assertArrayHasKey($key, $outlet);
        }
        $this->assertSame('Sparkleen Pusat', $outlet['nama']);
        $this->assertSame(-6.4, $outlet['latitude']);
        $this->assertSame(['Sparkleen Pusat', 'Cabang Margonda'], array_column($outlet['cabang'], 'nama'));
    }

    public function testEmptyDatabaseColumnsFallBackToEnvironment(): void
    {
        config('Outlet')->latitude = '-6.359488';
        config('Outlet')->longitude = '106.833117';
        $outlet = $this->data($this->api('GET', 'outlet'));
        $this->assertSame(-6.359488, $outlet['latitude']);
        $this->assertTrue(Outlets::main()['koordinat_dari_env']);

        $this->setMainPoint(-6.4, 106.8);
        $this->assertSame(-6.4, $this->data($this->api('GET', 'outlet'))['latitude']);
    }

    public function testUppercaseEnvironmentNamesAreRead(): void
    {
        putenv('OUTLET_LATITUDE=-6.359488');
        putenv('OUTLET_LONGITUDE=106.833117');
        $config = new \Config\Outlet();
        $this->assertSame('-6.359488', $config->latitude);
        $this->assertSame('106.833117', $config->longitude);
    }

    public function testPickupGoesToNearestBranchAndUsesItsDistance(): void
    {
        $this->setMainPoint(-6.4, 106.8);
        $this->db->table('tb_outlet')->insert(['id_outlet' => 2, 'kode' => 'CBG-02', 'nama' => 'Cabang Utara', 'latitude' => -6.36, 'longitude' => 106.8, 'is_utama' => 0, 'is_aktif' => 1]);
        $pickup = $this->pickup('jemput');
        $this->assertSame(2000, $pickup['ongkir']); // 1,1 km → 1 km × Rp2.000
        $row = $this->db->table('tb_permintaan_jemput')->where('id_permintaan', $pickup['id_permintaan'])->get()->getRowArray();
        $this->assertSame(2, (int) $row['id_outlet']);

        (new PickupService())->act($pickup['id_permintaan'], 1, 'proses');
        $this->as('kasir', 1, 'POST', 'penjemputan/' . $pickup['id_permintaan'] . '/konfirmasi', ['berat_aktual' => '2', 'ongkir' => ''])->assertStatus(302);
        $orderId = (new PickupService())->get($pickup['id_permintaan'])['id_transaksi'];
        $order = $this->db->table('tb_transaksi')->where('id_transaksi', $orderId)->get()->getRowArray();
        $this->assertSame(2, (int) $order['id_outlet']);
        $this->assertSame('Cabang Utara', $this->data($this->api('GET', 'transaksi/' . $orderId . '/nota'))['outlet']['nama']);
    }

    public function testFeeIsRecomputedWhenOutletPointIsSetAfterRequest(): void
    {
        $pickup = $this->pickup('jemput');
        $this->assertNull($pickup['ongkir']); // titik outlet belum ada saat permintaan dibuat
        (new PickupService())->act($pickup['id_permintaan'], 1, 'proses');

        $this->setMainPoint(-6.4, 106.8);
        $page = $this->as('kasir', 1, 'GET', 'penjemputan');
        $page->assertSee('3 km · ongkir Rp 6.000', null);
        $page->assertSee('data-ongkir="6.000"', null);

        $this->as('kasir', 1, 'POST', 'penjemputan/' . $pickup['id_permintaan'] . '/konfirmasi', ['berat_aktual' => '2', 'ongkir' => ''])->assertStatus(302);
        $orderId = (new PickupService())->get($pickup['id_permintaan'])['id_transaksi'];
        $this->assertEqualsWithDelta(6000, (float) $this->db->table('tb_transaksi')->where('id_transaksi', $orderId)->get()->getRow()->ongkir, 0.01);
    }

    public function testBlankFeeWithoutAnyPointIsRejectedInsteadOfZero(): void
    {
        $pickup = $this->pickup('jemput');
        (new PickupService())->act($pickup['id_permintaan'], 1, 'proses');
        $this->as('kasir', 1, 'POST', 'penjemputan/' . $pickup['id_permintaan'] . '/konfirmasi', ['berat_aktual' => '2', 'ongkir' => ''])
            ->assertSessionHas('error');
        $this->assertSame('diproses', (new PickupService())->get($pickup['id_permintaan'])['status']);

        $this->as('kasir', 1, 'POST', 'penjemputan/' . $pickup['id_permintaan'] . '/konfirmasi', ['berat_aktual' => '2', 'ongkir' => '0']);
        $this->assertSame('dikonfirmasi', (new PickupService())->get($pickup['id_permintaan'])['status']);
    }

    public function testOwnerManagesBranchesAdminOnlyEdits(): void
    {
        $index = $this->as('pemilik', 3, 'GET', 'outlet');
        $index->assertStatus(200);
        $index->assertSee('Titik outlet utama belum diatur');
        $this->as('pemilik', 3, 'GET', 'outlet/create')->assertSee('pickerMap');
        $this->as('pemilik', 3, 'POST', 'outlet/store', ['nama' => 'Cabang Beji', 'no_wa' => '0812-3456-7890', 'jam_buka' => '07:00', 'jam_tutup' => '21:00',
            'latitude' => '-6,371', 'longitude' => '106.82'])->assertRedirectTo(site_url('outlet'));
        $branch = $this->db->table('tb_outlet')->where('nama', 'Cabang Beji')->get()->getRowArray();
        $this->assertSame('CBG-02', $branch['kode']);
        $this->assertSame('081234567890', $branch['no_wa']);
        $this->assertEqualsWithDelta(-6.371, (float) $branch['latitude'], 1e-6);
        $this->assertSame(0, (int) $branch['is_utama']);

        // Validasi: titik harus berpasangan.
        $this->as('pemilik', 3, 'POST', 'outlet/store', ['nama' => 'Cabang Salah', 'latitude' => '-6.3'])->assertSessionHas('errors');
        $this->assertSame(0, $this->db->table('tb_outlet')->where('nama', 'Cabang Salah')->countAllResults());

        // Admin boleh mengubah data/titik, tidak boleh menambah cabang.
        $this->as('admin', 2, 'POST', 'outlet/update/1', ['nama' => 'Sparkleen Pusat', 'kode' => 'PUSAT', 'latitude' => '-6.359488', 'longitude' => '106.833117'])
            ->assertRedirectTo(site_url('outlet'));
        $this->assertEqualsWithDelta(-6.359488, (float) $this->db->table('tb_outlet')->where('id_outlet', 1)->get()->getRow()->latitude, 1e-6);
        $this->as('admin', 2, 'POST', 'outlet/store', ['nama' => 'Cabang Admin']);
        $this->assertSame(0, $this->db->table('tb_outlet')->where('nama', 'Cabang Admin')->countAllResults());
        $this->as('kasir', 1, 'GET', 'outlet/edit/1')->assertSessionHas('error');

        // Outlet utama tidak bisa dinonaktifkan; pindahkan utama dulu.
        $id = (int) $branch['id_outlet'];
        $this->as('pemilik', 3, 'POST', 'outlet/toggle/1')->assertSessionHas('error');
        $this->as('pemilik', 3, 'POST', 'outlet/utama/' . $id)->assertSessionHas('success');
        $this->assertSame('Cabang Beji', Outlets::main()['nama']);
        $this->as('pemilik', 3, 'POST', 'outlet/toggle/1')->assertSessionHas('success');
        $this->assertSame(['Cabang Beji'], array_column($this->data($this->api('GET', 'outlet'))['cabang'], 'nama'));
    }

    public function testOwnerDashboardShowsBranchSummaryAndEmployeePlacement(): void
    {
        $this->db->table('tb_outlet')->insert(['id_outlet' => 2, 'kode' => 'CBG-02', 'nama' => 'Cabang Utara', 'is_utama' => 0, 'is_aktif' => 1]);
        $this->db->table('tb_karyawan')->where('id_karyawan', 1)->update(['id_outlet' => 2]);
        $this->assertSame(2, Outlets::forEmployee(1)['id_outlet']);
        $this->assertSame(1, Outlets::forEmployee(2)['id_outlet']);

        $page = $this->as('pemilik', 3, 'GET', 'dashboard');
        $page->assertStatus(200);
        $page->assertSee('Outlet &amp; cabang', null);
        $page->assertSee('Cabang Utara');

        $this->as('pemilik', 3, 'GET', 'karyawan/edit/1')->assertSee('Penempatan cabang');
    }
}
