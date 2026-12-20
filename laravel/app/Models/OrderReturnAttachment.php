<?php

namespace App\Models;

class OrderReturnAttachment extends BaseModel
{
    protected $table = 'order_return_attachments';

    public $timestamps = false;

    public const CREATED_AT = 'created_at';

    /** @var list<string> */
    protected $fillable = [
        'return_request_id',
        'supplement_id',
        'filename',
        'created_at',
    ];

    /** @var list<string> */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'id' => 'int',
            'return_request_id' => 'int',
            'supplement_id' => 'int',
            'created_at' => 'datetime',
        ];
    }
}
