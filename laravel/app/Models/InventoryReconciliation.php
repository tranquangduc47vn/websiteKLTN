<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $code
 * @property string $status
 * @property int|null $counted_by
 * @property int|null $approved_by
 */
class InventoryReconciliation extends BaseModel
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    protected $table = 'inventory_reconciliations';

    public $timestamps = true;

    protected $fillable = [
        'code',
        'status',
        'counted_by',
        'counted_at',
        'approved_by',
        'approved_at',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'counted_by' => 'int',
            'approved_by' => 'int',
            'counted_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InventoryReconciliationLine::class, 'reconciliation_id');
    }

    public function counter(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'counted_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'approved_by');
    }
}
