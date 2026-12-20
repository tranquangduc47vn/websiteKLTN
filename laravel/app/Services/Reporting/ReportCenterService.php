<?php

namespace App\Services\Reporting;

use App\Support\Admin\ReportCatalog;
use App\Support\Admin\ReportPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

class ReportCenterService
{
    /** @var list<string> */
    public const EXPORTABLE = ['sales', 'orders', 'products', 'inventory', 'fifo', 'customers', 'vouchers', 'ai-usage'];

    public const EXPORT_CHUNK = 200;

    public const EXPORT_MAX_ROWS = 5000;

    public function __construct(
        private readonly FifoProfitService $fifoProfit,
        private readonly CollectedCashService $collectedCash,
        private readonly SalesMetricsService $salesMetrics,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function catalog(mixed $admin): array
    {
        $groups = [];
        foreach (ReportCatalog::all() as $item) {
            if (! ReportCatalog::allowed($item, $admin)) {
                continue;
            }
            $item['deployed'] = ReportCatalog::deployed($item);
            $groups[$item['group']][] = $item;
        }

        return [
            'groups' => $groups,
            'timezone' => ReportPeriod::TZ,
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function show(string $slug, array $query, mixed $admin, bool $export = false): array
    {
        $item = ReportCatalog::find($slug);
        if ($item === null) {
            throw new InvalidArgumentException('Báo cáo không tồn tại.');
        }
        if (! ReportCatalog::allowed($item, $admin)) {
            throw new InvalidArgumentException('Bạn không có quyền xem báo cáo này.');
        }

        try {
            $filters = $this->filters($query, $export);
        } catch (InvalidArgumentException $e) {
            return [
                'slug' => $item['slug'],
                'title' => $item['title'],
                'group' => $item['group'],
                'summary' => $item['summary'],
                'timezone' => ReportPeriod::TZ,
                'filters' => [
                    'type' => trim((string) ($query['type'] ?? '')),
                    'date_from' => trim((string) ($query['date_from'] ?? '')),
                    'date_to' => trim((string) ($query['date_to'] ?? '')),
                    'q' => trim((string) ($query['q'] ?? '')),
                    'status' => trim((string) ($query['status'] ?? '')),
                    'sort' => trim((string) ($query['sort'] ?? '')),
                    'dir' => 'desc',
                    'page' => 1,
                    'per_page' => 20,
                ],
                'filter_lines' => [],
                'deployed' => ReportCatalog::deployed($item),
                'error' => $e->getMessage(),
                'kpis' => [],
                'columns' => [],
                'rows' => [],
                'totals' => [],
                'page_totals' => [],
                'pagination' => ['page' => 1, 'per_page' => 20, 'total' => 0, 'last_page' => 1],
                'sort_options' => [],
                'notes' => [],
            ];
        }
        $page = [
            'slug' => $item['slug'],
            'title' => $item['title'],
            'group' => $item['group'],
            'summary' => $item['summary'],
            'timezone' => ReportPeriod::TZ,
            'filters' => $filters,
            'filter_lines' => $this->filterLines($filters),
            'deployed' => ReportCatalog::deployed($item),
            'error' => null,
            'kpis' => [],
            'columns' => [],
            'rows' => [],
            'totals' => [],
            'page_totals' => [],
            'pagination' => ['page' => $filters['page'], 'per_page' => $filters['per_page'], 'total' => 0, 'last_page' => 1],
            'sort_options' => [],
            'notes' => [],
        ];

        if (! $page['deployed']) {
            $page['notes'][] = 'Chưa triển khai trên production';

            return $page;
        }

        try {
            $built = match ($slug) {
                'sales' => $this->sales($filters),
                'orders' => $this->orders($filters),
                'products' => $this->products($filters),
                'customers' => $this->customers($filters),
                'vouchers' => $this->vouchers($filters),
                'inventory' => $this->inventory($filters),
                'fifo' => $this->fifo($filters),
                'ai-usage' => $this->aiUsage($filters),
                'returns' => $this->simpleTable($filters, 'order_return_requests', [
                    'id' => 'Mã yêu cầu', 'order_id' => 'Mã đơn', 'user_id' => 'Khách', 'status' => 'Trạng thái', 'created_at' => 'Thời gian',
                ], ['id', 'order_id', 'created_at'], 'user_id'),
                'refunds' => $this->simpleTable($filters, 'order_refunds', [
                    'id' => 'Mã hoàn', 'order_id' => 'Mã đơn', 'user_id' => 'Khách', 'status' => 'Trạng thái', 'calculated_amount' => 'Số tiền', 'created_at' => 'Thời gian',
                ], ['id', 'order_id', 'calculated_amount', 'created_at'], 'user_id'),
                'cod-verifications' => $this->simpleTable($filters, 'order_cod_verifications', [
                    'id' => 'Mã xác minh', 'order_id' => 'Mã đơn', 'verified_amount' => 'Số tiền xác minh', 'verified_at' => 'Thời gian',
                ], ['id', 'order_id', 'verified_amount', 'verified_at'], null),
                'shipments' => $this->simpleTable($filters, 'order_shipments', [
                    'id' => 'Mã vận đơn', 'order_id' => 'Mã đơn', 'status' => 'Trạng thái', 'carrier_name' => 'Đơn vị', 'tracking_code' => 'Mã theo dõi', 'created_at' => 'Thời gian',
                ], ['id', 'order_id', 'created_at'], null),
                'admin-activity' => $this->simpleTable($filters, 'admin_audit_logs', [
                    'id' => 'Mã', 'actor_id' => 'Admin', 'action' => 'Hành động', 'target_type' => 'Đối tượng', 'created_at' => 'Thời gian',
                ], ['id', 'created_at'], null),
                default => throw new InvalidArgumentException('Báo cáo không tồn tại.'),
            };
        } catch (InvalidArgumentException $e) {
            $page['error'] = $e->getMessage();

            return $page;
        }

        return array_merge($page, $built);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function export(string $slug, array $query, mixed $admin): array
    {
        if (! in_array($slug, self::EXPORTABLE, true)) {
            throw new InvalidArgumentException('Báo cáo này chưa hỗ trợ xuất file.');
        }
        unset($query['_export'], $query['per_page'], $query['page']);
        $query['page'] = 1;
        $query['per_page'] = self::EXPORT_CHUNK;
        $first = $this->show($slug, $query, $admin, true);
        if (! empty($first['error'])) {
            throw new InvalidArgumentException((string) $first['error']);
        }
        if (empty($first['deployed'])) {
            throw new InvalidArgumentException('Chưa triển khai trên production');
        }

        $rows = $first['rows'];
        $last = (int) ($first['pagination']['last_page'] ?? 1);
        $page = 2;
        while ($page <= $last && count($rows) < self::EXPORT_MAX_ROWS) {
            $query['page'] = $page;
            $chunk = $this->show($slug, $query, $admin, true);
            foreach ($chunk['rows'] as $row) {
                if (count($rows) >= self::EXPORT_MAX_ROWS) {
                    break;
                }
                $rows[] = $row;
            }
            $page++;
        }

        $notes = $first['notes'];
        $total = (int) ($first['pagination']['total'] ?? count($rows));
        if ($total > self::EXPORT_MAX_ROWS) {
            $notes[] = 'Xuất tối đa ' . self::EXPORT_MAX_ROWS . ' dòng. Tổng dòng theo bộ lọc: ' . $total . '.';
        }
        $notes[] = 'File này khớp bộ lọc đang xem. Không gồm email, điện thoại, địa chỉ.';

        return [
            'slug' => $slug,
            'title' => $first['title'],
            'shop' => (string) config('shop.name', 'qD Design'),
            'generated_at' => ReportPeriod::formatUtc(gmdate('Y-m-d H:i:s')),
            'timezone' => ReportPeriod::TZ,
            'prepared_by' => is_object($admin) ? trim((string) ($admin->name ?? '')) : '',
            'logo_path' => $this->logoPath(),
            'logo_url' => $this->logoPath() !== '' ? url('upload/' . ltrim(str_replace('\\', '/', (string) (config('shop.logo') ?: 'logo.png')), '/')) : '',
            'orientation' => $this->orientation($slug, (string) ($query['orientation'] ?? '')),
            'filter_lines' => $first['filter_lines'],
            'kpis' => $first['kpis'],
            'columns' => $first['columns'],
            'rows' => $rows,
            'page_totals' => $this->exportSubtotal($first['columns'], $rows),
            'totals' => $first['totals'],
            'notes' => $notes,
            'row_total' => $total,
            'exported_rows' => count($rows),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $columns
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function exportSubtotal(array $columns, array $rows): array
    {
        $out = [];
        foreach ($columns as $column) {
            if (! in_array($column['type'], ['money', 'int'], true)) {
                continue;
            }
            if (in_array($column['key'], ['id', 'min_stock', 'cost_price'], true)) {
                continue;
            }
            $sum = 0;
            foreach ($rows as $row) {
                $sum += (int) ($row[$column['key']] ?? 0);
            }
            $out[] = ['label' => 'Tạm tính ' . $column['label'], 'value' => $sum, 'type' => $column['type']];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function filters(array $query, bool $export = false): array
    {
        unset($query['_export']);
        $type = trim((string) ($query['type'] ?? ''));
        $dateFrom = trim((string) ($query['date_from'] ?? ''));
        $dateTo = trim((string) ($query['date_to'] ?? ''));
        if ($type === '' && $dateFrom === '' && $dateTo === '') {
            $type = 'month';
        }
        $period = ReportPeriod::resolve($type, $dateFrom, $dateTo);
        $page = max(1, (int) ($query['page'] ?? 1));
        $perPage = (int) ($query['per_page'] ?? 20);
        $allowed = $export ? [10, 20, 50, self::EXPORT_CHUNK] : [10, 20, 50];
        if (! in_array($perPage, $allowed, true)) {
            $perPage = 20;
        }
        $dir = strtolower(trim((string) ($query['dir'] ?? 'desc'))) === 'asc' ? 'asc' : 'desc';

        return [
            'type' => $period['type'],
            'date_from' => $period['date_from'] !== '' ? $period['date_from'] : $period['local_from'],
            'date_to' => $period['date_to'] !== '' ? $period['date_to'] : $period['local_to'],
            'utc_start' => $period['utc_start'],
            'utc_end' => $period['utc_end'],
            'local_from' => $period['local_from'],
            'local_to' => $period['local_to'],
            'q' => trim((string) ($query['q'] ?? '')),
            'status' => trim((string) ($query['status'] ?? '')),
            'sort' => trim((string) ($query['sort'] ?? '')),
            'dir' => $dir,
            'page' => $page,
            'per_page' => $perPage,
            'offset' => ($page - 1) * $perPage,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array{label: string, value: string}>
     */
    private function filterLines(array $filters): array
    {
        $lines = [
            ['label' => 'Múi giờ', 'value' => ReportPeriod::TZ],
            ['label' => 'Từ ngày', 'value' => (string) $filters['local_from']],
            ['label' => 'Đến ngày', 'value' => (string) $filters['local_to']],
        ];
        if ($filters['q'] !== '') {
            $lines[] = ['label' => 'Tìm kiếm', 'value' => (string) $filters['q']];
        }
        if ($filters['status'] !== '') {
            $lines[] = ['label' => 'Trạng thái', 'value' => (string) $filters['status']];
        }
        if ($filters['sort'] !== '') {
            $lines[] = ['label' => 'Sắp xếp', 'value' => $filters['sort'] . ' ' . $filters['dir']];
        }

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function sales(array $filters): array
    {
        $sales = $this->salesMetrics->completed($filters['utc_start'], $filters['utc_end']);
        $cash = $this->collectedCash->snapshot($filters['utc_start'], $filters['utc_end']);
        $fifo = $this->fifoProfit->snapshot($filters['utc_start'], $filters['utc_end']);
        $dayExpr = $this->localDaySql('t.created_at');
        $where = "t.status = 'completed'";
        $params = [];
        $this->appendRange($where, $params, $filters, 't.created_at');

        $count = (int) (DB::selectOne("SELECT COUNT(*) AS c FROM (SELECT {$dayExpr} AS local_day FROM orders t WHERE {$where} GROUP BY {$dayExpr}) d", $params)->c ?? 0);
        $sort = $this->sortSql($filters, ['local_day' => 'local_day', 'orders' => 'order_count', 'revenue' => 'revenue'], 'local_day');
        $rows = DB::select(
            "SELECT {$dayExpr} AS local_day, COUNT(*) AS order_count, COALESCE(SUM(t.total), 0) AS revenue
             FROM orders t
             WHERE {$where}
             GROUP BY {$dayExpr}
             ORDER BY {$sort}
             LIMIT {$filters['per_page']} OFFSET {$filters['offset']}",
            $params
        );

        $out = [];
        $pageOrders = 0;
        $pageRevenue = 0;
        foreach ($rows as $row) {
            $pageOrders += (int) $row->order_count;
            $pageRevenue += (int) $row->revenue;
            $out[] = [
                'local_day' => (string) $row->local_day,
                'orders' => (int) $row->order_count,
                'revenue' => (int) $row->revenue,
            ];
        }

        return [
            'kpis' => [
                $this->kpi('revenue', 'Doanh thu đơn hoàn thành', $sales['revenue'], 'money'),
                $this->kpi('completed_orders', 'Đơn hoàn thành', $sales['completed_orders'], 'int'),
                $this->kpi('qty', 'Số lượng bán', $sales['qty'], 'int'),
                $this->kpi('collected', 'Tiền đã thu', $cash['available'] ? $cash['amount'] : null, 'money', $cash['available'] ? '' : 'Chưa xác định'),
                $this->kpi('unverified_cod', 'COD chưa xác minh', $cash['available'] ? $cash['unverified_cod_value'] : null, 'money', $cash['available'] ? '' : 'Chưa xác định'),
                $this->kpi('gross_profit', 'Lợi nhuận gộp', $fifo['gross_profit'], 'money', $fifo['gross_profit'] === null ? 'Chưa đầy đủ' : ''),
            ],
            'columns' => [
                ['key' => 'local_day', 'label' => 'Ngày', 'type' => 'date'],
                ['key' => 'orders', 'label' => 'Đơn hoàn thành', 'type' => 'int'],
                ['key' => 'revenue', 'label' => 'Doanh thu', 'type' => 'money'],
            ],
            'rows' => $out,
            'page_totals' => [
                ['label' => 'Tạm tính trang', 'value' => $pageRevenue, 'type' => 'money'],
                ['label' => 'Đơn trên trang', 'value' => $pageOrders, 'type' => 'int'],
            ],
            'totals' => [
                ['label' => 'Tổng doanh thu', 'value' => $sales['revenue'], 'type' => 'money'],
                ['label' => 'Tổng đơn hoàn thành', 'value' => $sales['completed_orders'], 'type' => 'int'],
            ],
            'pagination' => $this->pagination($filters, $count),
            'sort_options' => ['local_day' => 'Ngày', 'orders' => 'Số đơn', 'revenue' => 'Doanh thu'],
            'notes' => [
                'Doanh thu = tổng orders.total của đơn hoàn thành. Đây chưa phải tiền đã thu.',
                $cash['note'],
                $fifo['cogs_complete'] ? 'Lợi nhuận gộp = doanh thu hàng line_subtotal − giá vốn FIFO.' : 'Lợi nhuận gộp chưa đầy đủ vì thiếu allocation FIFO.',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function orders(array $filters): array
    {
        $where = '1 = 1';
        $params = [];
        $this->appendRange($where, $params, $filters, 't.created_at');
        if (in_array($filters['status'], ['pending', 'confirmed', 'packed', 'completed', 'cancelled'], true)) {
            $where .= ' AND t.status = ?';
            $params[] = $filters['status'];
        }
        if ($filters['q'] !== '' && ctype_digit($filters['q'])) {
            $where .= ' AND t.id = ?';
            $params[] = (int) $filters['q'];
        } elseif ($filters['q'] !== '') {
            $where .= ' AND 1 = 0';
        }

        $countRow = DB::selectOne("SELECT COUNT(*) AS c, COALESCE(SUM(t.total), 0) AS amount FROM orders t WHERE {$where}", $params);
        $sort = $this->sortSql($filters, ['id' => 't.id', 'created_at' => 't.created_at', 'total' => 't.total', 'status' => 't.status'], 't.id');
        $rows = DB::select(
            "SELECT t.id, t.user_id, t.status, t.total, t.created_at, p.status AS payment_status, p.method AS payment_method
             FROM orders t
             LEFT JOIN payments p ON p.order_id = t.id
             WHERE {$where}
             ORDER BY {$sort}
             LIMIT {$filters['per_page']} OFFSET {$filters['offset']}",
            $params
        );

        $out = [];
        $pageAmount = 0;
        foreach ($rows as $row) {
            $pageAmount += (int) $row->total;
            $out[] = [
                'id' => (int) $row->id,
                'customer' => $row->user_id ? 'KH #' . (int) $row->user_id : 'Khách vãng lai',
                'status' => (string) $row->status,
                'total' => (int) $row->total,
                'payment' => ((string) ($row->payment_status ?? '') === 'paid') ? 'Đã thu' : 'Chưa xác minh thu',
                'created_at' => $row->created_at ? ReportPeriod::formatUtc((string) $row->created_at) : '—',
            ];
        }

        return [
            'kpis' => [
                $this->kpi('orders', 'Số đơn', (int) ($countRow->c ?? 0), 'int'),
                $this->kpi('amount', 'Tổng giá trị đơn', (int) ($countRow->amount ?? 0), 'money'),
            ],
            'columns' => [
                ['key' => 'id', 'label' => 'Mã đơn', 'type' => 'int'],
                ['key' => 'customer', 'label' => 'Khách', 'type' => 'text'],
                ['key' => 'status', 'label' => 'Trạng thái', 'type' => 'text'],
                ['key' => 'total', 'label' => 'Giá trị', 'type' => 'money'],
                ['key' => 'payment', 'label' => 'Thu tiền', 'type' => 'text'],
                ['key' => 'created_at', 'label' => 'Thời gian', 'type' => 'text'],
            ],
            'rows' => $out,
            'page_totals' => [['label' => 'Tạm tính trang', 'value' => $pageAmount, 'type' => 'money']],
            'totals' => [
                ['label' => 'Tổng số đơn', 'value' => (int) ($countRow->c ?? 0), 'type' => 'int'],
                ['label' => 'Tổng giá trị', 'value' => (int) ($countRow->amount ?? 0), 'type' => 'money'],
            ],
            'pagination' => $this->pagination($filters, (int) ($countRow->c ?? 0)),
            'sort_options' => ['id' => 'Mã đơn', 'created_at' => 'Thời gian', 'total' => 'Giá trị', 'status' => 'Trạng thái'],
            'notes' => ['Mặc định chỉ hiện mã khách hàng. Không hiện email, điện thoại, địa chỉ.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function products(array $filters): array
    {
        $where = "t.status = 'completed'";
        $params = [];
        $this->appendRange($where, $params, $filters, 't.created_at');
        $search = '';
        if ($filters['q'] !== '') {
            $search = ' AND p.name LIKE ?';
            $params[] = '%' . addcslashes($filters['q'], '%_\\') . '%';
        }
        $base = "FROM order_items o
             INNER JOIN orders t ON t.id = o.order_id
             INNER JOIN products p ON p.id = o.product_id
             WHERE {$where}{$search}";
        $count = (int) (DB::selectOne("SELECT COUNT(*) AS c FROM (SELECT p.id {$base} GROUP BY p.id) x", $params)->c ?? 0);
        $sum = DB::selectOne("SELECT COALESCE(SUM(o.qty), 0) AS qty, COALESCE(SUM(o.line_subtotal), 0) AS revenue {$base}", $params);
        $sort = $this->sortSql($filters, ['name' => 'p.name', 'sold' => 'sold', 'revenue' => 'revenue'], 'sold');
        $rows = DB::select(
            "SELECT p.id, p.name, COALESCE(SUM(o.qty), 0) AS sold, COALESCE(SUM(o.line_subtotal), 0) AS revenue
             {$base}
             GROUP BY p.id, p.name
             ORDER BY {$sort}
             LIMIT {$filters['per_page']} OFFSET {$filters['offset']}",
            $params
        );
        $out = [];
        $pageSold = 0;
        $pageRevenue = 0;
        foreach ($rows as $row) {
            $pageSold += (int) $row->sold;
            $pageRevenue += (int) $row->revenue;
            $out[] = [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'sold' => (int) $row->sold,
                'revenue' => (int) $row->revenue,
            ];
        }

        return [
            'kpis' => [
                $this->kpi('products', 'Sản phẩm có bán', $count, 'int'),
                $this->kpi('sold', 'Số lượng bán', (int) ($sum->qty ?? 0), 'int'),
                $this->kpi('revenue', 'Doanh thu dòng', (int) ($sum->revenue ?? 0), 'money'),
            ],
            'columns' => [
                ['key' => 'id', 'label' => 'Mã SP', 'type' => 'int'],
                ['key' => 'name', 'label' => 'Sản phẩm', 'type' => 'text'],
                ['key' => 'sold', 'label' => 'Đã bán', 'type' => 'int'],
                ['key' => 'revenue', 'label' => 'Doanh thu dòng', 'type' => 'money'],
            ],
            'rows' => $out,
            'page_totals' => [
                ['label' => 'Tạm tính SL trang', 'value' => $pageSold, 'type' => 'int'],
                ['label' => 'Tạm tính doanh thu trang', 'value' => $pageRevenue, 'type' => 'money'],
            ],
            'totals' => [
                ['label' => 'Tổng đã bán', 'value' => (int) ($sum->qty ?? 0), 'type' => 'int'],
                ['label' => 'Tổng doanh thu dòng', 'value' => (int) ($sum->revenue ?? 0), 'type' => 'money'],
            ],
            'pagination' => $this->pagination($filters, $count),
            'sort_options' => ['sold' => 'Đã bán', 'revenue' => 'Doanh thu dòng', 'name' => 'Tên'],
            'notes' => ['Doanh thu dòng = SUM(line_subtotal) của đơn hoàn thành. Khác với doanh thu orders.total nếu có phí hoặc điều chỉnh cấp đơn.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function customers(array $filters): array
    {
        $where = "t.status = 'completed' AND t.user_id IS NOT NULL";
        $params = [];
        $this->appendRange($where, $params, $filters, 't.created_at');
        if ($filters['q'] !== '' && ctype_digit($filters['q'])) {
            $where .= ' AND t.user_id = ?';
            $params[] = (int) $filters['q'];
        } elseif ($filters['q'] !== '') {
            $where .= ' AND 1 = 0';
        }
        $count = (int) (DB::selectOne("SELECT COUNT(*) AS c FROM (SELECT t.user_id FROM orders t WHERE {$where} GROUP BY t.user_id) x", $params)->c ?? 0);
        $sum = DB::selectOne("SELECT COUNT(*) AS orders, COALESCE(SUM(t.total), 0) AS spent FROM orders t WHERE {$where}", $params);
        $sort = $this->sortSql($filters, ['user_id' => 'user_id', 'orders' => 'order_count', 'spent' => 'spent'], 'spent');
        $rows = DB::select(
            "SELECT t.user_id, COUNT(*) AS order_count, COALESCE(SUM(t.total), 0) AS spent
             FROM orders t
             WHERE {$where}
             GROUP BY t.user_id
             ORDER BY {$sort}
             LIMIT {$filters['per_page']} OFFSET {$filters['offset']}",
            $params
        );
        $out = [];
        $pageSpent = 0;
        foreach ($rows as $row) {
            $pageSpent += (int) $row->spent;
            $out[] = [
                'customer' => 'KH #' . (int) $row->user_id,
                'orders' => (int) $row->order_count,
                'spent' => (int) $row->spent,
            ];
        }

        return [
            'kpis' => [
                $this->kpi('customers', 'Khách có đơn hoàn thành', $count, 'int'),
                $this->kpi('spent', 'Giá trị đơn hoàn thành', (int) ($sum->spent ?? 0), 'money'),
            ],
            'columns' => [
                ['key' => 'customer', 'label' => 'Khách', 'type' => 'text'],
                ['key' => 'orders', 'label' => 'Số đơn', 'type' => 'int'],
                ['key' => 'spent', 'label' => 'Giá trị đơn hoàn thành', 'type' => 'money'],
            ],
            'rows' => $out,
            'page_totals' => [['label' => 'Tạm tính trang', 'value' => $pageSpent, 'type' => 'money']],
            'totals' => [
                ['label' => 'Tổng khách', 'value' => $count, 'type' => 'int'],
                ['label' => 'Tổng giá trị', 'value' => (int) ($sum->spent ?? 0), 'type' => 'money'],
            ],
            'pagination' => $this->pagination($filters, $count),
            'sort_options' => ['spent' => 'Giá trị', 'orders' => 'Số đơn', 'user_id' => 'Mã KH'],
            'notes' => ['Mặc định chỉ hiện KH #<id>. Không hiện email, điện thoại, địa chỉ.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function vouchers(array $filters): array
    {
        $where = '1 = 1';
        $params = [];
        if ($filters['q'] !== '') {
            $where .= ' AND (v.code LIKE ? OR v.name LIKE ?)';
            $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
            $params[] = $like;
            $params[] = $like;
        }
        $count = (int) (DB::selectOne("SELECT COUNT(*) AS c FROM vouchers v WHERE {$where}", $params)->c ?? 0);
        $sort = $this->sortSql($filters, ['code' => 'v.code', 'used' => 'v.used_count', 'id' => 'v.id'], 'v.id');
        $rows = DB::select(
            "SELECT v.id, v.code, v.name, v.discount_type, v.discount_value, v.used_count, v.usage_limit, v.is_active
             FROM vouchers v
             WHERE {$where}
             ORDER BY {$sort}
             LIMIT {$filters['per_page']} OFFSET {$filters['offset']}",
            $params
        );
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'discount' => $row->discount_type === 'percent' ? ((int) $row->discount_value . '%') : ((int) $row->discount_value),
                'used' => (int) $row->used_count,
                'status' => ((int) $row->is_active === 1) ? 'Đang bật' : 'Tắt',
            ];
        }
        $used = (int) (DB::selectOne("SELECT COALESCE(SUM(v.used_count), 0) AS c FROM vouchers v WHERE {$where}", $params)->c ?? 0);

        return [
            'kpis' => [
                $this->kpi('vouchers', 'Số voucher', $count, 'int'),
                $this->kpi('used', 'Lượt đã dùng', $used, 'int'),
            ],
            'columns' => [
                ['key' => 'code', 'label' => 'Mã', 'type' => 'text'],
                ['key' => 'name', 'label' => 'Tên', 'type' => 'text'],
                ['key' => 'discount', 'label' => 'Giảm', 'type' => 'text'],
                ['key' => 'used', 'label' => 'Đã dùng', 'type' => 'int'],
                ['key' => 'status', 'label' => 'Trạng thái', 'type' => 'text'],
            ],
            'rows' => $out,
            'page_totals' => [],
            'totals' => [
                ['label' => 'Tổng voucher', 'value' => $count, 'type' => 'int'],
                ['label' => 'Tổng lượt dùng', 'value' => $used, 'type' => 'int'],
            ],
            'pagination' => $this->pagination($filters, $count),
            'sort_options' => ['id' => 'Mới nhất', 'code' => 'Mã', 'used' => 'Đã dùng'],
            'notes' => ['Số liệu lấy từ bảng vouchers hiện có.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function inventory(array $filters): array
    {
        $where = "v.status = 'active'";
        $params = [];
        if ($filters['q'] !== '') {
            $where .= ' AND (v.sku LIKE ? OR p.name LIKE ?)';
            $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
            $params[] = $like;
            $params[] = $like;
        }
        $count = (int) (DB::selectOne(
            "SELECT COUNT(*) AS c FROM product_variants v INNER JOIN products p ON p.id = v.product_id WHERE {$where}",
            $params
        )->c ?? 0);
        $stock = (int) (DB::selectOne(
            "SELECT COALESCE(SUM(v.stock), 0) AS c FROM product_variants v INNER JOIN products p ON p.id = v.product_id WHERE {$where}",
            $params
        )->c ?? 0);
        $sort = $this->sortSql($filters, ['sku' => 'v.sku', 'stock' => 'v.stock', 'name' => 'p.name'], 'v.stock');
        $fifoJoin = Schema::hasTable('inventory_cost_layers')
            ? 'LEFT JOIN (SELECT variant_id, SUM(qty_remaining * unit_cost) AS fifo_value FROM inventory_cost_layers WHERE qty_remaining > 0 GROUP BY variant_id) l ON l.variant_id = v.id'
            : '';
        $fifoSelect = Schema::hasTable('inventory_cost_layers') ? 'COALESCE(l.fifo_value, 0)' : '0';
        $rows = DB::select(
            "SELECT v.sku, p.name, v.stock, v.min_stock, {$fifoSelect} AS fifo_value
             FROM product_variants v
             INNER JOIN products p ON p.id = v.product_id
             {$fifoJoin}
             WHERE {$where}
             ORDER BY {$sort}
             LIMIT {$filters['per_page']} OFFSET {$filters['offset']}",
            $params
        );
        $out = [];
        $pageStock = 0;
        foreach ($rows as $row) {
            $pageStock += (int) $row->stock;
            $stockQty = (int) $row->stock;
            $min = (int) $row->min_stock;
            $out[] = [
                'sku' => (string) $row->sku,
                'name' => (string) $row->name,
                'stock' => $stockQty,
                'min_stock' => $min,
                'fifo_value' => (int) round((float) $row->fifo_value),
                'status' => $stockQty <= 0 ? 'Hết hàng' : ($stockQty <= $min ? 'Sắp hết' : 'Còn hàng'),
            ];
        }

        return [
            'kpis' => [
                $this->kpi('variants', 'Biến thể', $count, 'int'),
                $this->kpi('stock', 'Tổng tồn', $stock, 'int'),
            ],
            'columns' => [
                ['key' => 'sku', 'label' => 'SKU', 'type' => 'text'],
                ['key' => 'name', 'label' => 'Sản phẩm', 'type' => 'text'],
                ['key' => 'stock', 'label' => 'Tồn', 'type' => 'int'],
                ['key' => 'min_stock', 'label' => 'Tối thiểu', 'type' => 'int'],
                ['key' => 'fifo_value', 'label' => 'Giá trị FIFO', 'type' => 'money'],
                ['key' => 'status', 'label' => 'Trạng thái', 'type' => 'text'],
            ],
            'rows' => $out,
            'page_totals' => [['label' => 'Tạm tính tồn trang', 'value' => $pageStock, 'type' => 'int']],
            'totals' => [
                ['label' => 'Tổng biến thể', 'value' => $count, 'type' => 'int'],
                ['label' => 'Tổng tồn', 'value' => $stock, 'type' => 'int'],
            ],
            'pagination' => $this->pagination($filters, $count),
            'sort_options' => ['stock' => 'Tồn', 'sku' => 'SKU', 'name' => 'Tên'],
            'notes' => ['Giá trị FIFO = SUM(qty_remaining × unit_cost). Không dùng giá bán.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function fifo(array $filters): array
    {
        $fifo = $this->fifoProfit->snapshot($filters['utc_start'], $filters['utc_end']);
        $where = "v.status = 'active'";
        $params = [];
        if ($filters['q'] !== '') {
            $where .= ' AND (v.sku LIKE ? OR p.name LIKE ?)';
            $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
            $params[] = $like;
            $params[] = $like;
        }
        $count = (int) (DB::selectOne(
            "SELECT COUNT(*) AS c FROM product_variants v INNER JOIN products p ON p.id = v.product_id WHERE {$where}",
            $params
        )->c ?? 0);
        $sort = $this->sortSql($filters, ['sku' => 'v.sku', 'stock' => 'v.stock'], 'v.sku');
        $rows = [];
        if (Schema::hasTable('inventory_cost_layers')) {
            $rows = DB::select(
                "SELECT v.sku, p.name, v.stock, v.cost_price,
                        COALESCE(SUM(l.qty_remaining), 0) AS layer_qty,
                        COALESCE(SUM(l.qty_remaining * l.unit_cost), 0) AS layer_value
                 FROM product_variants v
                 INNER JOIN products p ON p.id = v.product_id
                 LEFT JOIN inventory_cost_layers l ON l.variant_id = v.id AND l.qty_remaining > 0
                 WHERE {$where}
                 GROUP BY v.id, v.sku, p.name, v.stock, v.cost_price
                 ORDER BY {$sort}
                 LIMIT {$filters['per_page']} OFFSET {$filters['offset']}",
                $params
            );
        }
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'sku' => (string) $row->sku,
                'name' => (string) $row->name,
                'stock' => (int) $row->stock,
                'cost_price' => (int) $row->cost_price,
                'layer_qty' => (int) $row->layer_qty,
                'layer_value' => (int) round((float) $row->layer_value),
            ];
        }

        return [
            'kpis' => [
                $this->kpi('merchandise', 'Doanh thu hàng bán', $fifo['merchandise_revenue'], 'money'),
                $this->kpi('cogs', 'Giá vốn FIFO', $fifo['cogs_available'] ? $fifo['cogs'] : null, 'money', $fifo['cogs_available'] ? '' : 'Chưa có allocation'),
                $this->kpi('gross_profit', 'Lợi nhuận gộp', $fifo['gross_profit'], 'money', $fifo['gross_profit'] === null ? 'Chưa đầy đủ' : ''),
                $this->kpi('inventory_value', 'Giá trị tồn FIFO', $fifo['inventory_value_available'] ? $fifo['inventory_value'] : null, 'money', '—'),
            ],
            'columns' => [
                ['key' => 'sku', 'label' => 'SKU', 'type' => 'text'],
                ['key' => 'name', 'label' => 'Sản phẩm', 'type' => 'text'],
                ['key' => 'stock', 'label' => 'Tồn', 'type' => 'int'],
                ['key' => 'cost_price', 'label' => 'Giá vốn gốc', 'type' => 'money'],
                ['key' => 'layer_qty', 'label' => 'SL lớp còn lại', 'type' => 'int'],
                ['key' => 'layer_value', 'label' => 'Giá trị FIFO còn lại', 'type' => 'money'],
            ],
            'rows' => $out,
            'page_totals' => [],
            'totals' => [
                ['label' => 'Dòng thiếu allocation', 'value' => (int) $fifo['missing_allocations'], 'type' => 'int'],
            ],
            'pagination' => $this->pagination($filters, $count),
            'sort_options' => ['sku' => 'SKU', 'stock' => 'Tồn'],
            'notes' => [
                'Lợi nhuận gộp lấy từ FifoProfitService. Đây không phải lợi nhuận ròng.',
                $fifo['cogs_complete'] ? 'FIFO đầy đủ trong kỳ.' : 'Chưa đầy đủ: không suy diễn giá vốn khi thiếu allocation.',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function aiUsage(array $filters): array
    {
        $where = '1 = 1';
        $params = [];
        $this->appendRange($where, $params, $filters, 'created_at');
        if ($filters['q'] !== '') {
            $where .= ' AND (model_id LIKE ? OR feature LIKE ?)';
            $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
            $params[] = $like;
            $params[] = $like;
        }
        $sum = DB::selectOne(
            "SELECT COUNT(*) AS total_requests,
                    COALESCE(SUM(success = 1), 0) AS success_requests,
                    COALESCE(SUM(success = 0), 0) AS failed_requests,
                    COALESCE(SUM(total_tokens), 0) AS total_tokens
             FROM ai_usage_logs WHERE {$where}",
            $params
        );
        $count = (int) (DB::selectOne("SELECT COUNT(*) AS c FROM (SELECT model_id, feature FROM ai_usage_logs WHERE {$where} GROUP BY model_id, feature) x", $params)->c ?? 0);
        $sort = $this->sortSql($filters, ['requests' => 'requests', 'model_id' => 'model_id'], 'requests');
        $rows = DB::select(
            "SELECT model_id, feature, COUNT(*) AS requests,
                    COALESCE(SUM(success = 1), 0) AS success_requests,
                    COALESCE(SUM(total_tokens), 0) AS total_tokens
             FROM ai_usage_logs
             WHERE {$where}
             GROUP BY model_id, feature
             ORDER BY {$sort}
             LIMIT {$filters['per_page']} OFFSET {$filters['offset']}",
            $params
        );
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'model_id' => (string) $row->model_id,
                'feature' => (string) $row->feature,
                'requests' => (int) $row->requests,
                'success_requests' => (int) $row->success_requests,
                'total_tokens' => (int) $row->total_tokens,
            ];
        }

        return [
            'kpis' => [
                $this->kpi('requests', 'Lượt gọi', (int) ($sum->total_requests ?? 0), 'int'),
                $this->kpi('success', 'Thành công', (int) ($sum->success_requests ?? 0), 'int'),
                $this->kpi('failed', 'Thất bại', (int) ($sum->failed_requests ?? 0), 'int'),
                $this->kpi('tokens', 'Token', (int) ($sum->total_tokens ?? 0), 'int'),
            ],
            'columns' => [
                ['key' => 'model_id', 'label' => 'Model', 'type' => 'text'],
                ['key' => 'feature', 'label' => 'Tính năng', 'type' => 'text'],
                ['key' => 'requests', 'label' => 'Lượt gọi', 'type' => 'int'],
                ['key' => 'success_requests', 'label' => 'Thành công', 'type' => 'int'],
                ['key' => 'total_tokens', 'label' => 'Token', 'type' => 'int'],
            ],
            'rows' => $out,
            'page_totals' => [],
            'totals' => [
                ['label' => 'Tổng lượt gọi', 'value' => (int) ($sum->total_requests ?? 0), 'type' => 'int'],
            ],
            'pagination' => $this->pagination($filters, $count),
            'sort_options' => ['requests' => 'Lượt gọi', 'model_id' => 'Model'],
            'notes' => ['Chi phí AI chỉ hiện khi đã cấu hình bảng giá. Phase này không bịa chi phí.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<string, string>  $columns
     * @param  list<string>  $sortKeys
     * @return array<string, mixed>
     */
    private function simpleTable(array $filters, string $table, array $columns, array $sortKeys, ?string $customerColumn): array
    {
        $where = '1 = 1';
        $params = [];
        $timeColumn = array_key_exists('verified_at', $columns) ? 'verified_at' : 'created_at';
        $this->appendRange($where, $params, $filters, $timeColumn);
        if ($filters['status'] !== '' && array_key_exists('status', $columns)) {
            $where .= ' AND status = ?';
            $params[] = $filters['status'];
        }
        if ($filters['q'] !== '' && $table === 'admin_audit_logs') {
            if (ctype_digit($filters['q'])) {
                $where .= ' AND (id = ? OR actor_id = ?)';
                $params[] = (int) $filters['q'];
                $params[] = (int) $filters['q'];
            } else {
                $where .= ' AND action LIKE ?';
                $params[] = '%' . addcslashes($filters['q'], '%_\\') . '%';
            }
        } elseif ($filters['q'] !== '' && ctype_digit($filters['q']) && array_key_exists('order_id', $columns)) {
            $where .= ' AND (id = ? OR order_id = ?)';
            $params[] = (int) $filters['q'];
            $params[] = (int) $filters['q'];
        } elseif ($filters['q'] !== '') {
            $where .= ' AND 1 = 0';
        }

        $count = (int) (DB::selectOne("SELECT COUNT(*) AS c FROM {$table} WHERE {$where}", $params)->c ?? 0);
        $allowed = [];
        foreach ($sortKeys as $key) {
            $allowed[$key] = $key;
        }
        $sort = $this->sortSql($filters, $allowed, $sortKeys[0] ?? 'id');
        $select = implode(', ', array_keys($columns));
        $rows = DB::select(
            "SELECT {$select} FROM {$table} WHERE {$where} ORDER BY {$sort} LIMIT {$filters['per_page']} OFFSET {$filters['offset']}",
            $params
        );
        $out = [];
        foreach ($rows as $row) {
            $line = [];
            foreach ($columns as $key => $label) {
                $value = $row->{$key} ?? null;
                if ($customerColumn !== null && $key === $customerColumn) {
                    $line[$key] = $value ? 'KH #' . (int) $value : '—';
                } elseif (in_array($key, ['created_at', 'verified_at'], true) && $value) {
                    $line[$key] = ReportPeriod::formatUtc((string) $value);
                } elseif (in_array($key, ['calculated_amount', 'verified_amount'], true)) {
                    $line[$key] = (int) $value;
                } else {
                    $line[$key] = $value === null || $value === '' ? '—' : $value;
                }
            }
            $out[] = $line;
        }
        $columnDefs = [];
        foreach ($columns as $key => $label) {
            $columnDefs[] = [
                'key' => $key,
                'label' => $label,
                'type' => in_array($key, ['calculated_amount', 'verified_amount'], true) ? 'money' : (in_array($key, ['id', 'order_id'], true) ? 'int' : 'text'),
            ];
        }
        $sortOptions = [];
        foreach ($sortKeys as $key) {
            $sortOptions[$key] = $columns[$key] ?? $key;
        }

        return [
            'kpis' => [$this->kpi('rows', 'Số dòng', $count, 'int')],
            'columns' => $columnDefs,
            'rows' => $out,
            'page_totals' => [],
            'totals' => [['label' => 'Tổng dòng', 'value' => $count, 'type' => 'int']],
            'pagination' => $this->pagination($filters, $count),
            'sort_options' => $sortOptions,
            'notes' => ['Khách hàng chỉ hiện mã. Không hiện email, điện thoại, địa chỉ.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  list<mixed>  $params
     */
    private function appendRange(string &$where, array &$params, array $filters, string $column): void
    {
        if (! empty($filters['utc_start'])) {
            $where .= " AND {$column} >= ?";
            $params[] = $filters['utc_start'];
        }
        if (! empty($filters['utc_end'])) {
            $where .= " AND {$column} <= ?";
            $params[] = $filters['utc_end'];
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<string, string>  $allowed
     */
    private function sortSql(array $filters, array $allowed, string $default): string
    {
        $key = (string) $filters['sort'];
        $column = $allowed[$key] ?? $allowed[$default] ?? $default;
        $dir = $filters['dir'] === 'asc' ? 'ASC' : 'DESC';

        return $column . ' ' . $dir;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{page: int, per_page: int, total: int, last_page: int}
     */
    private function pagination(array $filters, int $total): array
    {
        $per = (int) $filters['per_page'];
        $last = max(1, (int) ceil($total / max(1, $per)));

        return [
            'page' => min((int) $filters['page'], $last),
            'per_page' => $per,
            'total' => $total,
            'last_page' => $last,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function kpi(string $key, string $label, mixed $value, string $format, string $unavailable = ''): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'value' => $value,
            'format' => $format,
            'unavailable' => $unavailable,
        ];
    }

    public function orientation(string $slug, string $requested = ''): string
    {
        $requested = strtolower(trim($requested));
        if (in_array($requested, ['portrait', 'landscape'], true)) {
            return $requested;
        }

        return in_array($slug, ['orders', 'inventory', 'fifo', 'vouchers', 'ai-usage'], true)
            ? 'landscape'
            : 'portrait';
    }

    private function logoPath(): string
    {
        $relative = ltrim(str_replace('\\', '/', (string) (config('shop.logo') ?: 'logo.png')), '/');
        if ($relative === '' || str_contains($relative, '..')) {
            return '';
        }
        $path = public_path('upload/' . $relative);

        return is_file($path) ? $path : '';
    }

    private function localDaySql(string $column): string
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return "date(datetime({$column}, '+7 hours'))";
        }

        return "DATE(CONVERT_TZ({$column}, '+00:00', '+07:00'))";
    }
}
