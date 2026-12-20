<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Inventory\InventoryReconciliationService;
use App\Services\ProductAdminService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\SellableProductFixture;

class InventoryPhase3AdminTest extends AdminTestCase
{
    /** @var list<int> */
    private array $productIds = [];

    /** @var list<int> */
    private array $reconciliationIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable('inventory_reconciliations')) {
            $migration = require database_path('migrations/2026_12_20_190000_create_inventory_reconciliations_tables.php');
            $migration->up();
        }
    }

    protected function tearDown(): void
    {
        if ($this->reconciliationIds !== [] && Schema::hasTable('inventory_reconciliation_lines')) {
            DB::table('inventory_reconciliation_lines')->whereIn('reconciliation_id', $this->reconciliationIds)->delete();
            DB::table('inventory_reconciliations')->whereIn('id', $this->reconciliationIds)->delete();
        }
        if ($this->productIds !== []) {
            $variantIds = DB::table('product_variants')->whereIn('product_id', $this->productIds)->pluck('id');
            if (Schema::hasTable('inventory_cost_layers')) {
                DB::table('inventory_cost_layers')->whereIn('variant_id', $variantIds)->delete();
            }
            DB::table('stock_movements')->whereIn('variant_id', $variantIds)->delete();
            DB::table('product_variants')->whereIn('product_id', $this->productIds)->delete();
            DB::table('products')->whereIn('id', $this->productIds)->delete();
        }
        parent::tearDown();
    }

    public function test_low_stock_alert_shows_variant_qty_and_filters(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_USER), 'admin');
        $token = 'P3L' . Str::upper(Str::random(4));
        $product = $this->makeProduct($token);
        $low = $this->addVariant($product, $token . '-LOW', 2, 5, 'Đen', 'S');
        $out = $this->addVariant($product, $token . '-OUT', 0, 5, 'Đen', 'L');
        $ok = $this->addVariant($product, $token . '-OK', 20, 5, 'Trắng', 'M');
        $otherColor = $this->addVariant($product, $token . '-RED', 1, 5, 'Đỏ', 'S');

        $this->get('/admin/inventory/low-stock?sku=' . $token)
            ->assertOk()
            ->assertSee('Cảnh báo tồn kho theo biến thể')
            ->assertSee($token . '-LOW')
            ->assertSee($token . '-OUT')
            ->assertSee('Sắp hết')
            ->assertSee('Hết hàng')
            ->assertDontSee($token . '-OK');

        $this->get('/admin/inventory/low-stock?sku=' . $token . '&color=Do&size=S')
            ->assertOk()
            ->assertDontSee($token . '-LOW');

        $this->get('/admin/inventory/low-stock?sku=' . $token . '&color=' . urlencode('Đỏ') . '&size=S')
            ->assertOk()
            ->assertSee($token . '-RED')
            ->assertDontSee($token . '-LOW')
            ->assertSee('1');

        $this->assertSame(2, (int) $low->fresh()->stock);
        $this->assertSame(0, (int) $out->fresh()->stock);
        $this->assertSame(20, (int) $ok->fresh()->stock);
        $this->assertSame(1, (int) $otherColor->fresh()->stock);
    }

    public function test_user_cannot_adjust_or_reconcile_stock(): void
    {
        $user = $this->makeAdmin(Admin::ROLE_USER);
        $this->actingAs($user, 'admin');
        $product = $this->makeProduct('P3U' . Str::upper(Str::random(3)));
        $variant = $this->addVariant($product, 'P3U-' . Str::upper(Str::random(4)), 4, 5, 'Đen', 'M');

        $this->post('/admin/inventory/adjust/' . $variant->id, [
            'variant_id' => $variant->id,
            'new_qty' => 1,
            'note' => 'User khong duoc',
        ])->assertRedirect(url('admin/inventory'));
        $this->assertSame(4, (int) $variant->fresh()->stock);

        $this->get('/admin/inventory/reconciliation')
            ->assertRedirect(url('admin/inventory'))
            ->assertSessionHas('message_fail', 'Bạn không có quyền kiểm đếm hoặc đối soát tồn kho.');
        $this->post('/admin/inventory/reconciliation', [
            'variant_id' => [$variant->id],
            'counted_qty' => [1],
            'reason' => ['User count'],
        ])->assertRedirect(url('admin/inventory'));
        $this->assertSame(4, (int) $variant->fresh()->stock);
    }

    public function test_mod_can_count_but_cannot_approve_reconciliation(): void
    {
        $mod = $this->makeAdmin(Admin::ROLE_MOD);
        $this->actingAs($mod, 'admin');
        $product = $this->makeProduct('P3M' . Str::upper(Str::random(3)));
        $variant = $this->addVariant($product, 'P3M-' . Str::upper(Str::random(4)), 6, 5, 'Đen', 'M');

        $this->post('/admin/inventory/reconciliation', [
            'note' => 'Mod count',
            'variant_id' => [$variant->id],
            'counted_qty' => [4],
            'reason' => ['Thieu 2 khi kiem ke'],
        ])->assertRedirect();

        $sheetId = (int) DB::table('inventory_reconciliations')->where('counted_by', $mod->id)->orderByDesc('id')->value('id');
        $this->assertGreaterThan(0, $sheetId);
        $this->reconciliationIds[] = $sheetId;
        $this->assertSame(6, (int) $variant->fresh()->stock);

        $this->post('/admin/inventory/reconciliation/' . $sheetId . '/approve')
            ->assertRedirect(url('admin/inventory/reconciliation/' . $sheetId))
            ->assertSessionHas('message_fail', 'Chỉ Admin mới được phê duyệt điều chỉnh kho.');
        $this->assertSame(6, (int) $variant->fresh()->stock);
        $this->assertSame('pending', (string) DB::table('inventory_reconciliations')->where('id', $sheetId)->value('status'));
    }

    public function test_admin_approve_reconciliation_writes_movement_and_keeps_history(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $product = $this->makeProduct('P3A' . Str::upper(Str::random(3)));
        $variant = $this->addVariant($product, 'P3A-' . Str::upper(Str::random(4)), 6, 5, 'Đen', 'M');

        $service = app(InventoryReconciliationService::class);
        $recorded = $service->recordCount([
            ['variant_id' => (int) $variant->id, 'counted_qty' => 4, 'reason' => 'Lech kiem dem'],
        ], (int) $admin->id, 'Phase 3');
        $this->assertTrue($recorded['ok']);
        $sheetId = (int) $recorded['id'];
        $this->reconciliationIds[] = $sheetId;
        $this->assertSame(6, (int) $variant->fresh()->stock);

        $approved = $service->approve($sheetId, (int) $admin->id);
        $this->assertTrue($approved['ok'], $approved['message']);
        $this->assertSame(4, (int) $variant->fresh()->stock);

        $line = DB::table('inventory_reconciliation_lines')->where('reconciliation_id', $sheetId)->first();
        $this->assertNotNull($line);
        $this->assertSame(-2, (int) $line->variance);
        $this->assertNotNull($line->stock_movement_id);
        $movement = DB::table('stock_movements')->where('id', $line->stock_movement_id)->first();
        $this->assertNotNull($movement);
        $this->assertSame('adjust', $movement->movement_type);
        $this->assertSame((int) $admin->id, (int) $movement->created_by);

        $again = $service->approve($sheetId, (int) $admin->id);
        $this->assertFalse($again['ok']);
        $this->assertSame(4, (int) $variant->fresh()->stock);
        $this->assertSame(1, DB::table('inventory_reconciliations')->where('id', $sheetId)->count());
    }

    public function test_mod_and_warehouse_user_cannot_change_original_cost_price(): void
    {
        $product = $this->makeProduct('P3C' . Str::upper(Str::random(3)));
        $variant = $this->addVariant($product, 'P3C-' . Str::upper(Str::random(4)), 3, 5, 'Đen', 'M');
        $this->assertEquals(12000, (float) $variant->cost_price);

        $mod = $this->makeAdmin(Admin::ROLE_MOD);
        app(ProductAdminService::class)->applyPricingOnly(
            $product,
            100000,
            0,
            [$variant->id => ['cost_price' => '1', 'sale_price' => '0']],
            (int) $mod->id
        );
        $this->assertEquals(12000, (float) $variant->fresh()->cost_price);

        $user = $this->makeAdmin(Admin::ROLE_USER);
        app(ProductAdminService::class)->applyPricingOnly(
            $product->fresh(),
            100000,
            0,
            [$variant->id => ['cost_price' => '2', 'sale_price' => '0']],
            (int) $user->id
        );
        $this->assertEquals(12000, (float) $variant->fresh()->cost_price);

        $this->actingAs($mod, 'admin');
        $this->post('/admin/products/edit/' . $product->id, [
            'name' => $product->name,
            'catalog_id' => $product->category_id,
            'price' => '100000',
            'discount' => '0',
            'content' => 'x',
            'status' => '1',
            'color' => ['Đen'],
            'size' => ['M'],
            'variant' => [$variant->id => ['cost_price' => '3', 'status' => 1]],
        ])->assertRedirect();
        $this->assertEquals(12000, (float) $variant->fresh()->cost_price);
    }

    private function makeProduct(string $token): Product
    {
        $product = Product::query()->create(array_merge([
            'category_id' => (int) DB::table('categories')->orderBy('id')->value('id'),
            'name' => 'P3 Product ' . $token,
            'content' => '',
            'list_price' => 100000,
            'discount_amount' => 0,
            'code' => 'P3' . strtoupper(Str::random(6)),
            'status' => 'active',
            'view_count' => 0,
            'sold_count' => 0,
            'rating_total' => 0,
            'rating_count' => 0,
        ], SellableProductFixture::productAttributes()));
        $this->productIds[] = (int) $product->id;

        return $product;
    }

    private function addVariant(Product $product, string $sku, int $stock, int $min, string $color, string $size): ProductVariant
    {
        $fifo = Schema::hasTable('inventory_cost_layers');
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => $sku,
            'color_name' => $color,
            'size_name' => $size,
            'cost_price' => 12000,
            'stock' => $fifo ? 0 : $stock,
            'min_stock' => $min,
            'status' => 'active',
        ]);
        if ($fifo && $stock > 0) {
            app(\App\Services\InventoryService::class)->adjustStock((int) $variant->id, $stock, 'P3 inventory test seed', 0);
        }

        return $variant->fresh();
    }
}
