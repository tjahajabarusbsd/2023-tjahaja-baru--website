<?php

namespace App\Services;

use App\Models\Dealer;

class SkyVisitFeeService
{
    /**
     * Estimasi biaya kunjungan SKY berdasarkan dealer terdekat.
     *
     * @return array{
     *     distance_km: float|null,
     *     visit_fee: int,
     *     dealer_id: int|null,
     *     dealer_name: string|null,
     *     serviceable: bool,
     *     message: string
     * }
     */
    public function estimate(float $latitude, float $longitude): array
    {
        $nearest = null;
        $nearestDistance = null;

        $dealers = Dealer::query()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->get(['id', 'name_dealer', 'latitude', 'longitude']);

        foreach ($dealers as $dealer) {
            $dealerLat = $this->toDecimal($dealer->latitude);
            $dealerLng = $this->toDecimal($dealer->longitude);

            if ($dealerLat === null || $dealerLng === null) {
                continue;
            }

            $distance = $this->haversine(
                $latitude,
                $longitude,
                $dealerLat,
                $dealerLng,
            );

            if ($nearestDistance === null || $distance < $nearestDistance) {
                $nearest = $dealer;
                $nearestDistance = $distance;
            }
        }

        $distanceKm = $nearestDistance === null
            ? null
            : round($nearestDistance, 2);

        $feeConfig = config('sky.visit_fee');
        $freeKm = (int) ($feeConfig['free_km'] ?? 3);
        $chargeableKm = $distanceKm === null
            ? 0
            : max(0, (int) ceil($distanceKm - $freeKm));

        $visitFee = (int) ($feeConfig['base'] ?? 15000)
            + ($chargeableKm * (int) ($feeConfig['per_km'] ?? 3000));

        $maxDistance = (int) config('sky.max_distance_km', 25);
        $serviceable = $distanceKm === null || $distanceKm <= $maxDistance;

        return [
            'distance_km' => $distanceKm,
            'visit_fee' => $visitFee,
            'dealer_id' => $nearest?->id,
            'dealer_name' => $nearest?->name_dealer,
            'serviceable' => $serviceable,
            'message' => $serviceable
                ? 'SKY tersedia di lokasi ini.'
                : "Lokasi berada di luar jangkauan SKY ({$maxDistance} km).",
        ];
    }

    private function toDecimal(?string $value): ?float
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return (float) $value;
        }

        // Sebagian data dealer menyimpan koordinat dalam format DMS,
        // mis. 0°56'43.32''S / 100°21'16.62"E.
        if (preg_match('/(\d+)\D+(\d+)\D+([\d.]+)\D*?([NSEW])/i', $value, $m)) {
            $decimal = (float) $m[1]
                + ((float) $m[2] / 60)
                + ((float) $m[3] / 3600);

            $direction = strtoupper($m[4] ?? '');

            if ($direction === 'S' || $direction === 'W') {
                $decimal *= -1;
            }

            return $decimal;
        }

        return null;
    }

    private function haversine(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371;

        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLng / 2) * sin($dLng / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }
}
