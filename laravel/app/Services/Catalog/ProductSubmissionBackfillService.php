<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Support\Catalog\ProductSubmissionStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gán submission_status ban đầu cho sản phẩm cũ — không tạo product_submission_history.
 */
final class ProductSubmissionBackfillService
{
    /** @var list<string> */
    public const PROTECTED_DATABASES = [
        'webshop',
        'webshop_legacy_pre_v2',
        'webshop_v2_migration',
        'webshop_v2_cutover',
    ];

    public function tableReady(): bool
    {
        return Schema::hasTable('products')
            && Schema::hasColumn('products', 'submission_status');
    }

    public function assertBackfillAllowed(): void
    {
        $db = (string) DB::connection()->getDatabaseName();
        if (in_array($db, self::PROTECTED_DATABASES, true)) {
            throw new \RuntimeException(
                'Từ chối backfill submission trên database được bảo vệ: ' . $db
                . '. Chạy trên DB staging hoặc webshop_variant_checkout_e2e_test khi đã phê duyệt.'
            );
        }
    }

    /**
     * @return array{dry_run: bool, total: int, published: int, draft: int, skipped: int, updated: int}
     */
    public function run(bool $dryRun = false, bool $enforceProtectedDatabase = true): array
    {
        if (! $this->tableReady()) {
            throw new \RuntimeException('Cột products.submission_status chưa tồn tại.');
        }

        if ($enforceProtectedDatabase) {
            $this->assertBackfillAllowed();
        }

        $productIdsWithOrders = DB::table('order_items')
            ->distinct()
            ->pluck('product_id')
            ->map(fn ($id) => (int) $id)
            ->flip()
            ->all();

        $stats = [
            'dry_run' => $dryRun,
            'total' => 0,
            'published' => 0,
            'draft' => 0,
            'skipped' => 0,
            'updated' => 0,
        ];

        DB::table('products')
            ->orderBy('id')
            ->chunkById(100, function ($rows) use ($dryRun, $productIdsWithOrders, &$stats) {
                foreach ($rows as $row) {
                    $stats['total']++;
                    $id = (int) $row->id;
                    $target = $this->resolveLegacyStatus($row, isset($productIdsWithOrders[$id]));
                    if ($target === ProductSubmissionStatus::PUBLISHED) {
                        $stats['published']++;
                    } else {
                        $stats['draft']++;
                    }

                    $current = (string) ($row->submission_status ?? '');
                    if ($current === $target) {
                        $stats['skipped']++;

                        continue;
                    }

                    if (! $dryRun) {
                        DB::table('products')->where('id', $id)->update([
                            'submission_status' => $target,
                        ]);
                    }
                    $stats['updated']++;
                }
            });

        return $stats;
    }

    /**
     * Quy tắc bảo toàn storefront legacy (trước khi bật cổng submission).
     * Không dùng pending/rejected; không ghi lịch sử.
     */
    public function resolveLegacyStatus(object $row, bool $hasOrderItems): string
    {
        $sold = (int) ($row->sold_count ?? 0);
        $status = (string) ($row->status ?? Product::STATUS_ACTIVE);
        $list = (float) ($row->list_price ?? 0);
        $disc = (float) ($row->discount_amount ?? 0);
        $final = max(0.0, round($list - $disc, 2));

        if ($hasOrderItems || $sold > 0) {
            return ProductSubmissionStatus::PUBLISHED;
        }

        if ($status === Product::STATUS_ACTIVE && $final > 0) {
            return ProductSubmissionStatus::PUBLISHED;
        }

        return ProductSubmissionStatus::DRAFT;
    }
}