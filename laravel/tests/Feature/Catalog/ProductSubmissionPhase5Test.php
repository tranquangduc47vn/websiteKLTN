<?php

namespace Tests\Feature\Catalog;

use App\Models\Admin;
use App\Models\Product;
use App\Models\ProductSubmissionHistory;
use App\Models\ProductVariant;
use App\Services\Catalog\ProductSalePriceService;
use App\Services\Catalog\ProductSubmissionService;
use App\Services\Catalog\UnifiedProductPricingService;
use App\Services\ProductAdminService;
use App\Support\Catalog\ProductSalePriceStatus;
use App\Support\Catalog\ProductSubmissionGate;
use App\Support\Catalog\ProductSubmissionStatus;
use App\Support\LegacyPassword;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 5 — HTTP security, concurrency (sequential / SQLite), gate, pricing.
 * DB: SQLite :memory: per phpunit.xml (not production webshop).
 */
class ProductSubmissionPhase5Test extends TestCase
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
        $this->makeAdmin(Admin::ROLE_ADMIN);
    }

  public function test_mod_http_create_draft_submit_and_mass_assignment_ignored(): void
  {
      $mod = $this->makeAdmin(Admin::ROLE_MOD);
      $this->actingAs($mod, 'admin');

      // SQLite :memory: cấp id biến thể từ 1. Tạo biến thể sản phẩm khác trước
      // để payload variant[1] không trùng id biến thể vừa tạo của bản nháp.
      $foreignProductId = $this->insertProductRow((int) $mod->id, ProductSubmissionStatus::DRAFT);
      DB::table('product_variants')->insert([
          'product_id' => $foreignProductId,
          'sku' => 'P5FOREIGN',
          'color_name' => 'Đen',
          'size_name' => 'M',
          'cost_price' => 0,
          'sale_price' => 0,
          'stock' => 0,
          'min_stock' => 1,
          'status' => 'active',
      ]);

      $this->post(route('admin.product-submissions.store'), [
          'name' => 'Mod HTTP draft',
          'catalog_id' => 5,
          'content' => '<p>a</p>',
          'color' => ['Đen'],
          'size' => ['M'],
          'price' => '500000',
          'discount' => '50',
          'submission_status' => ProductSubmissionStatus::PUBLISHED,
          'sale_price_status' => ProductSalePriceStatus::APPROVED,
          'variant' => [1 => ['cost_price' => '999', 'sale_price' => '888']],
          'image' => UploadedFile::fake()->image('main.jpg'),
          'intent' => 'draft',
      ])->assertRedirect();

      $product = Product::query()->where('name', 'Mod HTTP draft')->firstOrFail();
      $this->assertSame(ProductSubmissionStatus::DRAFT, $product->submission_status);
      $this->assertSame(0, (int) $product->list_price);
      $variant = ProductVariant::query()->where('product_id', $product->id)->first();
      $this->assertNotNull($variant);
      $this->assertSame(0.0, (float) $variant->cost_price);
      $this->assertSame(0.0, (float) $variant->sale_price);
      $this->assertSame(0.0, (float) DB::table('product_variants')->where('product_id', $foreignProductId)->value('cost_price'));

      $this->post(route('admin.product-submissions.submit', $product->id))->assertRedirect();
      $product->refresh();
      $this->assertSame(ProductSubmissionStatus::PENDING, $product->submission_status);
  }

    public function test_mod_http_denied_review_pricing_publish_and_catalog_price(): void
    {
        $mod = $this->makeAdmin(Admin::ROLE_MOD);
        $other = $this->makeAdmin(Admin::ROLE_MOD);
        $pendingId = $this->insertProductRow((int) $other->id, ProductSubmissionStatus::PENDING);
        $approved = $this->seedApprovedSubmission((int) $other->id);

        $this->actingAs($mod, 'admin');
        $this->post(route('admin.product-submissions.review.approve', $pendingId))
            ->assertRedirect(route('admin.home'));
        $this->post(route('admin.product-submissions.pricing.approve-price', $approved->id))
            ->assertRedirect(route('admin.home'));
        $this->post(route('admin.product-submissions.pricing.publish', $approved->id))
            ->assertRedirect(route('admin.home'));
        $this->get(route('admin.product-submissions.pricing.index'))
            ->assertRedirect(route('admin.home'));

        $this->post(route('admin.product-submissions.pricing.save', $approved->id), [
            'price' => '300000',
            'discount' => '0',
        ])->assertRedirect(route('admin.home'));

        $this->post(url('admin/products/add'), [
            'name' => 'Hack catalog',
            'catalog_id' => 5,
            'price' => '100000',
        ])->assertForbidden();

        $draftId = $this->insertProductRow((int) $other->id, ProductSubmissionStatus::DRAFT);
        $this->get(route('admin.product-submissions.edit', $draftId))
            ->assertRedirect(route('admin.product-submissions.show', $draftId));
    }

    public function test_mod_update_with_spurious_price_fields_does_not_persist(): void
    {
        $mod = $this->makeAdmin(Admin::ROLE_MOD);
        $product = $this->submissions->createDraft([
            'name' => 'Patch me',
            'catalog_id' => 5,
            'content' => '<p>x</p>',
            'color' => ['Đen'],
            'size' => ['M'],
        ], UploadedFile::fake()->image('a.jpg'), [], (int) $mod->id);

        $this->actingAs($mod, 'admin');
        $this->post(route('admin.product-submissions.update', $product->id), [
            'name' => 'Patch me v2',
            'catalog_id' => 5,
            'content' => '<p>y</p>',
            'color' => ['Đen'],
            'size' => ['M'],
            'price' => '450000',
            'sale_price_status' => ProductSalePriceStatus::APPROVED,
            'submission_status' => ProductSubmissionStatus::PUBLISHED,
        ])->assertRedirect();

        $product->refresh();
        $this->assertSame(0, (int) $product->list_price);
        $this->assertSame(ProductSubmissionStatus::DRAFT, $product->submission_status);
    }

    public function test_admin_http_review_reject_and_pricing_publish_flow(): void
    {
        $mod = $this->makeAdmin(Admin::ROLE_MOD);
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $pending = $this->seedPendingWithVariant((int) $mod->id);
        $variant = ProductVariant::query()->where('product_id', $pending->id)->firstOrFail();

        $this->actingAs($admin, 'admin');
        $this->post(route('admin.product-submissions.review.reject', $pending->id), ['rejection_reason' => ''])
            ->assertSessionHasErrors('rejection_reason');
        $pending->refresh();
        $this->assertSame(ProductSubmissionStatus::PENDING, $pending->submission_status);

        $reject = $this->post(route('admin.product-submissions.review.reject', $pending->id), [
            'rejection_reason' => 'Thiếu mô tả',
        ]);
        $reject->assertRedirect(route('admin.product-submissions.review.show', $pending->id));
        $pending->refresh();
        $this->assertSame(ProductSubmissionStatus::REJECTED, $pending->submission_status);

        $submit = $this->submissions->submit($pending->fresh(), (int) $mod->id);
        $this->assertTrue($submit['ok']);
        $this->post(route('admin.product-submissions.review.approve', $pending->id))
            ->assertRedirect(route('admin.product-submissions.review.show', $pending->id));
        $pending->refresh();
        $this->assertSame(ProductSubmissionStatus::APPROVED, $pending->submission_status);
        $this->post(route('admin.product-submissions.pricing.publish', $pending->id))
            ->assertRedirect(route('admin.product-submissions.pricing.show', $pending->id));
        $pending->refresh();
        $this->assertSame(ProductSubmissionStatus::APPROVED, $pending->submission_status);

        $this->post(route('admin.product-submissions.pricing.save', $pending->id), [
            'price' => '250000',
            'discount' => '0',
            'variant' => [$variant->id => ['cost_price' => '100000', 'sale_price' => '0']],
        ])->assertRedirect();
        $this->salePrices->approve($pending->fresh(), (int) $admin->id);
        $this->post(route('admin.product-submissions.pricing.publish', $pending->id))
            ->assertRedirect(route('admin.product-submissions.pricing.show', $pending->id));
        $pending->refresh();
        $this->assertSame(ProductSubmissionStatus::PUBLISHED, $pending->submission_status);
    }

    public function test_admin_cannot_publish_when_sale_price_rejected(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $product = $this->seedApprovedSubmission(1);
        $variant = ProductVariant::query()->where('product_id', $product->id)->firstOrFail();
        app(ProductAdminService::class)->applyPricingOnly(
            $product,
            200000,
            0,
            [$variant->id => ['cost_price' => '80000', 'sale_price' => '0']],
            (int) $admin->id
        );
        $this->salePrices->reject($product->fresh(), (int) $admin->id, 'Giá quá cao');

        $product->refresh();
        $this->assertSame(ProductSalePriceStatus::PENDING_SETUP, $product->sale_price_status);

        $result = $this->submissions->publish($product, (int) $admin->id);
        $this->assertFalse($result['ok']);
    }

    public function test_published_product_price_change_requires_reapproval(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $product = $this->fullyPublishedProduct((int) $admin->id);

        app(ProductAdminService::class)->applyPricingOnly(
            $product,
            350000,
            0,
            [],
            (int) $admin->id
        );

        $product->refresh();
        $this->assertSame(ProductSalePriceStatus::PENDING_APPROVAL, $product->sale_price_status);
        $this->assertSame(250000.0, (float) $product->list_price);
    }

    public function test_unified_pricing_matches_service_on_db_models(): void
    {
        $pricing = app(UnifiedProductPricingService::class);
        $product = Product::query()->findOrFail($this->insertProductRow(1, ProductSubmissionStatus::PUBLISHED, 378000));
        $product->update(['discount_amount' => 75600, 'sale_price_status' => ProductSalePriceStatus::APPROVED]);
        $vid = (int) DB::table('product_variants')->insertGetId([
            'product_id' => $product->id,
            'sku' => 'U' . bin2hex(random_bytes(2)),
            'color_name' => '',
            'size_name' => 'M',
            'cost_price' => 100000,
            'sale_price' => 350000,
            'stock' => 2,
            'min_stock' => 1,
            'status' => 'active',
        ]);
        $variant = ProductVariant::query()->findOrFail($vid);

        $quote = $pricing->quote($product, $variant);
        $this->assertSame(280000.0, $quote['final_unit_price']);
        $this->assertTrue($quote['uses_variant_list']);

        $variant->update(['sale_price' => 0]);
        $quoteCommon = $pricing->quote($product->fresh(), $variant->fresh());
        $this->assertSame(302400.0, $quoteCommon['final_unit_price']);
        $this->assertFalse($quoteCommon['uses_variant_list']);
    }

    public function test_gate_off_includes_legacy_sellable_approved_draft(): void
    {
        config(['product_submission.gate_enabled' => false]);
        $published = $this->seedListedProduct(ProductSubmissionStatus::PUBLISHED, 200000, 5);
        $draft = $this->seedListedProduct(ProductSubmissionStatus::DRAFT, 300000, 5);
        $approved = $this->seedListedProduct(ProductSubmissionStatus::APPROVED, 400000, 5);

        $ids = ProductSubmissionGate::listingQuery()->pluck('id')->all();
        $this->assertContains($published, $ids);
        $this->assertContains($draft, $ids);
        $this->assertContains($approved, $ids);
    }

    public function test_gate_on_only_lists_published_sellable(): void
    {
        config(['product_submission.gate_enabled' => true]);
        $published = $this->seedListedProduct(ProductSubmissionStatus::PUBLISHED, 200000, 5);
        $draft = $this->seedListedProduct(ProductSubmissionStatus::DRAFT, 300000, 5);
        $pending = $this->seedListedProduct(ProductSubmissionStatus::PENDING, 310000, 5);
        $rejected = $this->seedListedProduct(ProductSubmissionStatus::REJECTED, 320000, 5);
        $approved = $this->seedListedProduct(ProductSubmissionStatus::APPROVED, 330000, 5);

        $ids = ProductSubmissionGate::listingQuery()->pluck('id')->all();
        $this->assertContains($published, $ids);
        foreach ([$draft, $pending, $rejected, $approved] as $hidden) {
            $this->assertNotContains($hidden, $ids);
        }

        $draftProduct = Product::query()->findOrFail($draft);
        $this->assertFalse(ProductSubmissionGate::passes($draftProduct));
        $pubProduct = Product::query()->findOrFail($published);
        $this->assertTrue(ProductSubmissionGate::passes($pubProduct));
    }

    public function test_concurrent_sequential_double_approve_one_history(): void
    {
        $admin1 = $this->makeAdmin(Admin::ROLE_ADMIN);
        $admin2 = $this->makeAdmin(Admin::ROLE_ADMIN);
        $product = $this->seedPendingWithVariant(1);

        $this->actingAs($admin1, 'admin');
        $this->post(route('admin.product-submissions.review.approve', $product->id));
        $this->post(route('admin.product-submissions.review.approve', $product->id))
            ->assertRedirect(route('admin.product-submissions.review.show', $product->id));

        $product->refresh();
        $this->assertSame(ProductSubmissionStatus::APPROVED, $product->submission_status);
        $approvedEvents = ProductSubmissionHistory::query()
            ->where('product_id', $product->id)
            ->where('event_type', ProductSubmissionHistory::EVENT_APPROVED)
            ->count();
        $this->assertSame(1, $approvedEvents);

        $second = $this->submissions->approveContent($product, (int) $admin2->id);
        $this->assertFalse($second['ok']);
    }

    public function test_concurrent_sequential_double_publish_one_history(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $product = $this->seedApprovedSubmission(1);
        $variant = ProductVariant::query()->where('product_id', $product->id)->firstOrFail();
        app(ProductAdminService::class)->applyPricingOnly($product, 200000, 0, [
            $variant->id => ['cost_price' => '50000', 'sale_price' => '0'],
        ], (int) $admin->id);
        $this->salePrices->approve($product->fresh(), (int) $admin->id);

        $this->actingAs($admin, 'admin');
        $this->post(route('admin.product-submissions.pricing.publish', $product->id));
        $this->post(route('admin.product-submissions.pricing.publish', $product->id));

        $pubCount = ProductSubmissionHistory::query()
            ->where('product_id', $product->id)
            ->where('event_type', ProductSubmissionHistory::EVENT_PUBLISHED)
            ->count();
        $this->assertSame(1, $pubCount);
    }

    public function test_concurrent_sequential_double_pricing_cost_history(): void
    {
        $admin1 = $this->makeAdmin(Admin::ROLE_ADMIN);
        $admin2 = $this->makeAdmin(Admin::ROLE_ADMIN);
        $product = $this->seedApprovedSubmission(1);
        $variant = ProductVariant::query()->where('product_id', $product->id)->firstOrFail();
        $svc = app(ProductAdminService::class);

        $svc->applyPricingOnly($product, 180000, 0, [
            $variant->id => ['cost_price' => '60000', 'sale_price' => '0'],
        ], (int) $admin1->id);
        $svc->applyPricingOnly($product->fresh(), 190000, 0, [
            $variant->id => ['cost_price' => '70000', 'sale_price' => '0'],
        ], (int) $admin2->id);

        $rows = DB::table('product_variant_cost_price_history')
            ->where('product_variant_id', $variant->id)
            ->orderBy('id')
            ->get();
        $this->assertCount(2, $rows);
        $this->assertEqualsWithDelta(0.0, (float) $rows[0]->old_cost_price, 0.01);
        $this->assertEqualsWithDelta(60000.0, (float) $rows[0]->new_cost_price, 0.01);
        $this->assertEqualsWithDelta(60000.0, (float) $rows[1]->old_cost_price, 0.01);
        $this->assertEqualsWithDelta(70000.0, (float) $rows[1]->new_cost_price, 0.01);
        $variant->refresh();
        $this->assertSame(70000.0, (float) $variant->cost_price);
    }

    private function fullyPublishedProduct(int $createdBy): Product
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $product = $this->seedApprovedSubmission($createdBy > 0 ? $createdBy : 1);
        $variant = ProductVariant::query()->where('product_id', $product->id)->firstOrFail();
        app(ProductAdminService::class)->applyPricingOnly($product, 250000, 0, [
            $variant->id => ['cost_price' => '90000', 'sale_price' => '0'],
        ], (int) $admin->id);
        $this->salePrices->approve($product->fresh(), (int) $admin->id);
        $this->submissions->publish($product->fresh(), (int) $admin->id);

        return $product->fresh();
    }

    private function seedPendingWithVariant(int $createdBy): Product
    {
        $id = $this->insertProductRow($createdBy, ProductSubmissionStatus::PENDING);
        DB::table('product_variants')->insert([
            'product_id' => $id,
            'sku' => 'P5' . bin2hex(random_bytes(2)),
            'color_name' => 'Đen',
            'size_name' => 'M',
            'cost_price' => 0,
            'sale_price' => 0,
            'stock' => 2,
            'min_stock' => 1,
            'status' => 'active',
        ]);

        return Product::query()->findOrFail($id);
    }

    private function seedListedProduct(string $status, float $price, int $stock): int
    {
        $id = $this->insertProductRow(1, $status, $price);
        DB::table('products')->where('id', $id)->update([
            'sale_price_status' => ProductSalePriceStatus::APPROVED,
        ]);
        DB::table('product_variants')->insert([
            'product_id' => $id,
            'sku' => 'L' . bin2hex(random_bytes(3)),
            'color_name' => '',
            'size_name' => 'M',
            'cost_price' => 50000,
            'sale_price' => 0,
            'stock' => $stock,
            'min_stock' => 1,
            'status' => 'active',
        ]);

        return $id;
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

    private function makeAdmin(int $level): Admin
    {
        return Admin::query()->create([
            'name' => 'T ' . Str::random(4),
            'email' => Str::lower(Str::random(8)) . '@example.test',
            'password_hash' => LegacyPassword::hash('secret'),
            'level' => $level,
        ]);
    }

    private function insertProductRow(int $createdBy, string $submissionStatus, float $listPrice = 0): int
    {
        $id = (int) DB::table('products')->insertGetId([
            'category_id' => 5,
            'name' => 'P5 ' . bin2hex(random_bytes(2)),
            'code' => 'P5' . bin2hex(random_bytes(3)),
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