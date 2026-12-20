<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReportExportHistory extends Model
{
    public $timestamps = false;

    protected $table = 'report_export_histories';

    protected $fillable = [
        'admin_id',
        'admin_name',
        'report_key',
        'report_title',
        'format',
        'filters_snapshot',
        'status',
        'row_count',
        'filename',
        'error_summary',
        'created_at',
    ];

    protected $casts = [
        'filters_snapshot' => 'array',
        'created_at' => 'datetime',
    ];
}
