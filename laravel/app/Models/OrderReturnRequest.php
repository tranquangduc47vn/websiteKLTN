<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderReturnRequest extends BaseModel
{
    protected $table = 'order_return_requests';

    public $timestamps = true;

    /** @var list<string> */
    protected $fillable = [
        'order_id',
        'user_id',
        'status',
        'reason',
        'note',
        'reject_reason',
    ];

    /** @var list<string> */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'id' => 'int',
            'order_id' => 'int',
            'user_id' => 'int',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderReturnRequestItem::class, 'return_request_id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(OrderReturnStatusHistory::class, 'return_request_id')->orderBy('id');
    }

    public function supplements(): HasMany
    {
        return $this->hasMany(OrderReturnSupplement::class, 'return_request_id')->orderBy('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(OrderReturnAttachment::class, 'return_request_id')->orderBy('id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'order_id');
    }
}
