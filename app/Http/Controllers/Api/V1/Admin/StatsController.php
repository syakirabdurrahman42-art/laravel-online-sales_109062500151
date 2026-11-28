<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\JsonResponse;

class StatsController extends Controller
{
    private const STATUSES = [
        'pending',
        'confirmed',
        'processed',
        'shipped',
        'completed',
        'cancelled',
    ];

    public function index(): JsonResponse
    {
        $totals = Order::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $byStatus = [];
        foreach (self::STATUSES as $status) {
            $byStatus[$status] = (int) ($totals[$status] ?? 0);
        }

        return response()->json([
            'data' => [
                'total_orders' => array_sum($byStatus),
                'orders_by_status' => $byStatus,
                'revenue_completed' => (float) Order::query()
                    ->where('status', 'completed')
                    ->sum('grand_total'),
            ],
        ]);
    }
}