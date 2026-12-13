<?php

namespace App\Libraries;

use App\Libraries\Mobile\DeliveryFee;
use App\Libraries\Mobile\GeoPoint;

/**
 * Outlet & cabang (tabel tb_outlet, migration 2026-12-13-000003).
 *
 * Sebelum migration dijalankan, atau bila kolom outlet utama masih kosong,
 * nilai diambil dari Config\Outlet (variabel environment outlet.* / OUTLET_*).
 */
final class Outlets
{
    private static ?bool $ready = null;

    public static function ready(): bool
    {
        if (self::$ready === null) {
            $db = db_connect();
            self::$ready = $db->tableExists('tb_outlet');
        }
        return self::$ready;
    }

    public static function forgetSchema(): void
    {
        self::$ready = null;
    }

    /** Tabel lain (karyawan/transaksi/permintaan) sudah punya kolom id_outlet? */
    public static function linked(string $table): bool
    {
        return self::ready() && db_connect()->fieldExists('id_outlet', $table);
    }

    /** @return list<array> outlet ternormalisasi, utama dulu lalu urut nama. */
    public static function all(bool $activeOnly = false): array
    {
        if (!self::ready()) {
            return [self::fromConfig()];
        }
        $query = db_connect()->table('tb_outlet')->orderBy('is_utama', 'DESC')->orderBy('nama', 'ASC');
        if ($activeOnly) {
            $query->where('is_aktif', 1);
        }
        $rows = array_map(self::normalize(...), $query->get()->getResultArray());
        return $rows === [] ? [self::fromConfig()] : $rows;
    }

    public static function find(?int $id): ?array
    {
        if ($id === null || $id < 1 || !self::ready()) {
            return null;
        }
        $row = db_connect()->table('tb_outlet')->where('id_outlet', $id)->get()->getRowArray();
        return $row ? self::normalize($row) : null;
    }

    /** Outlet utama yang aktif (atau outlet aktif pertama), dengan cadangan dari environment. */
    public static function main(): array
    {
        if (!self::ready()) {
            return self::fromConfig();
        }
        $row = db_connect()->table('tb_outlet')->where('is_aktif', 1)->orderBy('is_utama', 'DESC')->orderBy('id_outlet', 'ASC')->get(1)->getRowArray();
        return $row ? self::normalize($row) : self::fromConfig();
    }

    /** Outlet penempatan karyawan; kosong/nonaktif berarti outlet utama. */
    public static function forEmployee(int $employeeId): array
    {
        if (self::linked('tb_karyawan')) {
            $row = db_connect()->table('tb_karyawan')->select('id_outlet')->where('id_karyawan', $employeeId)->get()->getRowArray();
            $outlet = self::find(isset($row['id_outlet']) ? (int) $row['id_outlet'] : null);
            if ($outlet && $outlet['is_aktif']) {
                return $outlet;
            }
        }
        return self::main();
    }

    /** Cabang aktif terdekat dari titik pelanggan; outlet utama bila titik/koordinat belum ada. */
    public static function nearest(?array $point): array
    {
        if ($point === null) {
            return self::main();
        }
        $best = null;
        $bestKm = INF;
        foreach (self::all(true) as $outlet) {
            if ($outlet['latitude'] === null || $outlet['longitude'] === null) {
                continue;
            }
            $km = DeliveryFee::distanceKm($outlet['latitude'], $outlet['longitude'], $point['latitude'], $point['longitude']);
            if ($km < $bestKm) {
                [$best, $bestKm] = [$outlet, $km];
            }
        }
        return $best ?? self::main();
    }

    /** Bentuk respons GET /api/v1/outlet (tetap kompatibel dengan aplikasi lama). */
    public static function api(array $outlet): array
    {
        return ['id_outlet' => $outlet['id_outlet'], 'kode' => $outlet['kode'], 'nama' => $outlet['nama'], 'no_wa' => $outlet['no_wa'],
            'alamat' => $outlet['alamat'], 'jam_buka' => $outlet['jam_buka'], 'jam_tutup' => $outlet['jam_tutup'],
            'latitude' => $outlet['latitude'], 'longitude' => $outlet['longitude'], 'is_utama' => $outlet['is_utama']];
    }

    /** @return array<int, string> id_outlet → nama, untuk dropdown dan label. */
    public static function names(bool $activeOnly = false): array
    {
        $names = [];
        foreach (self::all($activeOnly) as $outlet) {
            if ($outlet['id_outlet'] !== null) {
                $names[$outlet['id_outlet']] = $outlet['nama'];
            }
        }
        return $names;
    }

    private static function normalize(array $row): array
    {
        $main = (int) $row['is_utama'] === 1;
        $config = $main ? config('Outlet') : null;
        $text = static function (?string $value, string $fallback = '') use ($main): string {
            $value = trim((string) $value);
            return $value !== '' || !$main ? $value : trim($fallback);
        };
        $point = GeoPoint::of($row['latitude'] ?? null, $row['longitude'] ?? null);
        if ($point === null && $config !== null) {
            $point = GeoPoint::of(trim($config->latitude), trim($config->longitude));
        }
        return [
            'id_outlet' => (int) $row['id_outlet'], 'kode' => (string) $row['kode'],
            'nama' => $text($row['nama'], $config->nama ?? '') ?: 'Sparkleen Laundry',
            'alamat' => $text($row['alamat'] ?? null, $config->alamat ?? ''), 'no_wa' => $text($row['no_wa'] ?? null, $config->noWa ?? ''),
            'jam_buka' => $text($row['jam_buka'] ?? null, $config->jamBuka ?? ''), 'jam_tutup' => $text($row['jam_tutup'] ?? null, $config->jamTutup ?? ''),
            'latitude' => $point['latitude'] ?? null, 'longitude' => $point['longitude'] ?? null,
            'is_utama' => $main, 'is_aktif' => (int) $row['is_aktif'] === 1,
            'koordinat_dari_env' => $point !== null && GeoPoint::of($row['latitude'] ?? null, $row['longitude'] ?? null) === null,
        ];
    }

    private static function fromConfig(): array
    {
        $config = config('Outlet');
        $point = GeoPoint::of(trim($config->latitude), trim($config->longitude));
        return ['id_outlet' => null, 'kode' => 'PUSAT', 'nama' => trim($config->nama) ?: 'Sparkleen Laundry', 'alamat' => trim($config->alamat),
            'no_wa' => trim($config->noWa), 'jam_buka' => trim($config->jamBuka), 'jam_tutup' => trim($config->jamTutup),
            'latitude' => $point['latitude'] ?? null, 'longitude' => $point['longitude'] ?? null, 'is_utama' => true, 'is_aktif' => true,
            'koordinat_dari_env' => $point !== null];
    }
}
