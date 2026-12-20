<?php

namespace Tests\Feature\Order;

use App\Models\Admin;
use App\Models\OrderStatusHistory;
use App\Models\Transaction;
use App\Models\User;
use App\Support\LegacyPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class OrderWorkflowPhase2Test extends OrderTestCase
{
    private const ADMIN_PASSWORD = 'B8-Admin-Secret#1';

    public function test_valid_status_change_writes_history(): void
    {
        [$user, $orderId] = $this->placeCodOrder();
        $this->assertSame(1, $this->historyCount($orderId));
        $this->assertSame('pending', $this->latestHistory($orderId)->to_status);

        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $this->post('/admin/orders/accept/' . $orderId)
            ->assertRedirect(url('admin/orders/detail/' . $orderId));

        $this->assertSame('confirmed', Transaction::query()->find($orderId)->status);
        $this->assertSame(2, $this->historyCount($orderId));
        $row = $this->latestHistory($orderId);
        $this->assertSame('pending', $row->from_status);
        $this->assertSame('confirmed', $row->to_status);
        $this->assertSame('admin', $row->actor_type);
        $this->assertSame((int) $admin->id, (int) $row->actor_id);
        $this->assertNotNull($user);
    }

    public function test_unchanged_status_does_not_duplicate_history(): void
    {
        [, $orderId] = $this->placeCodOrder();
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $this->post('/admin/orders/accept/' . $orderId)->assertSessionHas('message_success');
        $count = $this->historyCount($orderId);

        $this->post('/admin/orders/accept/' . $orderId)
            ->assertSessionHas('message_fail', 'Chỉ có thể xác nhận đơn đang ở trạng thái chờ xử lý.');

        $this->assertSame('confirmed', Transaction::query()->find($orderId)->status);
        $this->assertSame($count, $this->historyCount($orderId));
    }

    public function test_invalid_transition_is_rejected_without_history(): void
    {
        [, $orderId] = $this->placeCodOrder();
        $admin = $this->makeAdmin(Admin::ROLE_MOD);
        $this->actingAs($admin, 'admin');
        $before = $this->historyCount($orderId);

        $this->post('/admin/orders/ship/' . $orderId)
            ->assertSessionHas('message_fail', 'Chỉ có thể giao hàng khi đơn đã được xác nhận.');
        $this->post('/admin/orders/complete/' . $orderId)
            ->assertSessionHas('message_fail', 'Đơn cần được xác nhận và chuyển giao trước khi hoàn thành.');

        $this->assertSame('pending', Transaction::query()->find($orderId)->status);
        $this->assertSame($before, $this->historyCount($orderId));
    }

    public function test_customer_can_view_own_order_timeline(): void
    {
        [$user, $orderId] = $this->placeCodOrder();
        $this->actingAs($user, 'web');

        $this->get('/user/order_detail/' . $orderId)
            ->assertOk()
            ->assertSee('Đơn hàng #' . $orderId)
            ->assertSee('Lịch sử trạng thái')
            ->assertSee('Chờ xử lý')
            ->assertSee('Bạn')
            ->assertDontSee('actor_id')
            ->assertDontSee('Admin');

        $this->post('/user/order_detail/' . $orderId)
            ->assertOk()
            ->assertSee('Đơn hàng #' . $orderId);
    }

    public function test_customer_cannot_view_another_users_order(): void
    {
        [, $orderId] = $this->placeCodOrder();
        $other = $this->makeUser();
        $this->actingAs($other, 'web');

        $this->get('/user/order_detail/' . $orderId)->assertNotFound();
        $this->post('/user/order_detail/' . $orderId)->assertNotFound();
        $this->getJson('/user/order_detail/' . $orderId)->assertNotFound();
    }

    public function test_panel_user_cannot_call_admin_order_endpoints(): void
    {
        [, $orderId] = $this->placeCodOrder();
        $this->actingAs($this->makeAdmin(Admin::ROLE_USER), 'admin');

        $this->post('/admin/orders/accept/' . $orderId)->assertRedirect(route('admin.home'));
        $this->post('/admin/orders/ship/' . $orderId)->assertRedirect(route('admin.home'));
        $this->post('/admin/orders/cancel/' . $orderId, ['reason' => 'nope'])->assertRedirect(route('admin.home'));

        $this->assertSame('pending', Transaction::query()->find($orderId)->status);
        $this->assertSame(1, $this->historyCount($orderId));
    }

    public function test_mod_can_manage_orders_in_current_scope(): void
    {
        [, $orderId] = $this->placeCodOrder();
        $mod = $this->makeAdmin(Admin::ROLE_MOD);
        $this->actingAs($mod, 'admin');

        $this->get('/admin/orders/detail/' . $orderId)->assertOk()->assertSee('Lịch sử trạng thái');
        $this->post('/admin/orders/accept/' . $orderId)->assertSessionHas('message_success');
        $this->post('/admin/orders/ship/' . $orderId)->assertSessionHas('message_success');
        $this->assertSame('packed', Transaction::query()->find($orderId)->status);
        $this->assertSame(3, $this->historyCount($orderId));

        $this->get('/admin/voucher')->assertRedirect(route('admin.home'));
    }

    public function test_customer_cannot_cancel_order_past_allowed_status(): void
    {
        [$user, $orderId] = $this->placeCodOrder();
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $this->post('/admin/orders/accept/' . $orderId);
        $this->post('/admin/orders/ship/' . $orderId);
        $this->assertSame('packed', Transaction::query()->find($orderId)->status);
        $history = $this->historyCount($orderId);

        $this->actingAs($user, 'web');
        $this->post('/thanh-toan/cancel/' . $orderId, ['reason' => 'muon huy'])
            ->assertRedirect(url('user'));

        $this->assertSame('packed', Transaction::query()->find($orderId)->status);
        $this->assertSame($history, $this->historyCount($orderId));
    }

    public function test_duplicate_cancel_does_not_restore_stock_twice(): void
    {
        [$user, $orderId, $variantId, $stockBefore] = $this->placeCodOrder(true);
        $this->actingAs($user, 'web');
        $this->post('/thanh-toan/cancel/' . $orderId, ['reason' => 'Đổi ý'])
            ->assertRedirect(url('user'));

        $this->assertSame('cancelled', Transaction::query()->find($orderId)->status);
        $this->assertSame($stockBefore, $this->variantStock($variantId));
        $inMoves = (int) DB::table('stock_movements')->where('reference_id', $orderId)->where('movement_type', 'in')->count();
        $history = $this->historyCount($orderId);
        $fifo = $this->fifoRemaining($variantId);

        $this->post('/thanh-toan/cancel/' . $orderId, ['reason' => 'lần 2'])
            ->assertRedirect(url('user'));

        $this->assertSame('cancelled', Transaction::query()->find($orderId)->status);
        $this->assertSame($stockBefore, $this->variantStock($variantId));
        $this->assertSame($inMoves, (int) DB::table('stock_movements')->where('reference_id', $orderId)->where('movement_type', 'in')->count());
        $this->assertSame($history, $this->historyCount($orderId));
        $this->assertSame($fifo, $this->fifoRemaining($variantId));
    }

    public function test_failed_status_update_does_not_write_history_alone(): void
    {
        [, $orderId] = $this->placeCodOrder();
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $this->post('/admin/orders/cancel/' . $orderId, ['reason' => 'admin huy']);
        $this->assertSame('cancelled', Transaction::query()->find($orderId)->status);
        $history = $this->historyCount($orderId);

        $this->post('/admin/orders/accept/' . $orderId)
            ->assertSessionHas('message_fail', 'Chỉ có thể xác nhận đơn đang ở trạng thái chờ xử lý.');

        $this->assertSame('cancelled', Transaction::query()->find($orderId)->status);
        $this->assertSame($history, $this->historyCount($orderId));
        $this->assertSame(0, OrderStatusHistory::query()->where('order_id', $orderId)->where('to_status', 'confirmed')->count());
    }

    public function test_cod_checkout_still_creates_pending_order(): void
    {
        [$user, $orderId] = $this->placeCodOrder();
        $order = Transaction::query()->find($orderId);
        $this->assertSame('pending', $order->status);
        $this->assertSame((int) $user->id, (int) $order->user_id);
        $this->assertSame('cod', (string) DB::table('payments')->where('order_id', $orderId)->value('method'));
        $this->get('/thanh-toan')->assertOk();
    }

    public function test_inventory_and_fifo_stay_consistent_after_cancel(): void
    {
        [$user, $orderId, $variantId, $stockBefore] = $this->placeCodOrder(true);
        $fifoBeforeCancel = $this->fifoRemaining($variantId);
        $this->assertSame($stockBefore - 1, $this->variantStock($variantId));

        $this->actingAs($user, 'web');
        $this->post('/thanh-toan/cancel/' . $orderId, ['reason' => 'FIFO check']);

        $this->assertSame($stockBefore, $this->variantStock($variantId));
        $this->assertSame($fifoBeforeCancel + 1, $this->fifoRemaining($variantId));
        $this->assertSame(
            $this->variantStock($variantId),
            $this->fifoRemaining($variantId)
        );
    }

    public function test_history_rows_cannot_be_updated_or_deleted(): void
    {
        [, $orderId] = $this->placeCodOrder();
        $row = OrderStatusHistory::query()->where('order_id', $orderId)->first();
        $this->assertNotNull($row);

        try {
            $row->note = 'sua';
            $row->save();
            $this->fail('History update should be blocked');
        } catch (RuntimeException $e) {
            $this->assertSame('Không được sửa lịch sử trạng thái đơn hàng.', $e->getMessage());
        }

        $fresh = OrderStatusHistory::query()->find($row->id);
        try {
            $fresh->delete();
            $this->fail('History delete should be blocked');
        } catch (RuntimeException $e) {
            $this->assertSame('Không được xóa lịch sử trạng thái đơn hàng.', $e->getMessage());
        }

        $this->assertSame(1, $this->historyCount($orderId));
    }

    public function test_legacy_order_without_history_is_not_backfilled(): void
    {
        $user = $this->makeUser();
        $orderId = (int) DB::table('orders')->insertGetId([
            'status' => 'confirmed',
            'user_id' => $user->id,
            'customer_name' => $user->name,
            'customer_email' => $user->email,
            'customer_phone' => '0900111222',
            'shipping_address' => 'Ha Noi',
            'note' => '',
            'subtotal' => 100000,
            'discount_amount' => 0,
            'shipping_fee' => 0,
            'total' => 100000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user, 'web');
        $this->get('/user/order_detail/' . $orderId)
            ->assertOk()
            ->assertSee('Chưa có lịch sử trạng thái cho đơn này.');
        $this->assertSame(0, $this->historyCount($orderId));
        $this->assertSame('confirmed', Transaction::query()->find($orderId)->status);
    }

    /**
     * @return array{0: User, 1: int, 2?: int, 3?: int}
     */
    private function placeCodOrder(bool $withStock = false): array
    {
        $user = $this->makeUser();
        $this->actingAs($user, 'web');
        $product = $this->standardProduct();
        $variantId = $this->variantId($product, 'Đen', 'S');
        $stockBefore = $this->variantStock($variantId);
        $this->addToCart($product, ['size' => 'S', 'color' => 'Đen', 'qty' => 1]);
        $this->post('/thanh-toan', $this->checkoutPayload($user))->assertRedirect();
        $orderId = $this->lastTransactionId($user);

        if ($withStock) {
            return [$user, $orderId, $variantId, $stockBefore];
        }

        return [$user, $orderId];
    }

    private function makeAdmin(int $level = Admin::ROLE_ADMIN): Admin
    {
        return Admin::query()->create([
            'name' => 'P2 Admin ' . $level,
            'email' => 'p2admin.' . Str::lower(Str::random(8)) . '@example.test',
            'password_hash' => LegacyPassword::hash(self::ADMIN_PASSWORD),
            'level' => $level,
        ]);
    }

    private function historyCount(int $orderId): int
    {
        return (int) DB::table('order_status_histories')->where('order_id', $orderId)->count();
    }

    private function latestHistory(int $orderId): object
    {
        return DB::table('order_status_histories')->where('order_id', $orderId)->orderByDesc('id')->first();
    }

    private function fifoRemaining(int $variantId): int
    {
        return (int) DB::table('inventory_cost_layers')->where('variant_id', $variantId)->sum('qty_remaining');
    }
}
