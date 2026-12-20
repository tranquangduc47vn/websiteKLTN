<?php

namespace App\Models;

use RuntimeException;

class OrderReturnStatusHistory extends BaseModel
{
    protected $table = 'order_return_status_histories';

    public $timestamps = false;

    public const CREATED_AT = 'created_at';

    /** @var list<string> */
    protected $fillable = [
        'return_request_id',
        'from_status',
        'to_status',
        'actor_type',
        'actor_id',
        'actor_name',
        'note',
        'created_at',
    ];

    /** @var list<string> */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'id' => 'int',
            'return_request_id' => 'int',
            'actor_id' => 'int',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new RuntimeException('Không được sửa lịch sử yêu cầu trả hàng.');
        });
        static::deleting(function () {
            throw new RuntimeException('Không được xóa lịch sử yêu cầu trả hàng.');
        });
    }
}
