<?php

namespace App\Support\Ai;

use App\Support\Admin\ProductImageStore;

/**
 * Chuẩn bị ảnh gửi Gemini — kiểm tra getimagesize trước, tránh decode megapixel trong RAM.
 */
final class ProductDescriptionImageProcessor
{
    public function __construct(
        private readonly ProductImageStore $images,
    ) {}

    /**
     * @return array{inlineData: array{mimeType: string, data: string}}|null
     */
    public function partFromRelativePath(string $filename): ?array
    {
        $filename = $this->images->sanitize($filename);
        if ($filename === '') {
            return null;
        }

        $absolute = $this->images->directory() . DIRECTORY_SEPARATOR . $filename;

        return $this->partFromAbsolutePath($absolute);
    }

    /**
     * @return array{inlineData: array{mimeType: string, data: string}}|null
     */
    public function partFromAbsolutePath(string $absolutePath): ?array
    {
        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            return null;
        }

        $maxFileBytes = max(1, (int) config('ai.product_description.max_image_bytes', 5 * 1024 * 1024));
        $fileSize = (int) filesize($absolutePath);
        if ($fileSize <= 0 || $fileSize > $maxFileBytes) {
            return null;
        }

        $info = @getimagesize($absolutePath);
        if ($info === false) {
            return null;
        }

        $width = (int) ($info[0] ?? 0);
        $height = (int) ($info[1] ?? 0);
        if ($width < 1 || $height < 1) {
            return null;
        }

        $mime = (string) ($info['mime'] ?? '');
        if ($mime === '' || ! str_starts_with($mime, 'image/')) {
            $mime = (string) @mime_content_type($absolutePath);
        }
        if ($mime === '' || ! str_starts_with($mime, 'image/')) {
            return null;
        }

        if ($width * $height > ProductDescriptionImageRanker::maxDecodePixels()) {
            return null;
        }

        $optimized = $this->optimizeFromDisk($absolutePath, $mime, $width, $height, $fileSize);
        if ($optimized === null) {
            return null;
        }

        return [
            'inlineData' => [
                'mimeType' => $optimized['mime'],
                'data' => base64_encode($optimized['bytes']),
            ],
        ];
    }

    /**
     * @return array{inlineData: array{mimeType: string, data: string}}|null
     */
    public function partFromUploadedFile(string $absolutePath, string $mime, int $fileSize): ?array
    {
        if (! is_readable($absolutePath)) {
            return null;
        }

        $maxFileBytes = max(1, (int) config('ai.product_description.max_image_bytes', 5 * 1024 * 1024));
        if ($fileSize <= 0 || $fileSize > $maxFileBytes) {
            return null;
        }

        $info = @getimagesize($absolutePath);
        if ($info === false) {
            return null;
        }

        $width = (int) ($info[0] ?? 0);
        $height = (int) ($info[1] ?? 0);
        if ($width < 1 || $height < 1 || $width * $height > ProductDescriptionImageRanker::maxDecodePixels()) {
            return null;
        }

        $optimized = $this->optimizeFromDisk($absolutePath, $mime, $width, $height, $fileSize);
        if ($optimized === null) {
            return null;
        }

        return [
            'inlineData' => [
                'mimeType' => $optimized['mime'],
                'data' => base64_encode($optimized['bytes']),
            ],
        ];
    }

    /**
     * @return array{bytes: string, mime: string}|null
     */
  private function optimizeFromDisk(string $absolutePath, string $mime, int $width, int $height, int $fileSize): ?array
    {
        $target = max(100_000, (int) config('ai.product_description.optimize_target_bytes', 450_000));
        $maxEdge = max(640, (int) config('ai.product_description.max_image_edge', 1280));
        $maxEdgeNoResize = max($maxEdge, (int) config('ai.product_description.safe_max_edge_without_resize', 1600));

        if (
            $fileSize <= $target
            && max($width, $height) <= $maxEdgeNoResize
            && str_starts_with($mime, 'image/')
        ) {
            $bytes = @file_get_contents($absolutePath);

            return ($bytes !== false && $bytes !== '') ? ['bytes' => $bytes, 'mime' => $mime] : null;
        }

        if (! function_exists('imagecreatefromstring') || ! function_exists('imagejpeg')) {
            if ($fileSize <= $target) {
                $bytes = @file_get_contents($absolutePath);

                return ($bytes !== false && $bytes !== '') ? ['bytes' => $bytes, 'mime' => $mime] : null;
            }

            return null;
        }

        $bytes = @file_get_contents($absolutePath);
        if ($bytes === false || $bytes === '') {
            return null;
        }

        return $this->resizeInMemory($bytes, $mime, $width, $height, $target, $maxEdge);
    }

    /**
     * @return array{bytes: string, mime: string}|null
     */
    public function resizeInMemory(string $bytes, string $mime, int $width, int $height, ?int $target = null, ?int $maxEdge = null): ?array
    {
        $target ??= max(100_000, (int) config('ai.product_description.optimize_target_bytes', 450_000));
        $maxEdge ??= max(640, (int) config('ai.product_description.max_image_edge', 1280));

        if (strlen($bytes) <= $target && max($width, $height) <= $maxEdge) {
            return ['bytes' => $bytes, 'mime' => $mime];
        }

        if ($width * $height > ProductDescriptionImageRanker::maxDecodePixels()) {
            return null;
        }

        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            return strlen($bytes) <= $target ? ['bytes' => $bytes, 'mime' => $mime] : null;
        }

        $scale = min(1.0, $maxEdge / max($width, $height));
        $newW = max(1, (int) round($width * $scale));
        $newH = max(1, (int) round($height * $scale));

        $canvas = ($newW === $width && $newH === $height)
            ? $source
            : imagecreatetruecolor($newW, $newH);

        if ($canvas !== $source) {
            imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newW, $newH, $width, $height);
            imagedestroy($source);
        }

        $quality = 82;
        $out = '';
        do {
            ob_start();
            imagejpeg($canvas, null, $quality);
            $out = (string) ob_get_clean();
            $quality -= 8;
        } while (strlen($out) > $target && $quality >= 52);

        imagedestroy($canvas);

        return $out !== '' ? ['bytes' => $out, 'mime' => 'image/jpeg'] : null;
    }

    public function optimizedByteLength(?array $part): int
    {
        if ($part === null) {
            return 0;
        }
        $b64 = (string) data_get($part, 'inlineData.data', '');
        if ($b64 === '') {
            return 0;
        }
        $raw = base64_decode($b64, true);

        return is_string($raw) ? strlen($raw) : 0;
    }
}