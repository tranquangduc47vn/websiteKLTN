<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Bản ghi vận chuyển hiện tại của một đơn. Không thay orders.status.
 *
 * @property int $id
 * @property int $order_id
 * @property string $status
 * @property string|null $carrier_name
 * @property string|null $tracking_code
 * @property string|null $note
 * @property int|null $updated_by_admin_id
 */
class OrderShipment extends BaseModel
{
    protected $table = 'order_shipments';

    public $timestamps = true;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_id',
        'status',
        'carrier_name',
        'tracking_code',
        'shipped_at',
        'delivered_at',
        'note',
        'updated_by_admin_id',
    ];

    /** @var list<string> */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'id' => 'int',
            'order_id' => 'int',
            'updated_by_admin_id' => 'int',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'order_id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(OrderShipmentHistory::class, 'order_shipment_id')->orderBy('created_at')->orderBy('id');
    }
}
