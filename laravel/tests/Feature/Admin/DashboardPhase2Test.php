<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Services\AdminDashboardService;
use App\Services\ReportService;
use App\Services\Reporting\FifoProfitService;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class DashboardPhase2Test extends AdminTestCase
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

    public function test_dashboard_uses_ho_chi_minh_and_completed_revenue_only(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $service = app(AdminDashboardService::class);
        $before = $this->kpi($service->data($admin, 'today'), 'revenue_today');
        $day = $this->localDate('now');

        $this->insertOrder('completed', 88000, $day . ' 00:30:00', 'P2-REV');
        $this->insertOrder('pending', 99000, $day . ' 01:00:00', 'P2-PEND');
        $yesterday = $this->localDate('-1 day');
        $this->insertOrder('completed', 77000, $yesterday . ' 23:30:00', 'P2-YDAY');

        $after = $service->data($admin, 'today');
        $this->assertSame('Asia/Ho_Chi_Minh', $after['range']['timezone']);
        $this->assertEquals($before + 88000, $this->kpi($after, 'revenue_today'));

        $this->get('/admin/home?period=today')
            ->assertOk()
            ->assertSee('data-timezone="Asia/Ho_Chi_Minh"', false)
            ->assertSee('data-chart="revenue"', false)
            ->assertSee('chart.min.js', false)
            ->assertDontSee('P2-REV')
            ->assertDontSee('p2@example.test')
            ->assertDontSee('0900222333');
    }

    public function test_custom_filter_includes_full_local_day(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $service = app(AdminDashboardService::class);
        $day = $this->localDate('now');
        $before = $this->kpi($service->data($admin, 'custom', $day, $day), 'revenue_today');
        $this->insertOrder('completed', 45000, $day . ' 23:15:00', 'P2-CUSTOM');

        $after = $service->data($admin, 'custom', $day, $day);
        $this->assertEquals($before + 45000, $this->kpi($after, 'revenue_today'));
        $this->assertSame($day . ' 00:00:00', (new DateTimeImmutable('@' . $after['range']['start']))->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('Y-m-d H:i:s'));
    }

    public function test_gross_profit_matches_shared_fifo_formula(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $day = $this->localDate('now');
        $seed = $this->seedCatalog();
        $orderId = $this->insertOrder('completed', 80000, $this->localNow(), 'P2-FIFO');
        $itemId = $this->insertItem($orderId, $seed, 2, 40000);
        $layerId = $this->insertLayer($seed, 2, 12500);
        DB::table('order_item_cost_allocations')->insert([
            'order_item_id' => $itemId,
            'cost_layer_id' => $layerId,
            'qty' => 2,
            'qty_restored' => 0,
            'unit_cost' => 12500,
            'line_cost' => 25000,
            'created_at' => now(),
        ]);

        $dash = app(AdminDashboardService::class)->data($admin, 'today');
        $fifo = app(FifoProfitService::class)->snapshot($dash['range']['utc_start'], $dash['range']['utc_end']);
        $report = app(ReportService::class)->page('', $day, $day);

        $this->assertTrue($fifo['cogs_complete']);
        $this->assertSame($fifo['cogs'], $this->kpi($dash, 'cogs'));
        $this->assertSame($fifo['gross_profit'], $this->kpi($dash, 'gross_profit'));
        $this->assertSame($fifo['gross_profit'], $report['gross_profit']);
        $this->assertNotSame(80000 - (2 * 9999), $fifo['gross_profit']);
    }

    public function test_missing_fifo_allocation_marks_profit_incomplete(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $day = $this->localDate('now');
        $seed = $this->seedCatalog();
        $orderId = $this->insertOrder('completed', 30000, $this->localNow(), 'P2-MISS');
        $this->insertItem($orderId, $seed, 1, 30000, 9999);

        $dash = app(AdminDashboardService::class)->data($admin, 'today');
        $this->assertNull($this->kpi($dash, 'gross_profit'));
        $this->get('/admin/home?period=today')
            ->assertOk()
            ->assertSee('Chưa đầy đủ');
    }

    public function test_unverified_cod_is_not_counted_as_collected_cash(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $day = $this->localDate('now');
        $before = app(AdminDashboardService::class)->data($admin, 'today');
        $beforeCash = (int) $this->kpi($before, 'collected_cash');
        $beforeCod = (int) $this->kpi($before, 'unverified_cod');

        $orderId = $this->insertOrder('completed', 64000, $this->localNow(), 'P2-COD');
        $this->paymentIds[] = (int) DB::table('payments')->insertGetId([
            'order_id' => $orderId,
            'method' => 'cod',
            'status' => 'cod',
            'received_amount' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $after = app(AdminDashboardService::class)->data($admin, 'today');
        $this->assertSame($beforeCash, (int) $this->kpi($after, 'collected_cash'));
        $this->assertSame($beforeCod + 64000, (int) $this->kpi($after, 'unverified_cod'));
        $this->assertEquals($this->kpi($before, 'revenue_today') + 64000, $this->kpi($after, 'revenue_today'));
    }

    public function test_rbac_hides_revenue_from_warehouse_and_blocks_mod_export(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_USER), 'admin');
        $this->get('/admin/home')
            ->assertOk()
            ->assertDontSee('Doanh thu')
            ->assertDontSee('Tiền đã thu')
            ->assertDontSee('Lợi nhuận gộp');

        $this->actingAs($this->makeAdmin(Admin::ROLE_MOD), 'admin');
        $this->get('/admin/home?period=7d')
            ->assertOk()
            ->assertSee('Doanh thu')
            ->assertDontSee('Xuất báo cáo');
        $this->get('/admin/export/excel/dashboard?period=7d')->assertForbidden();
        $this->get('/admin/export/pdf/dashboard')->assertForbidden();
    }

    public function test_schema_cards_do_not_invent_zero_when_tables_exist(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $html = $this->get('/admin/home')->assertOk()->getContent();
        $this->assertNotFalse($html);
        if (Schema::hasTable('order_return_requests')) {
            $this->assertStringNotContainsString('Chưa triển khai trên production', (string) $html);
        } else {
            $this->assertStringContainsString('Chưa triển khai trên production', (string) $html);
        }
    }

    public function test_dashboard_queries_stay_aggregated(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(AdminDashboardService::class)->data($admin, '30d');
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertLessThan(90, count($queries));
        foreach ($queries as $query) {
            $sql = strtolower((string) $query['query']);
            $this->assertStringNotContainsString('select * from `orders`', $sql);
            $this->assertStringNotContainsString('select `id`, `created_at`, `status`, `total`', $sql);
        }
    }

    public function test_chart_js_is_modern_build(): void
    {
        $js = (string) file_get_contents(public_path('assets/admin/js/chart.min.js'));
        $this->assertStringContainsString('Chart.js v4.4.7', $js);
        $this->assertStringNotContainsString('1.0.1-beta.4', $js);
        $dash = (string) file_get_contents(public_path('assets/admin/js/admin-dashboard.js'));
        $this->assertStringContainsString("type: 'line'", $dash);
        $this->assertStringNotContainsString('.Line(', $dash);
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

        $this->fail('Missing KPI ' . $key);
    }

    private function localDate(string $modifier): string
    {
        return (new DateTimeImmutable($modifier, new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d');
    }

    private function localNow(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d H:i:s');
    }

    private function insertOrder(string $status, int $amount, string $local, string $name): int
    {
        $created = (new DateTimeImmutable($local, new DateTimeZone('Asia/Ho_Chi_Minh')))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s');
        $id = (int) DB::table('orders')->insertGetId([
            'status' => $status,
            'user_id' => null,
            'customer_name' => $name,
            'customer_email' => 'p2@example.test',
            'customer_phone' => '0900222333',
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
            'name' => 'P2 ' . Str::upper(Str::random(5)),
            'code' => 'P2' . Str::upper(Str::random(6)),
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
            'sku' => 'P2-' . Str::upper(Str::random(6)),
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

    /**
     * @param  array{product_id: int, variant_id: int}  $seed
     */
    private function insertItem(int $orderId, array $seed, int $qty, int $unitPrice, int $costPrice = 1000): int
    {
        return (int) DB::table('order_items')->insertGetId([
            'order_id' => $orderId,
            'product_id' => $seed['product_id'],
            'variant_id' => $seed['variant_id'],
            'product_name' => 'P2',
            'sku' => 'P2-' . $seed['variant_id'],
            'size_name' => 'M',
            'color_name' => 'Den',
            'qty' => $qty,
            'unit_price' => $unitPrice,
            'line_subtotal' => $qty * $unitPrice,
            'cost_price' => $costPrice,
        ]);
    }

    /**
     * @param  array{product_id: int, variant_id: int}  $seed
     */
    private function insertLayer(array $seed, int $qty, int $unitCost): int
    {
        $id = (int) DB::table('inventory_cost_layers')->insertGetId([
            'product_id' => $seed['product_id'],
            'variant_id' => $seed['variant_id'],
            'source_type' => 'receipt',
            'qty_initial' => $qty,
            'qty_remaining' => $qty,
            'unit_cost' => $unitCost,
            'received_at' => now(),
            'status' => 'open',
            'created_at' => now(),
        ]);
        $this->layerIds[] = $id;

        return $id;
    }
}
