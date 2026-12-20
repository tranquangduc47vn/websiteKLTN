<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\AiUsageLog;
use App\Services\Ai\AiCompletionService;
use App\Support\Ai\AiFeature;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;

class Phase5ReportsAiTest extends AdminTestCase
{
    private const KEY = 'phase5-ai-key-abcdefghijklmnop';

    /** @var list<int> */
    private array $orderIds = [];

    /** @var list<int> */
    private array $productIds = [];

    /** @var list<int> */
    private array $variantIds = [];

    /** @var list<int> */
    private array $layerIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        config(['ai.gemini_api_key' => self::KEY, 'ai.gemini_model' => 'gemini-phase5-test']);
    }

    protected function tearDown(): void
    {
        if ($this->orderIds !== []) {
            $itemIds = DB::table('order_items')->whereIn('order_id', $this->orderIds)->pluck('id');
            if (Schema::hasTable('order_item_cost_allocations') && $itemIds->isNotEmpty()) {
                DB::table('order_item_cost_allocations')->whereIn('order_item_id', $itemIds)->delete();
            }
            DB::table('payments')->whereIn('order_id', $this->orderIds)->delete();
            DB::table('order_items')->whereIn('order_id', $this->orderIds)->delete();
            DB::table('orders')->whereIn('id', $this->orderIds)->delete();
        }
        if ($this->layerIds !== [] && Schema::hasTable('inventory_cost_layers')) {
            DB::table('inventory_cost_layers')->whereIn('id', $this->layerIds)->delete();
        }
        if ($this->variantIds !== []) {
            DB::table('product_variants')->whereIn('id', $this->variantIds)->delete();
        }
        if ($this->productIds !== []) {
            DB::table('products')->whereIn('id', $this->productIds)->delete();
        }
        if (Schema::hasTable('ai_usage_logs')) {
            AiUsageLog::query()->where('model_id', 'like', 'gemini-phase5%')->delete();
        }
        parent::tearDown();
    }

    public function test_revenue_filters_by_saigon_date_range(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $day = $this->saigonDate('now');
        $before = $this->metric('/admin/report?date_from=' . $day . '&date_to=' . $day, 'data-revenue');
        $this->insertOrder('completed', 150000, $day . ' 08:00:00', 'P5-RANGE');
        $this->assertSame($before + 150000, $this->metric('/admin/report?date_from=' . $day . '&date_to=' . $day, 'data-revenue'));
    }

    public function test_cancelled_orders_are_excluded_from_revenue(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $day = $this->saigonDate('now');
        $url = '/admin/report?date_from=' . $day . '&date_to=' . $day;
        $before = $this->metric($url, 'data-revenue');
        $this->insertOrder('cancelled', 777000, $day . ' 09:00:00', 'P5-CANCEL');
        $this->assertSame($before, $this->metric($url, 'data-revenue'));
        $this->get($url)->assertSee('Đơn hủy không được cộng vào doanh thu');
    }

    public function test_order_join_does_not_double_count_revenue(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $day = $this->saigonDate('now');
        $url = '/admin/report?date_from=' . $day . '&date_to=' . $day;
        $beforeOrders = $this->metric($url, 'data-orders');
        $beforeRevenue = $this->metric($url, 'data-revenue');
        $seed = $this->seedCatalog();
        $orderId = $this->insertOrder('completed', 220000, $day . ' 10:00:00', 'P5-JOIN');
        $this->insertItem($orderId, $seed, 2, 110000);
        $this->insertItem($orderId, $seed, 1, 110000);
        DB::table('payments')->insert([
            'order_id' => $orderId,
            'method' => 'cod',
            'status' => 'cod',
            'received_amount' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame($beforeOrders + 1, $this->metric($url, 'data-orders'));
        $this->assertSame($beforeRevenue + 220000, $this->metric($url, 'data-revenue'));
    }

    public function test_product_report_counts_sales_by_variant(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $day = $this->saigonDate('now');
        $seed = $this->seedCatalog();
        $orderId = $this->insertOrder('completed', 90000, $day . ' 11:00:00', 'P5-VAR');
        $this->insertItem($orderId, $seed, 3, 30000);

        $html = $this->get('/admin/report?date_from=' . $day . '&date_to=' . $day)->assertOk()->getContent();
        $this->assertNotFalse($html);
        $this->assertMatchesRegularExpression('/data-variant-sold="' . $seed['variant_id'] . '">3</', (string) $html);
    }

    public function test_cogs_comes_from_fifo_allocation(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $day = $this->saigonDate('now');
        $url = '/admin/report?date_from=' . $day . '&date_to=' . $day;
        $before = $this->metric($url, 'data-cogs');
        $seed = $this->seedCatalog();
        $orderId = $this->insertOrder('completed', 80000, $day . ' 12:00:00', 'P5-COGS');
        $itemId = $this->insertItem($orderId, $seed, 2, 40000, 9999);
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

        $this->assertSame($before + 25000, $this->metric($url, 'data-cogs'));
        $this->get($url)->assertDontSee('data-cogs="' . ($before + 19998) . '"', false);
    }

    public function test_inventory_value_uses_remaining_layers(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $before = $this->metric('/admin/report', 'data-inventory-value');
        $seed = $this->seedCatalog();
        $this->insertLayer($seed, 4, 11000);
        $this->assertSame($before + 44000, $this->metric('/admin/report', 'data-inventory-value'));
    }

    public function test_report_does_not_present_gross_profit_as_net_profit(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $this->get('/admin/report')
            ->assertOk()
            ->assertSee('Lợi nhuận gộp')
            ->assertSee('Đây không phải lợi nhuận ròng')
            ->assertSee('chưa tính được lợi nhuận ròng');
    }

    public function test_export_matches_on_screen_revenue(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $day = $this->saigonDate('now');
        $this->insertOrder('completed', 135790, $day . ' 13:00:00', 'P5-EXPORT');
        $revenue = $this->metric('/admin/report?type=day', 'data-revenue');
        $excel = $this->get('/admin/export/excel/revenue?type=day&scope=all')->assertOk();
        $sheet = $this->sheet($excel->getContent());
        $found = false;
        foreach ($sheet->toArray() as $row) {
            foreach ($row as $cell) {
                if ((float) $cell === (float) $revenue) {
                    $found = true;
                }
            }
        }
        $this->assertTrue($found);
    }

    public function test_user_cannot_open_admin_reports(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_USER), 'admin');
        $this->get('/admin/report')->assertRedirect('/admin');
        $this->get('/admin/export/excel/revenue')->assertForbidden();
    }

    public function test_invalid_date_filter_is_rejected(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $this->get('/admin/report?date_from=2026-13-40')->assertStatus(422);
        $this->get('/admin/export/excel/revenue?date_from=not-a-date')->assertStatus(422);
        $this->get('/admin/report?date_from=2026-12-21&date_to=2026-12-01')->assertStatus(422);
    }

    public function test_ai_generates_product_description_draft(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => '<h2>Áo</h2><p>Mô tả nháp.</p>']]]]],
            ], 200),
        ]);
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $response = $this->postJson('/admin/products/ai-description', ['name' => 'Áo Phase 5'])->assertOk()->json();
        $this->assertTrue($response['ok']);
        $this->assertStringContainsString('Mô tả nháp', (string) $response['html']);
    }

    public function test_ai_timeout_does_not_change_existing_product_content(): void
    {
        Http::fake(function () {
            throw new ConnectionException('timeout');
        });
        $seed = $this->seedCatalog('Nội dung công khai cũ');
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $this->postJson('/admin/products/ai-description', [
            'product_id' => $seed['product_id'],
            'name' => 'Áo timeout',
        ])->assertStatus(422)->assertJson(['ok' => false]);
        $this->assertSame('Nội dung công khai cũ', (string) DB::table('products')->where('id', $seed['product_id'])->value('content'));
    }

    public function test_api_key_is_not_returned_in_ai_response(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => '<p>OK</p>']]]]],
            ], 200),
        ]);
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $json = $this->postJson('/admin/products/ai-description', ['name' => 'Áo key'])->assertOk()->getContent();
        $this->assertStringNotContainsString(self::KEY, (string) $json);
        $page = $this->get('/admin/ai-models')->assertOk()->getContent();
        $this->assertStringNotContainsString(self::KEY, (string) $page);
    }

    public function test_api_key_is_not_written_to_logs(): void
    {
        Log::spy();
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'bad key ' . self::KEY]], 401),
        ]);
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $this->postJson('/admin/products/ai-description', ['name' => 'Áo log'])->assertStatus(422);
        Log::shouldNotHaveReceived('warning', function ($message, $context = []) {
            return str_contains(json_encode([$message, $context]), self::KEY);
        });
        if (Schema::hasTable('ai_usage_logs')) {
            $encoded = json_encode(AiUsageLog::query()->latest('id')->limit(5)->get()->toArray());
            $this->assertStringNotContainsString(self::KEY, (string) $encoded);
        }
    }

    public function test_user_cannot_call_admin_ai_endpoint(): void
    {
        Http::fake();
        $this->actingAs($this->makeAdmin(Admin::ROLE_USER), 'admin');
        $this->postJson('/admin/products/ai-description', ['name' => 'Áo user'])->assertRedirect('/admin');
        $this->postJson('/admin/ai-models/discover', ['provider' => 'gemini', 'api_key' => self::KEY])->assertRedirect('/admin');
        Http::assertNothingSent();
    }

    public function test_token_usage_is_recorded_from_provider_metadata(): void
    {
        if (! Schema::hasTable('ai_usage_logs')) {
            Artisan::call('migrate', ['--path' => 'database/migrations/2026_11_28_120000_create_ai_usage_logs_table.php', '--force' => true]);
        }
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'hello']]]]],
                'usageMetadata' => [
                    'promptTokenCount' => 11,
                    'candidatesTokenCount' => 13,
                    'totalTokenCount' => 24,
                ],
            ], 200),
        ]);
        app(AiCompletionService::class)->complete(AiFeature::CHAT, [
            ['role' => 'user', 'content' => 'Hi'],
        ]);
        $log = AiUsageLog::query()->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame(11, $log->input_tokens);
        $this->assertSame(13, $log->output_tokens);
        $this->assertSame(24, $log->total_tokens);
        $this->assertStringNotContainsString(self::KEY, json_encode($log->toArray()));
    }

    public function test_missing_model_is_handled_safely(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'not found']], 404),
        ]);
        $seed = $this->seedCatalog('Giữ nguyên mô tả');
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $this->postJson('/admin/products/ai-description', [
            'product_id' => $seed['product_id'],
            'name' => 'Áo model lỗi',
        ])->assertStatus(422)->assertJson(['ok' => false]);
        $this->assertSame('Giữ nguyên mô tả', (string) DB::table('products')->where('id', $seed['product_id'])->value('content'));
    }

    public function test_ai_does_not_overwrite_published_content_without_confirmation(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => '<p>Nội dung AI mới</p>']]]]],
            ], 200),
        ]);
        $seed = $this->seedCatalog('Mô tả đang công khai');
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $this->postJson('/admin/products/ai-description', [
            'product_id' => $seed['product_id'],
            'name' => 'Áo công khai',
        ])->assertOk()->assertJson(['ok' => true]);
        $this->assertSame('Mô tả đang công khai', (string) DB::table('products')->where('id', $seed['product_id'])->value('content'));
    }

    private function saigonDate(string $modifier): string
    {
        return (new DateTimeImmutable($modifier, new DateTimeZone('Asia/Saigon')))->format('Y-m-d');
    }

    private function metric(string $url, string $attr): int
    {
        $html = $this->get($url)->assertOk()->getContent();
        $this->assertNotFalse($html);
        preg_match('/' . preg_quote($attr, '/') . '="(\d+)"/', (string) $html, $match);
        $this->assertArrayHasKey(1, $match);

        return (int) $match[1];
    }

    /**
     * @return array{product_id: int, variant_id: int}
     */
    private function seedCatalog(string $content = ''): array
    {
        $categoryId = (int) DB::table('categories')->orderBy('id')->value('id');
        $productId = (int) DB::table('products')->insertGetId([
            'category_id' => $categoryId,
            'name' => 'P5 ' . Str::upper(Str::random(5)),
            'code' => 'P5' . Str::upper(Str::random(6)),
            'content' => $content,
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
            'sku' => 'P5-' . Str::upper(Str::random(6)),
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

    private function insertOrder(string $status, int $amount, string $saigonLocal, string $name): int
    {
        $created = (new DateTimeImmutable($saigonLocal, new DateTimeZone('Asia/Saigon')))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s');
        $id = (int) DB::table('orders')->insertGetId([
            'status' => $status,
            'user_id' => null,
            'customer_name' => $name,
            'customer_email' => 'p5@example.test',
            'customer_phone' => '0900151500',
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
     * @param  array{product_id: int, variant_id: int}  $seed
     */
    private function insertItem(int $orderId, array $seed, int $qty, int $unitPrice, int $costPrice = 1000): int
    {
        return (int) DB::table('order_items')->insertGetId([
            'order_id' => $orderId,
            'product_id' => $seed['product_id'],
            'variant_id' => $seed['variant_id'],
            'product_name' => 'P5',
            'sku' => 'P5-' . $seed['variant_id'],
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

    private function sheet(string $bytes): \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet
    {
        $path = storage_path('framework/testing/phase5-export.xlsx');
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }
        file_put_contents($path, $bytes);
        try {
            return IOFactory::load($path)->getActiveSheet();
        } finally {
            @unlink($path);
        }
    }
}
