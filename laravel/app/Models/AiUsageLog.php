<?php

namespace App\Models;

class AiUsageLog extends BaseModel
{
    public $timestamps = false;

    protected $table = 'ai_usage_logs';

    protected $fillable = [
        'provider',
        'ai_model_id',
        'model_id',
        'feature',
        'input_tokens',
        'output_tokens',
        'thinking_tokens',
        'cached_tokens',
        'total_tokens',
        'http_status',
        'success',
        'error_code',
        'duration_ms',
        'created_at',
    ];

    protected $casts = [
        'ai_model_id' => 'integer',
        'input_tokens' => 'integer',
        'output_tokens' => 'integer',
        'thinking_tokens' => 'integer',
        'cached_tokens' => 'integer',
        'total_tokens' => 'integer',
        'http_status' => 'integer',
        'success' => 'boolean',
        'duration_ms' => 'integer',
        'created_at' => 'datetime',
    ];
}