<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $order_item_id
 * @property int $cost_layer_id
 * @property int $qty
 * @property string $unit_cost
 * @property string $line_cost
 */
class OrderItemCostAllocation extends BaseModel
{
    protected $table = 'order_item_cost_allocations';

    public const UPDATED_AT = null;

    public $timestamps = true;

    protected $fillable = [
        'order_item_id',
        'cost_layer_id',
        'qty',
        'qty_restored',
        'unit_cost',
        'line_cost',
    ];

    protected function casts(): array
    {
        return [
            'order_item_id' => 'int',
            'cost_layer_id' => 'int',
            'qty' => 'int',
            'qty_restored' => 'int',
            'unit_cost' => 'decimal:2',
            'line_cost' => 'decimal:2',
        ];
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }

    public function costLayer(): BelongsTo
    {
        return $this->belongsTo(InventoryCostLayer::class, 'cost_layer_id');
    }
}