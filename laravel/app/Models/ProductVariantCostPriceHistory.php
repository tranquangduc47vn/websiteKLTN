<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $product_variant_id
 * @property string $old_cost_price
 * @property string $new_cost_price
 * @property int|null $changed_by
 */
class ProductVariantCostPriceHistory extends BaseModel
{
    protected $table = 'product_variant_cost_price_history';

    public $timestamps = false;

    public const CREATED_AT = 'created_at';

    protected function casts(): array
    {
        return [
            'id' => 'int',
            'product_variant_id' => 'int',
            'old_cost_price' => 'decimal:2',
            'new_cost_price' => 'decimal:2',
            'changed_by' => 'int',
            'created_at' => 'datetime',
        ];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'changed_by');
    }
}