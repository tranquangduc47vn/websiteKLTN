<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $feature
 * @property int|null $ai_model_id
 */
class AiFeatureBinding extends BaseModel
{
    protected $table = 'ai_feature_bindings';

    public $incrementing = false;

    protected $primaryKey = 'feature';

    protected $keyType = 'string';

    public $timestamps = false;

    const UPDATED_AT = 'updated_at';
    const CREATED_AT = null;

    protected function casts(): array
    {
        return [
            'ai_model_id' => 'int',
            'updated_at' => 'datetime',
        ];
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'ai_model_id');
    }
}