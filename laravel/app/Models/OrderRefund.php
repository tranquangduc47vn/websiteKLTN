<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderRefund extends BaseModel
{
    protected $table = 'order_refunds';

    public $timestamps = true;

    /** @var list<string> */
    protected $fillable = [
        'return_request_id',
        'order_id',
        'user_id',
        'verification_id',
        'status',
        'calculated_amount',
        'verified_amount_snapshot',
        'refunded_amount',
        'refunded_at',
        'refund_method',
        'reference',
        'note',
        'evidence_filename',
        'reject_reason',
    ];

    /** @var list<string> */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'id' => 'int',
            'return_request_id' => 'int',
            'order_id' => 'int',
            'user_id' => 'int',
            'verification_id' => 'int',
            'calculated_amount' => 'decimal:2',
            'verified_amount_snapshot' => 'decimal:2',
            'refunded_amount' => 'decimal:2',
            'refunded_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderRefundItem::class, 'refund_id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(OrderRefundHistory::class, 'refund_id')->orderBy('id');
    }
}
