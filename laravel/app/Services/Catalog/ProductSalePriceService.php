<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\ProductSalePriceHistory;
use App\Services\AuditLogService;
use App\Support\Catalog\ProductSalePriceStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Đề xuất / duyệt / từ chối giá bán. Giá hiệu lực chỉ đổi khi duyệt.
 */
final class ProductSalePriceService
{
    public function __construct(private readonly AuditLogService $audit)
    {
    }

    public function isWorkflowEnabled(): bool
    {
        return Schema::hasColumn('products', 'sale_price_status');
    }

    /**
     * Áp dụng giá từ form admin (không ghi thẳng list_price khi đã duyệt).
     *
     * @return array{ok: bool, message: string}
     */
    public function applyAdminPriceInput(Product $product, float $listPrice, float $discountAmount, int $adminId = 0): array
    {
        if (! $this->isWorkflowEnabled()) {
            $product->update([
                'list_price' => max(0, $listPrice),
                'discount_amount' => max(0, $discountAmount),
            ]);

            return ['ok' => true, 'message' => ''];
        }

        $listPrice = round(max(0, $listPrice), 2);
        $discountAmount = round(max(0, $discountAmount), 2);
        $proposedFinal = max(0.0, round($listPrice - $discountAmount, 2));

        $status = (string) ($product->sale_price_status ?? ProductSalePriceStatus::PENDING_SETUP);

        if ($proposedFinal <= 0) {
            if ($status === ProductSalePriceStatus::APPROVED) {
                return ['ok' => true, 'message' => ''];
            }

            $product->update([
                'list_price' => 0,
                'discount_amount' => 0,
                'pending_list_price' => null,
                'pending_discount_amount' => null,
                'sale_price_status' => ProductSalePriceStatus::PENDING_SETUP,
            ]);

            return ['ok' => true, 'message' => ''];
        }

        if ($status === ProductSalePriceStatus::APPROVED) {
            $unchanged = abs((float) $product->list_price - $listPrice) < 0.01
                && abs((float) $product->discount_amount - $discountAmount) < 0.01;

            if ($unchanged) {
                return ['ok' => true, 'message' => ''];
            }

            DB::transaction(function () use ($product, $listPrice, $discountAmount, $adminId) {
                $product->update([
                    'pending_list_price' => $listPrice,
                    'pending_discount_amount' => $discountAmount,
                    'sale_price_status' => ProductSalePriceStatus::PENDING_APPROVAL,
                ]);
                $this->recordHistory(
                    (int) $product->id,
                    ProductSalePriceHistory::EVENT_PROPOSED,
                    $listPrice,
                    $discountAmount,
                    (float) $product->list_price,
                    (float) $product->discount_amount,
                    $adminId > 0 ? $adminId : null,
                    'Đề xuất đổi giá sau khi đã duyệt'
                );
            });

            return ['ok' => true, 'message' => ' Giá mới đã gửi chờ duyệt — giá đang bán không đổi.'];
        }

        if ($this->matchesPending($product, $listPrice, $discountAmount)) {
            return ['ok' => true, 'message' => ''];
        }

        DB::transaction(function () use ($product, $listPrice, $discountAmount, $adminId, $status) {
            $previousList = (float) $product->list_price;
            $previousDisc = (float) $product->discount_amount;

            if ($status !== ProductSalePriceStatus::APPROVED) {
                $product->update([
                    'list_price' => 0,
                    'discount_amount' => 0,
                    'pending_list_price' => $listPrice,
                    'pending_discount_amount' => $discountAmount,
                    'sale_price_status' => ProductSalePriceStatus::PENDING_APPROVAL,
                ]);
            }

            $this->recordHistory(
                (int) $product->id,
                ProductSalePriceHistory::EVENT_PROPOSED,
                $listPrice,
                $discountAmount,
                $previousList,
                $previousDisc,
                $adminId > 0 ? $adminId : null,
                null
            );
        });

        return ['ok' => true, 'message' => ' Giá đã gửi chờ duyệt trước khi bán trên web.'];
    }

