<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/**
 * Lịch sử vận chuyển. Chỉ ghi thêm.
 *
 * @property int $id
 * @property int $order_shipment_id
 * @property int $order_id
 * @property string|null $from_status
 * @property string $to_status
 * @property string|null $carrier_name
 * @property string|null $tracking_code
 * @property string $actor_type
 * @property int|null $actor_id
 * @property string|null $actor_name
 * @property string|null $note
 */
class OrderShipmentHistory extends BaseModel
{
    protected $table = 'order_shipment_histories';

    public $timestamps = false;

    public const CREATED_AT = 'created_at';

    public const ACTOR_ADMIN = 'admin';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_shipment_id',
        'order_id',
        'from_status',
        'to_status',
        'carrier_name',
        'tracking_code',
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
            'order_shipment_id' => 'int',
            'order_id' => 'int',
            'actor_id' => 'int',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new RuntimeException('Không được sửa lịch sử vận chuyển.');
        });
        static::deleting(function () {
            throw new RuntimeException('Không được xóa lịch sử vận chuyển.');
        });
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(OrderShipment::class, 'order_shipment_id');
    }
}
