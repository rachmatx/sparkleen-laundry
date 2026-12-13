<?php

namespace App\Libraries\Mobile;

/**
 * Titik peta (WGS84) untuk alamat pelanggan, permintaan jemput, dan outlet.
 *
 * Kolom latitude/longitude baru ada setelah migration
 * 2026-12-13-000001_AddCoordinatesToAddressesAndPickups. Sebelum itu aplikasi
 * menyimpan titik sebagai tautan "· Peta: https://maps.google.com/?q=lat,lng"
 * di patokan, jadi kedua format dibaca di sini.
 */
final class GeoPoint
{
    private const LINK = '~\s*(?:·\s*)?Peta:\s*https://maps\.google\.com/\?q=(-?\d{1,2}(?:\.\d+)?),(-?\d{1,3}(?:\.\d+)?)\s*$~u';

    /** @var array<string, bool> */
    private static array $columns = [];

    public static function valid(mixed $lat, mixed $lng): bool
    {
        return is_numeric($lat) && is_numeric($lng)
            && (float) $lat >= -90 && (float) $lat <= 90
            && (float) $lng >= -180 && (float) $lng <= 180
            && !((float) $lat == 0.0 && (float) $lng == 0.0);
    }

    /** @return array{latitude: float, longitude: float}|null */
    public static function of(mixed $lat, mixed $lng): ?array
    {
        return self::valid($lat, $lng) ? ['latitude' => round((float) $lat, 6), 'longitude' => round((float) $lng, 6)] : null;
    }

    /** Titik dari tautan peta di akhir patokan, bila ada. */
    public static function fromLandmark(?string $landmark): ?array
    {
        if ($landmark === null || !preg_match(self::LINK, $landmark, $m)) {
            return null;
        }
        return self::of($m[1], $m[2]);
    }

    /** Patokan tanpa tautan peta di akhirnya. */
    public static function stripLandmark(?string $landmark): string
    {
        return trim((string) preg_replace(self::LINK, '', (string) $landmark));
    }

    /** Titik dari kolom baris, atau dari tautan di patokan sebagai cadangan. */
    public static function fromRow(array $row, string $landmarkKey): ?array
    {
        return self::of($row['latitude'] ?? null, $row['longitude'] ?? null) ?? self::fromLandmark($row[$landmarkKey] ?? null);
    }

    public static function mapsUrl(array $point): string
    {
        return 'https://maps.google.com/?q=' . number_format($point['latitude'], 6, '.', '') . ',' . number_format($point['longitude'], 6, '.', '');
    }

    /**
     * Kolom koordinat belum tentu ada di server yang belum menjalankan migration;
     * kode tetap jalan tanpa kolom itu.
     */
    public static function hasColumns(string $table): bool
    {
        if (!array_key_exists($table, self::$columns)) {
            $db = db_connect();
            self::$columns[$table] = $db->fieldExists('latitude', $table) && $db->fieldExists('longitude', $table);
        }
        return self::$columns[$table];
    }

    public static function forgetColumns(): void
    {
        self::$columns = [];
    }
}
