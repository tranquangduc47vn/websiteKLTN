<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $reconciliation_id
 * @property int $variant_id
 * @property int $system_qty
 * @property int $counted_qty
 * @property int $variance
 * @property int $fifo_remaining
 * @property string $reason
 * @property int|null $stock_movement_id
 */
class InventoryReconciliationLine extends BaseModel
{
    protected $table = 'inventory_reconciliation_lines';

    public const UPDATED_AT = null;

    public $timestamps = true;

    protected $fillable = [
        'reconciliation_id',
        'variant_id',
        'system_qty',
        'counted_qty',
        'variance',
        'fifo_remaining',
        'reason',
        'stock_movement_id',
    ];

    protected function casts(): array
    {
        return [
            'reconciliation_id' => 'int',
            'variant_id' => 'int',
            'system_qty' => 'int',
            'counted_qty' => 'int',
            'variance' => 'int',
            'fifo_remaining' => 'int',
            'stock_movement_id' => 'int',
        ];
    }

    public function reconciliation(): BelongsTo
    {
        return $this->belongsTo(InventoryReconciliation::class, 'reconciliation_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }
}
