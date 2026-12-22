<?php

namespace App\Services\OrderMotor;

use App\Models\ActivityLog;
use App\Services\PointService;

/**
 * Point order motor (saat ini dinonaktifkan di OrderMotorWorkflowService).
 *
 * Semua pemberian Point tetap lewat PointService supaya setiap penambahan
 * tercatat di point_transactions dan activity_logs untuk audit.
 */
class OrderMotorPointService
{
    public function __construct(private readonly PointService $points)
    {
    }

    public function awardPoints($order, $user, int $points): void
    {
        if ($points <= 0 || ! $user) {
            return;
        }

        // Kompatibilitas data lama: bila ActivityLog order ini sudah ada,
        // jangan beri Point lagi.
        $alreadyGiven = ActivityLog::where('source_type', get_class($order))
            ->where('source_id', $order->id)
            ->where('type', 'Order')
            ->where('points', '>=', $points)
            ->exists();

        if ($alreadyGiven) {
            return;
        }

        $this->points->award($user, $points, 'order_motor', [
            'source' => $order,
            'idempotency_key' => 'order_motor:' . $order->id . ':' . $points,
            'count_toward_cap' => false,
            'title' => 'Order Motor Selesai',
            'note' => 'Order motor ' . $order->model . ' selesai.',
            'activity_type' => 'Order',
        ]);
    }
}
