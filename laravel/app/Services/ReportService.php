<?php

namespace App\Services;

use App\Http\Controllers\Admin\InventoryController;
use App\Models\User;
use App\Models\Voucher;
use App\Support\Admin\ReportPeriod;
use App\Support\Storefront\Loyalty;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Báo cáo quản trị. Doanh thu = SUM(orders.total) của đơn completed.
 * Không cộng đơn hủy. Không coi COD pending/cod là tiền đã thu.
 */
class ReportService
{
    /** @var list<string> */
    public const MODULES = [
        'orders',
        'products',
        'customers',
        'inventory',
        'voucher',
        'revenue',
        'top_products',
        'dashboard',
        'fifo_cost',
    ];

    public function __construct(
        private readonly OrderAdminService $orders,
        private readonly AdminDashboardService $dashboard,
    ) {}

    public function supports(string $module): bool
    {
        return in_array($module, self::MODULES, true);
    }

    /**
     * @return array<string, mixed>
     */
    public function page(string $type, string $dateFrom, string $dateTo): array
    {
        $period = ReportPeriod::resolve($type, $dateFrom, $dateTo);
        [$where, $params] = $this->completedWhere($period, '');
        [$whereT, $paramsT] = $this->completedWhere($period, 't');
        $totals = DB::selectOne(
            "SELECT COUNT(id) AS total_orders, COALESCE(SUM(total), 0) AS total_revenue FROM orders WHERE {$where}",
            $params
        );
        $qty = DB::selectOne(
            "SELECT COALESCE(SUM(o.qty), 0) AS total_qty FROM order_items o JOIN orders t ON o.order_id = t.id WHERE {$whereT}",
            $paramsT
        );
        $products = $this->productRows($period, 200);
        $series = $this->revenueSeries($period);
        $status = $this->statusBreakdown($period);
        $collected = $this->collectedAmount($period);
        $fifo = $this->fifoSnapshot($period);

        return [
            'type' => $period['type'],
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'filter_lines' => $period['lines'],
            'total_orders' => (int) ($totals->total_orders ?? 0),
            'total_revenue' => (int) ($totals->total_revenue ?? 0),
            'total_qty' => (int) ($qty->total_qty ?? 0),
            'products' => $products,
            'chart' => $series['values'],
            'chart_labels' => $series['labels'],
            'chart_title' => $series['title'],
            'year' => $period['year'],
            'status_counts' => $status['counts'],
            'status_values' => $status['values'],
            'processing_orders' => $status['processing_orders'],
            'processing_value' => $status['processing_value'],
            'cancelled_orders' => $status['cancelled_orders'],
            'cancelled_value' => $status['cancelled_value'],
            'order_value_all' => $status['order_value_all'],
            'collected_amount' => $collected['amount'],
            'collected_orders' => $collected['orders'],
            'collected_note' => $collected['note'],
            'merchandise_revenue' => $fifo['merchandise_revenue'],
            'cogs' => $fifo['cogs'],
            'cogs_available' => $fifo['cogs_available'],
            'gross_profit' => $fifo['gross_profit'],
            'inventory_value' => $fifo['inventory_value'],
            'inventory_value_available' => $fifo['inventory_value_available'],
            'original_cost_stock' => $fifo['original_cost_stock'],
            'missing_allocations' => $fifo['missing_allocations'],
            'trace_gap_variants' => $fifo['trace_gap_variants'],
            'variants' => $this->variantRows($period, 100),
            'unsold' => $this->unsoldRows($period, 50),
            'low_stock' => $this->lowStockRows(50),
            'fifo_variants' => $this->fifoVariantRows(100),
            'net_profit_available' => false,
            'timezone' => ReportPeriod::TZ,
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function definition(string $module, array $query): array
    {
        return match ($module) {
            'revenue' => $this->revenueDefinition($query),
            'top_products' => $this->topProductsDefinition($query),
            'orders' => $this->ordersDefinition($query),
            'products' => $this->productsDefinition($query),
            'customers' => $this->customersDefinition(),
            'inventory' => $this->inventoryDefinition($query),
            'voucher' => $this->voucherDefinition(),
            'dashboard' => $this->dashboardDefinition($query),
            'fifo_cost' => $this->fifoCostDefinition($query),
            default => abort(404),
        };
    }

    public function filename(array $definition, string $ext): string
    {
        $base = preg_replace('/[^a-z0-9\-]/', '', (string) ($definition['filename'] ?? 'bao-cao')) ?: 'bao-cao';

        return $base . '-' . date('Y-m-d') . '.' . $ext;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array{0: string, 1: string, 2: list<array{label: string, value: string}>}
     */
    /**
     * @param  array<string, mixed>  $period
     * @return array{0: string, 1: list<string>}
     */
    private function completedWhere(array $period, string $alias): array
    {
        $prefix = $alias === '' ? '' : $alias . '.';
        $where = $prefix . "status = 'completed'";
        $params = [];
        if (! empty($period['utc_start'])) {
            $where .= ' AND ' . $prefix . 'created_at >= ?';
            $params[] = (string) $period['utc_start'];
        }
        if (! empty($period['utc_end'])) {
            $where .= ' AND ' . $prefix . 'created_at <= ?';
            $params[] = (string) $period['utc_end'];
        }

        return [$where, $params];
    }

    /**
     * @param  array<string, mixed>  $period
     * @return array{0: string, 1: list<string>}
     */
    private function anyStatusWhere(array $period, string $alias): array
    {
        $prefix = $alias === '' ? '' : $alias . '.';
        $where = '1 = 1';
        $params = [];
        if (! empty($period['utc_start'])) {
            $where .= ' AND ' . $prefix . 'created_at >= ?';
            $params[] = (string) $period['utc_start'];
        }
        if (! empty($period['utc_end'])) {
            $where .= ' AND ' . $prefix . 'created_at <= ?';
            $params[] = (string) $period['utc_end'];
        }

        return [$where, $params];
    }

    /**
     * @param  array<string, mixed>  $period
     * @return list<object>
     */
    private function productRows(array $period, int $limit): array
    {
        [$joinWhere, $params] = $this->completedWhere($period, 't');
        $limit = max(1, min(2000, $limit));

        return DB::select(
            "SELECT p.id, p.name,
                (SELECT COALESCE(SUM(stock),0) FROM product_variants WHERE product_id = p.id AND status = 'active') AS quantity,
                COALESCE(SUM(o.qty), 0) AS da_ban,
                COALESCE(SUM(o.line_subtotal), 0) AS revenue,
                p.list_price AS price
             FROM products p
             LEFT JOIN order_items o ON o.product_id = p.id
             LEFT JOIN orders t ON t.id = o.order_id AND {$joinWhere}
             GROUP BY p.id, p.name, p.list_price
             ORDER BY da_ban DESC, p.id ASC
             LIMIT {$limit}",
            $params
        );
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function revenueDefinition(array $query): array
    {
        $page = $this->page(
            trim((string) ($query['type'] ?? '')),
            trim((string) ($query['date_from'] ?? '')),
            trim((string) ($query['date_to'] ?? ''))
        );
        $rows = [];
        foreach ($page['chart'] as $index => $revenue) {
            $rows[] = [
                'period' => (string) ($page['chart_labels'][$index] ?? ('Kỳ ' . ($index + 1))),
                'revenue' => (int) $revenue,
            ];
        }

        return array_merge($this->blank('Báo cáo doanh thu', 'doanh-thu', 'Đơn hoàn thành theo ' . ReportPeriod::TZ, $query), [
            'filters' => $page['filter_lines'],
            'summary' => [
                ['label' => 'Đơn hàng thành công', 'value' => $page['total_orders'], 'type' => 'int'],
                ['label' => 'Số lượng bán ra', 'value' => $page['total_qty'], 'type' => 'int'],
                ['label' => 'Doanh thu đơn hoàn thành', 'value' => $page['total_revenue'], 'type' => 'money'],
                ['label' => 'Tiền đã ghi nhận thu', 'value' => $page['collected_amount'], 'type' => 'money'],
                ['label' => 'Giá trị đơn đang xử lý', 'value' => $page['processing_value'], 'type' => 'money'],
                ['label' => 'Giá trị đơn đã hủy', 'value' => $page['cancelled_value'], 'type' => 'money'],
            ],
            'columns' => [
                ['key' => 'period', 'label' => 'Kỳ', 'type' => 'text'],
                ['key' => 'revenue', 'label' => 'Doanh thu (VNĐ)', 'type' => 'money'],
            ],
            'rows' => $rows,
            'totals' => [
                ['label' => 'Tổng doanh thu đơn hoàn thành', 'value' => $page['total_revenue'], 'type' => 'money'],
            ],
            'notes' => [
                'Doanh thu chỉ tính đơn completed. Đơn hủy không được cộng.',
                'Đơn pending/confirmed/packed là giá trị đang xử lý, chưa phải doanh thu.',
                $page['collected_note'],
                'Không tính lợi nhuận ròng vì chưa có chi phí vận hành, vận chuyển và marketing.',
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function topProductsDefinition(array $query): array
    {
        $type = trim((string) ($query['type'] ?? ''));
        $from = trim((string) ($query['date_from'] ?? ''));
        $to = trim((string) ($query['date_to'] ?? ''));
        $period = ReportPeriod::resolve($type, $from, $to);
        $lines = $period['lines'];
        $rows = $this->productRows($period, 2000);
        [$limit, $offset, $scope] = $this->pageWindow($query, 9999);
        if ($limit !== null) {
            $rows = array_slice($rows, $offset, $limit);
        }

        $out = [];
        $soldTotal = 0;
        $stt = 0;
        foreach ($rows as $row) {
            $sold = (int) ($row->da_ban ?? 0);
            if ($sold <= 0 && $limit === null) {
                continue;
            }
            $stt++;
            $stock = (int) ($row->quantity ?? 0);
            $soldTotal += $sold;
            $out[] = [
                'stt' => $stt,
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'price' => (float) $row->price,
                'revenue' => (int) ($row->revenue ?? 0),
                'sold' => $sold,
                'stock' => $stock,
                'status' => $this->reportStockLabel($stock),
            ];
        }

        $def = $this->blank('Báo cáo sản phẩm bán chạy', 'san-pham-ban-chay', 'Theo số lượng đã bán (đơn hoàn thành)', $query);
        $def['scope'] = $scope;
        $def['landscape'] = true;
        $def['filters'] = $lines;
        $def['columns'] = [
            ['key' => 'stt', 'label' => 'STT', 'type' => 'int'],
            ['key' => 'id', 'label' => 'Mã SP', 'type' => 'int'],
            ['key' => 'name', 'label' => 'Tên sản phẩm', 'type' => 'text'],
            ['key' => 'price', 'label' => 'Giá niêm yết', 'type' => 'money'],
            ['key' => 'sold', 'label' => 'Đã bán', 'type' => 'int'],
            ['key' => 'revenue', 'label' => 'Doanh thu dòng', 'type' => 'money'],
            ['key' => 'stock', 'label' => 'Tồn kho', 'type' => 'int'],
            ['key' => 'status', 'label' => 'Trạng thái', 'type' => 'text'],
        ];
        $def['rows'] = $out;
        $def['totals'] = [['label' => 'Tổng đã bán', 'value' => $soldTotal, 'type' => 'int']];
        $def['notes'] = ['Số lượng và doanh thu lấy từ order_items của đơn completed. Không dùng một dòng unit_price đại diện.'];

        return $def;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function ordersDefinition(array $query): array
    {
        $filters = [
            'q' => trim((string) ($query['q'] ?? '')),
            'status' => (string) ($query['status'] ?? ''),
            'payment' => (string) ($query['payment'] ?? ''),
            'date_from' => trim((string) ($query['date_from'] ?? '')),
            'date_to' => trim((string) ($query['date_to'] ?? '')),
        ];
        if ($filters['date_from'] !== '') {
            ReportPeriod::assertDate($filters['date_from']);
        }
        if ($filters['date_to'] !== '') {
            ReportPeriod::assertDate($filters['date_to']);
        }
        [$limit, $offset, $scope] = $this->pageWindow($query, OrderAdminService::PER_PAGE);
        $rows = $this->orders->rowsForExport($filters, $limit, $offset);
        $out = [];
        $sum = 0;
        $stt = $offset ?? 0;
        foreach ($rows as $row) {
            $stt++;
            $amount = (int) $row->amount;
            $sum += $amount;
            $out[] = [
                'stt' => $stt,
                'id' => (int) $row->id,
                'user_name' => (string) $row->user_name,
                'user_phone' => (string) $row->user_phone,
                'created' => $row->created_at ? date('d/m/Y H:i', strtotime((string) $row->created_at)) : '—',
                'amount' => $amount,
                'payment' => ((string) $row->payment === 'Chuyển khoản') ? 'Chuyển khoản' : 'COD',
                'status' => $this->orderStatus((string) $row->status),
            ];
        }
        $lines = [];
        if ($filters['q'] !== '') {
            $lines[] = ['label' => 'Tên / SĐT', 'value' => $filters['q']];
        }
        if (in_array($filters['status'], ['0', '1', '2', '3', '4'], true)) {
            $lines[] = ['label' => 'Trạng thái', 'value' => $this->orderStatus($filters['status'])];
        }
        if ($filters['payment'] !== '') {
            $lines[] = ['label' => 'Thanh toán', 'value' => $filters['payment'] === 'transfer' ? 'Chuyển khoản' : 'COD'];
        }
        if ($filters['date_from'] !== '') {
            $lines[] = ['label' => 'Từ ngày', 'value' => $filters['date_from']];
        }
        if ($filters['date_to'] !== '') {
            $lines[] = ['label' => 'Đến ngày', 'value' => $filters['date_to']];
        }

        $def = $this->blank('Báo cáo đơn hàng', 'don-hang', '', $query);
        $def['scope'] = $scope;
        $def['landscape'] = true;
        $def['filters'] = $lines;
        $def['columns'] = [
            ['key' => 'stt', 'label' => 'STT', 'type' => 'int'],
            ['key' => 'id', 'label' => 'Mã ĐH', 'type' => 'int'],
            ['key' => 'user_name', 'label' => 'Khách hàng', 'type' => 'text'],
            ['key' => 'user_phone', 'label' => 'SĐT', 'type' => 'text'],
            ['key' => 'created', 'label' => 'Ngày đặt', 'type' => 'text'],
            ['key' => 'amount', 'label' => 'Giá trị', 'type' => 'money'],
            ['key' => 'payment', 'label' => 'Thanh toán', 'type' => 'text'],
            ['key' => 'status', 'label' => 'Trạng thái', 'type' => 'text'],
        ];
        $def['rows'] = $out;
        $def['totals'] = [
            ['label' => 'Số đơn', 'value' => count($out), 'type' => 'int'],
            ['label' => 'Tổng giá trị', 'value' => $sum, 'type' => 'money'],
        ];

        return $def;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function productsDefinition(array $query): array
    {
        $name = trim((string) ($query['name'] ?? ''));
        $catalogId = (int) ($query['catalog_id'] ?? 0);
        [$limit, $offset, $scope] = $this->pageWindow($query, 10);
        $builder = DB::table('products')
            ->join('categories', 'categories.id', '=', 'products.category_id')
            ->orderByDesc('products.id');
        if ($name !== '') {
            $builder->where('products.name', 'like', '%' . addcslashes($name, '%_\\') . '%');
        }
        if ($catalogId > 0) {
            $builder->where('products.category_id', $catalogId);
        }
        if ($limit !== null) {
            $builder->offset($offset)->limit($limit);
        }
        $rows = $builder->get([
            'products.id as id',
            'products.name as name',
            'products.list_price as price',
            'products.discount_amount as discount',
            'products.view_count as view',
            'products.sold_count as buyed',
            'categories.name as namecatalog',
            DB::raw("(SELECT COALESCE(SUM(stock),0) FROM product_variants WHERE product_id = products.id AND status = 'active') as quantity"),
        ]);
        $out = [];
        $stt = $offset ?? 0;
        foreach ($rows as $row) {
            $stt++;
            $out[] = [
                'stt' => $stt,
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'catalog' => (string) $row->namecatalog,
                'price' => (int) $row->price,
                'discount' => (int) $row->discount,
                'quantity' => (int) $row->quantity,
                'buyed' => (int) $row->buyed,
                'view' => (int) $row->view,
            ];
        }
        $lines = [];
        if ($name !== '') {
            $lines[] = ['label' => 'Tên sản phẩm', 'value' => $name];
        }
        if ($catalogId > 0) {
            $catalog = DB::table('categories')->where('id', $catalogId)->value('name');
            $lines[] = ['label' => 'Danh mục', 'value' => $catalog ? (string) $catalog : '#' . $catalogId];
        }
        $def = $this->blank('Báo cáo sản phẩm', 'san-pham', '', $query);
        $def['scope'] = $scope;
        $def['landscape'] = true;
        $def['filters'] = $lines;
        $def['columns'] = [
            ['key' => 'stt', 'label' => 'STT', 'type' => 'int'],
            ['key' => 'id', 'label' => 'Mã SP', 'type' => 'int'],
            ['key' => 'name', 'label' => 'Tên sản phẩm', 'type' => 'text'],
            ['key' => 'catalog', 'label' => 'Danh mục', 'type' => 'text'],
            ['key' => 'price', 'label' => 'Giá bán', 'type' => 'money'],
            ['key' => 'discount', 'label' => 'Giảm giá', 'type' => 'money'],
            ['key' => 'quantity', 'label' => 'Tồn kho', 'type' => 'int'],
            ['key' => 'buyed', 'label' => 'Đã bán', 'type' => 'int'],
            ['key' => 'view', 'label' => 'Lượt xem', 'type' => 'int'],
        ];
        $def['rows'] = $out;

        return $def;
    }

    /**
     * @return array<string, mixed>
     */
    private function customersDefinition(): array
    {
        $rows = User::query()->orderByDesc('id')->get();
        $out = [];
        $stt = 0;
        foreach ($rows as $row) {
            $stt++;
            $out[] = [
                'stt' => $stt,
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'email' => (string) $row->email,
                'phone' => (string) ($row->phone ?? ''),
                'address' => (string) ($row->address ?? ''),
            ];
        }
        $def = $this->blank('Báo cáo khách hàng', 'khach-hang', '', []);
        $def['columns'] = [
            ['key' => 'stt', 'label' => 'STT', 'type' => 'int'],
            ['key' => 'id', 'label' => 'Mã KH', 'type' => 'int'],
            ['key' => 'name', 'label' => 'Họ tên', 'type' => 'text'],
            ['key' => 'email', 'label' => 'Email', 'type' => 'text'],
            ['key' => 'phone', 'label' => 'Điện thoại', 'type' => 'text'],
            ['key' => 'address', 'label' => 'Địa chỉ', 'type' => 'text'],
        ];
        $def['rows'] = $out;
        $def['totals'] = [['label' => 'Tổng khách hàng', 'value' => count($out), 'type' => 'int']];

        return $def;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function inventoryDefinition(array $query): array
    {
        $filters = [
            'name' => trim((string) ($query['name'] ?? '')),
            'catalog_id' => (int) ($query['catalog_id'] ?? 0),
            'sku' => trim((string) ($query['sku'] ?? '')),
            'stock' => (string) ($query['stock'] ?? ''),
        ];
        [$limit, $offset, $scope] = $this->pageWindow($query, InventoryController::PER_PAGE);
        $rows = app(InventoryController::class)->rowsForExport($filters, $limit, $offset);
        $layerValues = $this->layerValuesByVariant();
        $out = [];
        $stt = $offset ?? 0;
        foreach ($rows as $row) {
            $stt++;
            $stock = (int) $row->stock;
            $min = (int) $row->min_stock;
            if ($stock <= 0) {
                $status = 'Hết hàng';
            } elseif ($stock <= $min) {
                $status = 'Sắp hết';
            } else {
                $status = 'Còn hàng';
            }
            $out[] = [
                'stt' => $stt,
                'sku' => (string) $row->sku,
                'product_name' => (string) $row->product_name,
                'catalog_name' => (string) ($row->catalog_name ?? ''),
                'color' => $row->color !== '' && $row->color !== null ? (string) $row->color : '—',
                'size' => $row->size !== '' && $row->size !== null ? (string) $row->size : '—',
                'stock' => $stock,
                'min_stock' => $min,
                'status' => $status,
                'fifo_value' => (int) ($layerValues[(int) ($row->id ?? 0)] ?? 0),
            ];
        }
        $lines = [];
        if ($filters['name'] !== '') {
            $lines[] = ['label' => 'Tên sản phẩm', 'value' => $filters['name']];
        }
        if ($filters['sku'] !== '') {
            $lines[] = ['label' => 'SKU', 'value' => $filters['sku']];
        }
        if ($filters['catalog_id'] > 0) {
            $catalog = DB::table('categories')->where('id', $filters['catalog_id'])->value('name');
            $lines[] = ['label' => 'Danh mục', 'value' => $catalog ? (string) $catalog : '#' . $filters['catalog_id']];
        }
        if ($filters['stock'] !== '') {
            $labels = ['out' => 'Hết hàng', 'low' => 'Sắp hết', 'ok' => 'Còn hàng'];
            $lines[] = ['label' => 'Trạng thái tồn', 'value' => $labels[$filters['stock']] ?? $filters['stock']];
        }
        $def = $this->blank('Báo cáo tồn kho', 'ton-kho', '', $query);
        $def['scope'] = $scope;
        $def['landscape'] = true;
        $def['filters'] = $lines;
        $def['columns'] = [
            ['key' => 'stt', 'label' => 'STT', 'type' => 'int'],
            ['key' => 'sku', 'label' => 'SKU', 'type' => 'text'],
            ['key' => 'product_name', 'label' => 'Sản phẩm', 'type' => 'text'],
            ['key' => 'catalog_name', 'label' => 'Danh mục', 'type' => 'text'],
            ['key' => 'color', 'label' => 'Màu', 'type' => 'text'],
            ['key' => 'size', 'label' => 'Size', 'type' => 'text'],
            ['key' => 'stock', 'label' => 'Tồn', 'type' => 'int'],
            ['key' => 'min_stock', 'label' => 'Tối thiểu', 'type' => 'int'],
            ['key' => 'fifo_value', 'label' => 'Giá trị FIFO còn lại', 'type' => 'money'],
            ['key' => 'status', 'label' => 'Trạng thái', 'type' => 'text'],
        ];
        $def['notes'] = ['Giá trị FIFO = SUM(qty_remaining × unit_cost) của lớp còn lại. Không dùng giá bán.'];
        $def['rows'] = $out;
        $def['totals'] = [['label' => 'Số biến thể', 'value' => count($out), 'type' => 'int']];

        return $def;
    }

    /**
     * @return array<string, mixed>
     */
    private function voucherDefinition(): array
    {
        $rows = Voucher::query()->orderByDesc('id')->get();
        $out = [];
        $stt = 0;
        foreach ($rows as $row) {
            $stt++;
            $discount = $row->discount_type === 'percent'
                ? (int) $row->discount_value . '%'
                : number_format((int) $row->discount_value, 0, ',', '.') . ' ₫';
            $used = (int) $row->used_count;
            $limit = (int) $row->usage_limit;
            $valid = '';
            if ($row->starts_at) {
                $valid .= 'Từ ' . $row->starts_at->format('d/m/Y');
            }
            if ($row->ends_at) {
                $valid .= ($valid !== '' ? ' · ' : '') . 'Đến ' . $row->ends_at->format('d/m/Y');
            }
            $out[] = [
                'stt' => $stt,
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'discount' => $discount,
                'tier_min' => Loyalty::tierLabel($row->tier_min),
                'used' => $limit > 0 ? $used . ' / ' . $limit : (string) $used,
                'status' => ((int) $row->is_active === 1) ? 'Đang bật' : 'Tắt',
                'valid' => $valid !== '' ? $valid : 'Không giới hạn',
            ];
        }
        $def = $this->blank('Báo cáo voucher', 'voucher', '', []);
        $def['landscape'] = true;
        $def['columns'] = [
            ['key' => 'stt', 'label' => 'STT', 'type' => 'int'],
            ['key' => 'code', 'label' => 'Mã', 'type' => 'text'],
            ['key' => 'name', 'label' => 'Tên', 'type' => 'text'],
            ['key' => 'discount', 'label' => 'Giảm', 'type' => 'text'],
            ['key' => 'tier_min', 'label' => 'Hạng tối thiểu', 'type' => 'text'],
            ['key' => 'used', 'label' => 'Đã dùng', 'type' => 'text'],
            ['key' => 'status', 'label' => 'Trạng thái', 'type' => 'text'],
            ['key' => 'valid', 'label' => 'Hiệu lực', 'type' => 'text'],
        ];
        $def['rows'] = $out;
        $def['totals'] = [['label' => 'Số voucher', 'value' => count($out), 'type' => 'int']];

        return $def;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function dashboardDefinition(array $query): array
    {
        $period = trim((string) ($query['period'] ?? '')) ?: '30d';
        $from = trim((string) ($query['from'] ?? ''));
        $to = trim((string) ($query['to'] ?? ''));
        $dash = $this->dashboard->data(auth('admin')->user(), $period, $from, $to);
        $summary = [];
        foreach ($dash['kpi_groups'] as $group) {
            foreach ($group['items'] as $kpi) {
                $summary[] = [
                    'label' => (string) $kpi['label'],
                    'value' => $kpi['value'],
                    'type' => ($kpi['format'] ?? '') === 'money' ? 'money' : 'int',
                ];
            }
        }
        $rows = [];
        $rank = 0;
        foreach ($dash['top_products'] as $item) {
            $rank++;
            $rows[] = [
                'rank' => $rank,
                'name' => (string) ($item->name ?? ''),
                'sold' => (int) ($item->total_sold ?? 0),
                'revenue' => (int) ($item->total_amount ?? 0),
            ];
        }
        $def = $this->blank('Báo cáo tổng quan', 'tong-quan', 'KPI kinh doanh', $query);
        $def['filters'] = [['label' => 'Khoảng thời gian', 'value' => (string) ($dash['range']['label'] ?? '')]];
        $def['summary'] = $summary;
        $def['columns'] = [
            ['key' => 'rank', 'label' => '#', 'type' => 'int'],
            ['key' => 'name', 'label' => 'Sản phẩm', 'type' => 'text'],
            ['key' => 'sold', 'label' => 'Đã bán', 'type' => 'int'],
            ['key' => 'revenue', 'label' => 'Doanh thu', 'type' => 'money'],
        ];
        $def['rows'] = $rows;
        if ($rows === []) {
            $def['notes'] = ['Chưa có dữ liệu sản phẩm bán chạy trong kỳ đã chọn.'];
        }

        return $def;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array{0: ?int, 1: ?int, 2: string}
     */
    private function pageWindow(array $query, int $defaultPerPage): array
    {
        if (($query['scope'] ?? '') !== 'page') {
            return [null, null, 'Toàn bộ dữ liệu lọc'];
        }
        $per = (int) ($query['per_page'] ?? 0);
        if ($per <= 0) {
            $per = $defaultPerPage;
        }
        $offset = max(0, (int) ($query['offset'] ?? 0));

        return [$per, $offset, 'Trang hiện tại'];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function blank(string $title, string $filename, string $subtitle, array $query): array
    {
        $scope = (($query['scope'] ?? '') === 'page') ? 'Trang hiện tại' : 'Toàn bộ dữ liệu lọc';

        return [
            'title' => $title,
            'filename' => $filename,
            'subtitle' => $subtitle,
            'shop' => (string) config('shop.name', 'qD Design'),
            'generated_at' => date('d/m/Y H:i'),
            'scope' => $scope,
            'landscape' => false,
            'filters' => [],
            'summary' => [],
            'columns' => [],
            'rows' => [],
            'totals' => [],
            'notes' => [],
        ];
    }

    private function reportStockLabel(int $stock): string
    {
        if ($stock <= 0) {
            return 'Hết hàng';
        }
        if ($stock <= 5) {
            return 'Sắp hết';
        }

        return 'An toàn';
    }

    private function orderStatus(string $status): string
    {
        return [
            '0' => 'Chờ xử lý',
            'pending' => 'Chờ xử lý',
            '1' => 'Đã xác nhận',
            'confirmed' => 'Đã xác nhận',
            '2' => 'Đang giao',
            'packed' => 'Đang giao',
            '3' => 'Thành công',
            'completed' => 'Thành công',
            '4' => 'Đã hủy / Hoàn',
            'cancelled' => 'Đã hủy / Hoàn',
        ][$status] ?? $status;
    }

    private function dateTime(int $timestamp): string
    {
        return $timestamp > 0 ? date('d/m/Y H:i', $timestamp) : '—';
    }

    /**
     * @param  array<string, mixed>  $period
     * @return array{labels: list<string>, values: list<int>, title: string}
     */
    private function revenueSeries(array $period): array
    {
        $grain = (string) $period['grain'];
        $tz = new DateTimeZone(ReportPeriod::TZ);
        $utc = new DateTimeZone('UTC');

        if (! empty($period['unbounded']) || ($period['type'] ?? '') === 'year') {
            $year = (int) $period['year'];
            $labels = [];
            $values = [];
            for ($month = 1; $month <= 12; $month++) {
                $start = (new DateTimeImmutable(sprintf('%04d-%02d-01 00:00:00', $year, $month), $tz))->setTimezone($utc);
                $end = (new DateTimeImmutable(sprintf('%04d-%02d-01 00:00:00', $year, $month), $tz))
                    ->modify('last day of this month')->setTime(23, 59, 59)->setTimezone($utc);
                $row = DB::selectOne(
                    "SELECT COALESCE(SUM(total), 0) AS revenue FROM orders WHERE status = 'completed' AND created_at >= ? AND created_at <= ?",
                    [$start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')]
                );
                $labels[] = 'Tháng ' . $month . '/' . $year;
                $values[] = (int) ($row->revenue ?? 0);
            }

            return ['labels' => $labels, 'values' => $values, 'title' => 'Doanh thu theo tháng (Năm ' . $year . ')'];
        }

        $from = (string) ($period['local_from'] ?: $period['local_to']);
        $to = (string) ($period['local_to'] ?: $period['local_from']);
        $cursor = new DateTimeImmutable($from . ' 00:00:00', $tz);
        $endLocal = new DateTimeImmutable($to . ' 00:00:00', $tz);
        $labels = [];
        $values = [];
        if ($grain === 'day') {
            while ($cursor <= $endLocal) {
                $dayStart = $cursor->setTimezone($utc)->format('Y-m-d H:i:s');
                $dayEnd = $cursor->setTime(23, 59, 59)->setTimezone($utc)->format('Y-m-d H:i:s');
                $row = DB::selectOne(
                    "SELECT COALESCE(SUM(total), 0) AS revenue FROM orders WHERE status = 'completed' AND created_at >= ? AND created_at <= ?",
                    [$dayStart, $dayEnd]
                );
                $labels[] = $cursor->format('d/m');
                $values[] = (int) ($row->revenue ?? 0);
                $cursor = $cursor->modify('+1 day');
            }

            return ['labels' => $labels, 'values' => $values, 'title' => 'Doanh thu theo ngày'];
        }

        $cursor = $cursor->modify('first day of this month');
        $endMonth = $endLocal->modify('first day of this month');
        while ($cursor <= $endMonth) {
            $monthStart = $cursor->setTimezone($utc)->format('Y-m-d H:i:s');
            $monthEnd = $cursor->modify('last day of this month')->setTime(23, 59, 59)->setTimezone($utc)->format('Y-m-d H:i:s');
            $row = DB::selectOne(
                "SELECT COALESCE(SUM(total), 0) AS revenue FROM orders WHERE status = 'completed' AND created_at >= ? AND created_at <= ?",
                [$monthStart, $monthEnd]
            );
            $labels[] = $cursor->format('m/Y');
            $values[] = (int) ($row->revenue ?? 0);
            $cursor = $cursor->modify('first day of next month');
        }

        return ['labels' => $labels, 'values' => $values, 'title' => 'Doanh thu theo tháng'];
    }

    /**
     * @param  array<string, mixed>  $period
     * @return array{counts: array<string, int>, values: array<string, int>, processing_orders: int, processing_value: int, cancelled_orders: int, cancelled_value: int, order_value_all: int}
     */
    private function statusBreakdown(array $period): array
    {
        [$where, $params] = $this->anyStatusWhere($period, '');
        $rows = DB::select(
            "SELECT status, COUNT(id) AS total_orders, COALESCE(SUM(total), 0) AS total_value FROM orders WHERE {$where} GROUP BY status",
            $params
        );
        $counts = ['pending' => 0, 'confirmed' => 0, 'packed' => 0, 'completed' => 0, 'cancelled' => 0];
        $values = $counts;
        foreach ($rows as $row) {
            $status = (string) $row->status;
            if (! array_key_exists($status, $counts)) {
                continue;
            }
            $counts[$status] = (int) $row->total_orders;
            $values[$status] = (int) $row->total_value;
        }

        return [
            'counts' => $counts,
            'values' => $values,
            'processing_orders' => $counts['pending'] + $counts['confirmed'] + $counts['packed'],
            'processing_value' => $values['pending'] + $values['confirmed'] + $values['packed'],
            'cancelled_orders' => $counts['cancelled'],
            'cancelled_value' => $values['cancelled'],
            'order_value_all' => array_sum($values),
        ];
    }

    /**
     * @param  array<string, mixed>  $period
     * @return array{amount: int, orders: int, note: string}
     */
    private function collectedAmount(array $period): array
    {
        if (! Schema::hasTable('payments') || ! Schema::hasColumn('payments', 'received_amount')) {
            return [
                'amount' => 0,
                'orders' => 0,
                'note' => 'Schema chưa có received_amount nên không xác định được tiền thực thu.',
            ];
        }
        [$where, $params] = $this->completedWhere($period, 't');
        $row = DB::selectOne(
            "SELECT COUNT(t.id) AS total_orders, COALESCE(SUM(p.received_amount), 0) AS collected
             FROM orders t
             INNER JOIN payments p ON p.order_id = t.id
             WHERE {$where} AND p.status = 'paid'",
            $params
        );

        return [
            'amount' => (int) ($row->collected ?? 0),
            'orders' => (int) ($row->total_orders ?? 0),
            'note' => 'Tiền đã ghi nhận thu chỉ gồm payment status = paid. COD hoàn thành hiện lưu received_amount = 0 nên không được suy diễn là đã thu đủ.',
        ];
    }

    /**
     * @param  array<string, mixed>  $period
     * @return array<string, mixed>
     */
    private function fifoSnapshot(array $period): array
    {
        [$whereT, $params] = $this->completedWhere($period, 't');
        $merchandise = DB::selectOne(
            "SELECT COALESCE(SUM(o.line_subtotal), 0) AS total FROM order_items o JOIN orders t ON o.order_id = t.id WHERE {$whereT}",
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
                 WHERE {$whereT}",
                $params
            );
            $cogs = (int) round((float) ($cogsRow->total ?? 0));
            $missingRow = DB::selectOne(
                "SELECT COUNT(o.id) AS total
                 FROM order_items o
                 INNER JOIN orders t ON t.id = o.order_id
                 LEFT JOIN order_item_cost_allocations a ON a.order_item_id = o.id
                 WHERE {$whereT} AND a.id IS NULL",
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
        $merchandiseRevenue = (int) ($merchandise->total ?? 0);

        return [
            'merchandise_revenue' => $merchandiseRevenue,
            'cogs' => $cogs,
            'cogs_available' => $cogsAvailable,
            'gross_profit' => $cogsAvailable ? $merchandiseRevenue - $cogs : null,
            'inventory_value' => $inventoryValue,
            'inventory_value_available' => $inventoryAvailable,
            'original_cost_stock' => $original,
            'missing_allocations' => $missing,
            'trace_gap_variants' => $gap,
        ];
    }

    /**
     * @param  array<string, mixed>  $period
     * @return list<object>
     */
    private function variantRows(array $period, int $limit): array
    {
        [$joinWhere, $params] = $this->completedWhere($period, 't');
        $limit = max(1, min(500, $limit));

        return DB::select(
            "SELECT v.id, v.sku, p.name AS product_name, v.color_name, v.size_name,
                    COALESCE(SUM(o.qty), 0) AS sold,
                    COALESCE(SUM(o.line_subtotal), 0) AS revenue,
                    v.stock
             FROM product_variants v
             INNER JOIN products p ON p.id = v.product_id
             LEFT JOIN order_items o ON o.variant_id = v.id
             LEFT JOIN orders t ON t.id = o.order_id AND {$joinWhere}
             GROUP BY v.id, v.sku, p.name, v.color_name, v.size_name, v.stock
             HAVING sold > 0
             ORDER BY sold DESC, v.id ASC
             LIMIT {$limit}",
            $params
        );
    }

    /**
     * @param  array<string, mixed>  $period
     * @return list<object>
     */
    private function unsoldRows(array $period, int $limit): array
    {
        [$joinWhere, $params] = $this->completedWhere($period, 't');
        $limit = max(1, min(200, $limit));

        return DB::select(
            "SELECT p.id, p.name,
                    (SELECT COALESCE(SUM(stock),0) FROM product_variants WHERE product_id = p.id AND status = 'active') AS quantity
             FROM products p
             LEFT JOIN order_items o ON o.product_id = p.id
             LEFT JOIN orders t ON t.id = o.order_id AND {$joinWhere}
             GROUP BY p.id, p.name
             HAVING COALESCE(SUM(o.qty), 0) = 0
             ORDER BY p.id ASC
             LIMIT {$limit}",
            $params
        );
    }

    /** @return list<object> */
    private function lowStockRows(int $limit): array
    {
        $limit = max(1, min(200, $limit));

        return DB::select(
            "SELECT v.id, v.sku, p.name AS product_name, v.color_name, v.size_name, v.stock, v.min_stock
             FROM product_variants v
             INNER JOIN products p ON p.id = v.product_id
             WHERE v.status = 'active' AND v.stock <= v.min_stock
             ORDER BY v.stock ASC, v.id ASC
             LIMIT {$limit}"
        );
    }

    /** @return list<object> */
    private function fifoVariantRows(int $limit): array
    {
        if (! Schema::hasTable('inventory_cost_layers')) {
            return [];
        }
        $limit = max(1, min(500, $limit));

        return DB::select(
            "SELECT v.id, v.sku, p.name AS product_name, v.color_name, v.size_name, v.stock, v.cost_price,
                    COALESCE(SUM(CASE WHEN l.qty_remaining > 0 THEN l.qty_remaining ELSE 0 END), 0) AS layer_qty,
                    COALESCE(SUM(CASE WHEN l.qty_remaining > 0 THEN l.qty_remaining * l.unit_cost ELSE 0 END), 0) AS layer_value
             FROM product_variants v
             INNER JOIN products p ON p.id = v.product_id
             LEFT JOIN inventory_cost_layers l ON l.variant_id = v.id
             GROUP BY v.id, v.sku, p.name, v.color_name, v.size_name, v.stock, v.cost_price
             ORDER BY layer_value DESC, v.id ASC
             LIMIT {$limit}"
        );
    }

    /** @return array<int, int> */
    private function layerValuesByVariant(): array
    {
        if (! Schema::hasTable('inventory_cost_layers')) {
            return [];
        }
        $rows = DB::select(
            'SELECT variant_id, COALESCE(SUM(qty_remaining * unit_cost), 0) AS total
             FROM inventory_cost_layers WHERE qty_remaining > 0 GROUP BY variant_id'
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->variant_id] = (int) round((float) $row->total);
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function fifoCostDefinition(array $query): array
    {
        $page = $this->page(
            trim((string) ($query['type'] ?? '')),
            trim((string) ($query['date_from'] ?? '')),
            trim((string) ($query['date_to'] ?? ''))
        );
        $rows = [];
        $stt = 0;
        foreach ($page['fifo_variants'] as $row) {
            $stt++;
            $rows[] = [
                'stt' => $stt,
                'sku' => (string) $row->sku,
                'product_name' => (string) $row->product_name,
                'color' => (string) ($row->color_name ?: '—'),
                'size' => (string) ($row->size_name ?: '—'),
                'stock' => (int) $row->stock,
                'original_cost' => (int) $row->cost_price,
                'layer_qty' => (int) $row->layer_qty,
                'layer_value' => (int) round((float) $row->layer_value),
            ];
        }
        $def = $this->blank('Báo cáo giá vốn FIFO', 'gia-von-fifo', 'COGS từ allocation, tồn từ lớp còn lại', $query);
        $def['landscape'] = true;
        $def['filters'] = $page['filter_lines'];
        $def['summary'] = [
            ['label' => 'Doanh thu hàng bán', 'value' => $page['merchandise_revenue'], 'type' => 'money'],
            ['label' => 'Giá vốn hàng đã bán', 'value' => $page['cogs'], 'type' => 'money'],
            ['label' => 'Lợi nhuận gộp', 'value' => (int) ($page['gross_profit'] ?? 0), 'type' => 'money'],
            ['label' => 'Giá trị tồn FIFO', 'value' => $page['inventory_value'], 'type' => 'money'],
            ['label' => 'Giá vốn gốc × tồn', 'value' => $page['original_cost_stock'], 'type' => 'money'],
        ];
        $def['columns'] = [
            ['key' => 'stt', 'label' => 'STT', 'type' => 'int'],
            ['key' => 'sku', 'label' => 'SKU', 'type' => 'text'],
            ['key' => 'product_name', 'label' => 'Sản phẩm', 'type' => 'text'],
            ['key' => 'color', 'label' => 'Màu', 'type' => 'text'],
            ['key' => 'size', 'label' => 'Size', 'type' => 'text'],
            ['key' => 'stock', 'label' => 'Tồn', 'type' => 'int'],
            ['key' => 'original_cost', 'label' => 'Giá vốn gốc', 'type' => 'money'],
            ['key' => 'layer_qty', 'label' => 'SL lớp còn lại', 'type' => 'int'],
            ['key' => 'layer_value', 'label' => 'Giá trị FIFO còn lại', 'type' => 'money'],
        ];
        $def['rows'] = $rows;
        $def['notes'] = [
            'Giá vốn hàng đã bán lấy từ order_item_cost_allocations, đã trừ qty_restored.',
            'Giá trị tồn kho lấy từ lớp FIFO còn lại, không lấy giá bán.',
            'Lợi nhuận gộp = doanh thu hàng bán hợp lệ − giá vốn hàng đã bán. Đây không phải lợi nhuận ròng.',
            'Chưa có chi phí vận hành, vận chuyển, marketing nên chưa tính được lợi nhuận ròng.',
            'Có ' . (int) $page['trace_gap_variants'] . ' biến thể có lịch sử stock movement không khớp tồn hiện tại. Không tự tạo movement hay sửa cost layer.',
        ];

        return $def;
    }
}
