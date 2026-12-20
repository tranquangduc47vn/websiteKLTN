<?php

namespace App\Services;

use App\Models\ProductReview;
use App\Services\Reporting\CollectedCashService;
use App\Services\Reporting\FifoProfitService;
use App\Support\Admin\AdminPermission;
use App\Support\Admin\ReportPeriod;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dashboard quản trị. Doanh thu = SUM(orders.total) đơn hoàn thành.
 * Lợi nhuận gộp dùng FifoProfitService, cùng công thức trang báo cáo.
 * Kỳ lọc theo lịch Asia/Ho_Chi_Minh, truy vấn created_at theo UTC.
 */
class AdminDashboardService
{
    public const LOW_STOCK = 10;

    public function __construct(
        private readonly FifoProfitService $fifoProfit,
        private readonly CollectedCashService $collectedCash,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function data(mixed $admin, string $period = '30d', string $from = '', string $to = ''): array
    {
        $range = $this->resolvePeriod($period, $from, $to);
        $current = $this->orderTotals($range['utc_start'], $range['utc_end']);
        $previous = $this->orderTotals($range['prev_utc_start'], $range['prev_utc_end']);
        $kpis = $this->kpis($current, $previous, $range);
        $cost = $this->costKpis($range);
        $perm = $this->permissions($admin);
        $collected = $perm['revenue'] ? $this->collected($range) : null;
        $cash = $this->cashKpis($collected, $range);

        return [
            'range' => $range,
            'low_stock_threshold' => (int) config('stock.default_min_stock', 5),
            'stock_alert_counts' => $perm['inventory'] ? [
                'low' => $this->lowStockCount(),
                'out' => $this->outOfStockCount(),
            ] : ['low' => 0, 'out' => 0],
            'totals' => [
                'products' => $perm['products'] ? (int) DB::table('products')->count() : null,
                'customers' => $perm['users'] ? (int) DB::table('users')->count() : null,
            ],
            'kpi_groups' => $this->kpiGroups(array_merge($kpis, $cost, $cash)),
            'charts' => $this->charts($range),
            'status_chart' => $perm['orders'] ? $this->statusChart($range) : ['labels' => [], 'values' => []],
            'schema' => $this->schemaStatus(),
            'operations' => $this->operations($range, $this->schemaStatus()),
            'collected' => $collected,
            'top_products' => $perm['products'] ? $this->topProducts($range, 8) : [],
            'pending_orders' => $perm['orders'] ? $this->pendingOrders(12) : [],
            'top_customers' => $perm['users'] ? $this->topCustomers($range, 6) : [],
            'top_categories' => $perm['catalog'] ? $this->topCategories($range, 6) : [],
            'low_stock' => $perm['inventory'] ? $this->lowStock(8) : [],
            'recent_reviews' => $perm['products'] ? $this->recentReviews($range, 15) : [],
            'notify_groups' => $this->notifications($admin, $perm, $range),
            'perm' => $perm,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function resolvePeriod(string $period, string $from = '', string $to = ''): array
    {
        $period = strtolower(trim($period));
        $tz = new DateTimeZone(ReportPeriod::TZ);
        $utc = new DateTimeZone('UTC');
        $now = new DateTimeImmutable('now', $tz);
        $todayStart = $now->setTime(0, 0, 0);

        switch ($period) {
            case 'today':
                $start = $todayStart;
                $end = $now;
                $label = 'Hôm nay';
                break;
            case '7d':
                $start = $todayStart->modify('-6 days');
                $end = $now;
                $label = '7 ngày qua';
                break;
            case 'month':
                $start = $now->modify('first day of this month')->setTime(0, 0, 0);
                $end = $now;
                $label = 'Tháng này';
                break;
            case 'year':
                $start = $now->setDate((int) $now->format('Y'), 1, 1)->setTime(0, 0, 0);
                $end = $now;
                $label = 'Năm nay';
                break;
            case 'custom':
                $start = $this->parseLocalDate($from, $todayStart)->setTime(0, 0, 0);
                $end = $this->parseLocalDate($to, $now)->setTime(23, 59, 59);
                if ($end < $start) {
                    [$start, $end] = [$end->setTime(0, 0, 0), $start->setTime(23, 59, 59)];
                }
                $label = $start->format('d/m/Y') . ' – ' . $end->format('d/m/Y');
                break;
            case '30d':
            default:
                $period = '30d';
                $start = $todayStart->modify('-29 days');
                $end = $now;
                $label = '30 ngày qua';
                break;
        }

        $span = max(1, $end->getTimestamp() - $start->getTimestamp() + 1);
        $prevEnd = $start->modify('-1 second');
        $prevStart = $prevEnd->modify('-' . ($span - 1) . ' seconds');

        return [
            'key' => $period,
            'start' => $start->getTimestamp(),
            'end' => $end->getTimestamp(),
            'prev_start' => $prevStart->getTimestamp(),
            'prev_end' => $prevEnd->getTimestamp(),
            'utc_start' => $start->setTimezone($utc)->format('Y-m-d H:i:s'),
            'utc_end' => $end->setTimezone($utc)->format('Y-m-d H:i:s'),
            'prev_utc_start' => $prevStart->setTimezone($utc)->format('Y-m-d H:i:s'),
            'prev_utc_end' => $prevEnd->setTimezone($utc)->format('Y-m-d H:i:s'),
            'timezone' => ReportPeriod::TZ,
            'label' => $label,
        ];
    }

    /**
     * @param  array{all: int, s0: int, s1: int, s2: int, s3: int, s4: int, revenue: float}  $cur
     * @param  array{all: int, s0: int, s1: int, s2: int, s3: int, s4: int, revenue: float}  $prev
     * @param  array{start: int, end: int, prev_start: int, prev_end: int, label: string}  $range
     * @return list<array<string, mixed>>
     */
    private function kpis(array $cur, array $prev, array $range): array
    {
        $hint = 'Trong ' . $range['label'];
        $low = $this->lowStockCount();

        $item = function (string $key, string $label, float|int|null $value, float|int $previous, string $format, bool $static = false, string $extraHint = '') use ($hint) {
            return [
                'key' => $key,
                'label' => $label,
                'value' => $value,
                'delta' => $static || $value === null ? 0 : $this->pctChange($value, $previous),
                'format' => $format,
                'hint' => $extraHint !== '' ? $extraHint : $hint,
                'static_delta' => $static || $value === null,
            ];
        };

        return [
            $item('orders_today', 'Đơn hàng', $cur['all'], $prev['all'], 'int'),
            $item('revenue_today', 'Doanh thu', $cur['revenue'], $prev['revenue'], 'money'),
            $item('pending', 'Đơn chờ xử lý', $cur['s0'] + $cur['s1'], $prev['s0'] + $prev['s1'], 'int'),
            $item('shipping', 'Đơn đang giao', $cur['s2'], $prev['s2'], 'int'),
            $item('completed', 'Đơn hoàn thành', $cur['s3'], $prev['s3'], 'int'),
            $item('cancelled', 'Đơn đã hủy', $cur['s4'], $prev['s4'], 'int'),
            $item('new_users', 'Khách hàng mới', $this->countUsers($range['utc_start'], $range['utc_end']), $this->countUsers($range['prev_utc_start'], $range['prev_utc_end']), 'int'),
            $item('low_stock', 'Biến thể sắp hết', $low, 0, 'int', true, 'Tồn ≤ ngưỡng biến thể'),
        ];
    }

    /**
     * @return array{all: int, s0: int, s1: int, s2: int, s3: int, s4: int, revenue: float}
     */
    private function orderTotals(string $utcStart, string $utcEnd): array
    {
        $row = DB::selectOne(
            "SELECT COUNT(*) AS total_orders,
                    COALESCE(SUM(status = 'pending'), 0) AS s0,
                    COALESCE(SUM(status = 'confirmed'), 0) AS s1,
                    COALESCE(SUM(status = 'packed'), 0) AS s2,
                    COALESCE(SUM(status = 'completed'), 0) AS s3,
                    COALESCE(SUM(status = 'cancelled'), 0) AS s4,
                    COALESCE(SUM(CASE WHEN status = 'completed' THEN total ELSE 0 END), 0) AS revenue
             FROM orders
             WHERE created_at >= ? AND created_at <= ?",
            [$utcStart, $utcEnd]
        );

        return [
            'all' => (int) ($row->total_orders ?? 0),
            's0' => (int) ($row->s0 ?? 0),
            's1' => (int) ($row->s1 ?? 0),
            's2' => (int) ($row->s2 ?? 0),
            's3' => (int) ($row->s3 ?? 0),
            's4' => (int) ($row->s4 ?? 0),
            'revenue' => (float) ($row->revenue ?? 0),
        ];
    }

    /**
     * @param  array<string, mixed>  $range
     * @return list<array<string, mixed>>
     */
    private function costKpis(array $range): array
    {
        $hint = 'Trong ' . $range['label'];
        $import = $this->sumReceipts($range['utc_start'], $range['utc_end']);
        $importPrev = $this->sumReceipts($range['prev_utc_start'], $range['prev_utc_end']);
        $fifo = $this->fifoProfit->snapshot($range['utc_start'], $range['utc_end']);
        $fifoPrev = $this->fifoProfit->snapshot($range['prev_utc_start'], $range['prev_utc_end']);
        $cogsReady = ! empty($fifo['cogs_available']);
        $profitReady = ! empty($fifo['cogs_complete']);
        $cogs = $cogsReady ? (int) $fifo['cogs'] : null;
        $profit = $profitReady ? (int) $fifo['gross_profit'] : null;
        $profitPrev = ! empty($fifoPrev['cogs_complete']) ? (int) $fifoPrev['gross_profit'] : 0;

        return [
            [
                'key' => 'stock_import', 'label' => 'Giá trị nhập kho', 'value' => $import,
                'delta' => $this->pctChange($import, $importPrev), 'format' => 'money', 'tone' => 'warning',
                'hint' => $hint, 'caption' => 'Tổng phiếu nhập đã xác nhận trong kỳ', 'static_delta' => false,
            ],
            [
                'key' => 'inventory_value', 'label' => 'Giá trị tồn kho', 'value' => $this->inventoryValue(),
                'delta' => 0, 'format' => 'money', 'tone' => 'default', 'hint' => 'Tồn hiện tại',
                'caption' => Schema::hasTable('inventory_cost_layers')
                    ? 'Tổng qty_remaining × unit_cost (lớp FIFO)'
                    : 'Tồn × giá vốn biến thể hiện tại',
                'static_delta' => true,
            ],
            [
                'key' => 'cogs', 'label' => 'Giá vốn đã bán (COGS)', 'value' => $cogs,
                'delta' => $cogs === null ? 0 : $this->pctChange($cogs, (int) $fifoPrev['cogs']), 'format' => 'money', 'tone' => 'default',
                'hint' => $hint,
                'caption' => $cogsReady
                    ? ($profitReady ? 'FIFO allocation, đã trừ phần hoàn kho' : 'Chưa đầy đủ: còn dòng hoàn thành thiếu allocation FIFO')
                    : 'Chưa có bảng allocation FIFO',
                'unavailable' => $cogsReady ? 'Chưa đầy đủ' : 'Chưa có allocation',
                'static_delta' => $cogs === null,
            ],
            [
                'key' => 'gross_profit', 'label' => 'Lợi nhuận gộp', 'value' => $profit,
                'delta' => $profit === null ? 0 : $this->pctChange($profit, $profitPrev), 'format' => 'money',
                'tone' => 'success', 'hint' => $hint,
                'caption' => $profitReady
                    ? 'Doanh thu hàng bán (line_subtotal) − giá vốn FIFO. Không phải lợi nhuận ròng.'
                    : 'Chưa đầy đủ: không suy diễn giá vốn khi thiếu allocation FIFO',
                'unavailable' => 'Chưa đầy đủ',
                'static_delta' => $profit === null,
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function kpiGroups(array $items): array
    {
        $indexed = [];
        foreach ($items as $item) {
            $indexed[$item['key']] = $item;
        }
        $groups = [
            ['id' => 'sales', 'title' => 'Bán hàng', 'icon' => 'fa-solid fa-chart-line', 'keys' => ['orders_today', 'revenue_today', 'completed', 'cancelled']],
            ['id' => 'ops', 'title' => 'Vận hành', 'icon' => 'fa-solid fa-gears', 'keys' => ['pending', 'shipping', 'new_users', 'low_stock']],
            ['id' => 'finance', 'title' => 'Kho & tài chính', 'icon' => 'fa-solid fa-warehouse', 'keys' => ['stock_import', 'inventory_value', 'cogs', 'gross_profit', 'collected_cash', 'unverified_cod']],
        ];
        $result = [];
        foreach ($groups as $group) {
            $group['items'] = array_values(array_filter(array_map(fn ($key) => $indexed[$key] ?? null, $group['keys'])));
            unset($group['keys']);
            $result[] = $group;
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $range
     * @return array{labels: list<string>, revenue: list<float>, orders: list<int>}
     */
    private function charts(array $range): array
    {
        $tz = new DateTimeZone(ReportPeriod::TZ);
        $startLocal = (new DateTimeImmutable('@' . $range['start']))->setTimezone($tz)->setTime(0, 0, 0);
        $endLocal = (new DateTimeImmutable('@' . $range['end']))->setTimezone($tz);
        $daySpan = (int) $startLocal->diff($endLocal->setTime(0, 0, 0))->days + 1;
        $weekly = $daySpan > 45;
        $dayExpr = $this->localDaySql('created_at');
        $rows = DB::select(
            "SELECT {$dayExpr} AS local_day,
                    COUNT(*) AS order_count,
                    COALESCE(SUM(CASE WHEN status = 'completed' THEN total ELSE 0 END), 0) AS revenue
             FROM orders
             WHERE created_at >= ? AND created_at <= ?
             GROUP BY {$dayExpr}",
            [$range['utc_start'], $range['utc_end']]
        );
        $byDay = [];
        foreach ($rows as $row) {
            $byDay[(string) $row->local_day] = [
                'orders' => (int) $row->order_count,
                'revenue' => (float) $row->revenue,
            ];
        }

        $labels = [];
        $revenue = [];
        $orders = [];
        $cursor = $startLocal;
        $endDay = $endLocal->setTime(0, 0, 0);
        while ($cursor <= $endDay) {
            $chunkEnd = $weekly ? $cursor->modify('+6 days') : $cursor;
            if ($chunkEnd > $endDay) {
                $chunkEnd = $endDay;
            }
            $sumOrders = 0;
            $sumRevenue = 0.0;
            for ($day = $cursor; $day <= $chunkEnd; $day = $day->modify('+1 day')) {
                $key = $day->format('Y-m-d');
                $sumOrders += $byDay[$key]['orders'] ?? 0;
                $sumRevenue += $byDay[$key]['revenue'] ?? 0.0;
            }
            $labels[] = $weekly ? ($cursor->format('d/m') . '–' . $chunkEnd->format('d/m')) : $cursor->format('d/m');
            $revenue[] = $sumRevenue;
            $orders[] = $sumOrders;
            $cursor = $chunkEnd->modify('+1 day');
        }

        return compact('labels', 'revenue', 'orders');
    }

    /**
     * @param  array<string, mixed>  $range
     * @return array{labels: list<string>, values: list<int>}
     */
    private function statusChart(array $range): array
    {
        $labels = [
            'pending' => 'Chờ xử lý',
            'confirmed' => 'Đã xác nhận',
            'packed' => 'Đang giao',
            'completed' => 'Hoàn thành',
            'cancelled' => 'Đã hủy',
        ];
        $counts = DB::table('orders')
            ->selectRaw('status, COUNT(*) as c')
            ->whereBetween('created_at', [$range['utc_start'], $range['utc_end']])
            ->groupBy('status')
            ->pluck('c', 'status');

        $values = [];
        $outLabels = [];
        foreach ($labels as $status => $label) {
            $outLabels[] = $label;
            $values[] = (int) ($counts[$status] ?? 0);
        }

        return ['labels' => $outLabels, 'values' => $values];
    }

    /**
     * @return array<string, bool>
     */
    private function schemaStatus(): array
    {
        return [
            'returns' => Schema::hasTable('order_return_requests'),
            'refunds' => Schema::hasTable('order_refunds'),
            'cod_verifications' => Schema::hasTable('order_cod_verifications'),
            'shipments' => Schema::hasTable('order_shipments'),
        ];
    }

    /**
     * @param  array<string, mixed>  $range
     * @param  array<string, bool>  $schema
     * @return array<string, int|null>
     */
    private function operations(array $range, array $schema): array
    {
        return [
            'returns' => $schema['returns']
                ? (int) DB::table('order_return_requests')->whereBetween('created_at', [$range['utc_start'], $range['utc_end']])->count()
                : null,
            'refunds' => $schema['refunds']
                ? (int) DB::table('order_refunds')->whereBetween('created_at', [$range['utc_start'], $range['utc_end']])->count()
                : null,
            'cod_verifications' => $schema['cod_verifications']
                ? (int) DB::table('order_cod_verifications')->whereBetween('created_at', [$range['utc_start'], $range['utc_end']])->count()
                : null,
            'shipments' => $schema['shipments']
                ? (int) DB::table('order_shipments')->whereBetween('created_at', [$range['utc_start'], $range['utc_end']])->count()
                : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $range
     * @return array<string, mixed>
     */
    private function collected(array $range): array
    {
        return $this->collectedCash->snapshot($range['utc_start'], $range['utc_end']);
    }

    /**
     * @param  array{start: int, end: int, prev_start: int, prev_end: int}  $range
     * @return list<object>
     */
    private function topProducts(array $range, int $limit): array
    {
        $rows = DB::select(
            'SELECT p.id, p.name, p.list_price AS price,
                (SELECT path FROM product_images WHERE product_id = p.id AND variant_id IS NULL AND is_primary = 1 ORDER BY id LIMIT 1) AS image_link,
                (SELECT COALESCE(SUM(stock),0) FROM product_variants WHERE product_id = p.id AND status = \'active\') AS quantity,
                SUM(o.qty) AS total_sold, SUM(o.line_subtotal) AS total_amount
             FROM order_items o
             INNER JOIN products p ON o.product_id = p.id
             INNER JOIN orders t ON o.order_id = t.id
             WHERE t.status = \'completed\' AND t.created_at >= ? AND t.created_at <= ?
             GROUP BY p.id, p.name, p.list_price
             ORDER BY total_sold DESC
             LIMIT ' . (int) $limit,
            [$range['utc_start'], $range['utc_end']]
        );

        if ($rows === []) {
            return [];
        }

        $ids = array_map(fn ($row) => (int) $row->id, $rows);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $prev = DB::select(
            "SELECT o.product_id, COALESCE(SUM(o.qty), 0) AS sold
             FROM order_items o
             INNER JOIN orders t ON o.order_id = t.id
             WHERE t.status = 'completed' AND o.product_id IN ({$placeholders})
               AND t.created_at >= ? AND t.created_at <= ?
             GROUP BY o.product_id",
            [...$ids, $range['prev_utc_start'], $range['prev_utc_end']]
        );
        $prevMap = [];
        foreach ($prev as $row) {
            $prevMap[(int) $row->product_id] = (int) $row->sold;
        }
        foreach ($rows as $row) {
            $row->trend_pct = $this->pctChange((int) $row->total_sold, $prevMap[(int) $row->id] ?? 0);
        }

        return $rows;
    }

    /** @return list<object> */
    private function pendingOrders(int $limit): array
    {
        return DB::table('orders')
            ->select([
                'id',
                'user_id',
                'total as amount',
                'status',
                'created_at',
            ])
            ->whereIn('status', ['pending', 'confirmed'])
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->all();
    }

    /** @return list<object> */
    private function topCustomers(array $range, int $limit): array
    {
        return DB::select(
            'SELECT user_id, COUNT(*) AS order_count, SUM(total) AS total_spent
             FROM orders
             WHERE status = \'completed\' AND created_at >= ? AND created_at <= ? AND user_id IS NOT NULL
             GROUP BY user_id
             ORDER BY total_spent DESC
             LIMIT ' . (int) $limit,
            [$range['utc_start'], $range['utc_end']]
        );
    }

    /** @return list<object> */
    private function topCategories(array $range, int $limit): array
    {
        return DB::select(
            'SELECT c.id, c.name, SUM(o.qty) AS total_sold, SUM(o.line_subtotal) AS total_amount
             FROM order_items o
             INNER JOIN products p ON o.product_id = p.id
             INNER JOIN categories c ON p.category_id = c.id
             INNER JOIN orders t ON o.order_id = t.id
             WHERE t.status = \'completed\' AND t.created_at >= ? AND t.created_at <= ?
             GROUP BY c.id, c.name
             ORDER BY total_sold DESC
             LIMIT ' . (int) $limit,
            [$range['utc_start'], $range['utc_end']]
        );
    }

    /** @return list<object> */
    private function lowStock(int $limit): array
    {
        return DB::table('product_variants')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('product_variants.status', 'active')
            ->where('product_variants.stock', '>', 0)
            ->whereColumn('product_variants.stock', '<=', 'product_variants.min_stock')
            ->orderBy('product_variants.stock')
            ->limit($limit)
            ->get([
                'products.id',
                'products.name',
                'product_variants.sku',
                'product_variants.color_name',
                'product_variants.size_name',
                'product_variants.stock as quantity',
                'product_variants.min_stock',
            ])
            ->all();
    }

    /** @return list<object> */
    private function recentReviews(array $range, int $limit): array
    {
        if (! Schema::hasTable('product_reviews')) {
            return [];
        }

        return DB::table('product_reviews')
            ->leftJoin('products', 'products.id', '=', 'product_reviews.product_id')
            ->where('product_reviews.status', ProductReview::STATUS_APPROVED)
            ->whereBetween('product_reviews.created_at', [$range['utc_start'], $range['utc_end']])
            ->orderByDesc('product_reviews.created_at')
            ->limit($limit)
            ->get([
                'product_reviews.user_name',
                'product_reviews.product_id',
                'product_reviews.stars',
                'product_reviews.created_at as created',
                'products.name as product_name',
            ])
            ->all();
    }

    /**
     * @param  array<string, bool>  $perm
     * @param  array{start: int, end: int, label: string}  $range
     * @return list<array<string, mixed>>
     */
    private function notifications(mixed $admin, array $perm, array $range): array
    {
        $groups = [];
        if (! empty($perm['orders'])) {
            $counts = DB::table('orders')->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');
            $pendingNew = (int) ($counts['pending'] ?? 0);
            $shipping = (int) ($counts['packed'] ?? 0);
            $failed = (int) ($counts['cancelled'] ?? 0);
            $badge = $pendingNew + $shipping + $failed;
            $groups[] = [
                'title' => 'Đơn hàng',
                'icon' => 'fa-solid fa-cart-shopping',
                'tone' => ($pendingNew > 0 || $failed > 0) ? 'danger' : ($shipping > 0 ? 'warning' : 'success'),
                'action_label' => $badge > 0 ? 'Xử lý' : 'Xem chi tiết',
                'action_url' => url('admin/orders'),
                'lines' => [
                    $this->line($pendingNew, 'Không có đơn mới cần xác nhận.', 'Có %s đơn mới cần xác nhận.'),
                    $this->line($shipping, 'Không có đơn đang giao.', 'Có %s đơn đang giao.'),
                    $this->line($failed, 'Không có đơn giao thất bại / hủy cần xem.', 'Có %s đơn giao thất bại hoặc đã hủy.'),
                ],
            ];
        }

        if (! empty($perm['inventory'])) {
            $low = $this->lowStockCount();
            $out = $this->outOfStockCount();
            $groups[] = [
                'title' => 'Kho hàng',
                'icon' => 'fa-solid fa-boxes-stacked',
                'tone' => $out > 0 ? 'danger' : ($low > 0 ? 'warning' : 'success'),
                'action_label' => ($low + $out) > 0 ? 'Xử lý' : 'Xem chi tiết',
                'action_url' => url('admin/inventory'),
                'lines' => [
                    $this->line($low, 'Không có biến thể sắp hết hàng.', 'Có %s biến thể sắp hết hàng theo ngưỡng tối thiểu.'),
                    $this->line($out, 'Không có biến thể hết hàng.', 'Có %s biến thể đã hết hàng.'),
                ],
            ];
        }

        if (AdminPermission::can($admin, 'panel.home')) {
            $groups[] = [
                'title' => 'Hệ thống',
                'icon' => 'fa-solid fa-server',
                'tone' => 'success',
                'action_label' => 'Xem chi tiết',
                'action_url' => url('admin/store'),
                'lines' => ['Trạng thái hệ thống: hoạt động bình thường.'],
            ];
        }

        return $groups;
    }

    /** @return array<string, bool> */
    private function permissions(mixed $admin): array
    {
        $keys = ['orders', 'revenue', 'products', 'inventory', 'users', 'catalog', 'voucher', 'posts', 'slider', 'staff'];
        $out = [];
        foreach ($keys as $key) {
            $out[$key] = AdminPermission::sectionAllowed($key, $admin);
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>|null  $collected
     * @param  array<string, mixed>  $range
     * @return list<array<string, mixed>>
     */
    private function cashKpis(?array $collected, array $range): array
    {
        if ($collected === null) {
            return [];
        }
        $hint = 'Trong ' . $range['label'];
        $ready = ! empty($collected['available']);

        return [
            [
                'key' => 'collected_cash', 'label' => 'Tiền đã thu', 'value' => $ready ? (int) $collected['amount'] : null,
                'delta' => 0, 'format' => 'money', 'tone' => 'success', 'hint' => $hint,
                'caption' => (string) $collected['note'], 'unavailable' => 'Chưa xác định', 'static_delta' => true,
            ],
            [
                'key' => 'unverified_cod', 'label' => 'COD chưa xác minh', 'value' => $ready ? (int) $collected['unverified_cod_value'] : null,
                'delta' => 0, 'format' => 'money', 'tone' => 'warning', 'hint' => $hint,
                'caption' => $ready
                    ? ((int) $collected['unverified_cod_orders'] . ' đơn hoàn thành chưa ghi nhận đã thu')
                    : (string) $collected['note'],
                'unavailable' => 'Chưa xác định', 'static_delta' => true,
            ],
        ];
    }

    private function countUsers(string $utcStart, string $utcEnd): int
    {
        return (int) DB::table('users')->whereBetween('created_at', [$utcStart, $utcEnd])->count();
    }

    private function sumReceipts(string $utcStart, string $utcEnd): float
    {
        if (! Schema::hasTable('stock_receipts')) {
            return 0;
        }

        $row = DB::selectOne(
            'SELECT COALESCE(SUM(total_amount), 0) AS total FROM stock_receipts
             WHERE status = ? AND COALESCE(confirmed_at, created_at) >= ? AND COALESCE(confirmed_at, created_at) <= ?',
            ['confirmed', $utcStart, $utcEnd]
        );

        return (float) ($row->total ?? 0);
    }

    private function inventoryValue(): float
    {
        if (! Schema::hasTable('product_variants')) {
            return 0;
        }
        if (Schema::hasTable('inventory_cost_layers')) {
            $row = DB::selectOne(
                'SELECT COALESCE(SUM(qty_remaining * unit_cost), 0) AS total
                 FROM inventory_cost_layers WHERE qty_remaining > 0'
            );

            return (float) ($row->total ?? 0);
        }

        $where = "WHERE status = 'active'";
        $row = DB::selectOne("SELECT COALESCE(SUM(stock * cost_price), 0) AS total FROM product_variants {$where}");

        return (float) ($row->total ?? 0);
    }

    private function pctChange(float|int $current, float|int $previous): float
    {
        $current = (float) $current;
        $previous = (float) $previous;
        if ($previous <= 0) {
            return $current > 0 ? 100.0 : 0.0;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }

    private function parseLocalDate(string $str, DateTimeImmutable $fallback): DateTimeImmutable
    {
        $str = trim($str);
        if ($str === '') {
            return $fallback;
        }
        $parsed = DateTimeImmutable::createFromFormat('Y-m-d', $str, new DateTimeZone(ReportPeriod::TZ));

        return $parsed instanceof DateTimeImmutable ? $parsed : $fallback;
    }

    private function localDaySql(string $column): string
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return "date(datetime({$column}, '+7 hours'))";
        }

        return "DATE(CONVERT_TZ({$column}, '+00:00', '+07:00'))";
    }

    private function line(int $count, string $zero, string $template): string
    {
        return $count <= 0 ? $zero : sprintf($template, number_format($count, 0, ',', '.'));
    }

    private function sqlTime(int $unix): string
    {
        return date('Y-m-d H:i:s', $unix);
    }

    private function lowStockCount(): int
    {
        return (int) DB::table('product_variants')
            ->where('status', 'active')
            ->where('stock', '>', 0)
            ->whereColumn('stock', '<=', 'min_stock')
            ->count();
    }

    private function outOfStockCount(): int
    {
        return (int) DB::table('product_variants')
            ->where('status', 'active')
            ->where('stock', '<=', 0)
            ->count();
    }
}
