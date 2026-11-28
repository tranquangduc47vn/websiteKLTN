<?php

namespace App\Services\StockReceipt;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Catalog\ProductSalePriceStatus;
use RuntimeException;

/**
 * Cảnh báo giá nhập > giá bán đã duyệt (kiểm tra server-side).
 */
final class StockReceiptMarginValidator
{
    /**
     * @param  list<array<string, mixed>>  $lines  normalized lines (variant_id, unit_cost, qty)
     * @return list<array<string, mixed>>
     */
    public function warningsForLines(array $lines): array
    {
        $out = [];
        foreach ($lines as $line) {
            $variantId = (int) ($line['variant_id'] ?? 0);
            if ($variantId <= 0) {
                continue;
            }
            $warn = $this->lineWarning($variantId, (float) ($line['unit_cost'] ?? 0));
            if ($warn !== null) {
                $out[] = $warn;
            }
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  list<int>  $confirmedVariantIds
     * @param  array<int, float>  $confirmBases  variant_id => giá bán tại lúc người dùng xác nhận modal
     */
    public function assertConfirmationsOrFail(array $lines, array $confirmedVariantIds, array $confirmBases = []): void
    {
        $confirmed = array_flip(array_map('intval', $confirmedVariantIds));
        foreach ($lines as $line) {
            $variantId = (int) ($line['variant_id'] ?? 0);
            $unitCost = (float) ($line['unit_cost'] ?? 0);
            $warn = $this->lineWarning($variantId, $unitCost);
            if ($warn !== null && ! isset($confirmed[$variantId])) {
                $sku = (string) (ProductVariant::query()->where('id', $variantId)->value('sku') ?? $variantId);
                throw new RuntimeException(
                    'Chưa xác nhận cảnh báo giá nhập cao hơn giá bán cho biến thể ' . $sku . '.'
                );
            }
            if (isset($confirmed[$variantId])) {
                $this->assertConfirmBasisFresh($variantId, $confirmBases);
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  list<int>  $confirmedVariantIds
     * @return list<array<string, mixed>>
     */
    /**
     * @param  array<int, float>  $confirmBases
     */
    public function enrichSnapshotMetadata(
        array $lines,
        array $confirmedVariantIds,
        int $adminId,
        array $confirmBases = []
    ): array {
        $confirmed = array_flip(array_map('intval', $confirmedVariantIds));
        $now = now();

        foreach ($lines as &$line) {
            $variantId = (int) ($line['variant_id'] ?? 0);
            /** @var ProductVariant|null $variant */
            $variant = ProductVariant::query()->with('product')->find($variantId);
            if (! $variant || ! $variant->product) {
                throw new RuntimeException('Biến thể không tồn tại khi ghi snapshot.');
            }

            /** @var Product $product */
            $product = $variant->product;
            $status = (string) ($product->sale_price_status ?? ProductSalePriceStatus::PENDING_SETUP);

            $salePrice = null;
            if ($status === ProductSalePriceStatus::APPROVED) {
                $final = $product->finalPrice();
                if ($final > 0) {
                    $salePrice = round($final, 2);
                }
            }

            $unitCost = (float) ($line['unit_cost'] ?? 0);
            $warning = $salePrice !== null && $unitCost > $salePrice + 0.0001;

            if ($warning && ! isset($confirmed[$variantId])) {
                throw new RuntimeException('Thiếu xác nhận cảnh báo giá nhập cho ' . $variant->sku . '.');
            }
            if ($warning && isset($confirmed[$variantId])) {
                $this->assertConfirmBasisFresh($variantId, $confirmBases);
            }

            $line['product_id'] = (int) $product->id;
            $line['sale_price_at_import'] = $salePrice;
            $line['sale_price_status_at_import'] = $status;
            $line['import_margin_warning'] = $warning ? 1 : 0;
            $line['warning_confirmed_by'] = $warning && $adminId > 0 ? $adminId : null;
            $line['warning_confirmed_at'] = $warning ? $now : null;
        }
        unset($line);

        return $lines;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function lineWarning(int $variantId, float $unitCost): ?array
    {
        if ($variantId <= 0 || $unitCost <= 0) {
            return null;
        }

        $variant = ProductVariant::query()->with('product')->find($variantId);
        if (! $variant || ! $variant->product) {
            return null;
        }

        $product = $variant->product;
        $status = (string) ($product->sale_price_status ?? ProductSalePriceStatus::PENDING_SETUP);
        if ($status !== ProductSalePriceStatus::APPROVED) {
            return null;
        }

        $salePrice = $product->finalPrice();
        if ($salePrice <= 0 || $unitCost <= $salePrice + 0.0001) {
            return null;
        }

        return [
            'variant_id' => $variantId,
            'sku' => (string) $variant->sku,
            'product_name' => (string) $product->name,
            'sale_price' => $salePrice,
            'unit_cost' => $unitCost,
            'diff' => round($unitCost - $salePrice, 2),
        ];
    }

    /**
     * @param  array<int, float>  $confirmBases
     */
    private function assertConfirmBasisFresh(int $variantId, array $confirmBases): void
    {
        if (! array_key_exists($variantId, $confirmBases)) {
            return;
        }

        $basis = round((float) $confirmBases[$variantId], 2);
        if ($basis <= 0) {
            return;
        }

        $variant = ProductVariant::query()->with('product')->find($variantId);
        if (! $variant || ! $variant->product) {
            return;
        }

        $current = $this->approvedSalePrice($variant->product);
        if ($current === null) {
            throw new RuntimeException(
                'Giá bán đã thay đổi sau khi bạn xác nhận cảnh báo. Vui lòng kiểm tra lại phiếu nhập.'
            );
        }

        if (abs($current - $basis) > 0.01) {
            throw new RuntimeException(
                'Giá bán đã thay đổi sau khi bạn xác nhận cảnh báo. Vui lòng kiểm tra lại phiếu nhập.'
            );
        }
    }

    private function approvedSalePrice(Product $product): ?float
    {
        $status = (string) ($product->sale_price_status ?? ProductSalePriceStatus::PENDING_SETUP);
        if ($status !== ProductSalePriceStatus::APPROVED) {
            return null;
        }
        $final = $product->finalPrice();
        if ($final <= 0) {
            return null;
        }

        return round($final, 2);
    }
}