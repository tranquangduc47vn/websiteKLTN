<?php

namespace App\Services\Ai;

use App\Models\AiUsageLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AiUsageRetentionService
{
    public function retentionDays(): int
    {
        return max(0, (int) config('ai.usage_log_retention_days', 0));
    }

    public function batchSize(): int
    {
        return max(50, min(5000, (int) config('ai.usage_prune_batch_size', 500)));
    }

    public function enabled(): bool
    {
        return $this->retentionDays() > 0 && Schema::hasTable('ai_usage_logs');
    }

    /**
     * Chặn purge trên DB production mặc định trừ khi có cờ vận hành rõ ràng.
     */
    public function assertPurgeAllowed(): void
    {
        $db = (string) DB::selectOne('SELECT DATABASE() AS n')->n;
        $liveNames = array_filter(array_map('trim', explode(',', (string) env('AI_USAGE_LIVE_DATABASES', 'webshop'))));
        if (in_array($db, $liveNames, true) && ! filter_var(env('AI_USAGE_ALLOW_LIVE_PURGE', false), FILTER_VALIDATE_BOOL)) {
            throw new \RuntimeException(
                "Refusing purge on database «{$db}». Set AI_USAGE_ALLOW_LIVE_PURGE=true only with explicit ops approval."
            );
        }
    }

  /**
   * Xóa một batch log cũ hơn retention. Trả về số dòng đã xóa.
   */
    public function pruneBatch(?int $batchSize = null): int
    {
        if (! $this->enabled()) {
            return 0;
        }

        $this->assertPurgeAllowed();

        $cutoff = Carbon::now()->subDays($this->retentionDays())->endOfDay();
        $limit = $batchSize ?? $this->batchSize();

        $ids = AiUsageLog::query()
            ->where('created_at', '<', $cutoff)
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        if ($ids->isEmpty()) {
            return 0;
        }

        return AiUsageLog::query()->whereIn('id', $ids)->delete();
    }
}