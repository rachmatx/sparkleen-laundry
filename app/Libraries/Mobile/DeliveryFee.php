<?php

namespace App\Libraries\Mobile;

/**
 * Ongkir antar jemput per km (sama dengan sparkleen-app lib/core/delivery/delivery_fee.dart).
 *
 * Jarak garis lurus outlet → titik pelanggan (Vincenty WGS84, seperti latlong2),
 * dibulatkan ke bawah per km, minimal 1 km.
 */
final class DeliveryFee
{
    public const RATES = ['jemput' => 2000, 'jemput_antar' => 3000, 'antar' => 2000];
    public const LABELS = ['jemput' => 'Jemput saja', 'jemput_antar' => 'Jemput + antar', 'antar' => 'Antar saja'];

    public static function billedKm(float $km): int
    {
        if (!is_finite($km) || $km <= 0) {
            return 1;
        }
        return max(1, (int) floor($km + 1e-6));
    }

    public static function amount(string $mode, float $km): int
    {
        return self::billedKm($km) * self::RATES[$mode];
    }

    /**
     * Tanpa $outlet dipakai cabang aktif terdekat (lihat Outlets::nearest).
     *
     * @return array{jarak_km: float|null, ongkir: int|null} null bila titik outlet/pelanggan belum ada.
     */
    public static function quote(string $mode, ?array $customer, ?array $outlet = null): array
    {
        $outlet ??= \App\Libraries\Outlets::nearest($customer);
        if ($customer === null || $outlet['latitude'] === null || $outlet['longitude'] === null) {
            return ['jarak_km' => null, 'ongkir' => null];
        }
        $km = self::distanceKm($outlet['latitude'], $outlet['longitude'], $customer['latitude'], $customer['longitude']);
        return ['jarak_km' => round($km, 2), 'ongkir' => self::amount($mode, $km)];
    }

    /** Vincenty inverse formula on WGS84, in kilometres. */
    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $a = 6378137.0;
        $b = 6356752.314245;
        $f = 1 / 298.257223563;
        $L = deg2rad($lng2 - $lng1);
        $U1 = atan((1 - $f) * tan(deg2rad($lat1)));
        $U2 = atan((1 - $f) * tan(deg2rad($lat2)));
        $sinU1 = sin($U1); $cosU1 = cos($U1); $sinU2 = sin($U2); $cosU2 = cos($U2);
        $lambda = $L;
        for ($i = 0; $i < 200; $i++) {
            $sinLambda = sin($lambda); $cosLambda = cos($lambda);
            $sinSigma = sqrt(($cosU2 * $sinLambda) ** 2 + ($cosU1 * $sinU2 - $sinU1 * $cosU2 * $cosLambda) ** 2);
            if ($sinSigma == 0.0) {
                return 0.0;
            }
            $cosSigma = $sinU1 * $sinU2 + $cosU1 * $cosU2 * $cosLambda;
            $sigma = atan2($sinSigma, $cosSigma);
            $sinAlpha = $cosU1 * $cosU2 * $sinLambda / $sinSigma;
            $cosSqAlpha = 1 - $sinAlpha ** 2;
            $cos2SigmaM = $cosSqAlpha != 0.0 ? $cosSigma - 2 * $sinU1 * $sinU2 / $cosSqAlpha : 0.0;
            $C = $f / 16 * $cosSqAlpha * (4 + $f * (4 - 3 * $cosSqAlpha));
            $prev = $lambda;
            $lambda = $L + (1 - $C) * $f * $sinAlpha * ($sigma + $C * $sinSigma * ($cos2SigmaM + $C * $cosSigma * (-1 + 2 * $cos2SigmaM ** 2)));
            if (abs($lambda - $prev) < 1e-12) {
                break;
            }
        }
        $uSq = $cosSqAlpha * ($a ** 2 - $b ** 2) / ($b ** 2);
        $A = 1 + $uSq / 16384 * (4096 + $uSq * (-768 + $uSq * (320 - 175 * $uSq)));
        $B = $uSq / 1024 * (256 + $uSq * (-128 + $uSq * (74 - 47 * $uSq)));
        $deltaSigma = $B * $sinSigma * ($cos2SigmaM + $B / 4 * ($cosSigma * (-1 + 2 * $cos2SigmaM ** 2) - $B / 6 * $cos2SigmaM * (-3 + 4 * $sinSigma ** 2) * (-3 + 4 * $cos2SigmaM ** 2)));
        return $b * $A * ($sigma - $deltaSigma) / 1000;
    }
}
