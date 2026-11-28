<?php

namespace App\Services\StockReceipt;

use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Support\Admin\ProductImageStore;
use App\Support\Catalog\ProductSalePriceStatus;
use App\Support\HtmlSanitizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Tạo sản phẩm tối thiểu từ màn hình nhập kho (không bắt buộc giá bán / ảnh upload).
 */
final class StockReceiptQuickProductService
{
    public const PLACEHOLDER_FILENAME = 'admin-quick-product-placeholder.svg';

    public function __construct(private readonly ProductImageStore $images)
    {
    }

    /**
     * @param  array{
     *     name: string,
     *     catalog_id: int,
     *     sku: string,
     *     color?: string,
     *     size?: string,
     *     brand?: string,
     *     content?: string
     * }  $input
     * @return array{ok: bool, message?: string, variant?: array<string, mixed>}
     */
    public function create(array $input): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        $catalogId = (int) ($input['catalog_id'] ?? 0);
        $sku = trim((string) ($input['sku'] ?? ''));
        $color = trim((string) ($input['color'] ?? ''));
        $size = trim((string) ($input['size'] ?? ''));
        $brand = trim((string) ($input['brand'] ?? ''));

        if ($name === '') {
            return ['ok' => false, 'message' => 'Tên sản phẩm không được để trống.'];
        }
        if ($catalogId <= 0) {
            return ['ok' => false, 'message' => 'Vui lòng chọn danh mục.'];
        }
        if ($sku === '') {
            return ['ok' => false, 'message' => 'SKU biến thể không được để trống.'];
        }
        if (ProductVariant::query()->where('sku', $sku)->exists()) {
            return ['ok' => false, 'message' => 'SKU đã tồn tại: ' . $sku];
        }

        if ($brand !== '') {
            $name = $brand . ' — ' . $name;
        }

        try {
            $payload = DB::transaction(function () use ($name, $catalogId, $sku, $color, $size, $input) {
                $productData = [
                    'name' => $name,
                    'content' => HtmlSanitizer::clean((string) ($input['content'] ?? '')),
                    'category_id' => $catalogId,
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
                    $productData['sale_price_status'] = ProductSalePriceStatus::PENDING_SETUP;
                }
                $product = Product::query()->create($productData);

                $code = 'SP' . str_pad((string) $product->id, 5, '0', STR_PAD_LEFT);
                $product->update(['code' => $code]);

                $placeholder = $this->ensurePlaceholderImage();
                ProductImage::query()->create([
                    'product_id' => (int) $product->id,
                    'variant_id' => null,
                    'path' => $placeholder,
                    'is_primary' => 1,
                    'sort_order' => 0,
                ]);

                $minStock = (int) config('stock.default_min_stock', 5);
                $variant = ProductVariant::query()->create([
                    'product_id' => (int) $product->id,
                    'sku' => $sku,
                    'color_name' => $color,
                    'size_name' => $size,
                    'cost_price' => 0,
                    'stock' => 0,
                    'min_stock' => $minStock,
                    'status' => ProductVariant::STATUS_ACTIVE,
                ]);

                return ['product' => $product->fresh(), 'variant' => $variant];
            });
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Không tạo được sản phẩm: ' . $e->getMessage()];
        }

        /** @var ProductVariant $variant */
        $variant = $payload['variant'];
        /** @var Product $product */
        $product = $payload['product'];

        return [
            'ok' => true,
            'variant' => [
                'id' => (int) $variant->id,
                'product_id' => (int) $product->id,
                'sku' => (string) $variant->sku,
                'product_name' => (string) $product->name,
                'color' => (string) $variant->color_name,
                'size' => (string) $variant->size_name,
                'stock' => 0,
                'min_stock' => (int) $variant->min_stock,
                'cost_price' => 0.0,
                'stock_status' => 'out',
                'stock_label' => 'Hết hàng',
                'stock_class' => 'danger',
            ],
        ];
    }

    private function ensurePlaceholderImage(): string
    {
        $dir = $this->images->directory();
        $dest = $dir . DIRECTORY_SEPARATOR . self::PLACEHOLDER_FILENAME;
        if (! is_file($dest)) {
            if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
                throw new RuntimeException('Không tạo được thư mục ảnh sản phẩm.');
            }
            $candidates = [
                public_path('assets/site/images/no-product.svg'),
                base_path('../public/assets/site/images/no-product.svg'),
            ];
            $copied = false;
            foreach ($candidates as $src) {
                if (is_file($src)) {
                    $copied = copy($src, $dest);
                    if ($copied) {
                        break;
                    }
                }
            }
            if (! $copied) {
                file_put_contents($dest, '<svg xmlns="http://www.w3.org/2000/svg" width="120" height="120"><rect fill="#e2e8f0" width="120" height="120"/><text x="50%" y="50%" text-anchor="middle" fill="#64748b" font-size="12">SP</text></svg>');
            }
        }

        return self::PLACEHOLDER_FILENAME;
    }
}