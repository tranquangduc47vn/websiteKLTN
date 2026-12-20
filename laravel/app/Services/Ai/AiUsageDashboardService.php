<?php

namespace App\Services\Ai;

use App\Models\AiModel;
use App\Models\AiUsageLog;
use App\Support\Admin\ReportPeriod;
use App\Support\Ai\AiProviderType;
use App\Support\Ai\AiUsageDashboardCache;
use App\Support\Ai\AiUsageFeature;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
class AiUsageDashboardService
{
    public function __construct(
        private readonly AiUsageRecorder $recorder,
        private readonly AiUsageCostEstimator $costEstimator,
    ) {}

    public function tableReady(): bool
    {
        return $this->recorder->tableReady();
    }

    /**
     * @param  array{from: Carbon, to: Carbon, model_id: string, feature: string, status: string, preset: string}  $filters
     * @return array<string, mixed>
     */
    public function summary(array $filters): array
    {
        $q = $this->baseQuery($filters);
        $row = (clone $q)->selectRaw('
            COUNT(*) as total_requests,
            SUM(CASE WHEN success = 1 THEN 1 ELSE 0 END) as success_requests,
            SUM(CASE WHEN success = 0 THEN 1 ELSE 0 END) as failed_requests,
            SUM(COALESCE(input_tokens, 0)) as input_tokens,
            SUM(COALESCE(output_tokens, 0)) as output_tokens,
            SUM(COALESCE(total_tokens, 0)) as total_tokens,
            SUM(COALESCE(cached_tokens, 0)) as cached_tokens,
            SUM(CASE WHEN input_tokens IS NOT NULL OR output_tokens IS NOT NULL OR total_tokens IS NOT NULL THEN 1 ELSE 0 END) as actual_token_rows,
            AVG(duration_ms) as avg_duration_ms
        ')->first();

        $costUsd = 0.0;
        $costAvailable = false;
        $byModel = (clone $q)
            ->selectRaw('model_id, SUM(COALESCE(input_tokens,0)) as inp, SUM(COALESCE(output_tokens,0)) as outp, SUM(COALESCE(cached_tokens,0)) as cached')
            ->groupBy('model_id')
            ->get();
        foreach ($byModel as $m) {
            $est = $this->costEstimator->estimateUsd(
                (string) $m->model_id,
                (int) $m->inp,
                (int) $m->outp,
                (int) $m->cached
            );
            if ($est['available'] && $est['usd'] !== null) {
                $costAvailable = true;
                $costUsd += $est['usd'];
            }
        }

        return [
            'total_requests' => (int) ($row->total_requests ?? 0),
            'success_requests' => (int) ($row->success_requests ?? 0),
            'failed_requests' => (int) ($row->failed_requests ?? 0),
            'input_tokens' => (int) ($row->input_tokens ?? 0),
            'output_tokens' => (int) ($row->output_tokens ?? 0),
            'total_tokens' => (int) ($row->total_tokens ?? 0),
            'estimated_cost_usd' => $costAvailable ? round($costUsd, 4) : null,
            'estimated_cost_label' => $costAvailable ? 'Ước tính (USD)' : 'Chưa có dữ liệu giá',
            'actual_token_rows' => (int) ($row->actual_token_rows ?? 0),
            'avg_duration_ms' => (int) round((float) ($row->avg_duration_ms ?? 0)),
            'token_source_label' => 'Token thực tế do provider trả về. Không ước tính khi thiếu metadata.',
            'cost_kind_label' => 'Chi phí ước tính. Không có chi phí thực tế đã xác minh.',
        ];
    }

    /**
     * @param  array{from: Carbon, to: Carbon, model_id: string, feature: string, status: string, preset: string}  $filters
     * @return list<array{day: string, requests: int, input_tokens: int, output_tokens: int, success: int, failed: int}>
     */
    public function dailySeries(array $filters): array
    {
        $rows = $this->baseQuery($filters)
            ->selectRaw('DATE(created_at) as day')
            ->selectRaw('COUNT(*) as requests')
            ->selectRaw('SUM(COALESCE(input_tokens,0)) as input_tokens')
            ->selectRaw('SUM(COALESCE(output_tokens,0)) as output_tokens')
            ->selectRaw('SUM(CASE WHEN success = 1 THEN 1 ELSE 0 END) as success_cnt')
            ->selectRaw('SUM(CASE WHEN success = 0 THEN 1 ELSE 0 END) as failed_cnt')
            ->groupByRaw('DATE(created_at)')
            ->orderBy('day')
            ->get();

        return $rows->map(fn ($r) => [
            'day' => (string) $r->day,
            'requests' => (int) $r->requests,
            'input_tokens' => (int) $r->input_tokens,
            'output_tokens' => (int) $r->output_tokens,
            'success' => (int) $r->success_cnt,
            'failed' => (int) $r->failed_cnt,
        ])->all();
    }

    /**
     * @param  array{from: Carbon, to: Carbon, model_id: string, feature: string, status: string, preset: string}  $filters
     * @return list<array{feature: string, label: string, requests: int, input_tokens: int, output_tokens: int}>
     */
    public function featureBreakdown(array $filters): array
    {
        $rows = $this->baseQuery($filters)
            ->selectRaw('feature')
            ->selectRaw('COUNT(*) as requests')
            ->selectRaw('SUM(COALESCE(input_tokens,0)) as input_tokens')
            ->selectRaw('SUM(COALESCE(output_tokens,0)) as output_tokens')
            ->groupBy('feature')
            ->get();

        return $rows->map(fn ($r) => [
            'feature' => (string) $r->feature,
            'label' => AiUsageFeature::label((string) $r->feature),
            'requests' => (int) $r->requests,
            'input_tokens' => (int) $r->input_tokens,
            'output_tokens' => (int) $r->output_tokens,
        ])->all();
    }

    /**
     * @param  array{from: Carbon, to: Carbon, model_id: string, feature: string, status: string, preset: string}  $filters
     */
    public function paginateLogs(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        return $this->baseQuery($filters)
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /** @return array{from: Carbon, to: Carbon, model_id: string, feature: string, status: string, preset: string} */
    public function parseFilters(array $input): array
    {
        $preset = (string) ($input['preset'] ?? 'month');
        $now = Carbon::now(ReportPeriod::TZ);
        $from = $now->copy()->startOfDay();
        $to = $now->copy()->endOfDay();

        if ($preset === 'today') {
            // defaults
        } elseif ($preset === '7d') {
            $from = $now->copy()->subDays(6)->startOfDay();
        } elseif ($preset === '30d') {
            $from = $now->copy()->subDays(29)->startOfDay();
        } elseif ($preset === 'month') {
            $from = $now->copy()->startOfMonth();
        } elseif ($preset === 'custom') {
            $fromIn = trim((string) ($input['date_from'] ?? ''));
            $toIn = trim((string) ($input['date_to'] ?? ''));
            if ($fromIn !== '') {
                $from = Carbon::parse($fromIn, ReportPeriod::TZ)->startOfDay();
            }
            if ($toIn !== '') {
                $to = Carbon::parse($toIn, ReportPeriod::TZ)->endOfDay();
            }
        }

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        return [
            'from' => $from,
            'to' => $to,
            'model_id' => mb_substr(trim((string) ($input['model_id'] ?? '')), 0, 128),
            'feature' => trim((string) ($input['feature'] ?? '')),
            'status' => trim((string) ($input['status'] ?? '')),
            'preset' => $preset,
        ];
    }

    /** @return list<string> */
    public function distinctModelIds(): array
    {
        if (! $this->tableReady()) {
            return $this->configuredGeminiModelIds();
        }

        return Cache::remember(
            AiUsageDashboardCache::DISTINCT_MODELS_KEY,
            AiUsageDashboardCache::distinctModelIdsTtlSeconds(),
            function () {
                $fromLogs = AiUsageLog::query()
                    ->where('provider', AiProviderType::GEMINI)
                    ->select('model_id')
                    ->groupBy('model_id')
                    ->orderBy('model_id')
                    ->pluck('model_id')
                    ->map(fn ($id) => (string) $id)
                    ->all();

                return $this->mergeModelIdLists($fromLogs, $this->configuredGeminiModelIds());
            }
        );
    }

    /** @return list<string> */
    private function configuredGeminiModelIds(): array
    {
        if (! Schema::hasTable('ai_models')) {
            $envModel = trim((string) config('ai.gemini_model', ''));

            return $envModel !== '' ? [$envModel] : [];
        }

        return AiModel::query()
            ->where('provider', AiProviderType::GEMINI)
            ->orderBy('model_id')
            ->pluck('model_id')
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $a
     * @param  list<string>  $b
     * @return list<string>
     */
    private function mergeModelIdLists(array $a, array $b): array
    {
        return collect($a)->merge($b)->unique()->sort()->values()->all();
    }

    /** @return array<string, mixed> */
    public function geminiContext(): array
    {
        $model = AiModel::query()
            ->where('provider', AiProviderType::GEMINI)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->first();

        return [
            'provider_label' => 'Google Gemini',
            'config_name' => $model?->name,
            'model_id' => $model?->model_id ?? (string) config('ai.gemini_model', ''),
            'last_tested_at' => $model?->last_tested_at,
            'last_test_status' => $model?->last_test_status,
            'ai_studio_url' => 'https://aistudio.google.com/',
            'rate_limits_url' => 'https://ai.google.dev/gemini-api/docs/rate-limits',
        ];
    }

    /**
     * @param  array{from: Carbon, to: Carbon, model_id: string, feature: string, status: string, preset: string}  $filters
     */
    private function baseQuery(array $filters): Builder
    {
        $q = AiUsageLog::query()->whereBetween('created_at', [
            $filters['from']->copy()->timezone('UTC'),
            $filters['to']->copy()->timezone('UTC'),
        ]);
        if ($filters['model_id'] !== '') {
            $q->where('model_id', $filters['model_id']);
        }
        if ($filters['feature'] !== '' && in_array($filters['feature'], AiUsageFeature::filterable(), true)) {
            $q->where('feature', $filters['feature']);
        }
        if ($filters['status'] === 'ok') {
            $q->where('success', true);
        } elseif ($filters['status'] === 'fail') {
            $q->where('success', false);
        }

        return $q;
    }
}