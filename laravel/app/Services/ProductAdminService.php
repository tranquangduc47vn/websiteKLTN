<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Services\Catalog\ProductAdminMarginValidator;
use App\Services\Catalog\ProductSalePriceService;
use App\Services\Catalog\VariantCostPriceHistoryService;
use App\Support\Admin\AdminPermission;
use App\Support\Admin\ProductImageStore;
use App\Support\Catalog\ProductSalePriceStatus;
use App\Support\HtmlSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Admin sản phẩm: port admin/Product + Product_service::sync_variants.
 * Tồn kho biến thể không sửa ở đây (phiếu nhập thuộc B11).
 */
class ProductAdminService
{
    public const PER_PAGE = 10;

    public function __construct(
        private readonly ProductImageStore $images,
        private readonly ProductSalePriceService $salePrices,
        private readonly ProductAdminMarginValidator $marginValidator,
        private readonly VariantCostPriceHistoryService $variantCostHistory,
        private readonly AuditLogService $audit,
    ) {
    }

    /** @var list<string> */
    public const SORT_COLUMNS = ['id', 'name', 'category', 'price', 'stock', 'status'];

    /**
     * @param  array{name?: string, catalog_id?: int|string, status?: string, sort?: string, dir?: string}  $filters
     * @return array{total: int, rows: list<object>, offset: int}
     */
    public function list(array $filters, int $offset): array
    {
        $offset = max(0, $offset);
        $query = DB::table('products')
            ->join('categories', 'categories.id', '=', 'products.category_id');

        $name = trim((string) ($filters['name'] ?? ''));
        if ($name !== '') {
            $like = '%' . addcslashes($name, '%_\\') . '%';
            $query->where('products.name', 'like', $like);
        }
        $catalogId = (int) ($filters['catalog_id'] ?? 0);
        if ($catalogId > 0) {
            $query->where('products.category_id', $catalogId);
        }
        $status = (string) ($filters['status'] ?? '');
        if (in_array($status, ['0', 'inactive'], true)) {
            $query->where('products.status', Product::STATUS_INACTIVE);
        } elseif (in_array($status, ['1', 'active'], true)) {
            $query->where('products.status', Product::STATUS_ACTIVE);
        }

        $total = (int) (clone $query)->count();
        [$sortCol, $sortDir] = $this->resolveListSort($filters);
        $rows = $query
            ->orderBy($sortCol, $sortDir)
            ->offset($offset)
            ->limit(self::PER_PAGE)
            ->get([
                'products.id',
                'products.name',
                'products.list_price as price',
                'products.discount_amount as discount',
                'products.status',
                'products.view_count as view',
                'products.sold_count as buyed',
                'categories.name as namecatalog',
                DB::raw('(SELECT path FROM product_images WHERE product_id = products.id AND variant_id IS NULL AND is_primary = 1 ORDER BY id LIMIT 1) as image_link'),
                DB::raw("(SELECT COALESCE(SUM(stock),0) FROM product_variants WHERE product_id = products.id AND status = 'active') as quantity"),
            ])
            ->all();

        return ['total' => $total, 'rows' => $rows, 'offset' => $offset];
    }

    /**
     * @param  array{sort?: string, dir?: string}  $filters
     * @return array{0: string|\Illuminate\Contracts\Database\Query\Expression, 1: string}
     */
    private function resolveListSort(array $filters): array
    {
        $sort = strtolower(trim((string) ($filters['sort'] ?? 'id')));
        if (! in_array($sort, self::SORT_COLUMNS, true)) {
            $sort = 'id';
        }
        $dir = strtolower(trim((string) ($filters['dir'] ?? '')));
        if (! in_array($dir, ['asc', 'desc'], true)) {
            $dir = in_array($sort, ['id', 'price', 'stock'], true) ? 'desc' : 'asc';
        }

        $stockSum = "(SELECT COALESCE(SUM(stock),0) FROM product_variants WHERE product_id = products.id AND status = 'active')";

        $column = match ($sort) {
            'name' => 'products.name',
            'category' => 'categories.name',
            'price' => DB::raw('(products.list_price - products.discount_amount)'),
            'stock' => DB::raw($stockSum),
            'status' => 'products.status',
            default => 'products.id',
        };

        return [$column, $dir];
    }

