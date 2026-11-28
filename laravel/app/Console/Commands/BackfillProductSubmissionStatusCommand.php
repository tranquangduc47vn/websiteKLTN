<?php

namespace App\Console\Commands;

use App\Services\Catalog\ProductSubmissionBackfillService;
use Illuminate\Console\Command;

class BackfillProductSubmissionStatusCommand extends Command
{
    protected $signature = 'products:backfill-submission-status
        {--dry-run : Chỉ in thống kê, không UPDATE}';

    protected $description = 'Gán submission_status cho sản phẩm cũ (không ghi product_submission_history).';

    public function handle(ProductSubmissionBackfillService $backfill): int
    {
        $dryRun = (bool) $this->option('dry-run');

        try {
            if (! $backfill->tableReady()) {
                $this->error('Chưa có cột products.submission_status — chạy migration trước.');

                return self::FAILURE;
            }
            $stats = $backfill->run($dryRun);
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(($dryRun ? '[DRY RUN] ' : '') . 'Hoàn tất backfill submission_status.');
        $this->table(
            ['Chỉ số', 'Giá trị'],
            collect($stats)->except('dry_run')->map(fn ($v, $k) => [$k, $v])->values()->all()
        );

        if ($dryRun && ($stats['updated'] ?? 0) > 0) {
            $this->comment('Chạy lại không có --dry-run để áp dụng (chỉ trên DB đã được phê duyệt).');
        }

        return self::SUCCESS;
    }
}