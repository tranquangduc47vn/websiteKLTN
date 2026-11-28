<?php

namespace App\Support\Catalog;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * Cổng công khai theo submission (chưa gắn storefront cho đến Phase 3).
 * Khi tắt: mọi sản phẩm pass (giữ hành vi cũ).
 */
final class ProductSubmissionGate
{
    public static function enabled(): bool
    {
        return (bool) config('product_submission.gate_enabled', false);
    }

    public static function passes(Product $product): bool
    {
        if (! self::enabled()) {
            return true;
        }

        if (! Schema::hasColumn($product->getTable(), 'submission_status')) {
            return true;
        }

        $status = (string) ($product->getAttributes()['submission_status'] ?? $product->submission_status ?? '');

        return ProductSubmissionStatus::storefrontVisible($status);
    }

    /** @param  Builder<Product>  $query */
    public static function applyToQuery(Builder $query): Builder
    {
        if (! self::enabled()) {
            return $query;
        }

        $table = $query->getModel()->getTable();
        if (! Schema::hasColumn($table, 'submission_status')) {
            return $query;
        }

        return $query->where($table . '.submission_status', ProductSubmissionStatus::PUBLISHED);
    }

    /** Listing storefront: active + tồn + sellable + (tuỳ chọn) submission published. */
    public static function listingQuery(): Builder
    {
        return self::applyToQuery(
            Product::query()->active()->inStock()->sellable()
        );
    }
}