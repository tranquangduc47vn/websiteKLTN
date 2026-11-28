<?php

namespace App\Services\Ai;

use App\Models\AiFeatureBinding;
use App\Models\AiModel;
use App\Models\AiSetting;
use App\Support\Ai\AiFeature;
use App\Support\Ai\AiModelCredentials;
use App\Support\Ai\AiProviderType;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;

class AIModelManager
{
    public function tablesReady(): bool
    {
        return Schema::hasTable('ai_models') && Schema::hasTable('ai_feature_bindings');
    }

    public function importLegacyGeminiFromEnvIfNeeded(): void
    {
        if (! $this->tablesReady()) {
            return;
        }
        if (AiSetting::getValue('ai_models_legacy_imported') === '1') {
            return;
        }
        if (AiModel::query()->exists()) {
            AiSetting::setValue('ai_models_legacy_imported', '1');

            return;
        }

        $legacy = AiModelCredentials::fromEnvGemini();
        if ($legacy === null) {
            return;
        }

        AiModel::query()->create([
            'name' => 'Gemini (từ .env)',
            'provider' => AiProviderType::GEMINI,
            'model_id' => $legacy->modelId,
            'api_key_encrypted' => AiModel::encryptApiKey($legacy->apiKey),
            'is_active' => true,
            'is_default' => true,
            'notes' => 'Tự nhập khi nâng cấp AI Model Manager.',
        ]);

        AiSetting::setValue('ai_models_legacy_imported', '1');
    }

  /**
   * Model credentials cho một tính năng (active only). Fallback .env Gemini nếu chưa có DB.
   */
    public function resolveForFeature(string $feature): ?AiModelCredentials
    {
        $this->importLegacyGeminiFromEnvIfNeeded();

        if ($this->tablesReady()) {
            $bindingId = AiFeatureBinding::query()->where('feature', $feature)->value('ai_model_id');
            if ($bindingId) {
                $model = AiModel::query()->whereKey($bindingId)->where('is_active', true)->first();
                if ($model) {
                    return new AiModelCredentials(
                        (string) $model->provider,
                        (string) $model->model_id,
                        $model->decryptedApiKey()
                    );
                }
            }

            $default = AiModel::query()->where('is_default', true)->where('is_active', true)->first();
            if ($default) {
                return new AiModelCredentials(
                    (string) $default->provider,
                    (string) $default->model_id,
                    $default->decryptedApiKey()
                );
            }
        }

        return AiModelCredentials::fromEnvGemini();
    }

    public function credentialsFromModel(AiModel $model): AiModelCredentials
    {
        return new AiModelCredentials(
            (string) $model->provider,
            (string) $model->model_id,
            $model->decryptedApiKey()
        );
    }

    public function setDefault(int $modelId): void
    {
        AiModel::query()->update(['is_default' => false]);
        AiModel::query()->whereKey($modelId)->update(['is_default' => true]);
    }

    /**
     * @param  array<string, int|null>  $bindings feature => model_id|null
     */
    public function saveFeatureBindings(array $bindings): void
    {
        foreach (AiFeature::all() as $feature) {
            if (! array_key_exists($feature, $bindings)) {
                continue;
            }
            $modelId = $bindings[$feature];
            AiFeatureBinding::query()->updateOrInsert(
                ['feature' => $feature],
                [
                    'ai_model_id' => $modelId > 0 ? $modelId : null,
                    'updated_at' => now(),
                ]
            );
        }
    }

    /** @return array<string, int|null> */
    public function featureBindings(): array
    {
        $out = [];
        foreach (AiFeature::all() as $feature) {
            $out[$feature] = null;
        }
        if (! $this->tablesReady()) {
            return $out;
        }
        foreach (AiFeatureBinding::query()->get() as $row) {
            $out[(string) $row->feature] = $row->ai_model_id ? (int) $row->ai_model_id : null;
        }

        return $out;
    }

    public function resolveConfigurationId(string $feature, AiModelCredentials $credentials): ?int
    {
        if (! $this->tablesReady()) {
            return null;
        }

        $bindingId = AiFeatureBinding::query()->where('feature', $feature)->value('ai_model_id');
        if ($bindingId) {
            $bound = AiModel::query()->whereKey($bindingId)->where('is_active', true)->first();
            if ($bound
                && (string) $bound->provider === $credentials->provider
                && (string) $bound->model_id === $credentials->modelId) {
                return (int) $bound->id;
            }
        }

        $match = AiModel::query()
            ->where('provider', $credentials->provider)
            ->where('model_id', $credentials->modelId)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->value('id');

        return $match ? (int) $match : null;
    }

    public function storeApiKeyOnModel(AiModel $model, ?string $newKey): void
    {
        $key = trim((string) $newKey);
        if ($key !== '') {
            $model->api_key_encrypted = AiModel::encryptApiKey($key);
        }
    }
}