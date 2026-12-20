<?php

namespace App\Models;

use RuntimeException;

class OrderRefundHistory extends BaseModel
{
    protected $table = 'order_refund_histories';

    public $timestamps = false;

    public const CREATED_AT = 'created_at';

    /** @var list<string> */
    protected $fillable = [
        'refund_id',
        'from_status',
        'to_status',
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
            'refund_id' => 'int',
            'actor_id' => 'int',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new RuntimeException('Không được sửa lịch sử hoàn tiền.');
        });
        static::deleting(function () {
            throw new RuntimeException('Không được xóa lịch sử hoàn tiền.');
        });
    }
}
