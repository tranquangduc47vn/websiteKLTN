<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $product_id
 * @property int $variant_id
 * @property int|null $stock_receipt_item_id
 * @property string $source_type
 * @property int $qty_initial
 * @property int $qty_remaining
 * @property string $unit_cost
 * @property string $status
 */
class InventoryCostLayer extends BaseModel
{
    public const STATUS_OPEN = 'open';

    public const STATUS_DEPLETED = 'depleted';

    protected $table = 'inventory_cost_layers';

    public const UPDATED_AT = null;

    public $timestamps = true;

    protected $fillable = [
        'product_id',
        'variant_id',
        'stock_receipt_item_id',
        'source_type',
        'source_reference_type',
        'source_reference_id',
        'qty_initial',
        'qty_remaining',
        'unit_cost',
        'received_at',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'product_id' => 'int',
            'variant_id' => 'int',
            'stock_receipt_item_id' => 'int',
            'qty_initial' => 'int',
            'qty_remaining' => 'int',
            'unit_cost' => 'decimal:2',
            'received_at' => 'datetime',
        ];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    public function receiptItem(): BelongsTo
    {
        return $this->belongsTo(StockReceiptItem::class, 'stock_receipt_item_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(OrderItemCostAllocation::class, 'cost_layer_id');
    }
}