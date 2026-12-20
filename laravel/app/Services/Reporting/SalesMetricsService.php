<?php

namespace App\Services\Reporting;

use Illuminate\Support\Facades\DB;

/**
 * Doanh thu = SUM(orders.total) của đơn hoàn thành.
 */
class SalesMetricsService
{
    /**
     * @return array{completed_orders: int, revenue: int, qty: int}
     */
    public function completed(?string $utcStart, ?string $utcEnd): array
    {
        $where = "status = 'completed'";
        $whereT = "t.status = 'completed'";
        $params = [];
        if ($utcStart !== null && $utcStart !== '') {
            $where .= ' AND created_at >= ?';
            $whereT .= ' AND t.created_at >= ?';
            $params[] = $utcStart;
        }
        if ($utcEnd !== null && $utcEnd !== '') {
            $where .= ' AND created_at <= ?';
            $whereT .= ' AND t.created_at <= ?';
            $params[] = $utcEnd;
        }

        $orders = DB::selectOne(
            "SELECT COUNT(id) AS total_orders, COALESCE(SUM(total), 0) AS total_revenue FROM orders WHERE {$where}",
            $params
        );
        $qty = DB::selectOne(
            "SELECT COALESCE(SUM(o.qty), 0) AS total_qty
             FROM order_items o
             INNER JOIN orders t ON t.id = o.order_id
             WHERE {$whereT}",
            $params
        );

        return [
            'completed_orders' => (int) ($orders->total_orders ?? 0),
            'revenue' => (int) ($orders->total_revenue ?? 0),
            'qty' => (int) ($qty->total_qty ?? 0),
        ];
    }
}
