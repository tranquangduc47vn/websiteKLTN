<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lịch sử đề xuất / duyệt giá bán (bất biến sau khi ghi).
 *
 * @property int $id
 * @property int $product_id
 * @property string $event_type
 * @property string $list_price
 * @property string $discount_amount
 * @property string|null $previous_list_price
 * @property string|null $previous_discount_amount
 * @property int|null $admin_id
 * @property string|null $note
 */
class ProductSalePriceHistory extends BaseModel
{
    public const EVENT_PROPOSED = 'proposed';

    public const EVENT_APPROVED = 'approved';

    public const EVENT_REJECTED = 'rejected';

    public const EVENT_BACKFILL = 'backfill';

    protected $table = 'product_sale_price_history';

    public $timestamps = false;

    public const CREATED_AT = 'created_at';

    protected function casts(): array
    {
        return [
            'id' => 'int',
            'product_id' => 'int',
            'list_price' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'previous_list_price' => 'decimal:2',
            'previous_discount_amount' => 'decimal:2',
            'admin_id' => 'int',
            'created_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'admin_id');
    }
}