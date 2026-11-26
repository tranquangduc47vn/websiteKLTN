<?php

namespace App\Support\Ai;

use App\Models\Product;
use App\Support\Admin\ProductImageStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Gom tối đa N ảnh cho Gemini — upload ưu tiên, file lưu sắp theo rank.
 */
final class ProductDescriptionImageCollector
{
    public function __construct(
        private readonly ProductImageStore $images,
        private readonly ProductDescriptionImageProcessor $processor,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return list<array{inlineData: array{mimeType: string, data: string}}>
     */
    public function collect(array $input, ?Product $product): array
    {
        $maxImages = max(1, (int) config('ai.product_description.max_images', 2));
        $maxTotalBytes = ProductDescriptionImageRanker::maxTotalInlineBytes();
        $parts = [];
        $totalBytes = 0;

        $processor = $this->processor;
        $append = function (?array $part) use (&$parts, &$totalBytes, $maxImages, $maxTotalBytes, $processor): bool {
            if ($part === null || count($parts) >= $maxImages) {
                return false;
            }
            $len = $processor->optimizedByteLength($part);
            if ($len <= 0) {
                return false;
            }
            if ($totalBytes + $len > $maxTotalBytes) {
                return false;
            }
            $parts[] = $part;
            $totalBytes += $len;

            return true;
        };

        $mainUpload = $input['image_upload'] ?? null;
        if ($mainUpload instanceof UploadedFile && $mainUpload->isValid()) {
            $append($this->partFromUpload($mainUpload));
        }

        $galleryUploads = $input['gallery_uploads'] ?? [];
        if (is_array($galleryUploads)) {
            foreach ($galleryUploads as $file) {
                if (count($parts) >= $maxImages) {
                    break;
                }
                if (! $file instanceof UploadedFile || ! $file->isValid()) {
                    continue;
                }
                $append($this->partFromUpload($file));
            }
        }

        if (count($parts) >= $maxImages) {
            return $parts;
        }

        $candidates = $this->storedCandidatePaths($input, $product);
        $meta = $this->metaForPaths($candidates);
        $sorted = ProductDescriptionImageRanker::sortPaths($candidates, $meta);

        $usedPaths = [];
        foreach ($sorted as $path) {
            if (count($parts) >= $maxImages) {
                break;
            }
            if (isset($usedPaths[$path])) {
                continue;
            }
            $usedPaths[$path] = true;
            $append($this->processor->partFromRelativePath($path));
        }

        return $parts;
    }

    /**
     * @return array{inlineData: array{mimeType: string, data: string}}|null
     */
    private function partFromUpload(UploadedFile $file): ?array
    {
        $path = (string) $file->getRealPath();
        if ($path === '') {
            return null;
        }

        return $this->processor->partFromUploadedFile(
            $path,
            (string) $file->getMimeType(),
            (int) $file->getSize()
        );
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private function storedCandidatePaths(array $input, ?Product $product): array
    {
        $paths = [];

        $push = function (string $raw) use (&$paths): void {
            $sanitized = $this->images->sanitize($raw);
            if ($sanitized !== '' && ! in_array($sanitized, $paths, true)) {
                $paths[] = $sanitized;
            }
        };

        $mainPath = $this->images->sanitize($input['product_image_main'] ?? '');
        if ($mainPath === '' && $product) {
            $mainPath = $this->images->sanitize($product->primaryImagePath());
        }
        if ($mainPath !== '') {
            $push($mainPath);
        }

        $listJson = $input['product_image_list'] ?? null;
        if (is_string($listJson) && $listJson !== '') {
            $decoded = json_decode($listJson, true);
            if (is_array($decoded)) {
                foreach ($decoded as $file) {
                    $push((string) $file);
                }
            }
        }

        if ($product) {
            foreach ($product->imageList() as $file) {
                $push((string) $file);
            }

            $rows = DB::table('product_images')
                ->where('product_id', $product->id)
                ->whereNull('variant_id')
                ->orderByDesc('is_primary')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->pluck('path');

            foreach ($rows as $file) {
                $push((string) $file);
            }
        }

        return $paths;
    }

    /**
     * @param  list<string>  $paths
     * @return array<string, array{width: int, height: int, bytes: int, mime: string}>
     */
    private function metaForPaths(array $paths): array
    {
        $meta = [];
        $dir = $this->images->directory();

        foreach ($paths as $path) {
            $abs = $dir . DIRECTORY_SEPARATOR . $path;
            if (! is_file($abs)) {
                continue;
            }
            $bytes = (int) filesize($abs);
            $info = @getimagesize($abs);
            if ($info === false) {
                continue;
            }
            $mime = (string) ($info['mime'] ?? @mime_content_type($abs));
            $meta[$path] = [
                'width' => (int) ($info[0] ?? 0),
                'height' => (int) ($info[1] ?? 0),
                'bytes' => $bytes,
                'mime' => $mime,
            ];
        }

        return $meta;
    }
}