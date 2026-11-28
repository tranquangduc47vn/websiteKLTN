<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $product_id
 * @property string $status
 * @property array{color_sizes: array<string, list<string>>}|array $color_sizes
 * @property string|null $common_cost_price
 * @property int|null $created_by
 * @property int|null $reviewed_by
 * @property string|null $rejection_reason
 */
class ProductVariantExpansion extends BaseModel
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $table = 'product_variant_expansions';

    /** @var list<string> */
    protected $fillable = [
        'product_id',
        'status',
        'color_sizes',
        'common_cost_price',
        'created_by',
        'reviewed_by',
        'rejection_reason',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'int',
            'product_id' => 'int',
            'color_sizes' => 'array',
            'common_cost_price' => 'decimal:2',
            'created_by' => 'int',
            'reviewed_by' => 'int',
            'reviewed_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            self::STATUS_PENDING => 'Chờ duyệt',
            self::STATUS_APPROVED => 'Đã duyệt',
            self::STATUS_REJECTED => 'Từ chối',
            default => $status,
        };
    }
}