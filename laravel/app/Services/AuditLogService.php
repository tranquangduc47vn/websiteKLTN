<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\AdminAuditLog;
use App\Models\User;
use App\Support\Admin\AdminPermission;
use App\Support\Admin\AuditLogSanitizer;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

/**
 * Ghi nhật ký thao tác. Không lưu secret. Bỏ qua nếu bảng chưa có (live chưa migrate).
 */
class AuditLogService
{
    public function tableReady(): bool
    {
        return Schema::hasTable('admin_audit_logs');
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(
        string $action,
        string $description,
        ?string $targetType = null,
        ?int $targetId = null,
        ?array $before = null,
        ?array $after = null,
        ?string $eventKey = null,
    ): void {
        if (! $this->tableReady()) {
            return;
        }

        $action = mb_substr(trim($action), 0, 64);
        $description = mb_substr(trim($description), 0, 255);
        if ($action === '' || $description === '') {
            return;
        }

        $eventKey = $eventKey !== null ? mb_substr(trim($eventKey), 0, 120) : null;
        if ($eventKey === '') {
            $eventKey = null;
        }
        if ($eventKey !== null && AdminAuditLog::query()->where('event_key', $eventKey)->exists()) {
            return;
        }

        $actor = $this->currentActor();
        $request = request();

        try {
            AdminAuditLog::query()->create([
                'actor_id' => $actor['id'],
                'actor_type' => $actor['type'],
                'actor_role' => $actor['role'],
                'actor_name' => $actor['name'],
                'action' => $action,
                'target_type' => $targetType !== null ? mb_substr($targetType, 0, 64) : null,
                'target_id' => $targetId !== null && $targetId > 0 ? $targetId : null,
                'description' => $description,
                'before_json' => AuditLogSanitizer::clean($before),
                'after_json' => AuditLogSanitizer::clean($after),
                'ip_address' => $request ? mb_substr((string) $request->ip(), 0, 45) : null,
                'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
                'event_key' => $eventKey,
                'created_at' => now(),
            ]);
        } catch (QueryException $e) {
            if ($eventKey !== null && $this->isDuplicateKey($e)) {
                return;
            }

            throw $e;
        }
    }

    /**
     * @return array{type: string, id: int|null, role: string|null, name: string|null}
     */
    private function currentActor(): array
    {
        $admin = Auth::guard('admin')->user();
        if ($admin instanceof Admin) {
            return [
                'type' => AdminAuditLog::ACTOR_ADMIN,
                'id' => (int) $admin->id,
                'role' => AdminPermission::roleLabel($admin->level),
                'name' => mb_substr((string) ($admin->name ?: $admin->email ?: 'Admin'), 0, 120),
            ];
        }

        $user = Auth::guard('web')->user();
        if ($user instanceof User) {
            return [
                'type' => AdminAuditLog::ACTOR_CUSTOMER,
                'id' => (int) $user->id,
                'role' => 'Customer',
                'name' => mb_substr((string) ($user->name ?: 'Khách hàng'), 0, 120),
            ];
        }

        return [
            'type' => AdminAuditLog::ACTOR_SYSTEM,
            'id' => null,
            'role' => null,
            'name' => null,
        ];
    }

    private function isDuplicateKey(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? '');
        $driverCode = (int) ($e->errorInfo[1] ?? 0);

        return $sqlState === '23000' || $driverCode === 1062 || str_contains(strtolower($e->getMessage()), 'unique');
    }
}