    /**
     * Admin catalog: áp dụng giá ngay, không qua hàng đợi duyệt.
     *
     * @return array{ok: bool, message: string}
     */
    public function applyDirectPrice(Product $product, float $listPrice, float $discountAmount, int $adminId = 0): array
    {
        if (! $this->isWorkflowEnabled()) {
            $product->update([
                'list_price' => max(0, $listPrice),
                'discount_amount' => max(0, $discountAmount),
            ]);

            return ['ok' => true, 'message' => ''];
        }

        $listPrice = round(max(0, $listPrice), 2);
        $discountAmount = round(max(0, $discountAmount), 2);
        $final = max(0.0, round($listPrice - $discountAmount, 2));

        if ($final <= 0) {
            $product->update([
                'list_price' => 0,
                'discount_amount' => 0,
                'pending_list_price' => null,
                'pending_discount_amount' => null,
                'sale_price_status' => ProductSalePriceStatus::PENDING_SETUP,
            ]);

            return ['ok' => true, 'message' => ''];
        }

        $unchanged = abs((float) $product->list_price - $listPrice) < 0.01
            && abs((float) $product->discount_amount - $discountAmount) < 0.01
            && (string) ($product->sale_price_status ?? '') === ProductSalePriceStatus::APPROVED
            && $product->pending_list_price === null
            && $product->pending_discount_amount === null;

        if ($unchanged) {
            return ['ok' => true, 'message' => ''];
        }

        $prevList = (float) $product->list_price;
        $prevDisc = (float) $product->discount_amount;

        DB::transaction(function () use ($product, $listPrice, $discountAmount, $adminId, $prevList, $prevDisc) {
            $product->update([
                'list_price' => $listPrice,
                'discount_amount' => $discountAmount,
                'pending_list_price' => null,
                'pending_discount_amount' => null,
                'sale_price_status' => ProductSalePriceStatus::APPROVED,
                'sale_price_approved_at' => now(),
                'sale_price_approved_by' => $adminId > 0 ? $adminId : null,
            ]);

            $this->recordHistory(
                (int) $product->id,
                ProductSalePriceHistory::EVENT_APPROVED,
                $listPrice,
                $discountAmount,
                $prevList,
                $prevDisc,
                $adminId > 0 ? $adminId : null,
                'Admin catalog — áp dụng trực tiếp'
            );
        });

        return ['ok' => true, 'message' => ''];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function approve(Product $product, int $adminId, ?string $note = null): array
    {
        if (! $this->isWorkflowEnabled()) {
            return ['ok' => false, 'message' => 'Hệ thống duyệt giá chưa được kích hoạt trên database.'];
        }

        $status = (string) ($product->sale_price_status ?? '');
        if ($status !== ProductSalePriceStatus::PENDING_APPROVAL) {
            return ['ok' => false, 'message' => 'Sản phẩm không ở trạng thái chờ duyệt giá.'];
        }

        $list = $product->pending_list_price;
        $disc = $product->pending_discount_amount;
        if ($list === null && $disc === null) {
            $list = $product->list_price;
            $disc = $product->discount_amount;
        }

        $listF = round((float) $list, 2);
        $discF = round((float) $disc, 2);
        $final = max(0.0, round($listF - $discF, 2));
        if ($final <= 0) {
            return ['ok' => false, 'message' => 'Không thể duyệt giá bán 0đ hoặc không hợp lệ.'];
        }

        $prevList = (float) $product->list_price;
        $prevDisc = (float) $product->discount_amount;

        DB::transaction(function () use ($product, $listF, $discF, $adminId, $note, $prevList, $prevDisc) {
            $product->update([
                'list_price' => $listF,
                'discount_amount' => $discF,
                'pending_list_price' => null,
                'pending_discount_amount' => null,
                'sale_price_status' => ProductSalePriceStatus::APPROVED,
                'sale_price_approved_at' => now(),
                'sale_price_approved_by' => $adminId > 0 ? $adminId : null,
            ]);

            $this->recordHistory(
                (int) $product->id,
                ProductSalePriceHistory::EVENT_APPROVED,
                $listF,
                $discF,
                $prevList,
                $prevDisc,
                $adminId > 0 ? $adminId : null,
                $note
            );
            $this->audit->record(
                'product.price_approve',
                'Duyệt giá bán sản phẩm #' . $product->id,
                'product',
                (int) $product->id,
                ['list_price' => $prevList, 'discount_amount' => $prevDisc],
                ['list_price' => $listF, 'discount_amount' => $discF],
                'product.price_approve:' . $product->id . ':' . $listF . ':' . $discF
            );
        });

        return ['ok' => true, 'message' => 'Đã duyệt giá bán cho sản phẩm «' . $product->name . '».'];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function reject(Product $product, int $adminId, ?string $note = null): array
    {
        if (! $this->isWorkflowEnabled()) {
            return ['ok' => false, 'message' => 'Hệ thống duyệt giá chưa được kích hoạt trên database.'];
        }

        if ((string) ($product->sale_price_status ?? '') !== ProductSalePriceStatus::PENDING_APPROVAL) {
            return ['ok' => false, 'message' => 'Sản phẩm không có đề xuất giá đang chờ.'];
        }

        $pendingList = (float) ($product->pending_list_price ?? 0);
        $pendingDisc = (float) ($product->pending_discount_amount ?? 0);
        $hadApproved = $product->finalPrice() > 0;

        DB::transaction(function () use ($product, $adminId, $note, $pendingList, $pendingDisc, $hadApproved) {
            $nextStatus = $hadApproved
                ? ProductSalePriceStatus::APPROVED
                : ProductSalePriceStatus::PENDING_SETUP;

            $product->update([
                'pending_list_price' => null,
                'pending_discount_amount' => null,
                'sale_price_status' => $nextStatus,
            ]);

            $this->recordHistory(
                (int) $product->id,
                ProductSalePriceHistory::EVENT_REJECTED,
                $pendingList,
                $pendingDisc,
                (float) $product->list_price,
                (float) $product->discount_amount,
                $adminId > 0 ? $adminId : null,
                $note
            );
            $this->audit->record(
                'product.price_reject',
                'Từ chối giá bán sản phẩm #' . $product->id,
                'product',
                (int) $product->id,
                ['pending_list_price' => $pendingList, 'pending_discount_amount' => $pendingDisc],
                ['sale_price_status' => $nextStatus]
            );
        });

        return ['ok' => true, 'message' => 'Đã từ chối đề xuất giá. Giá đang bán giữ nguyên.'];
    }

    private function matchesPending(Product $product, float $listPrice, float $discountAmount): bool
    {
        if ($product->pending_list_price === null && $product->pending_discount_amount === null) {
            return false;
        }

        return abs((float) $product->pending_list_price - $listPrice) < 0.01
            && abs((float) $product->pending_discount_amount - $discountAmount) < 0.01;
    }

    private function recordHistory(
        int $productId,
        string $event,
        float $listPrice,
        float $discountAmount,
        float $previousList,
        float $previousDiscount,
        ?int $adminId,
        ?string $note
    ): void {
        if (! Schema::hasTable('product_sale_price_history')) {
            return;
        }

        ProductSalePriceHistory::query()->create([
            'product_id' => $productId,
            'event_type' => $event,
            'list_price' => $listPrice,
            'discount_amount' => $discountAmount,
            'previous_list_price' => $previousList,
            'previous_discount_amount' => $previousDiscount,
            'admin_id' => $adminId,
            'note' => $note,
            'created_at' => now(),
        ]);
    }
}