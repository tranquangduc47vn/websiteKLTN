<?php

namespace App\Models;

use RuntimeException;

/**
 * Nhật ký thao tác quản trị. Chỉ ghi thêm, không sửa/xóa từ ứng dụng.
 *
 * @property int $id
 * @property int|null $actor_id
 * @property string $actor_type
 * @property string|null $actor_role
 * @property string|null $actor_name
 * @property string $action
 * @property string|null $target_type
 * @property int|null $target_id
 * @property string $description
 * @property array<string, mixed>|null $before_json
 * @property array<string, mixed>|null $after_json
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string|null $event_key
 */
class AdminAuditLog extends BaseModel
{
    protected $table = 'admin_audit_logs';

    public $timestamps = false;

    public const CREATED_AT = 'created_at';

    public const ACTOR_ADMIN = 'admin';

    public const ACTOR_CUSTOMER = 'customer';

    public const ACTOR_SYSTEM = 'system';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'actor_id',
        'actor_type',
        'actor_role',
        'actor_name',
        'action',
        'target_type',
        'target_id',
        'description',
        'before_json',
        'after_json',
        'ip_address',
        'user_agent',
        'event_key',
        'created_at',
    ];

    /** @var list<string> */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'id' => 'int',
            'actor_id' => 'int',
            'target_id' => 'int',
            'before_json' => 'array',
            'after_json' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new RuntimeException('Không được sửa nhật ký thao tác.');
        });
        static::deleting(function () {
            throw new RuntimeException('Không được xóa nhật ký thao tác.');
        });
    }
}
