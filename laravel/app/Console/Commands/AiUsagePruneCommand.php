<?php

namespace App\Console\Commands;

use App\Services\Ai\AiUsageRetentionService;
use Illuminate\Console\Command;

class AiUsagePruneCommand extends Command
{
    protected $signature = 'ai:usage-prune
        {--max-batches=20 : Số batch tối đa mỗi lần chạy}
        {--batch-size= : Ghi đè kích thước batch}';

    protected $description = 'Xóa ai_usage_logs cũ theo AI_USAGE_LOG_RETENTION_DAYS (batch). retention=0 → không làm gì.';

    public function handle(AiUsageRetentionService $retention): int
    {
        if ($retention->retentionDays() <= 0) {
            $this->info('AI_USAGE_LOG_RETENTION_DAYS=0 — không purge (mặc định an toàn).');

            return self::SUCCESS;
        }

        if (! $retention->enabled()) {
            $this->warn('Bảng ai_usage_logs chưa sẵn sàng — bỏ qua.');

            return self::SUCCESS;
        }

        try {
            $retention->assertPurgeAllowed();
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $maxBatches = max(1, (int) $this->option('max-batches'));
        $batchSize = $this->option('batch-size') !== null
            ? max(50, (int) $this->option('batch-size'))
            : null;

        $total = 0;
        for ($i = 0; $i < $maxBatches; $i++) {
            $deleted = $retention->pruneBatch($batchSize);
            if ($deleted === 0) {
                break;
            }
            $total += $deleted;
            $this->line("Batch ".($i + 1).": deleted {$deleted}");
        }

        $this->info("Purge hoàn tất — tổng {$total} dòng (retention {$retention->retentionDays()} ngày).");

        return self::SUCCESS;
    }
}