<?php

namespace App\Models;

use Illuminate\Support\Facades\Crypt;

/**
 * @property int $id
 * @property string $name
 * @property string $provider
 * @property string $model_id
 * @property string $api_key_encrypted
 * @property bool $is_active
 * @property bool $is_default
 * @property string|null $last_test_status
 * @property \Illuminate\Support\Carbon|null $last_tested_at
 * @property string|null $notes
 */
class AiModel extends BaseModel
{
    protected $table = 'ai_models';

    public $timestamps = true;

    protected function casts(): array
    {
        return [
            'id' => 'int',
            'is_active' => 'bool',
            'is_default' => 'bool',
            'last_tested_at' => 'datetime',
        ];
    }

    public function maskedApiKey(): string
    {
        try {
            $plain = Crypt::decryptString($this->api_key_encrypted);
        } catch (\Throwable) {
            return '—';
        }
        if ($plain === '') {
            return '—';
        }
        if (strlen($plain) <= 4) {
            return str_repeat('•', 8);
        }

        return str_repeat('•', 12) . substr($plain, -4);
    }

    public function decryptedApiKey(): string
    {
        return Crypt::decryptString($this->api_key_encrypted);
    }

    public static function encryptApiKey(string $plain): string
    {
        return Crypt::encryptString($plain);
    }
}