<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Services\AdminDashboardService;
use App\Services\Reporting\FifoProfitService;
use App\Services\Reporting\ReportCenterService;
use App\Services\Reporting\SalesMetricsService;
use App\Support\Admin\ReportCatalog;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ReportCenterPhase3Test extends AdminTestCase
{
    /** @var list<int> */
    private array $orderIds = [];

    /** @var list<int> */
    private array $productIds = [];

    /** @var list<int> */
    private array $variantIds = [];

    /** @var list<int> */
    private array $layerIds = [];

    /** @var list<int> */
    private array $paymentIds = [];

    protected function tearDown(): void
    {
        if ($this->paymentIds !== []) {
            DB::table('payments')->whereIn('id', $this->paymentIds)->delete();
        }
        if ($this->orderIds !== []) {
            $itemIds = DB::table('order_items')->whereIn('order_id', $this->orderIds)->pluck('id');
            if ($itemIds->isNotEmpty() && Schema::hasTable('order_item_cost_allocations')) {
                DB::table('order_item_cost_allocations')->whereIn('order_item_id', $itemIds)->delete();
            }
            DB::table('payments')->whereIn('order_id', $this->orderIds)->delete();
            DB::table('order_items')->whereIn('order_id', $this->orderIds)->delete();
            DB::table('orders')->whereIn('id', $this->orderIds)->delete();
        }
        if ($this->layerIds !== []) {
            DB::table('inventory_cost_layers')->whereIn('id', $this->layerIds)->delete();
        }
        if ($this->variantIds !== []) {
            DB::table('product_variants')->whereIn('id', $this->variantIds)->delete();
        }
        if ($this->productIds !== []) {
            DB::table('products')->whereIn('id', $this->productIds)->delete();
        }
        parent::tearDown();
    }

    public function test_guest_and_warehouse_cannot_open_report_center(): void
    {
        $this->get('/admin/reports')->assertRedirect('/admin/login');
        $this->actingAs($this->makeAdmin(Admin::ROLE_USER), 'admin');
        $this->get('/admin/reports')->assertRedirect('/admin');
        $this->get('/admin/reports/sales')->assertRedirect('/admin');
        $this->get('/admin/report')->assertRedirect('/admin');
    }

    public function test_admin_and_mod_can_open_catalog_and_old_report_still_works(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $this->get('/admin/reports')
            ->assertOk()
            ->assertSee('Report Center')
            ->assertSee('Sales Report')
            ->assertSee('Voucher Report')
            ->assertSee('/admin/report');
        $this->get('/admin/report')->assertOk()->assertSee('Thống kê doanh thu');
        $this->get('/admin')->assertOk()->assertSee('Tổng quan quản trị');

        Auth::guard('admin')->logout();
        $this->actingAs($this->makeAdmin(Admin::ROLE_MOD), 'admin');
        $this->get('/admin/reports')
            ->assertOk()
            ->assertSee('Sales Report')
            ->assertDontSee('Voucher Report')
            ->assertDontSee('Admin Activity Report');
        $this->get('/admin/reports/vouchers')->assertRedirect('/admin/reports');
        $this->get('/admin/reports/admin-activity')->assertRedirect('/admin/reports');
        $this->get('/admin/export/excel/revenue')->assertForbidden();
    }

    public function test_all_priority_report_pages_open_for_admin(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        foreach (['sales', 'orders', 'products', 'inventory', 'fifo', 'customers', 'vouchers', 'ai-usage'] as $slug) {
            $this->get('/admin/reports/' . $slug . '?type=month')
                ->assertOk()
                ->assertSee('data-timezone="Asia/Ho_Chi_Minh"', false);
        }
        foreach (['returns', 'refunds', 'cod-verifications', 'shipments', 'admin-activity'] as $slug) {
            $response = $this->get('/admin/reports/' . $slug);
            $response->assertOk();
            if (! Schema::hasTable((string) ReportCatalog::find($slug)['schema'])) {
                $response->assertSee('Chưa triển khai trên production');
            }
        }
    }

    public function test_sales_metrics_match_dashboard_for_the_same_local_day(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $day = $this->localDate('now');
        $orderId = $this->insertOrder('completed', 91000, $this->localNow());
        $this->paymentIds[] = (int) DB::table('payments')->insertGetId([
            'order_id' => $orderId,
            'method' => 'cod',
            'status' => 'cod',
            'received_amount' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $dash = app(AdminDashboardService::class)->data($admin, 'custom', $day, $day);
        $sales = app(ReportCenterService::class)->show('sales', [
            'date_from' => $day,
            'date_to' => $day,
        ], $admin);
        $metrics = app(SalesMetricsService::class)->completed(
            $dash['range']['utc_start'],
            $dash['range']['utc_end']
        );

        $this->assertEquals($this->kpi($dash, 'revenue_today'), $this->reportKpi($sales, 'revenue'));
        $this->assertEquals($metrics['revenue'], $this->reportKpi($sales, 'revenue'));
        $this->assertEquals($this->kpi($dash, 'collected_cash'), $this->reportKpi($sales, 'collected'));
        $this->assertEquals($this->kpi($dash, 'unverified_cod'), $this->reportKpi($sales, 'unverified_cod'));
        $this->assertEquals($this->kpi($dash, 'gross_profit'), $this->reportKpi($sales, 'gross_profit'));

        $html = $this->get('/admin/reports/sales?date_from=' . $day . '&date_to=' . $day)->assertOk()->getContent();
        $this->assertNotFalse($html);
        $this->assertStringContainsString('data-kpi="revenue"', (string) $html);
        $this->assertStringNotContainsString('p3@example.test', (string) $html);
        $this->assertStringNotContainsString('0900333444', (string) $html);
    }

    public function test_missing_fifo_allocation_marks_gross_profit_incomplete(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $day = $this->localDate('now');
        $seed = $this->seedCatalog();
        $orderId = $this->insertOrder('completed', 30000, $this->localNow());
        DB::table('order_items')->insert([
            'order_id' => $orderId,
            'product_id' => $seed['product_id'],
            'variant_id' => $seed['variant_id'],
            'product_name' => 'P3',
            'sku' => 'P3-' . $seed['variant_id'],
            'size_name' => 'M',
            'color_name' => 'Den',
            'qty' => 1,
            'unit_price' => 30000,
            'line_subtotal' => 30000,
            'cost_price' => 9999,
        ]);

        $fifo = app(FifoProfitService::class)->snapshot(
            (new DateTimeImmutable($day . ' 00:00:00', new DateTimeZone('Asia/Ho_Chi_Minh')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            (new DateTimeImmutable($day . ' 23:59:59', new DateTimeZone('Asia/Ho_Chi_Minh')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s')
        );
        $this->assertNull($fifo['gross_profit']);
        $this->get('/admin/reports/fifo?date_from=' . $day . '&date_to=' . $day)
            ->assertOk()
            ->assertSee('Chưa đầy đủ');
        $this->get('/admin/reports/sales?date_from=' . $day . '&date_to=' . $day)
            ->assertOk()
            ->assertSee('Chưa đầy đủ');
    }

    public function test_orders_support_search_sort_and_pagination(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $first = $this->insertOrder('completed', 11000, $this->localNow());
        $second = $this->insertOrder('pending', 12000, $this->localNow());

        $this->get('/admin/reports/orders?q=' . $first . '&date_from=' . $this->localDate('now') . '&date_to=' . $this->localDate('now'))
            ->assertOk()
            ->assertSee('>' . $first . '<', false)
            ->assertDontSee('>' . $second . '<', false);

        $page = app(ReportCenterService::class)->show('orders', [
            'date_from' => $this->localDate('now'),
            'date_to' => $this->localDate('now'),
            'sort' => 'total',
            'dir' => 'asc',
            'per_page' => 10,
            'page' => 1,
        ], $admin);
        $this->assertSame(10, $page['pagination']['per_page']);
        $this->assertLessThanOrEqual(10, count($page['rows']));
        $totals = array_column($page['rows'], 'total');
        $sorted = $totals;
        sort($sorted);
        $this->assertSame($sorted, $totals);
    }

    public function test_invalid_date_shows_error_state(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $this->get('/admin/reports/sales?date_from=2026-13-40&date_to=2026-12-20')
            ->assertOk()
            ->assertSee('data-report-error', false);
    }

    public function test_missing_schema_does_not_render_fake_zero(): void
    {
        $this->assertFalse(ReportCatalog::deployed(['schema' => 'phase3_missing_table']));
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $this->get('/admin/reports')->assertOk();
        $html = view('admin.reports.show', [
            'page' => [
                'slug' => 'returns',
                'title' => 'Return Report',
                'summary' => 'Yêu cầu đổi trả.',
                'timezone' => 'Asia/Ho_Chi_Minh',
                'filters' => [],
                'filter_lines' => [],
                'deployed' => false,
                'error' => null,
                'kpis' => [],
                'columns' => [],
                'rows' => [],
                'totals' => [],
                'page_totals' => [],
                'pagination' => ['page' => 1, 'per_page' => 20, 'total' => 0, 'last_page' => 1],
                'sort_options' => [],
                'notes' => ['Chưa triển khai trên production'],
            ],
            'admin_header_title' => 'Return Report',
        ])->render();
        $this->assertStringContainsString('Chưa triển khai trên production', $html);
        $this->assertStringNotContainsString('data-kpi-value="0"', $html);
    }

    public function test_report_queries_stay_bounded(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(ReportCenterService::class)->show('orders', ['type' => 'month', 'per_page' => 20], $admin);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertLessThan(20, count($queries));
        $joined = strtolower(json_encode($queries) ?: '');
        $this->assertStringContainsString('limit 20', $joined);
    }

    /**
     * @param  array<string, mixed>  $dash
     */
    private function kpi(array $dash, string $key): mixed
    {
        foreach ($dash['kpi_groups'] as $group) {
            foreach ($group['items'] as $item) {
                if ($item['key'] === $key) {
                    return $item['value'];
                }
            }
        }
        $this->fail('Missing dashboard KPI ' . $key);
    }

    /**
     * @param  array<string, mixed>  $page
     */
    private function reportKpi(array $page, string $key): mixed
    {
        foreach ($page['kpis'] as $kpi) {
            if ($kpi['key'] === $key) {
                return $kpi['value'];
            }
        }
        $this->fail('Missing report KPI ' . $key);
    }

    private function localDate(string $modifier): string
    {
        return (new DateTimeImmutable($modifier, new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d');
    }

    private function localNow(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d H:i:s');
    }

    private function insertOrder(string $status, int $amount, string $local): int
    {
        $created = (new DateTimeImmutable($local, new DateTimeZone('Asia/Ho_Chi_Minh')))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s');
        $id = (int) DB::table('orders')->insertGetId([
            'status' => $status,
            'user_id' => null,
            'customer_name' => 'P3 Buyer',
            'customer_email' => 'p3@example.test',
            'customer_phone' => '0900333444',
            'shipping_address' => 'HN',
            'note' => '',
            'subtotal' => $amount,
            'discount_amount' => 0,
            'shipping_fee' => 0,
            'total' => $amount,
            'voucher_code' => null,
            'created_at' => $created,
            'updated_at' => $created,
        ]);
        $this->orderIds[] = $id;

        return $id;
    }

    /**
     * @return array{product_id: int, variant_id: int}
     */
    private function seedCatalog(): array
    {
        $categoryId = (int) DB::table('categories')->orderBy('id')->value('id');
        $productId = (int) DB::table('products')->insertGetId([
            'category_id' => $categoryId,
            'name' => 'P3 ' . Str::upper(Str::random(5)),
            'code' => 'P3' . Str::upper(Str::random(6)),
            'content' => '',
            'list_price' => 100000,
            'discount_amount' => 0,
            'status' => 'active',
            'view_count' => 0,
            'sold_count' => 0,
            'rating_total' => 0,
            'rating_count' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $variantId = (int) DB::table('product_variants')->insertGetId([
            'product_id' => $productId,
            'sku' => 'P3-' . Str::upper(Str::random(6)),
            'color_name' => 'Đen',
            'size_name' => 'M',
            'cost_price' => 40000,
            'stock' => 4,
            'min_stock' => 1,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->productIds[] = $productId;
        $this->variantIds[] = $variantId;

        return ['product_id' => $productId, 'variant_id' => $variantId];
    }
}
