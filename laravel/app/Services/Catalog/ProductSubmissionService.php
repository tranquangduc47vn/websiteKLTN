<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductSubmissionHistory;
use App\Services\ProductAdminService;
use App\Support\Admin\ProductImageStore;
use App\Support\Catalog\ProductSalePriceStatus;
use App\Support\Catalog\ProductSubmissionStatus;
use App\Support\HtmlSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class ProductSubmissionService
{
    public function __construct(
        private readonly ProductAdminService $products,
        private readonly ProductImageStore $images,
        private readonly \App\Services\AuditLogService $audit,
    ) {}

    public function workflowReady(): bool
    {
        return Schema::hasTable('products')
            && Schema::hasColumn('products', 'submission_status')
            && Schema::hasTable('product_submission_history');
    }

    public function assertWorkflowReady(): void
    {
        if (! $this->workflowReady()) {
            throw new RuntimeException('Workflow đề xuất sản phẩm chưa được kích hoạt trên database.');
        }
    }

    /** @return list<string> */
  public static function submittableStatuses(): array
    {
        return [
            ProductSubmissionStatus::DRAFT,
            ProductSubmissionStatus::REJECTED,
        ];
    }

    /** @return list<string> */
    public static function editableBySubmitterStatuses(): array
    {
        return [
            ProductSubmissionStatus::DRAFT,
            ProductSubmissionStatus::REJECTED,
        ];
    }

    public function isOwner(Product $product, int $adminId): bool
    {
        if ($adminId <= 0) {
            return false;
        }
        if (! Schema::hasColumn($product->getTable(), 'created_by')) {
            return false;
        }

        return (int) ($product->created_by ?? 0) === $adminId;
    }

    public function assertSubmitterCanEdit(Product $product, int $adminId): void
    {
        if (! in_array((string) ($product->submission_status ?? ''), self::editableBySubmitterStatuses(), true)) {
            throw new RuntimeException('Sản phẩm không ở trạng thái cho phép chỉnh sửa.');
        }
        if (! $this->isOwner($product, $adminId)) {
            throw new RuntimeException('Bạn không thể chỉnh sửa đề xuất của người khác.');
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<UploadedFile>  $gallery
     */
    public function createDraft(array $input, ?UploadedFile $image, array $gallery, int $adminId): Product
    {
        $this->assertWorkflowReady();

        return DB::transaction(function () use ($input, $image, $gallery, $adminId) {
            $variantPairs = $this->products->variantPairsFromSubmissionInput($input);

            $createData = [
                'name' => (string) $input['name'],
                'content' => HtmlSanitizer::clean((string) ($input['content'] ?? '')),
                'category_id' => (int) $input['catalog_id'],
                'list_price' => 0,
                'discount_amount' => 0,
                'status' => Product::STATUS_ACTIVE,
                'view_count' => 0,
                'sold_count' => 0,
                'rating_total' => 0,
                'rating_count' => 0,
                'code' => 'TMP' . bin2hex(random_bytes(6)),
                'submission_status' => ProductSubmissionStatus::DRAFT,
                'created_by' => $adminId > 0 ? $adminId : null,
            ];

            $product = Product::query()->create($createData);
            $product->update(['code' => 'SP' . str_pad((string) $product->id, 5, '0', STR_PAD_LEFT)]);

            $this->storeImages($product, $image, $gallery, $input, null);
            $this->products->syncVariantPairs((int) $product->id, $variantPairs, 0);
            $this->products->applySubmissionVariantCosts((int) $product->id, $input, $adminId);

            $this->recordHistory(
                (int) $product->id,
                ProductSubmissionHistory::EVENT_DRAFT_SAVED,
                null,
                ProductSubmissionStatus::DRAFT,
                $adminId,
                'Tạo bản nháp'
            );

            $fresh = $product->fresh();
            $this->audit->record(
                'product.create',
                'Tạo đề xuất sản phẩm ' . (string) $fresh->name,
                'product',
                (int) $fresh->id,
                null,
                ['name' => (string) $fresh->name, 'submission_status' => (string) $fresh->submission_status],
                'product.create:' . $fresh->id
            );

            return $fresh;
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<UploadedFile>  $gallery
     */
    public function updateDraft(Product $product, array $input, ?UploadedFile $image, array $gallery, int $adminId): Product
    {
        $this->assertWorkflowReady();
        $this->assertSubmitterCanEdit($product, $adminId);

        return DB::transaction(function () use ($product, $input, $image, $gallery, $adminId) {
            $this->lockProductRow((int) $product->id, (string) ($product->submission_status ?? ''));

            $variantPairs = $this->products->variantPairsFromSubmissionInput($input);

            $product->update([
                'name' => (string) $input['name'],
                'content' => HtmlSanitizer::clean((string) ($input['content'] ?? '')),
                'category_id' => (int) $input['catalog_id'],
            ]);

            $this->storeImages($product->fresh(), $image, $gallery, $input, $product);
            $this->products->syncVariantPairs((int) $product->id, $variantPairs, 0);
            $this->products->applySubmissionVariantCosts((int) $product->id, $input, $adminId);

            $this->recordHistory(
                (int) $product->id,
                ProductSubmissionHistory::EVENT_DRAFT_SAVED,
                (string) $product->submission_status,
                ProductSubmissionStatus::DRAFT,
                $adminId,
                'Cập nhật bản nháp'
            );

            return $product->fresh();
        });
    }

    public function submit(Product $product, int $adminId): array
    {
        $this->assertWorkflowReady();
        $this->assertSubmitterCanEdit($product, $adminId);

        if ((string) ($product->submission_status ?? '') === ProductSubmissionStatus::PUBLISHED) {
            return ['ok' => false, 'message' => 'Sản phẩm đã công khai, không thể gửi duyệt lại.'];
        }

        if (! $product->image_link) {
            return ['ok' => false, 'message' => 'Cần ảnh đại diện trước khi gửi duyệt.'];
        }

        $from = (string) ($product->submission_status ?? ProductSubmissionStatus::DRAFT);
        $event = $from === ProductSubmissionStatus::REJECTED
            ? ProductSubmissionHistory::EVENT_RESUBMITTED
            : ProductSubmissionHistory::EVENT_SUBMITTED;

        DB::transaction(function () use ($product, $adminId, $from, $event) {
            $updated = DB::table('products')
                ->where('id', $product->id)
                ->whereIn('submission_status', self::submittableStatuses())
                ->update([
                    'submission_status' => ProductSubmissionStatus::PENDING,
                    'submitted_by' => $adminId > 0 ? $adminId : null,
                    'submitted_at' => now(),
                    'rejection_reason' => null,
                ]);

            if ($updated !== 1) {
                throw new RuntimeException('Không gửi được duyệt — trạng thái đã thay đổi.');
            }

            $this->recordHistory(
                (int) $product->id,
                $event,
                $from,
                ProductSubmissionStatus::PENDING,
                $adminId,
                null
            );
        });

        return ['ok' => true, 'message' => 'Đã gửi duyệt nội dung sản phẩm.'];
    }

  public function approveContent(Product $product, int $adminId, ?string $note = null): array
    {
        $this->assertWorkflowReady();

        if ((string) ($product->submission_status ?? '') !== ProductSubmissionStatus::PENDING) {
            return ['ok' => false, 'message' => 'Sản phẩm không ở trạng thái chờ duyệt nội dung.'];
        }

        try {
            DB::transaction(function () use ($product, $adminId, $note) {
                $updated = DB::table('products')
                    ->where('id', $product->id)
                    ->where('submission_status', ProductSubmissionStatus::PENDING)
                    ->update([
                        'submission_status' => ProductSubmissionStatus::APPROVED,
                        'reviewed_by' => $adminId > 0 ? $adminId : null,
                        'reviewed_at' => now(),
                        'rejection_reason' => null,
                    ]);

                if ($updated !== 1) {
                    throw new RuntimeException('Duyệt thất bại — có thể đã được xử lý bởi admin khác.');
                }

                $this->recordHistory(
                    (int) $product->id,
                    ProductSubmissionHistory::EVENT_APPROVED,
                    ProductSubmissionStatus::PENDING,
                    ProductSubmissionStatus::APPROVED,
                    $adminId,
                    $note
                );
                $this->audit->record(
                    'product.review_approve',
                    'Duyệt nội dung sản phẩm #' . $product->id,
                    'product',
                    (int) $product->id,
                    ['submission_status' => ProductSubmissionStatus::PENDING],
                    ['submission_status' => ProductSubmissionStatus::APPROVED],
                    'product.review_approve:' . $product->id
                );
            });
        } catch (RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        return ['ok' => true, 'message' => 'Đã duyệt nội dung. Bước tiếp theo: định giá (Phase 4).'];
    }

    public function rejectContent(Product $product, int $adminId, string $reason): array
    {
        $this->assertWorkflowReady();
        $reason = trim($reason);
        if ($reason === '') {
            return ['ok' => false, 'message' => 'Vui lòng nhập lý do từ chối.'];
        }

        if ((string) ($product->submission_status ?? '') !== ProductSubmissionStatus::PENDING) {
            return ['ok' => false, 'message' => 'Sản phẩm không ở trạng thái chờ duyệt.'];
        }

        try {
            DB::transaction(function () use ($product, $adminId, $reason) {
                $updated = DB::table('products')
                    ->where('id', $product->id)
                    ->where('submission_status', ProductSubmissionStatus::PENDING)
                    ->update([
                        'submission_status' => ProductSubmissionStatus::REJECTED,
                        'reviewed_by' => $adminId > 0 ? $adminId : null,
                        'reviewed_at' => now(),
                        'rejection_reason' => $reason,
                    ]);

                if ($updated !== 1) {
                    throw new RuntimeException('Từ chối thất bại — có thể đã được xử lý bởi admin khác.');
                }

                $this->recordHistory(
                    (int) $product->id,
                    ProductSubmissionHistory::EVENT_REJECTED,
                    ProductSubmissionStatus::PENDING,
                    ProductSubmissionStatus::REJECTED,
                    $adminId,
                    $reason
                );
                $this->audit->record(
                    'product.review_reject',
                    'Từ chối nội dung sản phẩm #' . $product->id,
                    'product',
                    (int) $product->id,
                    ['submission_status' => ProductSubmissionStatus::PENDING],
                    ['submission_status' => ProductSubmissionStatus::REJECTED, 'reason' => $reason],
                    'product.review_reject:' . $product->id . ':' . md5($reason)
                );
            });
        } catch (RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        return ['ok' => true, 'message' => 'Đã từ chối đề xuất.'];
    }

    /**
     * Admin chỉnh nội dung khi đang chờ duyệt (không đổi giá / submission_status từ request).
     *
     * @param  array<string, mixed>  $input
     * @param  list<UploadedFile>  $gallery
     */
    public function adminUpdateWhilePending(Product $product, array $input, ?UploadedFile $image, array $gallery, int $adminId): Product
    {
        $this->assertWorkflowReady();

        if ((string) ($product->submission_status ?? '') !== ProductSubmissionStatus::PENDING) {
            throw new RuntimeException('Chỉ chỉnh sửa được khi đang chờ duyệt.');
        }

        return DB::transaction(function () use ($product, $input, $image, $gallery, $adminId) {
            $variantPairs = $this->products->variantPairsFromSubmissionInput($input);

            $product->update([
                'name' => (string) $input['name'],
                'content' => HtmlSanitizer::clean((string) ($input['content'] ?? '')),
                'category_id' => (int) $input['catalog_id'],
            ]);

            $this->storeImages($product->fresh(), $image, $gallery, $input, $product);
            $this->products->syncVariantPairs((int) $product->id, $variantPairs, 0);

            $this->recordHistory(
                (int) $product->id,
                ProductSubmissionHistory::EVENT_DRAFT_SAVED,
                ProductSubmissionStatus::PENDING,
                ProductSubmissionStatus::PENDING,
                $adminId,
                'Admin chỉnh sửa nội dung trước khi duyệt'
            );

            return $product->fresh();
        });
    }

    /**
     * @param  array{name?: string, submission_status?: string, tab?: string}  $filters
     * @return array{total: int, rows: \Illuminate\Support\Collection<int, object>, offset: int}
     */
    public function listForSubmitter(int $adminId, array $filters, int $offset): array
    {
        $offset = max(0, $offset);
        $perPage = ProductAdminService::PER_PAGE;
        $query = DB::table('products as p')
            ->join('categories as c', 'c.id', '=', 'p.category_id')
            ->where('p.created_by', $adminId);

        $name = trim((string) ($filters['name'] ?? ''));
        if ($name !== '') {
            $query->where('p.name', 'like', '%' . addcslashes($name, '%_\\') . '%');
        }
        $tab = (string) ($filters['tab'] ?? '');
        if ($tab !== '' && in_array($tab, ProductSubmissionStatus::all(), true)) {
            $query->where('p.submission_status', $tab);
        }

        $total = (int) (clone $query)->count();
        $rows = $query
            ->orderByDesc('p.updated_at')
            ->orderByDesc('p.id')
            ->offset($offset)
            ->limit($perPage)
            ->get([
                'p.id',
                'p.name',
                'p.submission_status',
                'p.submitted_at',
                'p.rejection_reason',
                'c.name as category_name',
                DB::raw('(SELECT path FROM product_images WHERE product_id = p.id AND variant_id IS NULL AND is_primary = 1 ORDER BY id LIMIT 1) as image_link'),
                DB::raw("(SELECT COUNT(*) FROM product_variants WHERE product_id = p.id AND status = 'active') as variant_count"),
            ]);

        return ['total' => $total, 'rows' => $rows, 'offset' => $offset];
    }

    /**
     * @param  array{tab?: string, name?: string}  $filters
     */
    public function listForReview(array $filters, int $offset): array
    {
        $offset = max(0, $offset);
        $perPage = ProductAdminService::PER_PAGE;
        $query = DB::table('products as p')
            ->join('categories as c', 'c.id', '=', 'p.category_id')
            ->leftJoin('admins as creator', 'creator.id', '=', 'p.created_by');

        $tab = (string) ($filters['tab'] ?? ProductSubmissionStatus::PENDING);
        if ($tab !== 'all' && in_array($tab, ProductSubmissionStatus::all(), true)) {
            $query->where('p.submission_status', $tab);
        }

        $name = trim((string) ($filters['name'] ?? ''));
        if ($name !== '') {
            $query->where('p.name', 'like', '%' . addcslashes($name, '%_\\') . '%');
        }

        $total = (int) (clone $query)->count();
        $rows = $query
            ->orderByDesc('p.submitted_at')
            ->orderByDesc('p.id')
            ->offset($offset)
            ->limit($perPage)
            ->get([
                'p.id',
                'p.name',
                'p.submission_status',
                'p.submitted_at',
                'c.name as category_name',
                'creator.name as creator_name',
                DB::raw('(SELECT path FROM product_images WHERE product_id = p.id AND variant_id IS NULL AND is_primary = 1 ORDER BY id LIMIT 1) as image_link'),
                DB::raw("(SELECT COUNT(*) FROM product_variants WHERE product_id = p.id AND status = 'active') as variant_count"),
            ]);

        return ['total' => $total, 'rows' => $rows, 'offset' => $offset];
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, ProductSubmissionHistory> */
    public function historyForProduct(int $productId)
    {
        return ProductSubmissionHistory::query()
            ->where('product_id', $productId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->with('admin')
            ->get();
    }

    /**
     * @param  array{tab?: string, name?: string}  $filters
     */
    public function listForPricing(array $filters, int $offset): array
    {
        $this->assertWorkflowReady();
        $offset = max(0, $offset);
        $perPage = ProductAdminService::PER_PAGE;
        $query = DB::table('products as p')
            ->join('categories as c', 'c.id', '=', 'p.category_id')
            ->leftJoin('admins as creator', 'creator.id', '=', 'p.created_by')
            ->whereIn('p.submission_status', [
                ProductSubmissionStatus::APPROVED,
                ProductSubmissionStatus::PUBLISHED,
            ]);

        $tab = (string) ($filters['tab'] ?? 'awaiting_price');
        if ($tab === 'awaiting_price') {
            $query->where('p.submission_status', ProductSubmissionStatus::APPROVED);
            if (Schema::hasColumn('products', 'sale_price_status')) {
                $query->where(function ($q) {
                    $q->whereNull('p.sale_price_status')
                        ->orWhereIn('p.sale_price_status', [
                            ProductSalePriceStatus::PENDING_SETUP,
                            ProductSalePriceStatus::PENDING_APPROVAL,
                        ]);
                });
            } else {
                $query->whereRaw('(p.list_price - p.discount_amount) <= 0');
            }
        } elseif ($tab === 'price_pending_approval') {
            $query->where('p.submission_status', ProductSubmissionStatus::APPROVED);
            if (Schema::hasColumn('products', 'sale_price_status')) {
                $query->where('p.sale_price_status', ProductSalePriceStatus::PENDING_APPROVAL);
            } else {
                $query->whereRaw('0=1');
            }
        } elseif ($tab === 'ready_to_publish') {
            $query->where('p.submission_status', ProductSubmissionStatus::APPROVED);
            if (Schema::hasColumn('products', 'sale_price_status')) {
                $query->where('p.sale_price_status', ProductSalePriceStatus::APPROVED);
            }
            $query->whereRaw('(p.list_price - p.discount_amount) > 0');
        }

        $name = trim((string) ($filters['name'] ?? ''));
        if ($name !== '') {
            $query->where('p.name', 'like', '%' . addcslashes($name, '%_\\') . '%');
        }

        $total = (int) (clone $query)->count();
        $rows = $query
            ->orderByDesc('p.reviewed_at')
            ->orderByDesc('p.id')
            ->offset($offset)
            ->limit($perPage)
            ->get([
                'p.id',
                'p.name',
                'p.submission_status',
                'p.reviewed_at',
                'p.sale_price_status',
                'c.name as category_name',
                'creator.name as creator_name',
                DB::raw('(SELECT path FROM product_images WHERE product_id = p.id AND variant_id IS NULL AND is_primary = 1 ORDER BY id LIMIT 1) as image_link'),
                DB::raw("(SELECT COUNT(*) FROM product_variants WHERE product_id = p.id AND status = 'active') as variant_count"),
            ]);

        return ['total' => $total, 'rows' => $rows, 'offset' => $offset];
    }

    /** @return list<string> */
    public function publishBlockers(Product $product): array
    {
        $blockers = [];
        if (! $this->workflowReady()) {
            return ['Workflow chưa kích hoạt trên database.'];
        }

        $submission = (string) ($product->submission_status ?? '');
        if ($submission !== ProductSubmissionStatus::APPROVED) {
            $blockers[] = 'Nội dung sản phẩm chưa ở trạng thái đã duyệt.';
        }

        if ($product->primaryImagePath() === '') {
            $blockers[] = 'Thiếu ảnh đại diện.';
        }

        if ($product->activeVariants()->count() < 1) {
            $blockers[] = 'Chưa có biến thể active.';
        }

        foreach ($product->activeVariants()->get() as $variant) {
            $cost = (float) $variant->cost_price;
            if ($cost < 0) {
                $blockers[] = 'Giá nhập biến thể không hợp lệ.';
                break;
            }
            if ($cost <= 0) {
                $blockers[] = 'Thiếu giá nhập biến thể.';
                break;
            }
        }

        if (Schema::hasColumn($product->getTable(), 'sale_price_status')) {
            $status = (string) ($product->sale_price_status ?? '');
            if ($status !== ProductSalePriceStatus::APPROVED) {
                $blockers[] = 'Giá bán chưa được duyệt.';
            }
        }

        if (! $product->isSellable()) {
            $blockers[] = 'Sản phẩm chưa đủ điều kiện bán (giá / trạng thái).';
        }

        return $blockers;
    }

    public function canPublish(Product $product): bool
    {
        return $this->publishBlockers($product) === [];
    }

    /** @return array{ok: bool, message: string} */
    public function publish(Product $product, int $adminId): array
    {
        $this->assertWorkflowReady();

        if ((string) ($product->submission_status ?? '') === ProductSubmissionStatus::PUBLISHED) {
            return ['ok' => true, 'message' => 'Sản phẩm đã được công khai.'];
        }

        $blockers = $this->publishBlockers($product);
        if ($blockers !== []) {
            return ['ok' => false, 'message' => implode(' ', $blockers)];
        }

        try {
            DB::transaction(function () use ($product, $adminId) {
                $updated = DB::table('products')
                    ->where('id', $product->id)
                    ->where('submission_status', ProductSubmissionStatus::APPROVED)
                    ->update([
                        'submission_status' => ProductSubmissionStatus::PUBLISHED,
                        'published_at' => now(),
                    ]);

                if ($updated !== 1) {
                    throw new RuntimeException('Không công khai được — trạng thái đã thay đổi.');
                }

                $this->recordHistory(
                    (int) $product->id,
                    ProductSubmissionHistory::EVENT_PUBLISHED,
                    ProductSubmissionStatus::APPROVED,
                    ProductSubmissionStatus::PUBLISHED,
                    $adminId,
                    null
                );
            });
        } catch (RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        return ['ok' => true, 'message' => 'Đã công khai sản phẩm trên storefront (khi bật ProductSubmissionGate).'];
    }

    private function lockProductRow(int $productId, string $expectedStatus): void
    {
        $current = (string) DB::table('products')->where('id', $productId)->value('submission_status');
        if ($current !== $expectedStatus) {
            throw new RuntimeException('Trạng thái sản phẩm đã thay đổi. Vui lòng tải lại trang.');
        }
    }

    private function recordHistory(
        int $productId,
        string $eventType,
        ?string $from,
        ?string $to,
        int $adminId,
        ?string $note
    ): void {
        ProductSubmissionHistory::query()->create([
            'product_id' => $productId,
            'event_type' => $eventType,
            'status_from' => $from,
            'status_to' => $to,
            'admin_id' => $adminId > 0 ? $adminId : null,
            'note' => $note,
            'created_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<UploadedFile>  $gallery
     */
    private function storeImages(Product $product, ?UploadedFile $image, array $gallery, array $input, ?Product $previous): void
    {
        $productId = (int) $product->id;
        $main = $previous ? $this->images->sanitize($input['product_image_main'] ?? $previous->image_link) : '';
        $list = $previous ? $previous->imageList() : [];
        if ($image instanceof UploadedFile && $image->isValid()) {
            $main = $this->images->store($image);
        } elseif ($main === '' && $previous) {
            $main = (string) $previous->image_link;
        }

        foreach ($gallery as $file) {
            if ($file instanceof UploadedFile && $file->isValid()) {
                try {
                    $name = $this->images->store($file);
                    if ($name !== '' && $name !== $main) {
                        $list[] = $name;
                    }
                } catch (RuntimeException) {
                }
            }
        }

        if ($main === '' && ! $previous) {
            return;
        }

        DB::table('product_images')->where('product_id', $productId)->delete();
        if ($main !== '') {
            ProductImage::query()->create([
                'product_id' => $productId,
                'variant_id' => null,
                'path' => $main,
                'is_primary' => 1,
                'sort_order' => 0,
            ]);
        }
        $sort = 1;
        foreach (array_values(array_unique($list)) as $path) {
            if ($path === '' || $path === $main) {
                continue;
            }
            ProductImage::query()->create([
                'product_id' => $productId,
                'variant_id' => null,
                'path' => $path,
                'is_primary' => 0,
                'sort_order' => $sort++,
            ]);
        }
    }
}