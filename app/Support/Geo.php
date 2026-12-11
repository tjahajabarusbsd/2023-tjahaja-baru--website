<?php

namespace App\Support;

/**
 * Perhitungan jarak geografis sederhana (haversine) dan bounding box
 * untuk mempersempit query sebelum menghitung jarak presisi.
 */
class Geo
{
    public const EARTH_RADIUS_KM = 6371.0;

    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return self::EARTH_RADIUS_KM * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * Kotak pembatas di sekitar titik pusat, cukup akurat untuk radius
     * puluhan kilometer. Hasilnya tetap disaring ulang dengan haversine.
     *
     * @return array{min_lat: float, max_lat: float, min_lng: float, max_lng: float}
     */
    public static function boundingBox(float $lat, float $lng, float $radiusKm): array
    {
        $latDelta = $radiusKm / 111.32;
        $lngDelta = $radiusKm / max(0.000001, 111.32 * cos(deg2rad($lat)));

        return [
            'min_lat' => $lat - $latDelta,
            'max_lat' => $lat + $latDelta,
            'min_lng' => $lng - $lngDelta,
            'max_lng' => $lng + $lngDelta,
        ];
    }
}
