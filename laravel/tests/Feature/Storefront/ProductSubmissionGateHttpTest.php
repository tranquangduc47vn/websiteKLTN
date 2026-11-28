<?php

namespace Tests\Feature\Storefront;

use App\Models\Product;
use App\Services\Cart\CartActionResult;
use App\Services\CartSessionService;
use App\Support\Catalog\ProductSalePriceStatus;
use App\Support\Catalog\ProductSubmissionGate;
use App\Support\Catalog\ProductSubmissionStatus;
use App\Support\Storefront\Slug;
use App\Support\Storefront\Urls;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Tests\TestCase;

/**
 * Phase 6B — HTTP storefront khi ProductSubmissionGate OFF/ON (SQLite).
 */
class ProductSubmissionGateHttpTest extends TestCase
{
    private CartSessionService $cart;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->bootstrapSchema();
        foreach ([
            '2026_11_28_180000_add_product_submission_workflow.php',
            '2026_11_27_100000_add_sale_price_approval_and_import_snapshots.php',
        ] as $file) {
            $migration = require database_path('migrations/' . $file);
            $migration->up();
        }
        $this->cart = app(CartSessionService::class);
        $this->makeAdminStub();
    }

    public function test_gate_off_draft_sellable_product_detail_loads(): void
    {
        config(['product_submission.gate_enabled' => false]);
        $product = Product::query()->findOrFail($this->seedGateProduct(ProductSubmissionStatus::DRAFT));

        $this->assertTrue(ProductSubmissionGate::passes($product));
        $this->get(Urls::product($product))->assertOk();
    }

    public function test_gate_on_hides_non_published_from_listing_and_blocks_detail(): void
    {
        config(['product_submission.gate_enabled' => true]);
        $draft = Product::query()->findOrFail($this->seedGateProduct(ProductSubmissionStatus::DRAFT));
        $pending = Product::query()->findOrFail($this->seedGateProduct(ProductSubmissionStatus::PENDING));
        $rejected = Product::query()->findOrFail($this->seedGateProduct(ProductSubmissionStatus::REJECTED));
        $approved = Product::query()->findOrFail($this->seedGateProduct(ProductSubmissionStatus::APPROVED));
        $published = Product::query()->findOrFail($this->seedGateProduct(ProductSubmissionStatus::PUBLISHED));

        $ids = ProductSubmissionGate::listingQuery()->pluck('id')->all();
        $this->assertNotContains($draft->id, $ids);
        $this->assertNotContains($pending->id, $ids);
        $this->assertNotContains($rejected->id, $ids);
        $this->assertNotContains($approved->id, $ids);
        $this->assertContains($published->id, $ids);

        $this->get(Urls::product($draft))->assertRedirect(url('/'));
        $this->get(Urls::product($published))->assertOk();
    }

    public function test_gate_on_approved_without_approved_price_not_sellable_in_cart(): void
    {
        config(['product_submission.gate_enabled' => true]);
        $id = $this->seedGateProduct(ProductSubmissionStatus::PUBLISHED, ProductSalePriceStatus::PENDING_SETUP, 0, 0);
        $result = $this->cart->add(Session::driver(), $id, 1, 'M', 'Đen');
        $this->assertFalse($result->ok);
        $this->assertSame(CartActionResult::NOT_SELLABLE, $result->code);
    }

    public function test_gate_on_cart_rejects_unpublished_even_if_sellable(): void
    {
        config(['product_submission.gate_enabled' => true]);
        $id = $this->seedGateProduct(ProductSubmissionStatus::APPROVED);
        $result = $this->cart->add(Session::driver(), $id, 1, 'M', 'Đen');
        $this->assertFalse($result->ok);
        $this->assertSame(CartActionResult::NOT_SELLABLE, $result->code);
    }

    public function test_gate_on_published_sellable_adds_to_cart(): void
    {
        config(['product_submission.gate_enabled' => true]);
        $id = $this->seedGateProduct(ProductSubmissionStatus::PUBLISHED);
        $result = $this->cart->add(Session::driver(), $id, 1, 'M', 'Đen');
        $this->assertTrue($result->ok);
    }

    public function test_gate_on_sanitize_drops_unpublished_line(): void
    {
        config(['product_submission.gate_enabled' => true]);
        $published = $this->seedGateProduct(ProductSubmissionStatus::PUBLISHED);
        $draft = $this->seedGateProduct(ProductSubmissionStatus::DRAFT, name: 'Hidden draft');
        $session = Session::driver();
        $this->cart->add($session, $published, 1, 'M', 'Đen');
        $this->cart->persist($session, array_merge($this->cart->getSessionCart($session), [
            'stale' => [
                'rowid' => 'stale',
                'id' => $draft,
                'qty' => 1,
                'price' => 1000,
                'name' => 'Hidden draft',
                'subtotal' => 1000,
                'options' => ['size' => 'M', 'color' => 'Đen'],
            ],
        ]));
        config(['product_submission.gate_enabled' => true]);
        $out = $this->cart->sanitizeForCheckout($session);
        $this->assertCount(1, $out['cart']);
        $this->assertNotEmpty($out['removed']);
        $this->assertTrue($out['changed']);
    }

    public function test_legacy_product_view_id_route_respects_gate(): void
    {
        config(['product_submission.gate_enabled' => true]);
        $product = Product::query()->findOrFail($this->seedGateProduct(ProductSubmissionStatus::DRAFT));

        $this->get(Urls::product($product))->assertRedirect(url('/'));
    }

    private function seedGateProduct(
        string $submissionStatus,
        string $saleStatus = ProductSalePriceStatus::APPROVED,
        float $list = 350000,
        float $disc = 0,
        string $name = 'Gate HTTP product'
    ): int {
        $productId = DB::table('products')->insertGetId([
            'category_id' => 7,
            'name' => $name . ' ' . bin2hex(random_bytes(2)),
            'code' => 'GH' . bin2hex(random_bytes(3)),
            'content' => '',
            'list_price' => $list,
            'discount_amount' => $disc,
            'status' => Product::STATUS_ACTIVE,
            'sale_price_status' => $saleStatus,
            'submission_status' => $submissionStatus,
            'created_by' => 1,
            'view_count' => 0,
            'sold_count' => 0,
            'rating_total' => 0,
            'rating_count' => 0,
        ]);
        DB::table('product_images')->insert([
            'product_id' => $productId,
            'variant_id' => null,
            'path' => 'gate.jpg',
            'is_primary' => 1,
            'sort_order' => 0,
        ]);
        DB::table('product_variants')->insert([
            'product_id' => $productId,
            'sku' => 'G' . $productId,
            'color_name' => 'Đen',
            'size_name' => 'M',
            'cost_price' => 100000,
            'stock' => 5,
            'min_stock' => 1,
            'status' => 'active',
        ]);

        return $productId;
    }

    private function makeAdminStub(): void
    {
        DB::table('admins')->insertOrIgnore([
            'id' => 1,
            'name' => 'Stub',
            'email' => 'stub@example.test',
            'password_hash' => 'x',
            'level' => 0,
        ]);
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
        DB::table('categories')->insert(['id' => 7, 'parent_id' => 1, 'name' => 'Gate', 'sort_order' => 0]);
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
        Schema::create('product_images', function ($table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('variant_id')->nullable();
            $table->string('path')->default('');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_primary')->default(true);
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
        });
        Schema::create('product_reviews', function ($table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedTinyInteger('stars')->default(5);
            $table->unsignedTinyInteger('rating')->default(5);
            $table->text('content')->nullable();
            $table->string('status', 20)->default('approved');
        });
        Schema::create('users', function ($table) {
            $table->id();
            $table->string('email')->nullable();
            $table->string('password_hash')->nullable();
        });
        Schema::create('ai_settings', function ($table) {
            $table->id();
            $table->string('setting_key')->unique();
            $table->text('setting_value')->nullable();
            $table->dateTime('updated_at')->nullable();
        });
        Schema::create('order_items', function ($table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->default(0);
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('variant_id')->nullable();
            $table->unsignedInteger('qty')->default(1);
            $table->decimal('unit_price', 15, 2)->default(0);
            $table->decimal('cost_price', 15, 2)->default(0);
        });
    }
}