<?php

namespace App\Models;

class OrderReturnSupplement extends BaseModel
{
    protected $table = 'order_return_supplements';

    public $timestamps = false;

    public const CREATED_AT = 'created_at';

    /** @var list<string> */
    protected $fillable = [
        'return_request_id',
        'user_id',
        'body',
        'created_at',
    ];

    /** @var list<string> */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'id' => 'int',
            'return_request_id' => 'int',
            'user_id' => 'int',
            'created_at' => 'datetime',
        ];
    }
}
