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
        $dealer = $this->serviceDealer();
        $maxDistance = (int) config('sky.max_distance_km', 10);

        if (!$dealer) {
            return [
                'distance_km' => null,
                'visit_fee' => 0,
                'dealer_id' => null,
                'dealer_name' => config('sky.dealer_name'),
                'serviceable' => false,
                'message' => 'Dealer SKY Sentral Yamaha Padang belum tersedia.',
            ];
        }

        $dealerLat = $this->toDecimal($dealer->latitude);
        $dealerLng = $this->toDecimal($dealer->longitude);

        if ($dealerLat === null || $dealerLng === null) {
            return [
                'distance_km' => null,
                'visit_fee' => 0,
                'dealer_id' => $dealer->id,
                'dealer_name' => $dealer->name_dealer,
                'serviceable' => false,
                'message' => 'Koordinat dealer SKY belum tersedia.',
            ];
        }

        $distanceKm = round(
            $this->haversine($latitude, $longitude, $dealerLat, $dealerLng),
            2
        );

        $feeConfig = config('sky.visit_fee');
        $freeKm = (int) ($feeConfig['free_km'] ?? 3);
        $chargeableKm = max(0, (int) ceil($distanceKm - $freeKm));

        $visitFee = (int) ($feeConfig['base'] ?? 15000)
            + ($chargeableKm * (int) ($feeConfig['per_km'] ?? 3000));

        $serviceable = $distanceKm <= $maxDistance;

        return [
            'distance_km' => $distanceKm,
            'visit_fee' => $visitFee,
            'dealer_id' => $dealer->id,
            'dealer_name' => $dealer->name_dealer,
            'serviceable' => $serviceable,
            'message' => $serviceable
                ? 'SKY tersedia di lokasi ini.'
                : "Lokasi berada di luar jangkauan SKY ({$maxDistance} km dari Sentral Yamaha Padang).",
        ];
    }

    /**
     * SKY hanya dilayani oleh Sentral Yamaha Padang.
     */
    private function serviceDealer(): ?Dealer
    {
        $query = Dealer::query()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->where('is_booking_service_available', true);

        $dealerId = config('sky.dealer_id');

        if ($dealerId) {
            $configured = (clone $query)->where('id', $dealerId)->first();

            if ($configured && str_contains(
                strtoupper((string) $configured->name_dealer),
                'SENTRAL'
            )) {
                return $configured;
            }
        }

        return $query
            ->where(function ($nameQuery) {
                $nameQuery
                    ->where('name_dealer', 'like', '%' . config('sky.dealer_name') . '%')
                    ->orWhere('name_dealer', 'like', '%SENTRAL%PADANG%');
            })
            ->orderBy('id')
            ->first();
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
