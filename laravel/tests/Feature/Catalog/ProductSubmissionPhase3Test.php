<?php

namespace Tests\Feature\Catalog;

use App\Models\Admin;
use App\Models\Product;
use App\Services\Catalog\ProductSubmissionService;
use App\Support\Catalog\ProductSubmissionGate;
use App\Support\Catalog\ProductSubmissionStatus;
use App\Support\LegacyPassword;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductSubmissionPhase3Test extends TestCase
{
    private ProductSubmissionService $submissions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        config(['product_submission.gate_enabled' => false]);
        $this->bootstrapSchema();
        $migration = require database_path('migrations/2026_11_28_180000_add_product_submission_workflow.php');
        $migration->up();
        Schema::create('admins', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password_hash');
            $table->unsignedTinyInteger('level')->default(0);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });
        $this->submissions = app(ProductSubmissionService::class);
    }

    public function test_mod_can_submit_without_price_fields(): void
    {
        $mod = $this->makeAdmin(Admin::ROLE_MOD);
        $product = $this->submissions->createDraft([
            'name' => 'Mod propose',
            'catalog_id' => 5,
            'content' => '<p>x</p>',
            'color' => ['Đen'],
            'size' => ['M'],
        ], UploadedFile::fake()->image('a.jpg'), [], (int) $mod->id);

        $this->assertSame(0, (int) $product->list_price);
        $this->assertSame((int) $mod->id, (int) $product->created_by);
        $result = $this->submissions->submit($product, (int) $mod->id);
        $this->assertTrue($result['ok']);
        $product->refresh();
        $this->assertSame(ProductSubmissionStatus::PENDING, $product->submission_status);
    }

    public function test_mod_cannot_access_review_routes(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_MOD), 'admin');
        $this->get(route('admin.product-submissions.review.index'))
            ->assertRedirect(route('admin.home'));
        $this->get(route('admin.product-submissions.index', ['queue' => 'review']))
            ->assertRedirect(route('admin.product-submissions.index'));
    }

    public function test_admin_approve_content_not_publish(): void
    {
        $mod = $this->makeAdmin(Admin::ROLE_MOD);
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $product = $this->seedPendingProduct((int) $mod->id);

        $this->actingAs($admin, 'admin');
        $this->post(route('admin.product-submissions.review.approve', $product->id))
            ->assertRedirect(route('admin.product-submissions.review.show', $product->id));

        $product->refresh();
        $this->assertSame(ProductSubmissionStatus::APPROVED, $product->submission_status);
        $this->assertNotSame(ProductSubmissionStatus::PUBLISHED, $product->submission_status);
        $this->assertSame(0, (int) $product->list_price);
    }

    public function test_reject_requires_reason(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $product = $this->seedPendingProduct(1);
        $this->actingAs($admin, 'admin');

        $this->post(route('admin.product-submissions.review.reject', $product->id), ['rejection_reason' => ''])
            ->assertSessionHasErrors('rejection_reason');

        $product->refresh();
        $this->assertSame(ProductSubmissionStatus::PENDING, $product->submission_status);
    }

    public function test_submitter_cannot_edit_other_product(): void
    {
        $a = $this->makeAdmin(Admin::ROLE_MOD);
        $b = $this->makeAdmin(Admin::ROLE_MOD);
        $product = $this->seedDraftProduct((int) $a->id);

        $this->actingAs($b, 'admin');
        $this->get(route('admin.product-submissions.edit', $product->id))
            ->assertRedirect(route('admin.product-submissions.show', $product->id));
    }

    public function test_gate_off_keeps_non_published_sellable_flag(): void
    {
        config(['product_submission.gate_enabled' => false]);
        $product = Product::query()->findOrFail($this->seedProductWithStatus(ProductSubmissionStatus::DRAFT, 300000));
        $this->assertTrue(ProductSubmissionGate::passes($product));
        $this->assertTrue($product->isSellable());
    }

    public function test_gate_on_hides_non_published_from_listing_query(): void
    {
        config(['product_submission.gate_enabled' => true]);
        $this->seedProductWithStatus(ProductSubmissionStatus::PUBLISHED, 400000, stock: 5);
        $draftId = $this->seedProductWithStatus(ProductSubmissionStatus::DRAFT, 500000, stock: 5);

        $ids = ProductSubmissionGate::listingQuery()->pluck('id')->all();
        $this->assertNotContains($draftId, $ids);
    }

    public function test_concurrent_approve_only_one_succeeds(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $product = $this->seedPendingProduct(1);
        $this->actingAs($admin, 'admin');

        $first = $this->submissions->approveContent($product, (int) $admin->id);
        $second = $this->submissions->approveContent($product->fresh(), (int) $admin->id);

        $this->assertTrue($first['ok']);
        $this->assertFalse($second['ok']);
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

    private function seedPendingProduct(int $createdBy): Product
    {
        $id = $this->insertProductRow($createdBy, ProductSubmissionStatus::PENDING);

        return Product::query()->findOrFail($id);
    }

    private function seedDraftProduct(int $createdBy): Product
    {
        $id = $this->insertProductRow($createdBy, ProductSubmissionStatus::DRAFT);

        return Product::query()->findOrFail($id);
    }

    private function seedProductWithStatus(string $status, float $price, int $stock = 0): int
    {
        $id = $this->insertProductRow(1, $status, $price);
        if ($stock > 0) {
            DB::table('product_variants')->insert([
                'product_id' => $id,
                'sku' => 'SK' . bin2hex(random_bytes(3)),
                'color_name' => '',
                'size_name' => 'M',
                'cost_price' => 0,
                'stock' => $stock,
                'min_stock' => 2,
                'status' => 'active',
            ]);
        }

        return $id;
    }

    private function insertProductRow(int $createdBy, string $submissionStatus, float $listPrice = 0): int
    {
        $id = (int) DB::table('products')->insertGetId([
            'category_id' => 5,
            'name' => 'P3 ' . bin2hex(random_bytes(2)),
            'code' => 'P3' . bin2hex(random_bytes(3)),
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
    }
}