    /** @return list<object> Nhóm parent_id = 1, kèm con. */
    public function catalogTree(): array
    {
        $parents = DB::table('categories')->where('parent_id', 1)->orderBy('sort_order')->orderBy('id')->get();
        if ($parents->isEmpty()) {
            return [];
        }
        $ids = $parents->pluck('id')->all();
        $children = DB::table('categories')->whereIn('parent_id', $ids)->orderBy('sort_order')->orderBy('id')->get()->groupBy('parent_id');
        foreach ($parents as $parent) {
            $parent->sub = ($children[$parent->id] ?? collect())->values()->all();
        }

        return $parents->all();
    }

    /** @return array<string, string> name => hex */
    public function colors(array $extra = []): array
    {
        $rows = DB::table('colors')->where('status', 'active')->orderBy('sort_order')->orderBy('name')->get(['name', 'hex_code']);
        $colors = [];
        if ($rows->isEmpty()) {
            $colors = [
                'Đen' => '#000000', 'Trắng' => '#ffffff', 'Đỏ' => '#dd021b', 'Vàng' => '#fcd535',
                'Xanh dương' => '#2196f3', 'Xanh lá' => '#4caf50', 'Hồng' => '#ffb6c1', 'Xám' => '#808080',
                'Nâu' => '#8b5a2b', 'Kem' => '#f5f5dc', 'Cam' => '#ff9800', 'Tím' => '#9c27b0',
            ];
        } else {
            foreach ($rows as $row) {
                $colors[(string) $row->name] = (string) $row->hex_code;
            }
        }
        foreach ($extra as $name) {
            $name = trim((string) $name);
            if ($name !== '' && ! isset($colors[$name])) {
                $colors[$name] = '#cccccc';
            }
        }

        return $colors;
    }

    /** @return list<string> */
    public function sizes(array $extra = []): array
    {
        $rows = DB::table('sizes')->where('status', 'active')->orderBy('sort_order')->orderBy('name')->pluck('name');
        $sizes = $rows->isEmpty() ? ['S', 'M', 'L', 'XL', 'XXL'] : $rows->map(fn ($name) => (string) $name)->all();
        foreach ($extra as $name) {
            $name = trim((string) $name);
            if ($name !== '' && ! in_array($name, $sizes, true)) {
                $sizes[] = $name;
            }
        }

        return $sizes;
    }

    public static function parsePrice(mixed $raw): int
    {
        return (int) str_replace(',', '', (string) $raw);
    }

