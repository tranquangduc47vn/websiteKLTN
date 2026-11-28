<?php

namespace App\Services\Ai;

use App\Models\AiFeatureBinding;
use App\Models\AiModel;
use App\Models\AiSetting;
use App\Support\Ai\AiFeature;
use App\Support\Ai\AiProviderType;
use Illuminate\Support\Facades\DB;

/**
 * Thu hồi cấu hình OpenAI khỏi vận hành (không xóa bản ghi, giữ key mã hóa) và đảm bảo Gemini làm mặc định.
 */
class GeminiOnlyConfigurator
{
    public const SETTING_FLAG = 'ai_gemini_only_v1';

    public function __construct(
        private readonly AIModelManager $models,
    ) {}

    public function managerProviders(): array
    {
        $configured = config('ai.manager_providers');
        if (! is_array($configured) || $configured === []) {
            return [AiProviderType::GEMINI];
        }
        $allowed = AiProviderType::allowed();
        $filtered = [];
        foreach ($configured as $p) {
            $p = strtolower(trim((string) $p));
            if ($p !== '' && in_array($p, $allowed, true) && ! in_array($p, $filtered, true)) {
                $filtered[] = $p;
            }
        }

        return $filtered !== [] ? $filtered : [AiProviderType::GEMINI];
    }

    public function isManagerProvider(string $provider): bool
    {
        return in_array(strtolower(trim($provider)), $this->managerProviders(), true);
    }

    /**
     * @return array{
     *     ok: bool,
     *     already_applied: bool,
     *     dry_run: bool,
     *     openai_rows_touched: list<int>,
     *     bindings_cleared: list<string>,
     *     default_model_id: int|null,
     *     warnings: list<string>
     * }
     */
    public function reconcile(bool $dryRun = false, bool $force = false): array
    {
        $report = [
            'ok' => false,
            'already_applied' => false,
            'dry_run' => $dryRun,
            'openai_rows_touched' => [],
            'bindings_cleared' => [],
            'default_model_id' => null,
            'warnings' => [],
        ];

        if (! $this->models->tablesReady()) {
            $report['warnings'][] = 'Bảng AI Model Manager chưa sẵn sàng.';

            return $report;
        }

        if (! $force && AiSetting::getValue(self::SETTING_FLAG) === '1') {
            $report['ok'] = true;
            $report['already_applied'] = true;

            return $report;
        }

        $this->models->importLegacyGeminiFromEnvIfNeeded();

        $gemini = AiModel::query()
            ->where('provider', AiProviderType::GEMINI)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();

        $defaultGemini = $gemini->firstWhere('is_default', true) ?? $gemini->first();

        if ($defaultGemini === null) {
            $report['warnings'][] = 'Không có cấu hình Gemini active — giữ nguyên DB, chỉ ẩn OpenAI trên UI.';
        }

        $apply = function () use ($dryRun, $defaultGemini, &$report): void {
            $openaiRows = AiModel::query()->where('provider', AiProviderType::OPENAI)->get();
            foreach ($openaiRows as $row) {
                if (! $row->is_active && ! $row->is_default) {
                    continue;
                }
                $report['openai_rows_touched'][] = (int) $row->id;
                if ($dryRun) {
                    continue;
                }
                $row->is_active = false;
                $row->is_default = false;
                $row->save();
            }

            if ($defaultGemini !== null) {
                $needsDefault = ! AiModel::query()
                    ->where('is_default', true)
                    ->where('is_active', true)
                    ->where('provider', AiProviderType::GEMINI)
                    ->exists();
                if ($needsDefault) {
                    $report['default_model_id'] = (int) $defaultGemini->id;
                    if (! $dryRun) {
                        $this->models->setDefault((int) $defaultGemini->id);
                    }
                } else {
                    $current = AiModel::query()->where('is_default', true)->first();
                    if ($current && (string) $current->provider !== AiProviderType::GEMINI) {
                        $report['default_model_id'] = (int) $defaultGemini->id;
                        if (! $dryRun) {
                            $this->models->setDefault((int) $defaultGemini->id);
                        }
                    }
                }
            }

            foreach (AiFeature::all() as $feature) {
                $bindingId = AiFeatureBinding::query()->where('feature', $feature)->value('ai_model_id');
                if (! $bindingId) {
                    continue;
                }
                $bound = AiModel::query()->find((int) $bindingId);
                if ($bound === null) {
                    continue;
                }
                $invalid = ! $bound->is_active
                    || (string) $bound->provider !== AiProviderType::GEMINI
                    || ! $this->isManagerProvider((string) $bound->provider);
                if (! $invalid) {
                    continue;
                }
                $report['bindings_cleared'][] = $feature;
                if ($dryRun) {
                    continue;
                }
                $newId = $defaultGemini ? (int) $defaultGemini->id : null;
                AiFeatureBinding::query()->updateOrInsert(
                    ['feature' => $feature],
                    [
                        'ai_model_id' => $newId,
                        'updated_at' => now(),
                    ]
                );
            }

            if (! $dryRun) {
                AiSetting::setValue(self::SETTING_FLAG, '1');
            }
        };

        if ($dryRun) {
            $apply();
        } else {
            DB::transaction(static function () use ($apply): void {
                $apply();
            });
        }

        $report['ok'] = true;

        return $report;
    }

    /** @return \Illuminate\Database\Eloquent\Builder<AiModel> */
    public function managerModelsQuery()
    {
        $providers = $this->managerProviders();

        return AiModel::query()
            ->whereIn('provider', $providers)
            ->orderByDesc('is_default')
            ->orderBy('name');
    }
}