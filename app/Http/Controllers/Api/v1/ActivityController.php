<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Models\ActivityLog;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class ActivityController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();

        $query = ActivityLog::where('user_public_id', $user->id)
            ->orderByDesc('activity_date')
            ->orderByDesc('id');

        // Tanpa parameter page/per_page: tetap array (kompatibel aplikasi Flutter).
        if (! $request->has('page') && ! $request->has('per_page')) {
            $activityLogs = $query->get()->map(fn ($log) => $this->formatLog($log));

            return ApiResponse::success(
                $activityLogs->isNotEmpty()
                    ? 'Daftar aktivitas berhasil diambil'
                    : 'Tidak ada aktivitas tersedia',
                $activityLogs
            );
        }

        $perPage = (int) $request->query('per_page', 10);
        if ($perPage < 1) {
            $perPage = 10;
        }
        if ($perPage > 50) {
            $perPage = 50;
        }

        $page = max(1, (int) $request->query('page', 1));

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        $items = collect($paginator->items())
            ->map(fn ($log) => $this->formatLog($log))
            ->values();

        return ApiResponse::success(
            $items->isNotEmpty()
                ? 'Daftar aktivitas berhasil diambil'
                : 'Tidak ada aktivitas tersedia',
            [
                'items' => $items,
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                ],
            ]
        );
    }

    private function formatLog(ActivityLog $log): array
    {
        return [
            'id' => $log->id,
            'type' => $log->type,
            'title' => $log->title,
            'description' => $log->description ?? '',
            'date' => $log->activity_date
                ? \Carbon\Carbon::parse($log->activity_date)->format('d M Y')
                : null,
            'points' => $log->points > 0
                ? '+' . $log->points
                : (string) $log->points,
        ];
    }
}
