<?php

namespace Tests\Feature\Order;

use App\Models\Admin;
use App\Models\OrderShipmentHistory;
use App\Models\Transaction;
use App\Models\User;
use App\Support\LegacyPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\TestDatabaseGuard;

class ShipmentTrackingPhase72aTest extends OrderTestCase
{
    private const ADMIN_PASSWORD = 'B8-Admin-Secret#1';

    protected function setUp(): void
    {
        parent::setUp();
        TestDatabaseGuard::assertSafe($this->app);
        $actual = (string) DB::connection()->selectOne('select database() as name')->name;
        $this->assertSame('webshop_variant_checkout_e2e_test', $actual);
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('order_shipments'));
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('order_shipment_histories'));
    }

    public function test_valid_shipment_transitions_write_history_actor_and_time(): void
    {
        [$user, $orderId] = $this->confirmedOrder();
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');

        $this->post('/admin/orders/shipment/' . $orderId, [
            'status' => 'awaiting_shipment',
            'carrier_name' => 'Noi bo',
            'tracking_code' => 'NB-1001',
            'note' => 'Tao van don noi bo',
        ])->assertRedirect(url('admin/orders/detail/' . $orderId))
            ->assertSessionHas('message_success');

        $this->advance($orderId, 'shipped', 'Da gui');
        $this->advance($orderId, 'in_transit', 'Dang giao');
        $this->advance($orderId, 'delivered', 'Khach da nhan');

        $shipment = DB::table('order_shipments')->where('order_id', $orderId)->first();
        $this->assertNotNull($shipment);
        $this->assertSame('delivered', $shipment->status);
        $this->assertSame('NB-1001', $shipment->tracking_code);
        $this->assertNotNull($shipment->shipped_at);
        $this->assertNotNull($shipment->delivered_at);
        $this->assertSame((int) $admin->id, (int) $shipment->updated_by_admin_id);

        $rows = DB::table('order_shipment_histories')->where('order_id', $orderId)->orderBy('id')->get();
        $this->assertCount(4, $rows);
        $this->assertNull($rows[0]->from_status);
        $this->assertSame('awaiting_shipment', $rows[0]->to_status);
        $this->assertSame('admin', $rows[0]->actor_type);
        $this->assertSame((int) $admin->id, (int) $rows[0]->actor_id);
        $this->assertSame($admin->name, $rows[0]->actor_name);
        $this->assertNotNull($rows[0]->created_at);
        $this->assertSame('Tao van don noi bo', $rows[0]->note);
        $this->assertSame('delivered', $rows[3]->to_status);

        $this->assertSame('confirmed', Transaction::query()->find($orderId)->status);
        $this->assertCodUntouched($orderId);
        $this->assertNotNull($user);
    }

    public function test_invalid_shipment_transition_is_blocked(): void
    {
        [, $orderId] = $this->confirmedOrder();
        $this->actingAs($this->makeAdmin(Admin::ROLE_MOD), 'admin');

        $this->post('/admin/orders/shipment/' . $orderId, ['status' => 'delivered'])
            ->assertSessionHas('message_fail', 'Không thể chuyển trạng thái vận chuyển theo bước này.');

        $this->assertSame(0, DB::table('order_shipments')->where('order_id', $orderId)->count());
        $this->assertSame(0, DB::table('order_shipment_histories')->where('order_id', $orderId)->count());

        $this->advance($orderId, 'awaiting_shipment', 'Mo theo doi');
        $this->post('/admin/orders/shipment/' . $orderId, ['status' => 'in_transit'])
            ->assertSessionHas('message_fail', 'Không thể chuyển trạng thái vận chuyển theo bước này.');
        $this->post('/admin/orders/shipment/' . $orderId, ['status' => 'awaiting_shipment'])
            ->assertSessionHas('message_fail', 'Không thể chuyển trạng thái vận chuyển theo bước này.');

        $this->assertSame('awaiting_shipment', DB::table('order_shipments')->where('order_id', $orderId)->value('status'));
        $this->assertSame(1, DB::table('order_shipment_histories')->where('order_id', $orderId)->count());
        $this->assertSame('confirmed', Transaction::query()->find($orderId)->status);
    }

    public function test_pending_order_cannot_start_shipment(): void
    {
        [, $orderId] = $this->placeCodOrder();
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');

        $this->post('/admin/orders/shipment/' . $orderId, ['status' => 'awaiting_shipment'])
            ->assertSessionHas('message_fail', 'Chỉ cập nhật vận chuyển khi đơn đã được xác nhận và còn đủ điều kiện xử lý.');

        $this->assertSame(0, DB::table('order_shipments')->where('order_id', $orderId)->count());
        $this->assertSame('pending', Transaction::query()->find($orderId)->status);
    }

    public function test_customer_sees_own_shipment_and_cannot_see_another_order(): void
    {
        [$owner, $orderId] = $this->confirmedOrder();
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $this->advance($orderId, 'awaiting_shipment', 'Cho gui');

        $this->actingAs($owner, 'web');
        $this->get('/user/order_detail/' . $orderId)
            ->assertOk()
            ->assertSee('Vận chuyển')
            ->assertSee('Chờ gửi hàng')
            ->assertSee('Cửa hàng')
            ->assertDontSee('admin/orders/shipment');

        $other = $this->makeUser();
        $this->actingAs($other, 'web');
        $this->get('/user/order_detail/' . $orderId)->assertNotFound();
        $this->post('/user/order_detail/' . $orderId, ['status' => 'delivered'])->assertNotFound();

        $this->assertSame('awaiting_shipment', DB::table('order_shipments')->where('order_id', $orderId)->value('status'));
    }

    public function test_customer_without_shipment_sees_no_data(): void
    {
        [$user, $orderId] = $this->placeCodOrder();
        $this->actingAs($user, 'web');

        $this->get('/user/order_detail/' . $orderId)
            ->assertOk()
            ->assertSee('Chưa có dữ liệu vận chuyển');
    }

    public function test_warehouse_user_and_customer_cannot_update_shipment(): void
    {
        [$user, $orderId] = $this->confirmedOrder();

        $this->actingAs($this->makeAdmin(Admin::ROLE_USER), 'admin');
        $this->post('/admin/orders/shipment/' . $orderId, ['status' => 'awaiting_shipment'])
            ->assertRedirect(route('admin.home'));
        $this->get('/admin/orders/detail/' . $orderId)->assertRedirect(route('admin.home'));

        $this->app['auth']->guard('admin')->logout();
        $this->actingAs($user, 'web');
        $this->post('/admin/orders/shipment/' . $orderId, ['status' => 'awaiting_shipment'])
            ->assertRedirect(route('admin.login'));

        $this->assertSame(0, DB::table('order_shipments')->where('order_id', $orderId)->count());
        $this->assertSame('confirmed', Transaction::query()->find($orderId)->status);
    }

    public function test_admin_and_mod_can_update_shipment_without_changing_order_or_cod(): void
    {
        [, $orderId] = $this->confirmedOrder();
        $before = $this->moneySnapshot($orderId);

        $mod = $this->makeAdmin(Admin::ROLE_MOD);
        $this->actingAs($mod, 'admin');
        $this->get('/admin/orders/detail/' . $orderId)
            ->assertOk()
            ->assertSee('Vận chuyển')
            ->assertSee('Chưa có dữ liệu vận chuyển');
        $this->get('/admin/orders')
            ->assertOk()
            ->assertSee('Vận chuyển');
        $this->advance($orderId, 'awaiting_shipment', 'Mod mo theo doi');

        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $this->advance($orderId, 'shipped', 'Admin gui hang');

        $this->assertSame('confirmed', Transaction::query()->find($orderId)->status);
        $this->assertSame($before, $this->moneySnapshot($orderId));
        $this->assertSame('shipped', DB::table('order_shipments')->where('order_id', $orderId)->value('status'));
        $this->assertSame(2, DB::table('order_shipment_histories')->where('order_id', $orderId)->count());
    }

    public function test_existing_order_workflow_still_changes_order_status_separately(): void
    {
        [, $orderId] = $this->placeCodOrder();
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');

        $this->post('/admin/orders/accept/' . $orderId)->assertSessionHas('message_success');
        $this->advance($orderId, 'awaiting_shipment', 'Theo doi rieng');
        $this->post('/admin/orders/ship/' . $orderId)->assertSessionHas('message_success');

        $this->assertSame('packed', Transaction::query()->find($orderId)->status);
        $this->assertSame('awaiting_shipment', DB::table('order_shipments')->where('order_id', $orderId)->value('status'));

        $this->post('/admin/orders/complete/' . $orderId)->assertSessionHas('message_success');
        $this->assertSame('completed', Transaction::query()->find($orderId)->status);
        $this->assertSame('awaiting_shipment', DB::table('order_shipments')->where('order_id', $orderId)->value('status'));
        $this->assertCodUntouched($orderId);
    }

    public function test_shipment_history_cannot_be_updated_or_deleted(): void
    {
        [, $orderId] = $this->confirmedOrder();
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $this->advance($orderId, 'awaiting_shipment', 'Khoa lich su');

        $row = OrderShipmentHistory::query()->where('order_id', $orderId)->first();
        $this->assertNotNull($row);

        try {
            $row->note = 'sua';
            $row->save();
            $this->fail('Shipment history update should be blocked');
        } catch (RuntimeException $e) {
            $this->assertSame('Không được sửa lịch sử vận chuyển.', $e->getMessage());
        }

        $fresh = OrderShipmentHistory::query()->find($row->id);
        try {
            $fresh->delete();
            $this->fail('Shipment history delete should be blocked');
        } catch (RuntimeException $e) {
            $this->assertSame('Không được xóa lịch sử vận chuyển.', $e->getMessage());
        }

        $this->assertSame(1, DB::table('order_shipment_histories')->where('order_id', $orderId)->count());
    }

    /**
     * @return array{0: User, 1: int}
     */
    private function confirmedOrder(): array
    {
        [$user, $orderId] = $this->placeCodOrder();
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $this->post('/admin/orders/accept/' . $orderId)->assertSessionHas('message_success');

        return [$user, $orderId];
    }

    /**
     * @return array{0: User, 1: int}
     */
    private function placeCodOrder(): array
    {
        $user = $this->makeUser();
        $this->actingAs($user, 'web');
        $product = $this->standardProduct();
        $this->addToCart($product, ['size' => 'S', 'color' => 'Đen', 'qty' => 1]);
        $this->post('/thanh-toan', $this->checkoutPayload($user))->assertRedirect();

        return [$user, $this->lastTransactionId($user)];
    }

    private function advance(int $orderId, string $status, string $note): void
    {
        $this->post('/admin/orders/shipment/' . $orderId, [
            'status' => $status,
            'note' => $note,
        ])->assertSessionHas('message_success');
    }

    private function makeAdmin(int $level): Admin
    {
        return Admin::query()->create([
            'name' => 'P72A Admin ' . $level,
            'email' => 'p72a.' . Str::lower(Str::random(8)) . '@example.test',
            'password_hash' => LegacyPassword::hash(self::ADMIN_PASSWORD),
            'level' => $level,
        ]);
    }

    private function assertCodUntouched(int $orderId): void
    {
        $payment = DB::table('payments')->where('order_id', $orderId)->first();
        $this->assertNotNull($payment);
        $this->assertSame('cod', $payment->method);
        $this->assertSame('cod', $payment->status);
        $this->assertNull($payment->received_amount);
    }

    /**
     * @return array{total: string, method: string, status: string, received: mixed}
     */
    private function moneySnapshot(int $orderId): array
    {
        $order = DB::table('orders')->where('id', $orderId)->first();
        $payment = DB::table('payments')->where('order_id', $orderId)->first();

        return [
            'total' => (string) $order->total,
            'method' => (string) $payment->method,
            'status' => (string) $payment->status,
            'received' => $payment->received_amount,
        ];
    }
}
