<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantExpansion;
use App\Services\ProductAdminService;
use App\Support\Catalog\ProductSubmissionStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class ProductVariantExpansionService
{
    public function __construct(
        private readonly ProductAdminService $products,
    ) {}

    public function workflowReady(): bool
    {
        return Schema::hasTable('product_variant_expansions');
    }

    public function assertWorkflowReady(): void
    {
        if (! $this->workflowReady()) {
            throw new RuntimeException('Chức năng bổ sung biến thể chưa được kích hoạt trên database (chạy migration).');
        }
    }

  public function assertProductEligible(Product $product): void
    {
        if ((string) $product->status !== Product::STATUS_ACTIVE) {
            throw new RuntimeException('Sản phẩm không đang kinh doanh.');
        }
        if (Schema::hasColumn($product->getTable(), 'submission_status')) {
            if ((string) ($product->submission_status ?? '') !== ProductSubmissionStatus::PUBLISHED) {
                throw new RuntimeException('Chỉ được bổ sung biến thể cho sản phẩm đã công khai.');
            }
        }
    }

    /** @return array<string, true> color||size */
    public function existingActivePairKeys(int $productId): array
    {
        $keys = [];
        foreach (ProductVariant::query()
            ->where('product_id', $productId)
            ->where('status', ProductVariant::STATUS_ACTIVE)
            ->get(['color_name', 'size_name']) as $row) {
            $keys[(string) $row->color_name . '||' . (string) $row->size_name] = true;
        }

        return $keys;
    }

    /**
     * @param  array<string, list<string>>  $colorSizes
     * @return list<array{color: string, size: string}>
     */
    public function filterOnlyNewPairs(int $productId, array $colorSizes): array
    {
        $all = $this->products->pairsFromColorSizes($colorSizes);
        if ($all === []) {
            throw new RuntimeException('Chọn ít nhất một cặp màu/size mới.');
        }
        $existing = $this->existingActivePairKeys($productId);
        $new = [];
        $duplicates = [];
        foreach ($all as $pair) {
            $key = $pair['color'] . '||' . $pair['size'];
            if (isset($existing[$key])) {
                $duplicates[] = $pair['color'] . ' / ' . $pair['size'];
                continue;
            }
            $new[] = $pair;
        }
        if ($new === []) {
            throw new RuntimeException('Tất cả cặp đã chọn đều đã tồn tại trên sản phẩm.');
        }
        if ($duplicates !== []) {
            throw new RuntimeException('Các biến thể đã có, không được chọn lại: ' . implode(', ', array_slice($duplicates, 0, 8))
                . (count($duplicates) > 8 ? '…' : ''));
        }

        return $new;
    }

    /**
     * @param  array<string, list<string>>  $colorSizes
     */
    public function create(int $productId, array $colorSizes, ?string $commonCostRaw, int $adminId): ProductVariantExpansion
    {
        $this->assertWorkflowReady();
        $product = Product::query()->find($productId);
        if (! $product) {
            throw new RuntimeException('Không tìm thấy sản phẩm.');
        }
        $this->assertProductEligible($product);
        $this->filterOnlyNewPairs($productId, $colorSizes);

        $hasPending = ProductVariantExpansion::query()
            ->where('product_id', $productId)
            ->where('status', ProductVariantExpansion::STATUS_PENDING)
            ->exists();
        if ($hasPending) {
            throw new RuntimeException('Sản phẩm đang có đề xuất bổ sung biến thể chờ duyệt.');
        }

        $common = null;
        if ($commonCostRaw !== null && $commonCostRaw !== '') {
            $parsed = ProductAdminService::parsePrice($commonCostRaw);
            if ($parsed < 0) {
                throw new RuntimeException('Giá vốn không hợp lệ.');
            }
            $common = $parsed;
        } else {
            throw new RuntimeException('Vui lòng nhập giá vốn cho biến thể mới.');
        }

        return ProductVariantExpansion::query()->create([
            'product_id' => $productId,
            'status' => ProductVariantExpansion::STATUS_PENDING,
            'color_sizes' => $colorSizes,
            'common_cost_price' => $common,
            'created_by' => $adminId > 0 ? $adminId : null,
        ]);
    }

    /** @return array{total: int, rows: \Illuminate\Support\Collection, offset: int} */
    public function listForSubmitter(int $adminId, array $filters, int $offset): array
    {
        $this->assertWorkflowReady();
        $offset = max(0, $offset);
        $perPage = ProductAdminService::PER_PAGE;
        $query = DB::table('product_variant_expansions as e')
            ->join('products as p', 'p.id', '=', 'e.product_id')
            ->join('categories as c', 'c.id', '=', 'p.category_id')
            ->where('e.created_by', $adminId);

        $tab = (string) ($filters['tab'] ?? '');
        if ($tab !== '' && in_array($tab, $this->statuses(), true)) {
            $query->where('e.status', $tab);
        }
        $name = trim((string) ($filters['name'] ?? ''));
        if ($name !== '') {
            $query->where('p.name', 'like', '%' . addcslashes($name, '%_\\') . '%');
        }

        $total = (int) (clone $query)->count();
        $rows = $query
            ->orderByDesc('e.updated_at')
            ->orderByDesc('e.id')
            ->offset($offset)
            ->limit($perPage)
            ->get([
                'e.id',
                'e.status',
                'e.created_at',
                'e.color_sizes',
                'e.product_id',
                'p.name as product_name',
                'c.name as category_name',
                DB::raw('(SELECT path FROM product_images WHERE product_id = p.id AND variant_id IS NULL AND is_primary = 1 ORDER BY id LIMIT 1) as image_link'),
            ]);

        return ['total' => $total, 'rows' => $rows, 'offset' => $offset];
    }

    /** @return array{total: int, rows: \Illuminate\Support\Collection, offset: int} */
    public function listForReview(array $filters, int $offset): array
    {
        $this->assertWorkflowReady();
        $offset = max(0, $offset);
        $perPage = ProductAdminService::PER_PAGE;
        $query = DB::table('product_variant_expansions as e')
            ->join('products as p', 'p.id', '=', 'e.product_id')
            ->join('categories as c', 'c.id', '=', 'p.category_id')
            ->leftJoin('admins as creator', 'creator.id', '=', 'e.created_by');

        $tab = (string) ($filters['tab'] ?? ProductVariantExpansion::STATUS_PENDING);
        if ($tab !== 'all' && in_array($tab, $this->statuses(), true)) {
            $query->where('e.status', $tab);
        }

        $name = trim((string) ($filters['name'] ?? ''));
        if ($name !== '') {
            $query->where('p.name', 'like', '%' . addcslashes($name, '%_\\') . '%');
        }

        $total = (int) (clone $query)->count();
        $rows = $query
            ->orderByDesc('e.created_at')
            ->orderByDesc('e.id')
            ->offset($offset)
            ->limit($perPage)
            ->get([
                'e.id',
                'e.status',
                'e.created_at',
                'e.color_sizes',
                'e.product_id',
                'p.name as product_name',
                'c.name as category_name',
                'creator.name as creator_name',
                DB::raw('(SELECT path FROM product_images WHERE product_id = p.id AND variant_id IS NULL AND is_primary = 1 ORDER BY id LIMIT 1) as image_link'),
            ]);

        return ['total' => $total, 'rows' => $rows, 'offset' => $offset];
    }

    /** @return list<string> */
    public function statuses(): array
    {
        return [
            ProductVariantExpansion::STATUS_PENDING,
            ProductVariantExpansion::STATUS_APPROVED,
            ProductVariantExpansion::STATUS_REJECTED,
        ];
    }

    /** @return array{total: int, rows: \Illuminate\Support\Collection, offset: int} */
    public function searchEligibleProducts(string $name, int $offset): array
    {
        $offset = max(0, $offset);
        $perPage = ProductAdminService::PER_PAGE;
        $query = Product::query()
            ->where('status', Product::STATUS_ACTIVE);
        if (Schema::hasColumn('products', 'submission_status')) {
            $query->where('submission_status', ProductSubmissionStatus::PUBLISHED);
        }
        $name = trim($name);
        if ($name !== '') {
            $query->where('name', 'like', '%' . addcslashes($name, '%_\\') . '%');
        }
        $total = (int) (clone $query)->count();
        $rows = $query
            ->orderByDesc('products.id')
            ->offset($offset)
            ->limit($perPage)
            ->get([
                'products.id',
                'products.name',
                'products.category_id',
                DB::raw('(SELECT path FROM product_images WHERE product_id = products.id AND variant_id IS NULL AND is_primary = 1 ORDER BY id LIMIT 1) as image_link'),
            ]);

        return ['total' => $total, 'rows' => $rows, 'offset' => $offset];
    }

    public function pairCountFromColorSizes(array $colorSizes): int
    {
        return count($this->products->pairsFromColorSizes($colorSizes));
    }

    /** @return array{ok: bool, message: string} */
    public function approve(ProductVariantExpansion $expansion, int $reviewerId): array
    {
        if ((string) $expansion->status !== ProductVariantExpansion::STATUS_PENDING) {
            return ['ok' => false, 'message' => 'Đề xuất không ở trạng thái chờ duyệt.'];
        }

        try {
            DB::transaction(function () use ($expansion, $reviewerId) {
                $product = Product::query()->find($expansion->product_id);
                if (! $product) {
                    throw new RuntimeException('Không tìm thấy sản phẩm.');
                }
                $this->assertProductEligible($product);
                $colorSizes = is_array($expansion->color_sizes) ? $expansion->color_sizes : [];
                $pairs = $this->filterOnlyNewPairs((int) $product->id, $colorSizes);
                $cost = (float) ($expansion->common_cost_price ?? 0);
                $this->products->syncVariantPairs((int) $product->id, $pairs, max(0, $cost), false);

                $expansion->update([
                    'status' => ProductVariantExpansion::STATUS_APPROVED,
                    'reviewed_by' => $reviewerId > 0 ? $reviewerId : null,
                    'reviewed_at' => now(),
                    'rejection_reason' => null,
                ]);
            });
        } catch (RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        return ['ok' => true, 'message' => 'Đã duyệt và thêm biến thể vào sản phẩm.'];
    }

    /** @return array{ok: bool, message: string} */
    public function reject(ProductVariantExpansion $expansion, int $reviewerId, string $reason): array
    {
        if ((string) $expansion->status !== ProductVariantExpansion::STATUS_PENDING) {
            return ['ok' => false, 'message' => 'Đề xuất không ở trạng thái chờ duyệt.'];
        }

        $expansion->update([
            'status' => ProductVariantExpansion::STATUS_REJECTED,
            'reviewed_by' => $reviewerId > 0 ? $reviewerId : null,
            'reviewed_at' => now(),
            'rejection_reason' => $reason,
        ]);

        return ['ok' => true, 'message' => 'Đã từ chối đề xuất bổ sung biến thể.'];
    }
}