    /**
     * @return array{discount: int, discount_type: string, discount_percent: int}
     */
    public function discountFields(int $price, mixed $raw): array
    {
        $raw = str_replace(',', '', (string) $raw);
        if ($raw === '' || ! is_numeric($raw)) {
            return ['discount' => 0, 'discount_type' => 'percent', 'discount_percent' => 0];
        }
        $percent = max(0, min(100, (float) $raw));
        $amount = $price > 0 ? (int) round($price * $percent / 100) : 0;

        return [
            'discount' => $amount,
            'discount_type' => 'percent',
            'discount_percent' => (int) round($percent),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<UploadedFile>  $gallery
     * @return array{product: Product, warning: string}
     */
    /**
     * @param  array<string, mixed>  $input
     * @param  list<UploadedFile>  $gallery
     */
    public function create(array $input, UploadedFile $image, array $gallery = [], int $adminId = 0, bool $applyPriceDirect = false): array
    {
        $main = $this->images->store($image);
        $stored = [$main];
        $galleryNames = [];
        $galleryWarning = '';
        foreach ($gallery as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }
            try {
                $name = $this->images->store($file);
                $stored[] = $name;
                if ($name !== $main) {
                    $galleryNames[] = $name;
                }
            } catch (RuntimeException $e) {
                $galleryWarning = ' Ảnh kèm theo: ' . $e->getMessage();
            }
        }

        $priceNote = '';
        try {
            $price = (int) $input['price_value'];
            $discount = $this->discountFields($price, $input['discount'] ?? '');
            $colors = $this->normalizeList($input['color'] ?? []);
            $sizes = $this->normalizeList($input['size'] ?? []);

            $product = DB::transaction(function () use ($input, $main, $galleryNames, $price, $discount, $colors, $sizes, $adminId, $applyPriceDirect, &$priceNote) {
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
                ];
                if (Schema::hasColumn('products', 'sale_price_status')) {
                    $createData['sale_price_status'] = ProductSalePriceStatus::PENDING_SETUP;
                }
                $product = Product::query()->create($createData);
                $code = 'SP' . str_pad((string) $product->id, 5, '0', STR_PAD_LEFT);
                $product->update(['code' => $code]);
                $this->replaceImages((int) $product->id, $main, $galleryNames);
                $this->syncVariants($product->id, $colors, $sizes, 0);

                $priceResult = $applyPriceDirect
                    ? $this->salePrices->applyDirectPrice(
                        $product->fresh(),
                        (float) $price,
                        (float) $discount['discount'],
                        $adminId
                    )
                    : $this->salePrices->applyAdminPriceInput(
                        $product->fresh(),
                        (float) $price,
                        (float) $discount['discount'],
                        $adminId
                    );
                $priceNote = (string) ($priceResult['message'] ?? '');

                $fresh = $product->fresh();
                $this->audit->record(
                    'product.create',
                    'Tạo sản phẩm ' . (string) $fresh->name,
                    'product',
                    (int) $fresh->id,
                    null,
                    ['name' => (string) $fresh->name, 'code' => (string) $fresh->code],
                    'product.create:' . $fresh->id
                );

                return $fresh;
            });
        } catch (\Throwable $e) {
            foreach ($stored as $name) {
                $this->images->delete($name);
            }
            throw $e;
        }

        return ['product' => $product, 'warning' => $galleryWarning . $priceNote];
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<UploadedFile>  $gallery
     */
    public function update(Product $product, array $input, ?UploadedFile $image, array $gallery = [], int $adminId = 0, bool $applyPriceDirect = false): string
    {
        $price = (int) $input['price_value'];
        $discount = $this->discountFields($price, $input['discount'] ?? '');
        $colors = $this->normalizeList($input['color'] ?? []);
        $sizes = $this->normalizeList($input['size'] ?? []);

        $main = $this->images->sanitize($input['product_image_main'] ?? $product->image_link);
        $list = $input['product_image_list'] ?? null;
        if (is_string($list)) {
            $list = json_decode($list, true);
        }
        if (! is_array($list)) {
            $list = $product->imageList();
        }
        $list = array_values(array_unique(array_filter(array_map(fn ($name) => $this->images->sanitize($name), $list))));
        $list = array_values(array_filter($list, fn ($name) => $name !== '' && $name !== $main));

        $removed = $input['product_images_remove'] ?? [];
        if (! is_array($removed)) {
            $removed = [];
        }
        $removed = array_values(array_unique(array_filter(array_map(fn ($name) => $this->images->sanitize($name), $removed))));

        $newFiles = [];
        if ($image instanceof UploadedFile && $image->isValid()) {
            $uploaded = $this->images->store($image);
            $newFiles[] = $uploaded;
            if ($main !== '' && $main !== $uploaded) {
                $removed[] = $main;
            }
            $main = $uploaded;
        }

        $galleryWarning = '';
        foreach ($gallery as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }
            try {
                $name = $this->images->store($file);
                $newFiles[] = $name;
                if ($name !== '' && $name !== $main) {
                    $list[] = $name;
                }
            } catch (RuntimeException $e) {
                $galleryWarning = ' Ảnh kèm theo: ' . $e->getMessage();
            }
        }
        $list = array_values(array_unique($list));

        $data = [
            'name' => (string) $input['name'],
            'category_id' => (int) $input['catalog_id'],
            'content' => HtmlSanitizer::clean((string) ($input['content'] ?? '')),
            'status' => in_array((string) ($input['status'] ?? '1'), ['0', 'inactive'], true)
                ? Product::STATUS_INACTIVE
                : Product::STATUS_ACTIVE,
        ];

        $variantRaw = is_array($input['variant'] ?? null) ? $input['variant'] : [];
        $this->marginValidator->assertConfirmedOrFail(
            $product,
            (float) $price,
            (float) $discount['discount'],
            $variantRaw,
            $input['loss_price_confirm'] ?? null
        );

        $priceNote = '';
        try {
            DB::transaction(function () use ($product, $data, $colors, $sizes, $main, $list, $input, $price, $discount, $adminId, $applyPriceDirect, &$priceNote) {
                $product->update($data);
                $this->replaceImages((int) $product->id, $main, $list);
                $this->syncVariants($product->id, $colors, $sizes, 0);
                $this->saveVariantEdits($product->id, $input['variant'] ?? [], $adminId);
                $priceResult = $applyPriceDirect
                    ? $this->salePrices->applyDirectPrice(
                        $product->fresh(),
                        (float) $price,
                        (float) $discount['discount'],
                        $adminId
                    )
                    : $this->salePrices->applyAdminPriceInput(
                        $product->fresh(),
                        (float) $price,
                        (float) $discount['discount'],
                        $adminId
                    );
                $priceNote = (string) ($priceResult['message'] ?? '');
                $this->audit->record(
                    'product.update',
                    'Cập nhật sản phẩm #' . $product->id,
                    'product',
                    (int) $product->id,
                    ['name' => (string) $product->getOriginal('name')],
                    ['name' => (string) $data['name'], 'status' => (string) $data['status']]
                );
            });
        } catch (\Throwable $e) {
            foreach ($newFiles as $name) {
                $this->images->delete($name);
            }
            throw $e;
        }

        $still = $list;
        if ($main !== '') {
            $still[] = $main;
        }
        foreach (array_unique($removed) as $filename) {
            if (in_array($filename, $still, true) || $this->imageStillUsed($filename, $product->id)) {
                continue;
            }
            $this->images->delete($filename);
        }

        return $galleryWarning . $priceNote;
    }

