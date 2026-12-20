<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\AdminAuditLog;
use App\Models\Transaction;
use App\Services\AuditLogService;
use App\Models\User;
use App\Support\LegacyPassword;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Feature\Order\OrderTestCase;

class SecurityAuditLogPhase4Test extends OrderTestCase
{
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

    private function makeAdmin(int $level = Admin::ROLE_ADMIN): Admin
    {
        return Admin::query()->create([
            'name' => 'P4 Admin ' . $level,
            'email' => 'p4admin.' . Str::lower(Str::random(8)) . '@example.test',
            'password_hash' => LegacyPassword::hash('B8-Admin-Secret#1'),
            'level' => $level,
        ]);
    }

    public function test_guest_cannot_open_audit_log(): void
    {
        $this->get('/admin/audit-logs')->assertRedirect(route('admin.login'));
        $this->get('/admin/audit-logs/1')->assertRedirect(route('admin.login'));
    }

    public function test_user_cannot_open_audit_log(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_USER), 'admin');
        $this->get('/admin/audit-logs')->assertRedirect(route('admin.home'));
        $this->get('/admin/audit-logs/1')->assertRedirect(route('admin.home'));
    }

    public function test_admin_with_permission_can_view_audit_log(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        app(AuditLogService::class)->record(
            'staff.create',
            'Tạo tài khoản kiểm thử',
            'admin',
            (int) $admin->id,
            null,
            ['email' => $admin->email]
        );

        $this->get('/admin/audit-logs')
            ->assertOk()
            ->assertSee('Nhật ký thao tác')
            ->assertSee('staff.create');
    }

    public function test_mod_without_permission_is_denied(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_MOD), 'admin');
        $this->get('/admin/audit-logs')
            ->assertRedirect(route('admin.home'))
            ->assertSessionHas('message_fail', 'Bạn không có quyền truy cập khu vực này!');
        $this->get('/admin/audit-logs/1')->assertRedirect(route('admin.home'));
    }

    public function test_audit_log_cannot_be_edited_or_deleted_by_direct_request(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        app(AuditLogService::class)->record('staff.create', 'Giữ nguyên nhật ký', 'admin', (int) $admin->id);
        $id = (int) AdminAuditLog::query()->orderByDesc('id')->value('id');
        $before = AdminAuditLog::query()->find($id);
        $this->assertNotNull($before);

        $this->post('/admin/audit-logs/' . $id, ['description' => 'hacked'])->assertStatus(405);
        $this->put('/admin/audit-logs/' . $id, ['description' => 'hacked'])->assertStatus(405);
        $this->delete('/admin/audit-logs/' . $id)->assertStatus(405);
        $this->post('/admin/audit-logs/' . $id . '/delete')->assertStatus(405);

        $after = AdminAuditLog::query()->find($id);
        $this->assertSame($before->description, $after->description);

        $this->expectException(RuntimeException::class);
        $before->description = 'hacked';
        $before->save();
    }

    public function test_successful_staff_create_records_actor_without_password(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $email = 'b16staff.p4' . Str::lower(Str::random(6)) . '@example.test';
        $password = 'B16-Staff#1';

        $this->post('/admin/admin/add', [
            'name' => 'P4 Staff',
            'email' => $email,
            'password' => $password,
            're_password' => $password,
            'level' => Admin::ROLE_MOD,
        ])->assertRedirect('/admin/admin');

        $created = Admin::query()->where('email', $email)->first();
        $this->assertNotNull($created);

        $log = AdminAuditLog::query()->where('action', 'staff.create')->where('target_id', $created->id)->first();
        $this->assertNotNull($log);
        $this->assertSame((int) $admin->id, (int) $log->actor_id);
        $this->assertSame('admin', $log->actor_type);
        $encoded = json_encode([$log->before_json, $log->after_json, $log->description]);
        $this->assertStringNotContainsString($password, (string) $encoded);
        $this->assertStringNotContainsString((string) $created->password_hash, (string) $encoded);

        DB::table('admins')->where('id', $created->id)->delete();
    }

    public function test_failed_staff_create_does_not_write_success_log(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $before = AdminAuditLog::query()->where('action', 'staff.create')->count();

        $this->post('/admin/admin/add', [
            'name' => 'P4 Fail',
            'email' => 'b16staff.fail' . Str::lower(Str::random(5)) . '@example.test',
            'password' => 'short1',
            're_password' => 'short1',
            'level' => Admin::ROLE_MOD,
        ])->assertSessionHas('message_fail');

        $this->assertSame($before, AdminAuditLog::query()->where('action', 'staff.create')->count());
    }

    public function test_order_status_retry_does_not_duplicate_audit_log(): void
    {
        [, $orderId] = $this->placeCodOrder();
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');

        $this->post('/admin/orders/accept/' . $orderId)->assertSessionHas('message_success');
        $this->assertSame('confirmed', Transaction::query()->find($orderId)->status);
        $count = AdminAuditLog::query()->where('action', 'order.status')->where('target_id', $orderId)->count();
        $this->assertSame(1, $count);

        $this->post('/admin/orders/accept/' . $orderId)
            ->assertSessionHas('message_fail', 'Chỉ có thể xác nhận đơn đang ở trạng thái chờ xử lý.');
        $this->assertSame($count, AdminAuditLog::query()->where('action', 'order.status')->where('target_id', $orderId)->count());
    }

    public function test_failed_order_transition_does_not_write_success_audit(): void
    {
        [, $orderId] = $this->placeCodOrder();
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $before = AdminAuditLog::query()->where('target_type', 'order')->where('target_id', $orderId)->count();

        $this->post('/admin/orders/ship/' . $orderId)
            ->assertSessionHas('message_fail', 'Chỉ có thể giao hàng khi đơn đã được xác nhận.');

        $this->assertSame('pending', Transaction::query()->find($orderId)->status);
        $this->assertSame($before, AdminAuditLog::query()->where('target_type', 'order')->where('target_id', $orderId)->count());
    }

    public function test_api_key_password_and_token_are_not_stored_in_audit_log(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $secretKey = 'sk-live-phase4-secret-key';
        $password = 'Phase4-Password#1';
        $token = 'tok_phase4_secret';

        app(AuditLogService::class)->record(
            'ai.api_key.change',
            'Đổi API key cấu hình AI',
            'ai_model',
            1,
            ['api_key' => $secretKey, 'password' => $password, 'token' => $token, 'name' => 'Gemini'],
            ['api_key' => $secretKey, 'api_key_changed' => true, 'proof_token' => $token]
        );

        $log = AdminAuditLog::query()->where('action', 'ai.api_key.change')->orderByDesc('id')->first();
        $this->assertNotNull($log);
        $encoded = json_encode($log->toArray());
        $this->assertStringNotContainsString($secretKey, (string) $encoded);
        $this->assertStringNotContainsString($password, (string) $encoded);
        $this->assertStringNotContainsString($token, (string) $encoded);
        $this->assertTrue((bool) ($log->after_json['api_key_changed'] ?? false));
        $this->assertSame('Gemini', $log->before_json['name'] ?? null);
    }

    public function test_user_cannot_read_audit_log_by_changing_id(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        app(AuditLogService::class)->record('staff.create', 'Log noi bo', 'admin', (int) $admin->id);
        $id = (int) AdminAuditLog::query()->orderByDesc('id')->value('id');

        Auth::guard('admin')->logout();
        $this->actingAs($this->makeAdmin(Admin::ROLE_USER), 'admin');
        $this->get('/admin/audit-logs/' . $id)->assertRedirect(route('admin.home'));
        $this->get('/admin/audit-logs/' . ($id + 999))->assertRedirect(route('admin.home'));
    }

    public function test_get_cannot_change_order_status(): void
    {
        [, $orderId] = $this->placeCodOrder();
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $this->get('/admin/orders/accept/' . $orderId)->assertNotFound();
        $this->assertSame('pending', Transaction::query()->find($orderId)->status);
    }
}
