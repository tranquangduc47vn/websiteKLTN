<?php

namespace Tests\Feature\Catalog;

use App\Models\Admin;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Catalog\VariantCostPriceHistoryService;
use App\Services\ProductAdminService;
use App\Support\Catalog\ProductSalePriceStatus;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\Admin\AdminTestCase;

class ProductVariantCostPriceHistoryTest extends AdminTestCase
{
    private ProductAdminService $products;

    private VariantCostPriceHistoryService $history;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ensureHistoryTable();
        $this->ensureSalePriceColumns();
        $this->products = app(ProductAdminService::class);
        $this->history = app(VariantCostPriceHistoryService::class);
    }

    public function test_new_product_does_not_create_cost_history(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $seed = $this->seedProductWithVariant(300000);
        $variantId = $seed['variant_id'];

        $this->assertSame(0, DB::table('product_variant_cost_price_history')->where('product_variant_id', $variantId)->count());
        $this->assertNotContains($variantId, $this->history->variantIdsWithHistory([$variantId]));
        unset($admin);
    }

    public function test_cost_change_from_300k_to_320k_creates_one_row(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $seed = $this->seedProductWithVariant(300000);
        $product = $seed['product'];
        $variantId = $seed['variant_id'];

        $this->updateVariantCost($product, $variantId, '320000', (int) $admin->id);

        $rows = DB::table('product_variant_cost_price_history')
            ->where('product_variant_id', $variantId)
            ->get();
        $this->assertCount(1, $rows);
        $row = $rows->first();
        $this->assertEquals(300000.0, (float) $row->old_cost_price);
        $this->assertEquals(320000.0, (float) $row->new_cost_price);
        $this->assertSame((int) $admin->id, (int) $row->changed_by);
        $this->assertEquals(320000.0, (float) ProductVariant::query()->find($variantId)->cost_price);
    }

    public function test_save_without_cost_change_does_not_append_history(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $seed = $this->seedProductWithVariant(300000);
        $product = $seed['product'];
        $variantId = $seed['variant_id'];

        $this->updateVariantCost($product, $variantId, '320000', (int) $admin->id);
        $this->updateVariantCost($product, $variantId, '320000', (int) $admin->id, minStock: 2);

        $this->assertSame(1, DB::table('product_variant_cost_price_history')->where('product_variant_id', $variantId)->count());
    }

    public function test_multiple_cost_changes_preserve_newest_first_order(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $seed = $this->seedProductWithVariant(300000);
        $product = $seed['product'];
        $variantId = $seed['variant_id'];

        $this->updateVariantCost($product, $variantId, '320000', (int) $admin->id);
        $this->updateVariantCost($product, $variantId, '315000', (int) $admin->id);

        $listed = $this->history->listForVariant($variantId);
        $this->assertCount(2, $listed);
        $this->assertEquals(315000.0, (float) $listed->first()->new_cost_price);
        $this->assertEquals(320000.0, (float) $listed->last()->new_cost_price);
    }

    public function test_variant_without_history_not_in_icon_id_list(): void
    {
        $seed = $this->seedProductWithVariant(250000);
        $other = $this->seedProductWithVariant(100000);
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->updateVariantCost($seed['product'], $seed['variant_id'], '260000', (int) $admin->id);

        $ids = $this->history->variantIdsWithHistory([$seed['variant_id'], $other['variant_id']]);
        $this->assertContains((int) $seed['variant_id'], $ids);
        $this->assertNotContains((int) $other['variant_id'], $ids);
    }

    public function test_edit_form_shows_history_icon_only_for_variants_with_history(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $seed = $this->seedProductWithVariant(300000);
        $this->updateVariantCost($seed['product'], $seed['variant_id'], '310000', (int) $admin->id);

        $this->actingAs($admin, 'admin')
            ->get('/admin/products/edit/' . $seed['product']->id)
            ->assertOk()
            ->assertSee('rc-variant-cost-history-btn', false)
            ->assertSee('data-variant-id="' . $seed['variant_id'] . '"', false);
    }

    public function test_variant_cost_history_json_lists_correct_variant(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $seed = $this->seedProductWithVariant(300000);
        $this->updateVariantCost($seed['product'], $seed['variant_id'], '320000', (int) $admin->id);

        $this->actingAs($admin, 'admin')
            ->getJson('/admin/products/variant-cost-history/' . $seed['variant_id'])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('variant_id', (int) $seed['variant_id'])
            ->assertJsonPath('current_cost_price', 320000)
            ->assertJsonCount(1, 'entries')
            ->assertJsonPath('entries.0.old_cost_price', 300000)
            ->assertJsonPath('entries.0.new_cost_price', 320000)
            ->assertJsonPath('entries.0.is_current', true);
    }

    public function test_role_user_cannot_access_variant_cost_history_endpoint(): void
    {
        $user = $this->makeAdmin(Admin::ROLE_USER);
        $seed = $this->seedProductWithVariant(100000);

        $this->actingAs($user, 'admin')
            ->get('/admin/products/variant-cost-history/' . $seed['variant_id'])
            ->assertRedirect(route('admin.home'));
    }

    public function test_fifo_layer_unit_cost_unchanged_when_variant_default_cost_changes(): void
    {
        if (! Schema::hasTable('inventory_cost_layers')) {
            $this->markTestSkipped('inventory_cost_layers không có trên database kiểm thử.');
        }

        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $seed = $this->seedProductWithVariant(300000);
        $variantId = $seed['variant_id'];
        $productId = (int) $seed['product']->id;

        $layerId = DB::table('inventory_cost_layers')->insertGetId([
            'product_id' => $productId,
            'variant_id' => $variantId,
            'source_type' => 'receipt',
            'qty_initial' => 5,
            'qty_remaining' => 5,
            'unit_cost' => 300000,
            'received_at' => now(),
            'status' => 'open',
            'created_at' => now(),
        ]);

        $this->updateVariantCost($seed['product'], $variantId, '400000', (int) $admin->id);

        $this->assertEquals(400000.0, (float) ProductVariant::query()->find($variantId)->cost_price);
        $this->assertEquals(300000.0, (float) DB::table('inventory_cost_layers')->where('id', $layerId)->value('unit_cost'));
    }

    private function ensureHistoryTable(): void
    {
        if (Schema::hasTable('product_variant_cost_price_history')) {
            return;
        }
        $migration = require database_path('migrations/2026_11_28_140000_create_product_variant_cost_price_history.php');
        $migration->up();
    }

    private function ensureSalePriceColumns(): void
    {
        if (Schema::hasColumn('products', 'sale_price_status')) {
            return;
        }
        $migration = require database_path('migrations/2026_11_27_100000_add_sale_price_approval_and_import_snapshots.php');
        $migration->up();
    }

    /**
     * @return array{product: Product, variant_id: int}
     */
    private function seedProductWithVariant(float $cost): array
    {
        $categoryId = DB::table('categories')->value('id');
        if ($categoryId === null) {
            $categoryId = DB::table('categories')->insertGetId([
                'parent_id' => 1,
                'name' => 'Test cat ' . Str::random(4),
                'sort_order' => 0,
            ]);
        }

        $code = 'T' . Str::upper(Str::random(6));
        $productRow = [
            'category_id' => $categoryId,
            'name' => 'Variant cost hist ' . Str::random(4),
            'code' => $code,
            'content' => '',
            'list_price' => 500000,
            'discount_amount' => 0,
            'status' => Product::STATUS_ACTIVE,
            'view_count' => 0,
            'sold_count' => 0,
            'rating_total' => 0,
            'rating_count' => 0,
        ];
        if (Schema::hasColumn('products', 'sale_price_status')) {
            $productRow['sale_price_status'] = ProductSalePriceStatus::APPROVED;
        }
        $productId = DB::table('products')->insertGetId($productRow);

        $sku = 'TST-' . Str::upper(Str::random(8));
        $variantId = DB::table('product_variants')->insertGetId([
            'product_id' => $productId,
            'sku' => $sku,
            'color_name' => 'Đen',
            'size_name' => 'M-' . Str::random(3),
            'cost_price' => $cost,
            'stock' => 0,
            'min_stock' => 0,
            'status' => ProductVariant::STATUS_ACTIVE,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'product' => Product::query()->findOrFail($productId),
            'variant_id' => (int) $variantId,
        ];
    }

    private function updateVariantCost(Product $product, int $variantId, string $cost, int $adminId, int $minStock = 0): void
    {
        $variant = ProductVariant::query()->findOrFail($variantId);
        $input = [
            'name' => $product->name,
            'catalog_id' => $product->category_id,
            'content' => (string) ($product->content ?? ''),
            'status' => '1',
            'price_value' => (int) ($product->list_price ?: 500000),
            'discount' => '0',
            'color' => [$variant->color_name],
            'size' => [$variant->size_name],
            'product_image_main' => $product->image_link ?? '',
            'product_image_list' => json_encode($product->imageList()),
            'variant' => [
                $variantId => [
                    'cost_price' => $cost,
                    'min_stock' => $minStock,
                    'status' => '1',
                ],
            ],
        ];

        $placeholder = UploadedFile::fake()->image('x.jpg', 20, 20);
        $this->products->update($product->fresh(), $input, $placeholder, [], $adminId);
    }
}