    /**
     * Chỉ giá bán + giá vốn/biến thể (Admin định giá submission). Không đổi metadata sản phẩm.
     *
     * @param  array<int|string, mixed>  $variantRaw
     * @return array{ok: bool, message: string}
     */
    public function applyPricingOnly(Product $product, float $listPrice, mixed $discountRaw, array $variantRaw, int $adminId, mixed $lossPriceConfirm = null): array
    {
        $price = (int) round($listPrice);
        $discount = $this->discountFields($price, $discountRaw);
        if ($price < 0) {
            return ['ok' => false, 'message' => 'Giá bán chung không hợp lệ.'];
        }

        $variantRows = is_array($variantRaw) ? $variantRaw : [];
        try {
            $this->marginValidator->assertConfirmedOrFail(
                $product,
                (float) $price,
                (float) $discount['discount'],
                $variantRows,
                $lossPriceConfirm
            );
        } catch (\RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        $priceNote = '';
        try {
            DB::transaction(function () use ($product, $price, $discount, $variantRaw, $adminId, &$priceNote) {
                $this->saveVariantEdits($product->id, $variantRaw, $adminId);
                $priceResult = $this->salePrices->applyAdminPriceInput(
                    $product->fresh(),
                    (float) $price,
                    (float) $discount['discount'],
                    $adminId
                );
                if (! ($priceResult['ok'] ?? true)) {
                    throw new RuntimeException((string) ($priceResult['message'] ?? 'Không lưu được giá.'));
                }
                $priceNote = (string) ($priceResult['message'] ?? '');
            });
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        return ['ok' => true, 'message' => trim($priceNote)];
    }

    public function hasOrderItems(int $productId): bool
    {
        return $productId > 0 && DB::table('order_items')->where('product_id', $productId)->exists();
    }

    /** @param  list<int|string>  $ids */
    public function deleteByIds(array $ids): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $deleted = 0;
        $files = [];

        DB::transaction(function () use ($ids, &$deleted, &$files) {
            foreach ($ids as $id) {
                if ($id <= 0) {
                    continue;
                }
                $product = Product::query()->with('images')->find($id);
                if (! $product) {
                    continue;
                }
                if (DB::table('order_items')->where('product_id', $id)->exists()) {
                    continue;
                }
                foreach ($product->images as $image) {
                    $files[] = (string) $image->path;
                }
                DB::table('product_reviews')->where('product_id', $id)->delete();
                DB::table('product_images')->where('product_id', $id)->delete();
                DB::table('product_variants')->where('product_id', $id)->delete();
                $product->delete();
                $deleted++;
            }
        });

        foreach (array_unique($files) as $filename) {
            if ($filename !== '' && ! $this->imageStillUsed($filename, 0)) {
                $this->images->delete($filename);
            }
        }

        return $deleted;
    }

    /**
     * @param  list<string>  $colors
     * @param  list<string>  $sizes
     */
    public function syncVariants(int $productId, array $colors, array $sizes, float $costPrice): void
    {
        $colors = $this->normalizeList($colors);
        $sizes = $this->normalizeList($sizes);
        if ($colors === []) {
            $colors = [''];
        }
        if ($sizes === []) {
            $sizes = [''];
        }

        $pairs = [];
        foreach ($colors as $color) {
            foreach ($sizes as $size) {
                $pairs[] = ['color' => $color, 'size' => $size];
            }
        }

        $this->syncVariantPairs($productId, $pairs, $costPrice);
    }

    /**
     * @param  list<array{color: string, size: string}>  $pairs
     */
    public function syncVariantPairs(int $productId, array $pairs, float $costPrice, bool $deactivateOthers = true): void
    {
        $minStock = (int) config('stock.default_min_stock', 5);
        $valid = [];

        foreach ($pairs as $pair) {
            $color = (string) ($pair['color'] ?? '');
            $size = (string) ($pair['size'] ?? '');
            $key = $color . '||' . $size;
            $valid[$key] = true;
            $existing = ProductVariant::query()
                ->where('product_id', $productId)
                ->where('color_name', $color)
                ->where('size_name', $size)
                ->first();
            if ($existing) {
                if ((string) $existing->status !== ProductVariant::STATUS_ACTIVE) {
                    $existing->update(['status' => ProductVariant::STATUS_ACTIVE]);
                }
                continue;
            }
            $createVariant = [
                'product_id' => $productId,
                'sku' => $this->generateSku($productId, $color, $size),
                'color_name' => $color,
                'size_name' => $size,
                'cost_price' => max(0, $costPrice),
                'stock' => 0,
                'min_stock' => $minStock,
                'status' => ProductVariant::STATUS_ACTIVE,
            ];
            if (Schema::hasColumn('product_variants', 'sale_price')) {
                $createVariant['sale_price'] = 0;
            }
            ProductVariant::query()->create($createVariant);
        }

        if (! $deactivateOthers) {
            return;
        }

        $rows = ProductVariant::query()->where('product_id', $productId)->get();
        foreach ($rows as $row) {
            $key = (string) $row->color_name . '||' . (string) $row->size_name;
            if (! isset($valid[$key]) && (string) $row->status === ProductVariant::STATUS_ACTIVE) {
                $row->update(['status' => ProductVariant::STATUS_INACTIVE]);
            }
        }
    }

    /**
     * @param  array<string, list<string>>  $colorSizes
     * @return list<array{color: string, size: string}>
     */
    public function pairsFromColorSizes(array $colorSizes): array
    {
        $input = ['color_sizes' => $colorSizes];

        return $this->variantPairsFromSubmissionInput($input);
    }

    /**
     * Đề xuất SP: size theo từng màu (color_sizes), fallback tích chéo color×size.
     *
     * @return list<array{color: string, size: string}>
     */
    public function variantPairsFromSubmissionInput(array $input): array
    {
        $raw = $input['color_sizes'] ?? null;
        if (is_array($raw) && $raw !== []) {
            $pairs = [];
            foreach ($raw as $color => $sizes) {
                $color = trim((string) $color);
                if ($color === '') {
                    continue;
                }
                $sizeList = is_array($sizes) ? $this->normalizeList($sizes) : [];
                if ($sizeList === []) {
                    continue;
                }
                foreach ($sizeList as $size) {
                    $pairs[] = ['color' => $color, 'size' => $size];
                }
            }
            if ($pairs !== []) {
                return $pairs;
            }
        }

        $colors = $this->normalizeList($input['color'] ?? []);
        $sizes = $this->normalizeList($input['size'] ?? []);
        if ($colors === [] && $sizes === []) {
            return [];
        }
        if ($colors === []) {
            $colors = [''];
        }
        if ($sizes === []) {
            $sizes = [''];
        }
        $pairs = [];
        foreach ($colors as $color) {
            foreach ($sizes as $size) {
                $pairs[] = ['color' => $color, 'size' => $size];
            }
        }

        return $pairs;
    }

    /**
     * Giá vốn biến thể từ form đề xuất (không đổi giá bán).
     *
     * @param  array<string, mixed>  $input
     */
    public function applySubmissionVariantCosts(int $productId, array $input, int $adminId): void
    {
        $variantRaw = is_array($input['variant'] ?? null) ? $input['variant'] : [];
        if ($variantRaw !== []) {
            $this->saveVariantEdits($productId, $variantRaw, $adminId);

            return;
        }

        $commonRaw = $input['common_cost_price'] ?? null;
        if ($commonRaw === null || $commonRaw === '') {
            return;
        }

        $common = self::parsePrice($commonRaw);
        if ($common < 0) {
            return;
        }

        $rows = ProductVariant::query()
            ->where('product_id', $productId)
            ->where('status', ProductVariant::STATUS_ACTIVE)
            ->get();
        if ($rows->isEmpty()) {
            return;
        }

        $raw = [];
        foreach ($rows as $variant) {
            $raw[(int) $variant->id] = ['cost_price' => $common];
        }
        $this->saveVariantEdits($productId, $raw, $adminId);
    }

    /** @param  array<int|string, mixed>  $raw */
    private function saveVariantEdits(int $productId, array $raw, ?int $adminId = null): void
    {
        foreach ($raw as $variantId => $fields) {
            $variantId = (int) $variantId;
            if ($variantId <= 0 || ! is_array($fields)) {
                continue;
            }
            $variant = ProductVariant::query()->find($variantId);
            if (! $variant || (int) $variant->product_id !== $productId) {
                continue;
            }
            $update = [];
            if (isset($fields['sale_price']) && Schema::hasColumn('product_variants', 'sale_price')) {
                $sale = self::parsePrice($fields['sale_price']);
                if ($sale >= 0) {
                    $update['sale_price'] = $sale;
                }
            }
            if (isset($fields['cost_price']) && $this->adminCanChangeCostPrice($adminId)) {
                $cost = self::parsePrice($fields['cost_price']);
                if ($cost >= 0) {
                    $oldCost = (float) $variant->cost_price;
                    if (! $this->variantCostHistory->costsEqual($oldCost, $cost)) {
                        $update['cost_price'] = $cost;
                        if ($adminId !== null && $adminId > 0) {
                            $this->variantCostHistory->append($variantId, $oldCost, $cost, $adminId);
                        }
                        $this->audit->record(
                            'product.cost_change',
                            'Đổi giá vốn biến thể #' . $variantId,
                            'product_variant',
                            $variantId,
                            ['cost_price' => $oldCost],
                            ['cost_price' => $cost]
                        );
                    }
                }
            }
            if (isset($fields['status'])) {
                $status = (string) $fields['status'];
                $update['status'] = in_array($status, ['0', 'inactive'], true)
                    ? ProductVariant::STATUS_INACTIVE
                    : ProductVariant::STATUS_ACTIVE;
            }
            if ($update !== []) {
                $variant->update($update);
            }
        }
    }

    private function adminCanChangeCostPrice(?int $adminId): bool
    {
        if ($adminId === null || $adminId <= 0) {
            return false;
        }

        $admin = Admin::query()->find($adminId);

        return AdminPermission::can($admin, 'product.price');
    }

    private function generateSku(int $productId, string $color, string $size): string
    {
        $slug = function (string $text): string {
            $text = trim($text);
            if ($text === '') {
                return 'DF';
            }
            $text = preg_replace('/[^A-Za-z0-9]+/', '-', $text) ?? '';
            $text = strtoupper(trim($text, '-'));

            return $text !== '' ? substr($text, 0, 12) : 'DF';
        };
        $base = 'SP' . str_pad((string) $productId, 5, '0', STR_PAD_LEFT) . '-' . $slug($color) . '-' . $slug($size);
        $sku = $base;
        $n = 1;
        while (ProductVariant::query()->where('sku', $sku)->exists()) {
            $n++;
            $sku = $base . '-' . $n;
        }

        return $sku;
    }

    /** @param  mixed  $values @return list<string> */
    /** @return list<string> */
    public function normalizeListPublic(mixed $values): array
    {
        return $this->normalizeList($values);
    }

    private function normalizeList(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }
        $out = [];
        foreach ($values as $value) {
            $value = trim((string) $value);
            if ($value !== '' && ! in_array($value, $out, true)) {
                $out[] = $value;
            }
        }

        return $out;
    }

