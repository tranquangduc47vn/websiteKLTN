<?php

namespace App\Models;

class OrderCodVerification extends BaseModel
{
    protected $table = 'order_cod_verifications';

    public $timestamps = true;

    /** @var list<string> */
    protected $fillable = [
        'order_id',
        'verified_amount',
        'verified_by',
        'verified_at',
        'note',
        'evidence_filename',
    ];

    /** @var list<string> */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'id' => 'int',
            'order_id' => 'int',
            'verified_amount' => 'decimal:2',
            'verified_by' => 'int',
            'verified_at' => 'datetime',
        ];
    }
}
