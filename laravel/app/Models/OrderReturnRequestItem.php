<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderReturnRequestItem extends BaseModel
{
    protected $table = 'order_return_request_items';

    public $timestamps = true;

    /** @var list<string> */
    protected $fillable = [
        'return_request_id',
        'order_item_id',
        'qty',
        'qty_received',
        'qty_inspection_passed',
        'inspection_note',
    ];

    /** @var list<string> */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'id' => 'int',
            'return_request_id' => 'int',
            'order_item_id' => 'int',
            'qty' => 'int',
            'qty_received' => 'int',
            'qty_inspection_passed' => 'int',
        ];
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }
}