    /** @param  list<string>  $values */
    private function csv(array $values): ?string
    {
        $values = array_values(array_filter($values, fn ($value) => $value !== ''));

        return $values === [] ? null : implode(',', $values);
    }

    private function imageStillUsed(string $filename, int $exceptProductId): bool
    {
        $filename = $this->images->sanitize($filename);
        if ($filename === '') {
            return false;
        }

        return DB::table('product_images')
            ->where('product_id', '!=', $exceptProductId)
            ->where('path', $filename)
            ->exists();
    }

    /**
     * @param  list<string>  $gallery
     */
    private function replaceImages(int $productId, string $main, array $gallery): void
    {
        ProductImage::query()->where('product_id', $productId)->whereNull('variant_id')->delete();
        $sort = 0;
        if ($main !== '') {
            ProductImage::query()->create([
                'product_id' => $productId,
                'variant_id' => null,
                'path' => $main,
                'sort_order' => $sort,
                'is_primary' => 1,
            ]);
            $sort++;
        }
        foreach ($gallery as $path) {
            $path = (string) $path;
            if ($path === '' || $path === $main) {
                continue;
            }
            ProductImage::query()->create([
                'product_id' => $productId,
                'variant_id' => null,
                'path' => $path,
                'sort_order' => $sort,
                'is_primary' => 0,
            ]);
            $sort++;
        }
    }
}
