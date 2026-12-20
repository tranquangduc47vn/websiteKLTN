<?php

namespace Tests\Feature\Order;

use App\Models\Admin;
use App\Models\Transaction;
use App\Models\User;
use App\Services\OrderRefundCalculator;
use App\Support\LegacyPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\TestDatabaseGuard;

class CodRefundPhase72cTest extends OrderTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        TestDatabaseGuard::assertSafe($this->app);
        $actual = (string) DB::connection()->selectOne('select database() as name')->name;
        $this->assertSame('webshop_variant_checkout_e2e_test', $actual);
        $this->assertTrue(Schema::hasTable('order_refunds'));
        $this->assertTrue(Schema::hasColumn('order_return_request_items', 'qty_inspection_passed'));
    }

    public function test_percent_and_fixed_vouchers_allocate_exact_discount(): void
    {
        $percent = $this->completedVoucherOrder('percent', 10, 0);
        $fixed = $this->completedVoucherOrder('fixed', 20000, 0);
        $capped = $this->completedVoucherOrder('percent', 50, 15000);

        foreach ([$percent, $fixed, $capped] as $orderId) {
            $order = Transaction::query()->findOrFail($orderId);
            $result = app(OrderRefundCalculator::class)->allocateOrder($order);
            $this->assertTrue($result['ok'], $result['message']);
            $discount = 0;
            foreach ($result['lines'] as $line) {
                $this->assertLessThanOrEqual($line['line_subtotal_minor'], $line['discount_minor']);
                $discount += $line['discount_minor'];
            }
            $this->assertSame(app(OrderRefundCalculator::class)->toMinor((string) $order->discount_amount), $discount);
            $this->assertGreaterThan(0, (float) $order->discount_amount);
        }
    }

    public function test_refund_requires_inspection_passed_qty_and_cod_verification(): void
    {
        [$user, $orderId, $requestId] = $this->passedReturn(2, 2, 1);
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $mod = $this->makeAdmin(Admin::ROLE_MOD);

        $this->actingAs($mod, 'admin');
        $this->post('/admin/returns/' . $requestId . '/refund')->assertSessionHas('message_success');
        $refundId = (int) DB::table('order_refunds')->where('return_request_id', $requestId)->value('id');
        $this->assertSame('pending_verification', DB::table('order_refunds')->where('id', $refundId)->value('status'));
        $this->assertSame(1, (int) DB::table('order_refund_items')->where('refund_id', $refundId)->value('qty'));

        $this->post('/admin/orders/' . $orderId . '/cod-verify', ['verified_amount' => '1000'])
            ->assertSessionHas('message_fail', 'Chỉ Admin được xác minh tiền COD.');
        $this->post('/admin/refunds/' . $refundId . '/approve')
            ->assertSessionHas('message_fail', 'Chỉ Admin được duyệt hoàn tiền.');

        $this->actingAs($admin, 'admin');
        $this->post('/admin/refunds/' . $refundId . '/approve')
            ->assertSessionHas('message_fail', 'Không thể chuyển trạng thái hồ sơ hoàn tiền.');

        $total = (string) DB::table('orders')->where('id', $orderId)->value('total');
        $beforeReceived = DB::table('payments')->where('order_id', $orderId)->value('received_amount');
        $this->post('/admin/orders/' . $orderId . '/cod-verify', [
            'verified_amount' => $total,
            'note' => 'Da thu COD',
        ])->assertSessionHas('message_success');

        $this->assertSame('verified', DB::table('order_refunds')->where('id', $refundId)->value('status'));
        $this->assertSame($beforeReceived, DB::table('payments')->where('order_id', $orderId)->value('received_amount'));
        $this->assertNull(DB::table('payments')->where('order_id', $orderId)->value('received_amount'));

        $this->post('/admin/refunds/' . $refundId . '/approve')->assertSessionHas('message_success');
        $amount = (string) DB::table('order_refunds')->where('id', $refundId)->value('calculated_amount');
        $this->actingAs($mod, 'admin');
        $this->post('/admin/refunds/' . $refundId . '/confirm', [
            'refunded_amount' => $amount,
            'refund_method' => 'cash',
            'reference' => 'RF-MOD',
        ])->assertSessionHas('message_fail', 'Chỉ Admin được xác nhận hoàn tiền.');

        $snapshot = $this->inventorySnapshot($orderId);
        $this->actingAs($admin, 'admin');
        $this->post('/admin/refunds/' . $refundId . '/confirm', [
            'refunded_amount' => $amount,
            'refund_method' => 'cash',
            'reference' => 'RF-1',
            'note' => 'Da chuyen khoan tay',
        ])->assertSessionHas('message_success');

        $this->assertSame('refunded', DB::table('order_refunds')->where('id', $refundId)->value('status'));
        $this->assertSame($snapshot, $this->inventorySnapshot($orderId));
        $this->assertSame('completed', DB::table('orders')->where('id', $orderId)->value('status'));
        $this->assertNull(DB::table('payments')->where('order_id', $orderId)->value('received_amount'));

        $this->post('/admin/returns/' . $requestId . '/refund')
            ->assertSessionHas('message_fail', 'Yêu cầu này đã có hồ sơ hoàn tiền.');
        $this->post('/admin/refunds/' . $refundId . '/confirm', [
            'refunded_amount' => $amount,
            'refund_method' => 'cash',
            'reference' => 'RF-1',
        ])->assertSessionHas('message_fail', 'Hồ sơ chưa sẵn sàng để xác nhận hoàn tiền.');
        $this->assertSame(1, DB::table('order_refunds')->where('return_request_id', $requestId)->where('status', 'refunded')->count());

        $this->actingAs($user, 'web');
        $this->get('/user/returns/' . $requestId)->assertOk()->assertSee('Đã hoàn tiền');
    }

    public function test_second_refund_cannot_exceed_verified_cod_total(): void
    {
        [$user, $orderId, $firstRequest] = $this->passedReturn(1, 1, 1);
        $itemId = (int) DB::table('order_items')->where('order_id', $orderId)->value('id');

        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $this->post('/admin/returns/' . $firstRequest . '/refund')->assertSessionHas('message_success');
        $firstRefund = (int) DB::table('order_refunds')->where('return_request_id', $firstRequest)->value('id');

        $this->actingAs($user, 'web');
        $this->post('/user/returns', [
            'order_id' => $orderId,
            'reason' => 'Tra tiep',
            'qty' => [$itemId => 1],
        ]);

        $this->actingAs($admin, 'admin');
        $total = (string) DB::table('orders')->where('id', $orderId)->value('total');
        $this->post('/admin/orders/' . $orderId . '/cod-verify', ['verified_amount' => '1.00', 'note' => 'Thu it'])
            ->assertSessionHas('message_success');
        $this->post('/admin/refunds/' . $firstRefund . '/approve')->assertSessionHas('message_success');
        $amount = (string) DB::table('order_refunds')->where('id', $firstRefund)->value('calculated_amount');
        $this->assertGreaterThan(1, (float) $amount);
        $this->post('/admin/refunds/' . $firstRefund . '/confirm', [
            'refunded_amount' => $amount,
            'refund_method' => 'cash',
            'reference' => 'RF-CAP',
        ])->assertSessionHas('message_fail', 'Tổng hoàn tiền vượt số COD đã xác minh.');
        $this->assertSame('refund_pending', DB::table('order_refunds')->where('id', $firstRefund)->value('status'));
        $this->assertSame($total, (string) DB::table('orders')->where('id', $orderId)->value('total'));
    }

    public function test_non_cod_and_unpassed_return_cannot_open_refund(): void
    {
        [$user, $orderId, $itemId] = $this->completedOrder(1);
        $this->actingAs($user, 'web');
        $this->post('/user/returns', [
            'order_id' => $orderId,
            'reason' => 'Tra hang',
            'qty' => [$itemId => 1],
        ])->assertRedirect();
        $requestId = (int) DB::table('order_return_requests')->where('order_id', $orderId)->value('id');

        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $this->post('/admin/returns/' . $requestId . '/refund')
            ->assertSessionHas('message_fail', 'Chỉ yêu cầu kiểm tra đạt mới được lập hồ sơ hoàn tiền.');

        DB::table('payments')->where('order_id', $orderId)->update(['method' => 'bank_transfer']);
        $this->finishInspection($requestId, 1);
        $this->post('/admin/returns/' . $requestId . '/refund')
            ->assertSessionHas('message_fail', 'Chỉ hỗ trợ hoàn tiền đơn COD.');
        $this->assertSame(0, DB::table('order_refunds')->where('order_id', $orderId)->count());
    }

    public function test_partial_multi_item_refund_uses_allocated_net_price(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user, 'web');
        $first = $this->standardProduct();
        $second = $this->standardProduct();
        $this->addToCart($first, ['size' => 'S', 'color' => 'Đen', 'qty' => 2]);
        $this->addToCart($second, ['size' => 'S', 'color' => 'Đen', 'qty' => 1]);
        $voucher = $this->makeVoucher(['discount_type' => 'fixed', 'discount_value' => 10000, 'max_discount' => 0]);
        $this->post('/thanh-toan', $this->checkoutPayload($user, ['voucher_code' => $voucher->code]))->assertRedirect();
        $orderId = $this->lastTransactionId($user);

        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $this->post('/admin/orders/accept/' . $orderId)->assertSessionHas('message_success');
        $this->post('/admin/orders/complete/' . $orderId)->assertSessionHas('message_success');

        $items = DB::table('order_items')->where('order_id', $orderId)->orderBy('id')->get();
        $this->actingAs($user, 'web');
        $this->post('/user/returns', [
            'order_id' => $orderId,
            'reason' => 'Tra mot phan',
            'qty' => [
                (int) $items[0]->id => 1,
                (int) $items[1]->id => 1,
            ],
        ])->assertRedirect();
        $requestId = (int) DB::table('order_return_requests')->where('order_id', $orderId)->value('id');

        $this->actingAs($admin, 'admin');
        $this->post('/admin/returns/' . $requestId . '/transition', ['status' => 'accepted'])->assertSessionHas('message_success');
        $returnItems = DB::table('order_return_request_items')->where('return_request_id', $requestId)->get();
        $received = [];
        foreach ($returnItems as $row) {
            $received[(int) $row->id] = (int) $row->qty;
        }
        $this->post('/admin/returns/' . $requestId . '/transition', [
            'status' => 'received',
            'received' => $received,
        ])->assertSessionHas('message_success');
        $this->post('/admin/returns/' . $requestId . '/transition', ['status' => 'inspecting'])->assertSessionHas('message_success');
        $inspected = [];
        foreach ($returnItems as $row) {
            $inspected[(int) $row->id] = (int) $row->qty;
        }
        $this->post('/admin/returns/' . $requestId . '/transition', [
            'status' => 'inspection_passed',
            'inspected' => $inspected,
        ])->assertSessionHas('message_success');

        $this->post('/admin/returns/' . $requestId . '/refund')->assertSessionHas('message_success');
        $refundId = (int) DB::table('order_refunds')->where('return_request_id', $requestId)->value('id');
        $refundItems = DB::table('order_refund_items')->where('refund_id', $refundId)->get();
        $this->assertCount(2, $refundItems);

        $order = Transaction::query()->findOrFail($orderId);
        $allocation = app(OrderRefundCalculator::class)->allocateOrder($order);
        $expected = 0;
        $calculator = app(OrderRefundCalculator::class);
        foreach ($refundItems as $refundItem) {
            $line = $allocation['lines'][(int) $refundItem->order_item_id];
            $minor = $calculator->refundMinorForQty((int) $line['net_minor'], (int) $line['qty'], 0, (int) $refundItem->qty);
            $this->assertSame($calculator->fromMinor($minor), (string) $refundItem->refund_amount);
            $expected += $minor;
        }
        $this->assertSame($calculator->fromMinor($expected), (string) DB::table('order_refunds')->where('id', $refundId)->value('calculated_amount'));
        $this->assertSame(0, DB::table('order_shipments')->where('order_id', $orderId)->count());
    }

    public function test_inspection_does_not_assume_received_qty_passed(): void
    {
        [$user, $orderId, $itemId] = $this->completedOrder(2);
        $this->actingAs($user, 'web');
        $this->post('/user/returns', [
            'order_id' => $orderId,
            'reason' => 'Tra hang',
            'qty' => [$itemId => 2],
        ])->assertRedirect();
        $requestId = (int) DB::table('order_return_requests')->where('order_id', $orderId)->value('id');
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $this->post('/admin/returns/' . $requestId . '/transition', ['status' => 'accepted'])->assertSessionHas('message_success');
        $returnItemId = (int) DB::table('order_return_request_items')->where('return_request_id', $requestId)->value('id');
        $this->post('/admin/returns/' . $requestId . '/transition', [
            'status' => 'received',
            'received' => [$returnItemId => 2],
        ])->assertSessionHas('message_success');
        $this->post('/admin/returns/' . $requestId . '/transition', ['status' => 'inspecting'])->assertSessionHas('message_success');
        $this->post('/admin/returns/' . $requestId . '/transition', ['status' => 'inspection_passed'])
            ->assertSessionHas('message_fail', 'Phải ghi số lượng kiểm tra đạt cho từng dòng hàng.');
        $this->assertSame('inspecting', DB::table('order_return_requests')->where('id', $requestId)->value('status'));
        $this->assertNull(DB::table('order_return_request_items')->where('id', $returnItemId)->value('qty_inspection_passed'));
    }

    /**
     * @return array{0: User, 1: int, 2: int}
     */
    private function passedReturn(int $bought, int $received, int $passed): array
    {
        [$user, $orderId, $itemId] = $this->completedOrder($bought);
        $this->actingAs($user, 'web');
        $this->post('/user/returns', [
            'order_id' => $orderId,
            'reason' => 'Tra hang',
            'qty' => [$itemId => $bought],
        ])->assertRedirect();
        $requestId = (int) DB::table('order_return_requests')->where('order_id', $orderId)->value('id');
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $this->finishInspection($requestId, $received, $passed);

        return [$user, $orderId, $requestId];
    }

    private function finishInspection(int $requestId, int $received, ?int $passed = null): void
    {
        $this->post('/admin/returns/' . $requestId . '/transition', ['status' => 'accepted'])->assertSessionHas('message_success');
        $returnItemId = (int) DB::table('order_return_request_items')->where('return_request_id', $requestId)->value('id');
        $this->post('/admin/returns/' . $requestId . '/transition', [
            'status' => 'received',
            'received' => [$returnItemId => $received],
        ])->assertSessionHas('message_success');
        $this->post('/admin/returns/' . $requestId . '/transition', ['status' => 'inspecting'])->assertSessionHas('message_success');
        $this->post('/admin/returns/' . $requestId . '/transition', [
            'status' => 'inspection_passed',
            'inspected' => [$returnItemId => $passed ?? $received],
        ])->assertSessionHas('message_success');
    }

    /**
     * @return array{0: User, 1: int, 2: int}
     */
    private function completedOrder(int $qty): array
    {
        $user = $this->makeUser();
        $this->actingAs($user, 'web');
        $product = $this->standardProduct();
        $this->addToCart($product, ['size' => 'S', 'color' => 'Đen', 'qty' => $qty]);
        $this->post('/thanh-toan', $this->checkoutPayload($user))->assertRedirect();
        $orderId = $this->lastTransactionId($user);
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $this->post('/admin/orders/accept/' . $orderId)->assertSessionHas('message_success');
        $this->post('/admin/orders/complete/' . $orderId)->assertSessionHas('message_success');
        $itemId = (int) DB::table('order_items')->where('order_id', $orderId)->value('id');

        return [$user, $orderId, $itemId];
    }

    private function completedVoucherOrder(string $type, int $value, int $maxDiscount): int
    {
        $user = $this->makeUser();
        $this->actingAs($user, 'web');
        $first = $this->standardProduct();
        $second = $this->standardProduct();
        $this->addToCart($first, ['size' => 'S', 'color' => 'Đen', 'qty' => 1]);
        $this->addToCart($second, ['size' => 'M', 'color' => 'Đen', 'qty' => 1]);
        $voucher = $this->makeVoucher([
            'discount_type' => $type,
            'discount_value' => $value,
            'max_discount' => $maxDiscount,
        ]);
        $this->post('/thanh-toan', $this->checkoutPayload($user, ['voucher_code' => $voucher->code]))->assertRedirect();

        return $this->lastTransactionId($user);
    }

    private function makeAdmin(int $level): Admin
    {
        return Admin::query()->create([
            'name' => 'P72C Admin ' . $level,
            'email' => 'p72c.' . Str::lower(Str::random(8)) . '@example.test',
            'password_hash' => LegacyPassword::hash('B8-Admin-Secret#1'),
            'level' => $level,
        ]);
    }

    /**
     * @return array<string, int>
     */
    private function inventorySnapshot(int $orderId): array
    {
        $item = DB::table('order_items')->where('order_id', $orderId)->first();

        return [
            'stock' => (int) DB::table('product_variants')->where('id', $item->variant_id)->value('stock'),
            'movements' => (int) DB::table('stock_movements')->count(),
            'allocations' => (int) DB::table('order_item_cost_allocations')->where('order_item_id', $item->id)->count(),
        ];
    }
}
