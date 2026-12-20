<?php

namespace Tests\Feature\Order;

use App\Models\Admin;
use App\Models\OrderReturnStatusHistory;
use App\Models\User;
use App\Support\LegacyPassword;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\TestDatabaseGuard;

class ReturnInspectionPhase72bTest extends OrderTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        TestDatabaseGuard::assertSafe($this->app);
        $actual = (string) DB::connection()->selectOne('select database() as name')->name;
        $this->assertSame('webshop_variant_checkout_e2e_test', $actual);
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('order_return_requests'));
    }

    public function test_only_completed_owned_order_can_create_return(): void
    {
        [$user, $orderId, $itemId] = $this->completedOrder(2);

        $this->actingAs($user, 'web');
        $this->post('/user/returns', $this->payload($orderId, $itemId, 1))
            ->assertRedirect();

        $requestId = (int) DB::table('order_return_requests')->where('order_id', $orderId)->value('id');
        $this->assertGreaterThan(0, $requestId);
        $this->assertSame('pending', DB::table('order_return_requests')->where('id', $requestId)->value('status'));

        [$pendingUser, $pendingOrder] = $this->placeOrder(1);
        $pendingItem = (int) DB::table('order_items')->where('order_id', $pendingOrder)->value('id');
        $this->actingAs($pendingUser, 'web');
        $this->from('/user/returns/create/' . $pendingOrder)
            ->post('/user/returns', $this->payload($pendingOrder, $pendingItem, 1))
            ->assertSessionHas('message_fail', 'Chỉ đơn đã hoàn thành mới được yêu cầu trả hàng.');
        $this->assertSame(0, DB::table('order_return_requests')->where('order_id', $pendingOrder)->count());
    }

    public function test_customer_cannot_create_or_view_another_users_return(): void
    {
        [$owner, $orderId, $itemId] = $this->completedOrder(1);
        $this->actingAs($owner, 'web');
        $this->post('/user/returns', $this->payload($orderId, $itemId, 1))->assertRedirect();
        $requestId = (int) DB::table('order_return_requests')->where('order_id', $orderId)->value('id');

        $other = $this->makeUser();
        $this->actingAs($other, 'web');
        $this->get('/user/returns/create/' . $orderId)->assertRedirect(url('user/returns'));
        $this->post('/user/returns', $this->payload($orderId, $itemId, 1))
            ->assertSessionHas('message_fail', 'Không tìm thấy đơn hàng.');
        $this->get('/user/returns/' . $requestId)->assertNotFound();
        $this->post('/user/returns/' . $requestId . '/cancel')->assertSessionHas('message_fail');

        $this->assertSame(1, DB::table('order_return_requests')->where('order_id', $orderId)->count());
        $this->assertSame('pending', DB::table('order_return_requests')->where('id', $requestId)->value('status'));
    }

    public function test_return_quantity_cannot_exceed_remaining_purchased_quantity(): void
    {
        [$user, $orderId, $itemId] = $this->completedOrder(2);
        $this->actingAs($user, 'web');

        $this->post('/user/returns', $this->payload($orderId, $itemId, 3))
            ->assertSessionHas('message_fail', 'Số lượng trả vượt quá số lượng còn được yêu cầu.');
        $this->post('/user/returns', $this->payload($orderId, $itemId, 0))
            ->assertSessionHas('message_fail', 'Chọn ít nhất một sản phẩm và số lượng trả.');
        $this->assertSame(0, DB::table('order_return_requests')->where('order_id', $orderId)->count());

        $this->post('/user/returns', $this->payload($orderId, $itemId, 2))->assertRedirect();
        $this->post('/user/returns', $this->payload($orderId, $itemId, 1))
            ->assertSessionHas('message_fail', 'Số lượng trả vượt quá số lượng còn được yêu cầu.');
        $this->assertSame(1, DB::table('order_return_requests')->where('order_id', $orderId)->count());
    }

    public function test_second_request_cannot_exceed_quantity_reserved_by_first(): void
    {
        [$user, $orderId, $itemId] = $this->completedOrder(2);
        $this->actingAs($user, 'web');
        $this->post('/user/returns', $this->payload($orderId, $itemId, 2))->assertRedirect();
        $this->post('/user/returns', $this->payload($orderId, $itemId, 1))
            ->assertSessionHas('message_fail', 'Số lượng trả vượt quá số lượng còn được yêu cầu.');

        $this->assertSame(2, (int) DB::table('order_return_request_items')->where('order_item_id', $itemId)->sum('qty'));
    }

    public function test_rejected_cancelled_and_failed_release_reserved_quantity(): void
    {
        [$user, $orderId, $itemId] = $this->completedOrder(1);
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);

        $this->actingAs($user, 'web');
        $this->post('/user/returns', $this->payload($orderId, $itemId, 1))->assertRedirect();
        $first = (int) DB::table('order_return_requests')->where('order_id', $orderId)->value('id');
        $this->post('/user/returns/' . $first . '/cancel')->assertSessionHas('message_success');

        $this->post('/user/returns', $this->payload($orderId, $itemId, 1))->assertRedirect();
        $second = (int) DB::table('order_return_requests')->where('order_id', $orderId)->orderByDesc('id')->value('id');
        $this->actingAs($admin, 'admin');
        $this->post('/admin/returns/' . $second . '/transition', [
            'status' => 'rejected',
            'reject_reason' => 'Không đủ điều kiện',
        ])->assertSessionHas('message_success');

        $this->actingAs($user, 'web');
        $this->post('/user/returns', $this->payload($orderId, $itemId, 1))->assertRedirect();
        $third = (int) DB::table('order_return_requests')->where('order_id', $orderId)->orderByDesc('id')->value('id');
        $this->actingAs($admin, 'admin');
        $this->move($third, 'accepted');
        $this->receive($third);
        $this->move($third, 'inspecting');
        $this->move($third, 'inspection_failed', 'Không đạt');

        $this->actingAs($user, 'web');
        $this->post('/user/returns', $this->payload($orderId, $itemId, 1))->assertRedirect();
        $this->assertSame(4, DB::table('order_return_requests')->where('order_id', $orderId)->count());
        $this->assertSame('inspection_failed', DB::table('order_return_requests')->where('id', $third)->value('status'));
    }

    public function test_customer_cancel_only_from_pending_or_waiting(): void
    {
        [$user, $orderId, $itemId] = $this->completedOrder(1);
        $this->actingAs($user, 'web');
        $this->post('/user/returns', $this->payload($orderId, $itemId, 1))->assertRedirect();
        $requestId = (int) DB::table('order_return_requests')->where('order_id', $orderId)->value('id');

        $admin = $this->makeAdmin(Admin::ROLE_MOD);
        $this->actingAs($admin, 'admin');
        $this->move($requestId, 'accepted');

        $this->actingAs($user, 'web');
        $this->post('/user/returns/' . $requestId . '/cancel')
            ->assertSessionHas('message_fail', 'Chỉ hủy được yêu cầu đang chờ tiếp nhận hoặc chờ bổ sung thông tin.');
        $this->assertSame('accepted', DB::table('order_return_requests')->where('id', $requestId)->value('status'));

        $history = DB::table('order_return_status_histories')->where('return_request_id', $requestId)->orderByDesc('id')->first();
        $this->assertSame('accepted', $history->to_status);
        $this->assertSame('admin', $history->actor_type);
        $this->assertSame((int) $admin->id, (int) $history->actor_id);
        $this->assertNotNull($history->created_at);
    }

    public function test_customer_supplement_does_not_change_status(): void
    {
        [$user, $orderId, $itemId] = $this->completedOrder(1);
        $this->actingAs($user, 'web');
        $this->post('/user/returns', $this->payload($orderId, $itemId, 1))->assertRedirect();
        $requestId = (int) DB::table('order_return_requests')->where('order_id', $orderId)->value('id');

        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $this->move($requestId, 'waiting_for_customer', 'Cần thêm ảnh');

        $this->actingAs($user, 'web');
        $this->post('/user/returns/' . $requestId . '/supplement', ['body' => 'Đã gửi thêm mô tả'])
            ->assertSessionHas('message_success');

        $this->assertSame('waiting_for_customer', DB::table('order_return_requests')->where('id', $requestId)->value('status'));
        $this->assertSame(1, DB::table('order_return_supplements')->where('return_request_id', $requestId)->count());
        $supp = DB::table('order_return_supplements')->where('return_request_id', $requestId)->first();
        $this->assertSame((int) $user->id, (int) $supp->user_id);
        $this->assertNotNull($supp->created_at);

        $this->actingAs($this->makeAdmin(Admin::ROLE_MOD), 'admin');
        $this->move($requestId, 'accepted', 'Đã xem bổ sung');
        $this->assertSame('accepted', DB::table('order_return_requests')->where('id', $requestId)->value('status'));
    }

    public function test_admin_and_mod_can_process_but_warehouse_user_cannot(): void
    {
        [$user, $orderId, $itemId] = $this->completedOrder(1);
        $this->actingAs($user, 'web');
        $this->post('/user/returns', $this->payload($orderId, $itemId, 1))->assertRedirect();
        $requestId = (int) DB::table('order_return_requests')->where('order_id', $orderId)->value('id');

        $this->actingAs($this->makeAdmin(Admin::ROLE_USER), 'admin');
        $this->get('/admin/returns')->assertRedirect(route('admin.home'));
        $this->post('/admin/returns/' . $requestId . '/transition', ['status' => 'accepted'])
            ->assertRedirect(route('admin.home'));

        $mod = $this->makeAdmin(Admin::ROLE_MOD);
        $this->actingAs($mod, 'admin');
        $this->get('/admin/returns/' . $requestId)->assertOk()->assertSee('Chờ tiếp nhận');
        $this->move($requestId, 'accepted');

        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $this->receive($requestId);
        $this->assertSame('received', DB::table('order_return_requests')->where('id', $requestId)->value('status'));
        $this->assertSame('completed', DB::table('orders')->where('id', $orderId)->value('status'));
    }

    public function test_invalid_transition_and_missing_reject_reason_are_blocked(): void
    {
        [$user, $orderId, $itemId] = $this->completedOrder(1);
        $this->actingAs($user, 'web');
        $this->post('/user/returns', $this->payload($orderId, $itemId, 1))->assertRedirect();
        $requestId = (int) DB::table('order_return_requests')->where('order_id', $orderId)->value('id');

        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $this->post('/admin/returns/' . $requestId . '/transition', ['status' => 'inspecting'])
            ->assertSessionHas('message_fail', 'Không thể chuyển trạng thái yêu cầu trả hàng theo bước này.');
        $this->post('/admin/returns/' . $requestId . '/transition', ['status' => 'rejected'])
            ->assertSessionHas('message_fail', 'Vui lòng nhập lý do từ chối.');
        $this->assertSame('pending', DB::table('order_return_requests')->where('id', $requestId)->value('status'));
        $this->assertSame(1, DB::table('order_return_status_histories')->where('return_request_id', $requestId)->count());
    }

    public function test_inspection_failed_cannot_be_reopened_and_passed_flow_works(): void
    {
        [$user, $orderId, $itemId] = $this->completedOrder(1);
        $before = $this->inventorySnapshot($orderId);

        $this->actingAs($user, 'web');
        $this->post('/user/returns', $this->payload($orderId, $itemId, 1))->assertRedirect();
        $requestId = (int) DB::table('order_return_requests')->where('order_id', $orderId)->value('id');

        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $this->move($requestId, 'accepted');
        $this->receive($requestId);
        $this->move($requestId, 'inspecting');
        $this->move($requestId, 'inspection_passed', 'Đạt');
        $this->post('/admin/returns/' . $requestId . '/transition', ['status' => 'inspecting'])
            ->assertSessionHas('message_fail', 'Không thể chuyển trạng thái yêu cầu trả hàng theo bước này.');

        $this->assertSame($before, $this->inventorySnapshot($orderId));
        $this->assertCodUntouched($orderId);
        $this->assertSame('completed', DB::table('orders')->where('id', $orderId)->value('status'));
    }

    public function test_failed_inspection_cannot_move_again(): void
    {
        [$user, $orderId, $itemId] = $this->completedOrder(1);
        $this->actingAs($user, 'web');
        $this->post('/user/returns', $this->payload($orderId, $itemId, 1))->assertRedirect();
        $requestId = (int) DB::table('order_return_requests')->where('order_id', $orderId)->value('id');

        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $this->move($requestId, 'accepted');
        $this->receive($requestId);
        $this->move($requestId, 'inspecting');
        $this->move($requestId, 'inspection_failed', 'Rách');
        $this->post('/admin/returns/' . $requestId . '/transition', ['status' => 'inspecting'])
            ->assertSessionHas('message_fail', 'Không thể chuyển trạng thái yêu cầu trả hàng theo bước này.');
        $this->assertSame('inspection_failed', DB::table('order_return_requests')->where('id', $requestId)->value('status'));
    }

    public function test_evidence_upload_is_stored_and_invalid_file_is_ignored(): void
    {
        [$user, $orderId, $itemId] = $this->completedOrder(1);
        $this->actingAs($user, 'web');
        $this->post('/user/returns', $this->payload($orderId, $itemId, 1) + [
            'evidence' => [
                UploadedFile::fake()->image('proof.jpg'),
                UploadedFile::fake()->create('note.txt', 10, 'text/plain'),
            ],
        ])->assertRedirect();

        $requestId = (int) DB::table('order_return_requests')->where('order_id', $orderId)->value('id');
        $this->assertSame(1, DB::table('order_return_attachments')->where('return_request_id', $requestId)->count());
        $filename = (string) DB::table('order_return_attachments')->where('return_request_id', $requestId)->value('filename');
        $this->get('/user/returns/' . $requestId . '/file/' . $filename)->assertOk();

        $other = $this->makeUser();
        $this->actingAs($other, 'web');
        $this->get('/user/returns/' . $requestId . '/file/' . $filename)->assertNotFound();
    }

    public function test_return_history_cannot_be_changed_and_shipment_tracking_still_works(): void
    {
        [$user, $orderId, $itemId] = $this->completedOrder(1);
        $this->actingAs($user, 'web');
        $this->post('/user/returns', $this->payload($orderId, $itemId, 1))->assertRedirect();
        $requestId = (int) DB::table('order_return_requests')->where('order_id', $orderId)->value('id');

        $row = OrderReturnStatusHistory::query()->where('return_request_id', $requestId)->first();
        $this->assertNotNull($row);
        try {
            $row->note = 'sua';
            $row->save();
            $this->fail('Return history update should be blocked');
        } catch (RuntimeException $e) {
            $this->assertSame('Không được sửa lịch sử yêu cầu trả hàng.', $e->getMessage());
        }

        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $this->post('/admin/orders/shipment/' . $orderId, [
            'status' => 'awaiting_shipment',
            'note' => 'Van theo doi sau khi tra hang',
        ])->assertSessionHas('message_success');
        $this->assertSame('awaiting_shipment', DB::table('order_shipments')->where('order_id', $orderId)->value('status'));
        $this->assertSame('completed', DB::table('orders')->where('id', $orderId)->value('status'));
    }

    /**
     * @return array{0: User, 1: int, 2: int}
     */
    private function completedOrder(int $qty): array
    {
        [$user, $orderId] = $this->placeOrder($qty);
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $this->post('/admin/orders/accept/' . $orderId)->assertSessionHas('message_success');
        $this->post('/admin/orders/complete/' . $orderId)->assertSessionHas('message_success');
        $itemId = (int) DB::table('order_items')->where('order_id', $orderId)->value('id');

        return [$user, $orderId, $itemId];
    }

    /**
     * @return array{0: User, 1: int}
     */
    private function placeOrder(int $qty): array
    {
        $user = $this->makeUser();
        $this->actingAs($user, 'web');
        $product = $this->standardProduct();
        $this->addToCart($product, ['size' => 'S', 'color' => 'Đen', 'qty' => $qty]);
        $this->post('/thanh-toan', $this->checkoutPayload($user))->assertRedirect();

        return [$user, $this->lastTransactionId($user)];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(int $orderId, int $itemId, int $qty): array
    {
        return [
            'order_id' => $orderId,
            'reason' => 'Sản phẩm không vừa',
            'note' => 'Khách ghi chú',
            'qty' => [$itemId => $qty],
        ];
    }

    private function move(int $requestId, string $status, string $note = 'Xu ly'): void
    {
        $payload = [
            'status' => $status,
            'note' => $note,
        ];
        if (in_array($status, ['inspection_passed', 'inspection_failed'], true)) {
            $items = DB::table('order_return_request_items')->where('return_request_id', $requestId)->get();
            foreach ($items as $item) {
                $payload['inspected'][(int) $item->id] = $status === 'inspection_passed' ? (int) $item->qty_received : 0;
            }
        }
        $this->post('/admin/returns/' . $requestId . '/transition', $payload)->assertSessionHas('message_success');
    }

    private function receive(int $requestId): void
    {
        $itemId = (int) DB::table('order_return_request_items')->where('return_request_id', $requestId)->value('id');
        $qty = (int) DB::table('order_return_request_items')->where('id', $itemId)->value('qty');
        $this->post('/admin/returns/' . $requestId . '/transition', [
            'status' => 'received',
            'note' => 'Da nhan hang',
            'received' => [$itemId => $qty],
        ])->assertSessionHas('message_success');
    }

    private function makeAdmin(int $level): Admin
    {
        return Admin::query()->create([
            'name' => 'P72B Admin ' . $level,
            'email' => 'p72b.' . Str::lower(Str::random(8)) . '@example.test',
            'password_hash' => LegacyPassword::hash('B8-Admin-Secret#1'),
            'level' => $level,
        ]);
    }

    /**
     * @return array<string, int|string|null>
     */
    private function inventorySnapshot(int $orderId): array
    {
        $item = DB::table('order_items')->where('order_id', $orderId)->first();
        $variantId = (int) $item->variant_id;

        return [
            'stock' => (int) DB::table('product_variants')->where('id', $variantId)->value('stock'),
            'movements' => (int) DB::table('stock_movements')->count(),
            'allocations' => (int) DB::table('order_item_cost_allocations')->where('order_item_id', $item->id)->count(),
            'layers' => (int) DB::table('inventory_cost_layers')->where('variant_id', $variantId)->sum('qty_remaining'),
            'payment_status' => (string) DB::table('payments')->where('order_id', $orderId)->value('status'),
            'received' => DB::table('payments')->where('order_id', $orderId)->value('received_amount'),
        ];
    }

    private function assertCodUntouched(int $orderId): void
    {
        $payment = DB::table('payments')->where('order_id', $orderId)->first();
        $this->assertSame('cod', $payment->method);
        $this->assertSame('cod', $payment->status);
        $this->assertNull($payment->received_amount);
    }
}
