<?php

namespace Tests\Feature\Catalog;

use App\Models\Admin;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Catalog\ProductSalePriceService;
use App\Services\Catalog\ProductSubmissionService;
use App\Services\ProductAdminService;
use App\Support\Catalog\ProductSalePriceStatus;
use App\Support\Catalog\ProductSubmissionStatus;
use App\Support\LegacyPassword;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductSubmissionPhase4Test extends TestCase
{
    private ProductSubmissionService $submissions;

    private ProductSalePriceService $salePrices;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        config(['product_submission.gate_enabled' => false]);
        $this->bootstrapSchema();
        foreach ([
            '2026_11_28_180000_add_product_submission_workflow.php',
            '2026_11_27_100000_add_sale_price_approval_and_import_snapshots.php',
            '2026_11_28_140000_create_product_variant_cost_price_history.php',
            '2026_11_28_160000_add_sale_price_to_product_variants.php',
        ] as $file) {
            $migration = require database_path('migrations/' . $file);
            $migration->up();
        }
        $this->submissions = app(ProductSubmissionService::class);
        $this->salePrices = app(ProductSalePriceService::class);
    }

    public function test_mod_denied_pricing_and_publish_endpoints(): void
    {
        $mod = $this->makeAdmin(Admin::ROLE_MOD);
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $product = $this->seedApprovedSubmission((int) $mod->id);

        $this->actingAs($mod, 'admin');
        $this->get(route('admin.product-submissions.pricing.index'))
            ->assertRedirect(route('admin.home'));
        $this->post(route('admin.product-submissions.pricing.save', $product->id), [
            'price' => '100000',
            'discount' => '0',
        ])->assertRedirect(route('admin.home'));
        $this->post(route('admin.product-submissions.pricing.publish', $product->id))
            ->assertRedirect(route('admin.home'));

        $this->actingAs($admin, 'admin');
        $this->get(route('admin.product-submissions.pricing.index'))->assertOk();
    }

    public function test_mod_denied_catalog_write_and_classic_approve_price(): void
    {
        $mod = $this->makeAdmin(Admin::ROLE_MOD);
        $product = $this->seedLegacyCatalogProduct();

        $this->actingAs($mod, 'admin');
        $this->get(url('admin/products/add'))
            ->assertRedirect(route('admin.product-submissions.index'));
        $this->post(url('admin/products/add'), [
            'name' => 'Hack',
            'catalog_id' => 5,
            'price' => '99999',
        ])->assertForbidden();
        $this->post(url('admin/products/approve-price/' . $product->id))
            ->assertRedirect(url('admin/products'));
    }

    public function test_admin_pricing_flow_approve_price_and_publish(): void
    {
        $mod = $this->makeAdmin(Admin::ROLE_MOD);
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $product = $this->seedApprovedSubmission((int) $mod->id);
        $variant = ProductVariant::query()->where('product_id', $product->id)->firstOrFail();

        $this->actingAs($admin, 'admin');
        $this->post(route('admin.product-submissions.pricing.save', $product->id), [
            'price' => '200000',
            'discount' => '10',
            'variant' => [
                $variant->id => ['cost_price' => '120000', 'sale_price' => '0'],
            ],
        ])->assertRedirect(route('admin.product-submissions.pricing.show', $product->id));

        $product->refresh();
        $this->assertSame(ProductSalePriceStatus::PENDING_APPROVAL, $product->sale_price_status);

        $approve = $this->salePrices->approve($product, (int) $admin->id);
        $this->assertTrue($approve['ok']);
        $product->refresh();
        $this->assertSame(ProductSalePriceStatus::APPROVED, $product->sale_price_status);
        $this->assertTrue($this->submissions->canPublish($product));

        $pub = $this->submissions->publish($product, (int) $admin->id);
        $this->assertTrue($pub['ok']);
        $product->refresh();
        $this->assertSame(ProductSubmissionStatus::PUBLISHED, $product->submission_status);
    }

    public function test_admin_cannot_publish_without_approved_sale_price(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $product = $this->seedApprovedSubmission(1);
        ProductVariant::query()->where('product_id', $product->id)->update(['cost_price' => 50000]);

        $this->actingAs($admin, 'admin');
        $result = $this->submissions->publish($product->fresh(), (int) $admin->id);
        $this->assertFalse($result['ok']);
        $this->post(route('admin.product-submissions.pricing.publish', $product->id))
            ->assertRedirect(route('admin.product-submissions.pricing.show', $product->id));
    }

    public function test_admin_cannot_open_pricing_for_pending_content(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $mod = $this->makeAdmin(Admin::ROLE_MOD);
        $id = $this->insertProductRow((int) $mod->id, ProductSubmissionStatus::PENDING);

        $this->actingAs($admin, 'admin');
        $this->get(route('admin.product-submissions.pricing.show', $id))
            ->assertRedirect(route('admin.product-submissions.pricing.index'));
    }

    public function test_cost_price_history_not_duplicated_when_unchanged(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $product = $this->seedApprovedSubmission(1);
        $variant = ProductVariant::query()->where('product_id', $product->id)->firstOrFail();
        $svc = app(ProductAdminService::class);

        $svc->applyPricingOnly($product, 150000, 0, [
            $variant->id => ['cost_price' => '80000', 'sale_price' => '0'],
        ], (int) $admin->id);
        $count = (int) DB::table('product_variant_cost_price_history')->where('product_variant_id', $variant->id)->count();
        $this->assertSame(1, $count);

        $svc->applyPricingOnly($product->fresh(), 150000, 0, [
            $variant->id => ['cost_price' => '80000', 'sale_price' => '0'],
        ], (int) $admin->id);
        $count2 = (int) DB::table('product_variant_cost_price_history')->where('product_variant_id', $variant->id)->count();
        $this->assertSame(1, $count2);
    }

    public function test_pricing_save_rolls_back_when_sale_price_invalid(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $product = $this->seedApprovedSubmission(1);
        $variant = ProductVariant::query()->where('product_id', $product->id)->firstOrFail();
        $variant->update(['cost_price' => 10000]);
        $oldCost = (float) $variant->cost_price;

        $svc = app(ProductAdminService::class);
        $result = $svc->applyPricingOnly($product, 0, 0, [
            $variant->id => ['cost_price' => '25000', 'sale_price' => '0'],
        ], (int) $admin->id);

        $this->assertTrue($result['ok']);
        $variant->refresh();
        $this->assertSame(25000.0, (float) $variant->cost_price);

        $product->update(['sale_price_status' => ProductSalePriceStatus::APPROVED, 'list_price' => 100000, 'discount_amount' => 0]);
        $variant->update(['cost_price' => $oldCost]);
        DB::table('product_variant_cost_price_history')->where('product_variant_id', $variant->id)->delete();

        $bad = $svc->applyPricingOnly($product->fresh(), -1, 0, [
            $variant->id => ['cost_price' => '99000', 'sale_price' => '0'],
        ], (int) $admin->id);
        $this->assertFalse($bad['ok']);
        $variant->refresh();
        $this->assertSame($oldCost, (float) $variant->cost_price);
        $this->assertSame(0, (int) DB::table('product_variant_cost_price_history')->where('product_variant_id', $variant->id)->count());
    }

    private function makeAdmin(int $level): Admin
    {
        return Admin::query()->create([
            'name' => 'T ' . Str::random(4),
            'email' => Str::lower(Str::random(8)) . '@example.test',
            'password_hash' => LegacyPassword::hash('secret'),
            'level' => $level,
        ]);
    }

    private function seedApprovedSubmission(int $createdBy): Product
    {
        $id = $this->insertProductRow($createdBy, ProductSubmissionStatus::APPROVED);
        DB::table('product_variants')->insert([
            'product_id' => $id,
            'sku' => 'SK' . bin2hex(random_bytes(3)),
            'color_name' => 'Đen',
            'size_name' => 'M',
            'cost_price' => 0,
            'sale_price' => 0,
            'stock' => 3,
            'min_stock' => 2,
            'status' => 'active',
        ]);
        DB::table('products')->where('id', $id)->update([
            'reviewed_at' => now(),
            'sale_price_status' => ProductSalePriceStatus::PENDING_SETUP,
        ]);

        return Product::query()->findOrFail($id);
    }

    private function seedLegacyCatalogProduct(): Product
    {
        $id = $this->insertProductRow(1, ProductSubmissionStatus::PUBLISHED, 150000);
        DB::table('products')->where('id', $id)->update([
            'sale_price_status' => ProductSalePriceStatus::APPROVED,
        ]);

        return Product::query()->findOrFail($id);
    }

    private function insertProductRow(int $createdBy, string $submissionStatus, float $listPrice = 0): int
    {
        $id = (int) DB::table('products')->insertGetId([
            'category_id' => 5,
            'name' => 'P4 ' . bin2hex(random_bytes(2)),
            'code' => 'P4' . bin2hex(random_bytes(3)),
            'content' => '',
            'list_price' => $listPrice,
            'discount_amount' => 0,
            'status' => Product::STATUS_ACTIVE,
            'submission_status' => $submissionStatus,
            'created_by' => $createdBy,
            'view_count' => 0,
            'sold_count' => 0,
            'rating_total' => 0,
            'rating_count' => 0,
        ]);
        DB::table('product_images')->insert([
            'product_id' => $id,
            'variant_id' => null,
            'path' => 'test.jpg',
            'is_primary' => 1,
            'sort_order' => 0,
        ]);

        return $id;
    }

    private function bootstrapSchema(): void
    {
        Schema::dropAllTables();
        Schema::create('categories', function ($table) {
            $table->id();
            $table->unsignedBigInteger('parent_id')->default(1);
            $table->string('name');
            $table->integer('sort_order')->default(0);
        });
        DB::table('categories')->insert(['id' => 5, 'parent_id' => 1, 'name' => 'Cat', 'sort_order' => 0]);
        Schema::create('admins', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password_hash');
            $table->unsignedTinyInteger('level')->default(0);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });
        Schema::create('products', function ($table) {
            $table->id();
            $table->unsignedBigInteger('category_id');
            $table->string('name');
            $table->string('code');
            $table->text('content')->nullable();
            $table->decimal('list_price', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->string('status', 20)->default('active');
            $table->unsignedInteger('view_count')->default(0);
            $table->unsignedInteger('sold_count')->default(0);
            $table->integer('rating_total')->default(0);
            $table->unsignedInteger('rating_count')->default(0);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });
        Schema::create('product_variants', function ($table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->string('sku')->unique();
            $table->string('color_name')->default('');
            $table->string('size_name')->default('');
            $table->decimal('cost_price', 15, 2)->default(0);
            $table->unsignedInteger('stock')->default(0);
            $table->unsignedInteger('min_stock')->default(5);
            $table->string('status', 20)->default('active');
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });
        Schema::create('product_images', function ($table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('variant_id')->nullable();
            $table->string('path');
            $table->unsignedTinyInteger('is_primary')->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->dateTime('created_at')->nullable();
        });
        Schema::create('order_items', function ($table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('variant_id')->nullable();
            $table->unsignedInteger('qty')->default(1);
            $table->decimal('unit_price', 15, 2)->default(0);
            $table->decimal('cost_price', 15, 2)->default(0);
        });
        Schema::create('orders', function ($table) {
            $table->id();
            $table->string('status', 32)->default('pending');
        });
    }
}