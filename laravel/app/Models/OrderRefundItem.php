<?php

namespace App\Models;

class OrderRefundItem extends BaseModel
{
    protected $table = 'order_refund_items';

    public $timestamps = false;

    public const CREATED_AT = 'created_at';

    /** @var list<string> */
    protected $fillable = [
        'refund_id',
        'return_request_item_id',
        'order_item_id',
        'qty',
        'line_subtotal',
        'allocated_discount',
        'line_net',
        'refund_amount',
        'created_at',
    ];

    /** @var list<string> */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'id' => 'int',
            'refund_id' => 'int',
            'return_request_item_id' => 'int',
            'order_item_id' => 'int',
            'qty' => 'int',
        ];
    }
}
