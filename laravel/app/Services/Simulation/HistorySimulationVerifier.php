<?php

namespace App\Services\Simulation;

use App\Models\Payment;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class HistorySimulationVerifier
{
    /**
     * @param  array<int, int>  $openingStock  variant_id => stock before simulation
     * @param  array<int, float>  $openingCost  variant_id => cost_price before simulation
     * @return array{ok: bool, checks: array<string, mixed>, failures: list<string>}
     */
    public function verify(array $openingStock, Carbon $runNow, array $openingCost = []): array
    {
        $failures = [];
        $checks = [];

        $neg = (int) DB::table('product_variants')->where('stock', '<', 0)->count();
        $checks['negative_stock'] = $neg;
        if ($neg > 0) {
            $failures[] = 'Có tồn kho âm.';
        }

        $mismatch = [];
        $variants = DB::table('product_variants')->get(['id', 'sku', 'stock']);
        foreach ($variants as $variant) {
            $remain = (int) DB::table('inventory_cost_layers')->where('variant_id', $variant->id)->sum('qty_remaining');
            if ((int) $variant->stock !== $remain) {
                $mismatch[] = ['sku' => $variant->sku, 'stock' => (int) $variant->stock, 'layers' => $remain];
            }
            $opening = (int) ($openingStock[(int) $variant->id] ?? 0);
            $delta = (int) DB::table('stock_movements')->where('variant_id', $variant->id)->sum('qty_change');
            if ($opening + $delta !== (int) $variant->stock) {
                $mismatch[] = [
                    'sku' => $variant->sku,
                    'opening' => $opening,
                    'movement_delta' => $delta,
                    'stock' => (int) $variant->stock,
                ];
            }
        }
        $checks['stock_mismatches'] = $mismatch;
        if ($mismatch !== []) {
            $failures[] = 'Tồn kho không khớp lớp FIFO hoặc lịch sử nhập/xuất.';
        }

        $badLayers = (int) DB::table('inventory_cost_layers')
            ->where(function ($q) {
                $q->where('qty_remaining', '<', 0)
                    ->orWhereColumn('qty_remaining', '>', 'qty_initial')
                    ->orWhere('unit_cost', '<', 0);
            })
            ->count();
        $checks['invalid_layers'] = $badLayers;
        if ($badLayers > 0) {
            $failures[] = 'Cost layer FIFO không hợp lệ.';
        }

        $overAlloc = [];
        $allocRows = DB::table('order_item_cost_allocations as a')
            ->join('inventory_cost_layers as l', 'l.id', '=', 'a.cost_layer_id')
            ->selectRaw('a.cost_layer_id, SUM(a.qty - COALESCE(a.qty_restored, 0)) AS allocated, l.qty_initial')
            ->groupBy('a.cost_layer_id', 'l.qty_initial')
            ->get();
        foreach ($allocRows as $row) {
            if ((int) $row->allocated > (int) $row->qty_initial) {
                $overAlloc[] = $row;
            }
        }
        $checks['over_allocations'] = $overAlloc;
        if ($overAlloc !== []) {
            $failures[] = 'Cost allocation vượt số lượng lớp.';
        }

        $orders = DB::table('orders')->where('note', 'like', '%' . HistorySimulationGuard::MARKER . '%')->get();
        $checks['sim_orders'] = $orders->count();
        foreach ($orders as $order) {
            $itemCount = (int) DB::table('order_items')->where('order_id', $order->id)->count();
            if ($itemCount < 1) {
                $failures[] = 'Đơn #' . $order->id . ' không có chi tiết.';
            }
            $itemQty = (int) DB::table('order_items')->where('order_id', $order->id)->sum('qty');
            $itemSum = (float) DB::table('order_items')->where('order_id', $order->id)->sum('line_subtotal');
            if (abs($itemSum - (float) $order->subtotal) > 0.01) {
                $failures[] = 'Đơn #' . $order->id . ' subtotal không khớp chi tiết.';
            }
            $payment = DB::table('payments')->where('order_id', $order->id)->first();
            if (! $payment) {
                $failures[] = 'Đơn #' . $order->id . ' thiếu thanh toán.';
                continue;
            }
            if ($payment->method === Payment::METHOD_COD && $payment->status !== Payment::STATUS_COD) {
                $failures[] = 'Đơn COD #' . $order->id . ' có trạng thái thanh toán sai.';
            }
            if ($payment->method === Payment::METHOD_BANK) {
                if (in_array($order->status, [Transaction::STATUS_COMPLETED, Transaction::STATUS_PACKED], true)
                    && $payment->status !== Payment::STATUS_PAID) {
                    $failures[] = 'Đơn chuyển khoản #' . $order->id . ' chưa thanh toán dù đã giao/hoàn thành.';
                }
                if ($payment->status === Payment::STATUS_PAID
                    && (int) round((float) $payment->received_amount) !== (int) round((float) $order->total)) {
                    $failures[] = 'Đơn #' . $order->id . ' số tiền thanh toán không khớp.';
                }
            }
            if ($order->status !== Transaction::STATUS_CANCELLED) {
                foreach (DB::table('order_items')->where('order_id', $order->id)->get() as $item) {
                    $allocated = (int) DB::table('order_item_cost_allocations')
                        ->where('order_item_id', $item->id)
                        ->sum(DB::raw('qty - COALESCE(qty_restored, 0)'));
                    if ($allocated !== (int) $item->qty) {
                        $failures[] = 'Dòng đơn #' . $item->id . ' phân bổ FIFO không khớp số lượng.';
                    }
                }
            } else {
                $restoredMoves = (int) DB::table('stock_movements')
                    ->where('reference_type', 'order')
                    ->where('reference_id', $order->id)
                    ->where('movement_type', 'in')
                    ->sum('qty_change');
                if ($restoredMoves !== $itemQty) {
                    $failures[] = 'Đơn hủy #' . $order->id . ' hoàn kho không khớp số lượng.';
                }
            }
        }

        $dupReceipts = DB::table('stock_receipts')
            ->select('receipt_code', DB::raw('COUNT(*) AS c'))
            ->groupBy('receipt_code')
            ->having('c', '>', 1)
            ->get();
        $checks['duplicate_receipts'] = $dupReceipts->count();
        if ($dupReceipts->isNotEmpty()) {
            $failures[] = 'Phiếu nhập bị trùng mã.';
        }

        $receiptMismatch = 0;
        foreach (DB::table('stock_receipts')->where('note', 'like', '%' . HistorySimulationGuard::MARKER . '%')->get() as $receipt) {
            $qty = (int) DB::table('stock_receipt_items')->where('receipt_id', $receipt->id)->sum('qty');
            $amount = (float) DB::table('stock_receipt_items')->where('receipt_id', $receipt->id)->sum('line_total');
            if ($qty !== (int) $receipt->total_qty || abs($amount - (float) $receipt->total_amount) > 0.01) {
                $receiptMismatch++;
            }
        }
        $checks['receipt_total_mismatch'] = $receiptMismatch;
        if ($receiptMismatch > 0) {
            $failures[] = 'Phiếu nhập không khớp chi tiết.';
        }

        $revenue = (float) DB::table('orders')->where('status', Transaction::STATUS_COMPLETED)->sum('total');
        $cogsExpr = Schema::hasColumn('order_items', 'fifo_cost_total')
            ? "CASE WHEN o.cost_method = 'fifo' AND o.fifo_cost_total IS NOT NULL THEN o.fifo_cost_total ELSE o.qty * COALESCE(o.cost_price, 0) END"
            : 'o.qty * COALESCE(o.cost_price, 0)';
        $cogs = (float) (DB::selectOne(
            "SELECT COALESCE(SUM({$cogsExpr}), 0) AS total
             FROM order_items o INNER JOIN orders t ON t.id = o.order_id
             WHERE t.status = 'completed'"
        )->total ?? 0);
        $checks['revenue'] = $revenue;
        $checks['cogs'] = $cogs;
        $checks['gross_profit'] = $revenue - $cogs;
        $cancelledRevenue = (float) DB::table('orders')->where('status', Transaction::STATUS_CANCELLED)->sum('total');
        $checks['cancelled_order_total'] = $cancelledRevenue;

        $future = [];
        $limit = $runNow->copy()->timezone('Asia/Ho_Chi_Minh')->format('Y-m-d H:i:s');
        $timeQueries = [
            'orders.created_at' => "SELECT id, created_at AS ts FROM orders WHERE created_at > ?",
            'orders.updated_at' => "SELECT id, updated_at AS ts FROM orders WHERE updated_at > ?",
            'payments.created_at' => "SELECT id, created_at AS ts FROM payments WHERE created_at > ?",
            'payments.paid_at' => "SELECT id, paid_at AS ts FROM payments WHERE paid_at IS NOT NULL AND paid_at > ?",
            'stock_receipts.created_at' => "SELECT id, created_at AS ts FROM stock_receipts WHERE created_at > ?",
            'stock_receipts.confirmed_at' => "SELECT id, confirmed_at AS ts FROM stock_receipts WHERE confirmed_at IS NOT NULL AND confirmed_at > ?",
            'stock_movements.created_at' => "SELECT id, created_at AS ts FROM stock_movements WHERE created_at > ?",
            'inventory_cost_layers.received_at' => "SELECT id, received_at AS ts FROM inventory_cost_layers WHERE received_at IS NOT NULL AND received_at > ?",
            'point_logs.created_at' => "SELECT id, created_at AS ts FROM point_logs WHERE created_at > ?",
        ];
        foreach ($timeQueries as $label => $sql) {
            foreach (DB::select($sql, [$limit]) as $row) {
                $future[] = ['field' => $label, 'id' => $row->id, 'ts' => $row->ts];
            }
        }
        $checks['future_timestamps'] = $future;
        if ($future !== []) {
            $failures[] = 'Có bản ghi thời gian tương lai.';
        }

        $realUserTouched = (int) DB::table('users')->where('email', 'khachhang1@gmail.com')->where('loyalty_completed_orders', '>', 0)->count();
        $checks['real_user_loyalty_changed'] = $realUserTouched;
        if ($realUserTouched > 0) {
            $failures[] = 'Dữ liệu khách thật bị thay đổi.';
        }

        $movementOrder = [];
        $lastByVariant = [];
        foreach (DB::table('stock_movements')->orderBy('id')->get(['id', 'variant_id', 'created_at']) as $movement) {
            $variantId = (int) $movement->variant_id;
            $ts = (string) $movement->created_at;
            if (isset($lastByVariant[$variantId]) && $ts < $lastByVariant[$variantId]) {
                $movementOrder[] = ['variant_id' => $variantId, 'movement_id' => $movement->id, 'ts' => $ts];
            }
            $lastByVariant[$variantId] = $ts;
        }
        $checks['movement_time_regressions'] = $movementOrder;
        if ($movementOrder !== []) {
            $failures[] = 'Lịch sử kho có mốc thời gian đi lùi.';
        }

        $range = DB::table('orders')->where('note', 'like', '%' . HistorySimulationGuard::MARKER . '%')
            ->selectRaw('MIN(created_at) AS min_at, MAX(created_at) AS max_at')
            ->first();
        $checks['order_range'] = $range;

        $checks['status_counts'] = DB::table('orders')
            ->where('note', 'like', '%' . HistorySimulationGuard::MARKER . '%')
            ->select('status', DB::raw('COUNT(*) AS c'))
            ->groupBy('status')
            ->pluck('c', 'status');

        $vnpay = (int) DB::table('payments')->where('method', 'vnpay')->count();
        $checks['vnpay_payments'] = $vnpay;
        if ($vnpay > 0) {
            $failures[] = 'Có thanh toán VNPay giả.';
        }

        $payBeforeOrder = (int) DB::table('payments')
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->whereNotNull('payments.paid_at')
            ->whereColumn('payments.paid_at', '<', 'orders.created_at')
            ->count();
        $checks['payment_before_order'] = $payBeforeOrder;
        if ($payBeforeOrder > 0) {
            $failures[] = 'Có thanh toán trước thời điểm đặt đơn.';
        }

        $costChanged = [];
        if ($openingCost !== []) {
            foreach (DB::table('product_variants')->get(['id', 'sku', 'cost_price']) as $variant) {
                $before = round((float) ($openingCost[(int) $variant->id] ?? 0), 2);
                $after = round((float) $variant->cost_price, 2);
                if ($before !== $after) {
                    $costChanged[] = ['sku' => $variant->sku, 'before' => $before, 'after' => $after];
                }
            }
        } else {
            foreach (DB::table('stock_receipt_items as i')
                ->join('product_variants as v', 'v.id', '=', 'i.variant_id')
                ->join('stock_receipts as r', 'r.id', '=', 'i.receipt_id')
                ->where('r.note', 'like', '%' . HistorySimulationGuard::MARKER . '%')
                ->get(['v.sku', 'v.cost_price', 'i.unit_cost']) as $row) {
                if (round((float) $row->cost_price, 2) !== round((float) $row->unit_cost, 2)) {
                    $costChanged[] = ['sku' => $row->sku, 'cost_price' => $row->cost_price, 'unit_cost' => $row->unit_cost];
                }
            }
        }
        $checks['cost_price_changes'] = $costChanged;
        if ($costChanged !== []) {
            $failures[] = 'Giá vốn gốc bị thay đổi.';
        }

        $cogsFromAlloc = (float) (DB::selectOne(
            "SELECT COALESCE(SUM(a.line_cost), 0) AS total
             FROM order_item_cost_allocations a
             INNER JOIN order_items i ON i.id = a.order_item_id
             INNER JOIN orders t ON t.id = i.order_id
             WHERE t.status = 'completed'"
        )->total ?? 0);
        $checks['cogs_from_allocations'] = $cogsFromAlloc;
        if (abs($cogsFromAlloc - $cogs) > 1) {
            $failures[] = 'COGS không khớp allocation của đơn hoàn thành.';
        }

        $natural = $this->naturalness();
        $checks['naturalness'] = $natural;
        foreach ($natural['failures'] as $item) {
            $failures[] = $item;
        }

        return [
            'ok' => $failures === [],
            'checks' => $checks,
            'failures' => array_values(array_unique($failures)),
        ];
    }

    /**
     * @return array{failures: list<string>, metrics: array<string, mixed>}
     */
    private function naturalness(): array
    {
        $failures = [];
        $marker = HistorySimulationGuard::MARKER;
        $receipts = DB::table('stock_receipts')->where('note', 'like', '%' . $marker . '%')->get();
        $receiptDays = $receipts->pluck('receipt_date')->unique()->count();
        $suppliers = $receipts->pluck('supplier_id')->unique()->count();
        $qtyValues = DB::table('stock_receipt_items')
            ->join('stock_receipts', 'stock_receipts.id', '=', 'stock_receipt_items.receipt_id')
            ->where('stock_receipts.note', 'like', '%' . $marker . '%')
            ->distinct()
            ->count('stock_receipt_items.qty');

        $orders = DB::table('orders')->where('note', 'like', '%' . $marker . '%')->get(['id', 'user_id', 'created_at']);
        $byDay = [];
        foreach ($orders as $order) {
            $day = substr((string) $order->created_at, 0, 10);
            $byDay[$day] = ($byDay[$day] ?? 0) + 1;
        }
        $activeDays = count($byDay);
        $maxPerDay = $byDay === [] ? 0 : max($byDay);
        $oneOrderDays = count(array_filter($byDay, static fn (int $c): bool => $c === 1));
        $spanDays = 0;
        if ($orders->isNotEmpty()) {
            $min = strtotime(substr((string) $orders->min('created_at'), 0, 10));
            $max = strtotime(substr((string) $orders->max('created_at'), 0, 10));
            $spanDays = (int) (($max - $min) / 86400) + 1;
        }
        $emptyDays = max(0, $spanDays - $activeDays);

        $customerOrders = [];
        foreach ($orders as $order) {
            $uid = (int) $order->user_id;
            $customerOrders[$uid] = ($customerOrders[$uid] ?? 0) + 1;
        }
        $simCustomers = (int) DB::table('users')
            ->where('email', 'like', HistorySimulationGuard::EMAIL_PREFIX . '%@' . HistorySimulationGuard::EMAIL_DOMAIN)
            ->count();
        $oneTime = count(array_filter($customerOrders, static fn (int $c): bool => $c === 1));
        $repeat = count(array_filter($customerOrders, static fn (int $c): bool => $c >= 3));
        $pendingBank = (int) DB::table('payments')
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->where('orders.note', 'like', '%' . $marker . '%')
            ->where('payments.method', Payment::METHOD_BANK)
            ->where('payments.status', Payment::STATUS_PENDING)
            ->count();
        $testSales = (int) DB::table('order_items')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->whereIn('products.code', ['SP00592', 'SP00593'])
            ->count();

        $metrics = [
            'receipts' => $receipts->count(),
            'receipt_days' => $receiptDays,
            'suppliers' => $suppliers,
            'receipt_qty_values' => $qtyValues,
            'active_order_days' => $activeDays,
            'empty_days' => $emptyDays,
            'max_orders_per_day' => $maxPerDay,
            'one_order_days' => $oneOrderDays,
            'sim_customers' => $simCustomers,
            'one_time_buyers' => $oneTime,
            'repeat_buyers' => $repeat,
            'pending_bank' => $pendingBank,
            'test_product_sales' => $testSales,
        ];

        if ($receipts->count() < 6 || $receiptDays < 6) {
            $failures[] = 'Phiếu nhập chưa phân bố thành nhiều đợt.';
        }
        if ($suppliers < 2) {
            $failures[] = 'Chưa dùng nhiều nhà cung cấp.';
        }
        if ($qtyValues < 3) {
            $failures[] = 'Số lượng nhập còn quá đồng đều.';
        }
        if ($simCustomers < 20) {
            $failures[] = 'Tập khách giả lập còn quá nhỏ.';
        }
        if ($oneTime < 6) {
            $failures[] = 'Chưa có đủ khách chỉ mua một lần.';
        }
        if ($repeat < 4) {
            $failures[] = 'Chưa có đủ khách quay lại nhiều lần.';
        }
        if ($emptyDays < 40) {
            $failures[] = 'Chưa có đủ ngày không phát sinh đơn.';
        }
        if ($maxPerDay < 3) {
            $failures[] = 'Chưa có ngày bán nhiều đơn.';
        }
        if ($activeDays > 0 && ($oneOrderDays / $activeDays) > 0.85) {
            $failures[] = 'Phân bố đơn theo ngày còn quá đều.';
        }
        if ($pendingBank < 1) {
            $failures[] = 'Chưa có đơn chuyển khoản còn chờ thanh toán.';
        }
        if ($testSales > 0) {
            $failures[] = 'Có đơn bán sản phẩm test.';
        }

        return ['failures' => $failures, 'metrics' => $metrics];
    }
}
