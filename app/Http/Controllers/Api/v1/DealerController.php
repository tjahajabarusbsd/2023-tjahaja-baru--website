<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Models\Dealer;
use Illuminate\Http\Request;

class DealerController extends Controller
{
    /**
     * Ambil semua dealer untuk dropdown.
     *
     * GET /api/v1/dealers                  -> semua dealer (menu daftar dealer)
     * GET /api/v1/dealers?feature=service  -> hanya dealer yang tersedia untuk booking servis
     */
    public function index(Request $request)
    {
        $query = Dealer::query();

        if ($request->query('feature') === 'service') {
            $query->where('is_booking_service_available', true);
        }

        if ($request->query('feature') === 'sky') {
            $query->where('is_booking_service_available', true)
                ->where(function ($nameQuery) {
                    $nameQuery
                        ->where('name_dealer', 'like', '%' . config('sky.dealer_name') . '%')
                        ->orWhere('name_dealer', 'like', '%SENTRAL%PADANG%');
                });

            if (config('sky.dealer_id')) {
                $configured = (clone $query)->where('id', config('sky.dealer_id'))->first();

                if ($configured && str_contains(strtoupper((string) $configured->name_dealer), 'SENTRAL')) {
                    return response()->json([
                        'status' => 'success',
                        'data' => [[
                            'id' => $configured->id,
                            'name' => $configured->name_dealer,
                            'latitude' => $configured->latitude,
                            'longitude' => $configured->longitude,
                        ]],
                    ], 200);
                }
            }

            $dealer = $query
                ->select('id', 'name_dealer as name', 'latitude', 'longitude')
                ->first();

            return response()->json([
                'status' => 'success',
                'data' => $dealer ? [$dealer] : [],
            ], 200);
        }

        // Ambil hanya id dan name untuk efisiensi
        $dealers = $query
            ->select('id', 'name_dealer as name')
            ->orderBy('name_dealer')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $dealers
        ], 200);
    }
}
