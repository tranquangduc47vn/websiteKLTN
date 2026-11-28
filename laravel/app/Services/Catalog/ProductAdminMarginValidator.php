<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Collection;

/** Cảnh báo khi giá bán (sau giảm) thấp hơn giá vốn biến thể. */
final class ProductAdminMarginValidator
{
    /**
     * @param  array<int|string, array<string, mixed>>  $variantRaw
     * @return list<array{variant_id: int, sku: string, cost_price: float, final_sale: float}>
     */
    public function warnings(Product $product, float $listPrice, float $discountAmount, array $variantRaw): array
    {
        $listPrice = max(0.0, round($listPrice, 2));
        $discountAmount = max(0.0, round($discountAmount, 2));
        $pct = $listPrice > 0
            ? min(100.0, max(0.0, round($discountAmount / $listPrice * 100, 4)))
            : 0.0;
        $multiplier = max(0.0, 1 - ($pct / 100));

        if ($variantRaw === []) {
            return [];
        }

        $ids = array_values(array_filter(array_map('intval', array_keys($variantRaw))));
        if ($ids === []) {
            return [];
        }

        /** @var Collection<int, ProductVariant> $variants */
        $variants = ProductVariant::query()->where('product_id', $product->id)->whereIn('id', $ids)->get()->keyBy('id');

        $out = [];
        foreach ($variantRaw as $key => $fields) {
            if (! is_array($fields)) {
                continue;
            }
            $variantId = (int) $key;
            /** @var ProductVariant|null $variant */
            $variant = $variants->get($variantId);
            if (! $variant) {
                continue;
            }

            $cost = $this->parseMoney($fields['cost_price'] ?? $variant->cost_price);
            if ($cost <= 0) {
                continue;
            }

            $ownList = $this->parseMoney($fields['sale_price'] ?? $variant->sale_price);
            $base = $ownList > 0 ? $ownList : $listPrice;
            if ($base <= 0) {
                continue;
            }

            $finalSale = max(0.0, round($base * $multiplier, 2));
            if ($finalSale + 0.0001 < $cost) {
                $out[] = [
                    'variant_id' => $variantId,
                    'sku' => (string) $variant->sku,
                    'cost_price' => $cost,
                    'final_sale' => $finalSale,
                ];
            }
        }

        return $out;
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $variantRaw
     */
    public function assertConfirmedOrFail(Product $product, float $listPrice, float $discountAmount, array $variantRaw, mixed $confirmed): void
    {
        $warnings = $this->warnings($product, $listPrice, $discountAmount, $variantRaw);
        if ($warnings === []) {
            return;
        }

        if ($this->isConfirmed($confirmed)) {
            return;
        }

        $skuList = implode(', ', array_map(fn ($w) => $w['sku'], $warnings));
        throw new \RuntimeException(
            'Giá bán sau giảm thấp hơn giá vốn tại biến thể: ' . $skuList . '. '
            . 'Vui lòng kiểm tra lại hoặc xác nhận bạn vẫn muốn lưu (bán lỗ).'
        );
    }

    private function isConfirmed(mixed $value): bool
    {
        if ($value === true || $value === 1) {
            return true;
        }

        $s = strtolower(trim((string) $value));

        return in_array($s, ['1', 'true', 'yes', 'on'], true);
    }

    private function parseMoney(mixed $raw): float
    {
        if (is_numeric($raw)) {
            return max(0.0, round((float) $raw, 2));
        }

        $digits = preg_replace('/\D/', '', (string) $raw) ?? '';

        return $digits === '' ? 0.0 : max(0.0, round((float) $digits, 2));
    }
}