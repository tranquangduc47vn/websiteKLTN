<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Transaction;
use App\Models\User;
use App\Support\LegacyPassword;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RbacHardeningTest extends AdminTestCase
{
    /** @var list<int> */
    private array $userIds = [];

    /** @var list<int> */
    private array $productIds = [];

    /** @var list<int> */
    private array $orderIds = [];

    protected function tearDown(): void
    {
        if ($this->orderIds !== []) {
            DB::table('stock_movements')->where('reference_type', 'order')->whereIn('reference_id', $this->orderIds)->delete();
            DB::table('order_items')->whereIn('order_id', $this->orderIds)->delete();
            DB::table('orders')->whereIn('id', $this->orderIds)->delete();
        }
        if ($this->productIds !== []) {
            DB::table('product_variants')->whereIn('product_id', $this->productIds)->delete();
            DB::table('products')->whereIn('id', $this->productIds)->delete();
        }
        if ($this->userIds !== []) {
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }
        parent::tearDown();
    }

    public function test_guest_is_redirected_from_sensitive_admin_routes(): void
    {
        foreach ($this->sensitiveGetUrls() as $url) {
            $this->get($url)->assertRedirect(route('admin.login'));
        }
        $this->post('/admin/users/del/1')->assertRedirect(route('admin.login'));
        $this->post('/admin/users/deldetail/1')->assertRedirect(route('admin.login'));
        $this->post('/admin/users/accept/1')->assertRedirect(route('admin.login'));
        $this->post('/admin/posts/add', ['title' => 'RBAC-guest', 'content' => 'x'])->assertRedirect(route('admin.login'));
        $this->assertFalse(Auth::guard('admin')->check());
    }

    public function test_user_cannot_open_users_or_cms_or_mutate_by_direct_request(): void
    {
        $buyer = $this->makeBuyer();
        $product = $this->makeProduct();
        $orderId = $this->makePendingOrder($buyer, $product);
        $lineId = (int) DB::table('order_items')->where('order_id', $orderId)->value('id');
        $stockBefore = (int) ProductVariant::query()->where('product_id', $product->id)->value('stock');
        $statusBefore = (string) Transaction::query()->find($orderId)->status;
        $sliderCount = (int) DB::table('sliders')->count();
        $newsCount = (int) DB::table('content_pages')->where('type', 'news')->count();

        $this->actingAs($this->makeAdmin(Admin::ROLE_USER), 'admin');

        foreach ($this->sensitiveGetUrls($buyer->id, $orderId) as $url) {
            $this->get($url . (str_contains($url, '?') ? '&' : '?') . 'level=0')
                ->assertRedirect(route('admin.home'))
                ->assertSessionHas('message_fail', 'Bạn không có quyền truy cập khu vực này!');
        }

        $this->post('/admin/users/del/' . $buyer->id)->assertRedirect(route('admin.home'));
        $this->post('/admin/users/accept/' . $orderId)->assertRedirect(route('admin.home'));
        $this->post('/admin/users/deldetail/' . $lineId)->assertRedirect(route('admin.home'));
        $this->post('/admin/orders/accept/' . $orderId)->assertRedirect(route('admin.home'));
        $this->post('/admin/orders/deldetail/' . $lineId)->assertRedirect(route('admin.home'));
        $this->post('/admin/posts/add', ['title' => 'RBAC-user-news', 'content' => '<p>x</p>'])
            ->assertRedirect(route('admin.home'));
        $this->post('/admin/slider/add', ['name' => 'RBAC-user-slider', 'link' => '/x'])
            ->assertRedirect(route('admin.home'));
        $this->post('/admin/pages/add', ['title' => 'RBAC-user-page', 'content' => '<p>x</p>'])
            ->assertRedirect(route('admin.home'));

        $this->assertNotNull(User::query()->find($buyer->id));
        $this->assertSame($statusBefore, (string) Transaction::query()->find($orderId)->status);
        $this->assertNotNull(DB::table('order_items')->where('id', $lineId)->first());
        $this->assertSame($stockBefore, (int) ProductVariant::query()->where('product_id', $product->id)->value('stock'));
        $this->assertSame($sliderCount, (int) DB::table('sliders')->count());
        $this->assertSame($newsCount, (int) DB::table('content_pages')->where('type', 'news')->count());
        $this->assertNull(DB::table('content_pages')->where('title', 'RBAC-user-news')->first());
        $this->assertNull(DB::table('sliders')->where('name', 'RBAC-user-slider')->first());
    }

    public function test_mod_can_manage_users_cms_and_orders_but_not_admin_only_areas(): void
    {
        $buyer = $this->makeBuyer();
        $product = $this->makeProduct();
        $orderId = $this->makePendingOrder($buyer, $product);

        $this->actingAs($this->makeAdmin(Admin::ROLE_MOD), 'admin');
        $this->get('/admin/users')->assertOk()->assertSee('Khách hàng');
        $this->get('/admin/users/view/' . $buyer->id)->assertOk()->assertSee($buyer->email);
        $this->get('/admin/posts')->assertOk();
        $this->get('/admin/slider')->assertOk();
        $this->get('/admin/pages')->assertOk();
        $this->get('/admin/store')->assertOk();
        $this->get('/admin/orders')->assertOk();
        $this->post('/admin/orders/accept/' . $orderId)->assertRedirect(url('admin/orders/detail/' . $orderId));
        $this->assertSame('confirmed', (string) Transaction::query()->find($orderId)->status);

        $this->get('/admin/voucher')->assertRedirect(route('admin.home'));
        $this->get('/admin/admin')->assertRedirect(route('admin.home'));
        $this->get('/admin/product-submissions/pricing')->assertRedirect(route('admin.home'));
        $this->post('/admin/inventory/adjust/1', [
            'variant_id' => 1,
            'new_qty' => 1,
            'note' => 'mod-nope',
        ])->assertRedirect(url('admin/inventory'));
    }

    public function test_admin_keeps_users_cms_and_order_access(): void
    {
        $buyer = $this->makeBuyer();
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $this->get('/admin/users')->assertOk()->assertSee('Khách hàng');
        $this->get('/admin/users/view/' . $buyer->id)->assertOk()->assertSee($buyer->email);
        $this->get('/admin/posts')->assertOk();
        $this->get('/admin/slider')->assertOk();
        $this->get('/admin/voucher')->assertOk();
        $this->get('/admin/admin')->assertOk();
        $this->get('/admin/orders')->assertOk();
    }

    public function test_user_can_still_open_dashboard_inventory_and_support_chat(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_USER), 'admin');
        $this->get('/admin')->assertOk();
        $this->get('/admin/inventory')->assertOk();
        $this->get('/admin/support-chat')->assertOk();
        $this->get('/admin/orders/pending_count')->assertRedirect(route('admin.home'));
    }

    /** @return list<string> */
    private function sensitiveGetUrls(int $buyerId = 1, int $orderId = 1): array
    {
        return [
            '/admin/users',
            '/admin/users/view/' . $buyerId,
            '/admin/users/order/' . $buyerId,
            '/admin/users/detail/' . $orderId,
            '/admin/posts',
            '/admin/news',
            '/admin/slider',
            '/admin/pages',
            '/admin/page',
            '/admin/store',
            '/admin/tuyendung',
            '/admin/hoptac',
            '/admin/vanchuyen',
            '/admin/orders',
            '/admin/voucher',
            '/admin/admin',
        ];
    }

    private function makeBuyer(): User
    {
        $user = User::query()->create([
            'name' => 'RBAC Buyer ' . Str::lower(Str::random(4)),
            'email' => 'rbacbuyer.' . Str::lower(Str::random(6)) . '@example.test',
            'password_hash' => LegacyPassword::hash('BuyerPass1'),
            'created_at' => now(),
        ]);
        $this->userIds[] = (int) $user->id;

        return $user;
    }

    private function makeProduct(): Product
    {
        $product = Product::query()->create([
            'category_id' => (int) DB::table('categories')->orderBy('id')->value('id'),
            'name' => 'RBAC Product ' . Str::lower(Str::random(5)),
            'content' => '',
            'list_price' => 100000,
            'discount_amount' => 0,
            'code' => 'RBAC' . strtoupper(Str::random(6)),
            'status' => 'active',
            'view_count' => 0,
            'sold_count' => 0,
            'rating_total' => 0,
            'rating_count' => 0,
        ]);
        ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'RBAC-' . $product->id . '-' . Str::lower(Str::random(4)),
            'color_name' => 'Đen',
            'size_name' => 'M',
            'cost_price' => 0,
            'stock' => 5,
            'min_stock' => 1,
            'status' => 'active',
        ]);
        $this->productIds[] = (int) $product->id;

        return $product;
    }

    private function makePendingOrder(User $buyer, Product $product): int
    {
        $id = (int) DB::table('orders')->insertGetId([
            'status' => 'pending',
            'user_id' => $buyer->id,
            'customer_name' => $buyer->name,
            'customer_email' => $buyer->email,
            'customer_phone' => '0900111222',
            'shipping_address' => 'Ha Noi',
            'note' => '',
            'subtotal' => 100000,
            'discount_amount' => 0,
            'shipping_fee' => 0,
            'total' => 100000,
            'voucher_code' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $variantId = (int) ProductVariant::query()->where('product_id', $product->id)->value('id');
        DB::table('order_items')->insert([
            'order_id' => $id,
            'product_id' => $product->id,
            'variant_id' => $variantId,
            'product_name' => $product->name,
            'sku' => 'RBAC-' . $variantId,
            'size_name' => 'M',
            'color_name' => 'Đen',
            'qty' => 1,
            'unit_price' => 100000,
            'line_subtotal' => 100000,
            'cost_price' => 0,
        ]);
        $this->orderIds[] = $id;

        return $id;
    }
}
