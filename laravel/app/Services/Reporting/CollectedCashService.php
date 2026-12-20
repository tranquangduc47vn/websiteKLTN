<?php

namespace App\Services\Reporting;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tiền đã thu = payment status paid.
 * COD chưa xác minh không được tính là tiền đã thu.
 */
class CollectedCashService
{
    /**
     * @return array<string, mixed>
     */
    public function snapshot(?string $utcStart, ?string $utcEnd): array
    {
        if (! Schema::hasTable('payments') || ! Schema::hasColumn('payments', 'received_amount')) {
            return [
                'available' => false,
                'amount' => null,
                'orders' => 0,
                'unverified_cod_orders' => null,
                'unverified_cod_value' => null,
                'note' => 'Schema chưa có received_amount nên không xác định được tiền thực thu.',
            ];
        }

        $where = "t.status = 'completed'";
        $params = [];
        if ($utcStart !== null && $utcStart !== '') {
            $where .= ' AND t.created_at >= ?';
            $params[] = $utcStart;
        }
        if ($utcEnd !== null && $utcEnd !== '') {
            $where .= ' AND t.created_at <= ?';
            $params[] = $utcEnd;
        }

        $paid = DB::selectOne(
            "SELECT COUNT(t.id) AS total_orders, COALESCE(SUM(p.received_amount), 0) AS collected
             FROM orders t
             INNER JOIN payments p ON p.order_id = t.id
             WHERE {$where} AND p.status = 'paid'",
            $params
        );
        $unverified = DB::selectOne(
            "SELECT COUNT(t.id) AS total_orders, COALESCE(SUM(t.total), 0) AS order_value
             FROM orders t
             LEFT JOIN payments p ON p.order_id = t.id
             WHERE {$where} AND (p.id IS NULL OR p.status <> 'paid')",
            $params
        );

        return [
            'available' => true,
            'amount' => (int) ($paid->collected ?? 0),
            'orders' => (int) ($paid->total_orders ?? 0),
            'unverified_cod_orders' => (int) ($unverified->total_orders ?? 0),
            'unverified_cod_value' => (int) ($unverified->order_value ?? 0),
            'note' => 'Tiền đã thu chỉ gồm payment status = paid. COD chưa xác minh không được tính là tiền đã thu.',
        ];
    }
}
