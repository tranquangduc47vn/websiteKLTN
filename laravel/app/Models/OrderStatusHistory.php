<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/**
 * Lịch sử trạng thái đơn. Chỉ ghi thêm, không sửa/xóa từ ứng dụng.
 *
 * @property int $id
 * @property int $order_id
 * @property string|null $from_status
 * @property string $to_status
 * @property string $actor_type
 * @property int|null $actor_id
 * @property string|null $actor_name
 * @property string|null $note
 */
class OrderStatusHistory extends BaseModel
{
    protected $table = 'order_status_histories';

    public $timestamps = false;

    public const CREATED_AT = 'created_at';

    public const ACTOR_ADMIN = 'admin';

    public const ACTOR_CUSTOMER = 'customer';

    public const ACTOR_SYSTEM = 'system';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_id',
        'from_status',
        'to_status',
        'actor_type',
        'actor_id',
        'actor_name',
        'note',
        'created_at',
    ];

    /** @var list<string> */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'id' => 'int',
            'order_id' => 'int',
            'actor_id' => 'int',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new RuntimeException('Không được sửa lịch sử trạng thái đơn hàng.');
        });
        static::deleting(function () {
            throw new RuntimeException('Không được xóa lịch sử trạng thái đơn hàng.');
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'order_id');
    }
}
