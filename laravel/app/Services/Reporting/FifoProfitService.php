<?php

namespace App\Services\Reporting;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lợi nhuận gộp chuẩn của trang báo cáo.
 * Doanh thu hàng = tổng line_subtotal đơn hoàn thành.
 * Giá vốn = FIFO allocation, trừ phần đã hoàn kho.
 * Thiếu allocation thì đánh dấu chưa đầy đủ, không suy diễn giá vốn.
 */
class FifoProfitService
{
    /**
     * @return array<string, mixed>
     */
    public function snapshot(?string $utcStart, ?string $utcEnd): array
    {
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

        $merchandise = DB::selectOne(
            "SELECT COALESCE(SUM(o.line_subtotal), 0) AS total
             FROM order_items o
             INNER JOIN orders t ON o.order_id = t.id
             WHERE {$where}",
            $params
        );

        $cogsAvailable = Schema::hasTable('order_item_cost_allocations');
        $cogs = 0;
        $missing = 0;
        if ($cogsAvailable) {
            $restored = Schema::hasColumn('order_item_cost_allocations', 'qty_restored')
                ? 'CASE WHEN a.qty > 0 THEN a.line_cost * (a.qty - COALESCE(a.qty_restored, 0)) / a.qty ELSE 0 END'
                : 'a.line_cost';
            $cogsRow = DB::selectOne(
                "SELECT COALESCE(SUM({$restored}), 0) AS total
                 FROM order_item_cost_allocations a
                 INNER JOIN order_items o ON o.id = a.order_item_id
                 INNER JOIN orders t ON t.id = o.order_id
                 WHERE {$where}",
                $params
            );
            $cogs = (int) round((float) ($cogsRow->total ?? 0));
            $missingRow = DB::selectOne(
                "SELECT COUNT(o.id) AS total
                 FROM order_items o
                 INNER JOIN orders t ON t.id = o.order_id
                 LEFT JOIN order_item_cost_allocations a ON a.order_item_id = o.id
                 WHERE {$where} AND a.id IS NULL",
                $params
            );
            $missing = (int) ($missingRow->total ?? 0);
        }

        $inventoryAvailable = Schema::hasTable('inventory_cost_layers');
        $inventoryValue = 0;
        if ($inventoryAvailable) {
            $layer = DB::selectOne(
                'SELECT COALESCE(SUM(qty_remaining * unit_cost), 0) AS total FROM inventory_cost_layers WHERE qty_remaining > 0'
            );
            $inventoryValue = (int) round((float) ($layer->total ?? 0));
        }

        $original = 0;
        if (Schema::hasTable('product_variants') && Schema::hasColumn('product_variants', 'cost_price')) {
            $orig = DB::selectOne(
                "SELECT COALESCE(SUM(stock * cost_price), 0) AS total FROM product_variants WHERE status = 'active'"
            );
            $original = (int) round((float) ($orig->total ?? 0));
        }

        $gap = 0;
        if (Schema::hasTable('stock_movements')) {
            $gapRow = DB::selectOne(
                'SELECT COUNT(*) AS total FROM product_variants v
                 LEFT JOIN (SELECT variant_id, SUM(qty_change) AS net FROM stock_movements GROUP BY variant_id) m
                   ON m.variant_id = v.id
                 WHERE COALESCE(m.net, 0) <> v.stock'
            );
            $gap = (int) ($gapRow->total ?? 0);
        }

        $merchandiseRevenue = (int) round((float) ($merchandise->total ?? 0));
        $complete = $cogsAvailable && $missing === 0;

        return [
            'merchandise_revenue' => $merchandiseRevenue,
            'cogs' => $cogs,
            'cogs_available' => $cogsAvailable,
            'cogs_complete' => $complete,
            'gross_profit' => $complete ? $merchandiseRevenue - $cogs : null,
            'inventory_value' => $inventoryValue,
            'inventory_value_available' => $inventoryAvailable,
            'original_cost_stock' => $original,
            'missing_allocations' => $missing,
            'trace_gap_variants' => $gap,
        ];
    }
}
