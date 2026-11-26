<?php

namespace Tests\Unit\Ai;

use App\Support\Ai\ProductDescriptionImageCollector;
use App\Support\Ai\ProductDescriptionImageProcessor;
use App\Support\Ai\ProductDescriptionImageRanker;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ProductDescriptionImageTest extends TestCase
{
    private string $tmpDir = '';

    protected function setUp(): void
    {
        parent::setUp();
        if (! function_exists('imagejpeg')) {
            $this->markTestSkipped('GD extension required.');
        }
        $this->tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ai_img_unit_' . bin2hex(random_bytes(4));
        mkdir($this->tmpDir, 0755, true);
        config(['shop.product_upload_path' => $this->tmpDir]);
        config([
            'ai.product_description.max_images' => 2,
            'ai.product_description.max_decode_pixels' => 12_000_000,
            'ai.product_description.max_total_inline_bytes' => 900_000,
            'ai.product_description.optimize_target_bytes' => 450_000,
            'ai.product_description.max_image_edge' => 1280,
            'ai.product_description.safe_max_edge_without_resize' => 1600,
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->tmpDir !== '' && is_dir($this->tmpDir)) {
            foreach (glob($this->tmpDir . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($this->tmpDir);
        }
        parent::tearDown();
    }

    public function test_ranker_prefers_compact_and_1024_webp(): void
    {
        $paths = [
            'huge-catalog.jpg',
            'foo_compact.webp',
            'bar_1024x1024.webp',
            'medium.jpg',
        ];
        $meta = [
            'huge-catalog.jpg' => ['width' => 5291, 'height' => 7933, 'bytes' => 1_800_000, 'mime' => 'image/jpeg'],
            'foo_compact.webp' => ['width' => 120, 'height' => 160, 'bytes' => 1_100, 'mime' => 'image/webp'],
            'bar_1024x1024.webp' => ['width' => 768, 'height' => 1024, 'bytes' => 40_000, 'mime' => 'image/webp'],
            'medium.jpg' => ['width' => 2000, 'height' => 3000, 'bytes' => 900_000, 'mime' => 'image/jpeg'],
        ];

        $sorted = ProductDescriptionImageRanker::sortPaths($paths, $meta);

        $this->assertSame('foo_compact.webp', $sorted[0]);
        $this->assertSame('bar_1024x1024.webp', $sorted[1]);
        $this->assertSame('huge-catalog.jpg', $sorted[array_key_last($sorted)]);
    }

    public function test_resize_in_memory_rejects_over_pixel_budget(): void
    {
        $processor = new ProductDescriptionImageProcessor(app(\App\Support\Admin\ProductImageStore::class));
        $this->assertNull($processor->resizeInMemory('not-used', 'image/jpeg', 5000, 5000));
    }

    public function test_processor_skips_megapixel_file(): void
    {
        @ini_set('memory_limit', '512M');
        $name = 'mega.jpg';
        $path = $this->tmpDir . DIRECTORY_SEPARATOR . $name;
        $this->writeJpeg($path, 4000, 3001);

        $before = filesize($path);
        $part = (new ProductDescriptionImageProcessor(app(\App\Support\Admin\ProductImageStore::class)))
            ->partFromRelativePath($name);

        $this->assertNull($part);
        $this->assertSame($before, filesize($path));
    }

    public function test_processor_accepts_small_image(): void
    {
        $name = 'card_1024x1024_compact.webp';
        $path = $this->tmpDir . DIRECTORY_SEPARATOR . $name;
        $this->writeJpeg($path, 800, 1024);

        $part = (new ProductDescriptionImageProcessor(app(\App\Support\Admin\ProductImageStore::class)))
            ->partFromRelativePath($name);

        $this->assertNotNull($part);
        $this->assertArrayHasKey('inlineData', $part);
    }

    public function test_processor_null_for_missing_file(): void
    {
        $processor = new ProductDescriptionImageProcessor(app(\App\Support\Admin\ProductImageStore::class));
        $this->assertNull($processor->partFromRelativePath('missing.jpg'));
    }

    public function test_collector_skips_only_unsafe_stored_images(): void
    {
        $safe = 'ao-safe.jpg';
        $unsafe = 'ao-unsafe.jpg';
        $this->writeJpeg($this->tmpDir . DIRECTORY_SEPARATOR . $safe, 1800, 2700);
        @ini_set('memory_limit', '512M');
        $this->writeJpeg($this->tmpDir . DIRECTORY_SEPARATOR . $unsafe, 4000, 3001);

        $parts = (new ProductDescriptionImageCollector(
            app(\App\Support\Admin\ProductImageStore::class),
            new ProductDescriptionImageProcessor(app(\App\Support\Admin\ProductImageStore::class)),
        ))->collect([
            'product_image_main' => $unsafe,
            'product_image_list' => json_encode([$safe, $unsafe]),
        ], null);

        $this->assertCount(1, $parts);
    }

    public function test_collector_text_only_when_all_unsafe(): void
    {
        @ini_set('memory_limit', '512M');
        $a = 'huge-a.jpg';
        $b = 'huge-b.jpg';
        $this->writeJpeg($this->tmpDir . DIRECTORY_SEPARATOR . $a, 4000, 3001);
        $this->writeJpeg($this->tmpDir . DIRECTORY_SEPARATOR . $b, 3900, 3100);

        $parts = (new ProductDescriptionImageCollector(
            app(\App\Support\Admin\ProductImageStore::class),
            new ProductDescriptionImageProcessor(app(\App\Support\Admin\ProductImageStore::class)),
        ))->collect([
            'product_image_main' => $a,
            'product_image_list' => json_encode([$b]),
        ], null);

        $this->assertSame([], $parts);
    }

    public function test_upload_valid_and_corrupt_only_valid_part(): void
    {
        $good = $this->tmpDir . DIRECTORY_SEPARATOR . 'up-good.jpg';
        $this->writeJpeg($good, 400, 400);
        $upload = new UploadedFile($good, 'up-good.jpg', 'image/jpeg', null, true);

        $bad = $this->tmpDir . DIRECTORY_SEPARATOR . 'up-bad.jpg';
        file_put_contents($bad, 'not-an-image');

        $collector = new ProductDescriptionImageCollector(
            app(\App\Support\Admin\ProductImageStore::class),
            new ProductDescriptionImageProcessor(app(\App\Support\Admin\ProductImageStore::class)),
        );

        $parts = $collector->collect([
            'image_upload' => $upload,
            'gallery_uploads' => [new UploadedFile($bad, 'up-bad.jpg', 'image/jpeg', null, true)],
        ], null);

        $this->assertCount(1, $parts);
    }

    public function test_max_images_respected(): void
    {
        $files = [];
        for ($i = 0; $i < 4; $i++) {
            $name = "img{$i}.jpg";
            $this->writeJpeg($this->tmpDir . DIRECTORY_SEPARATOR . $name, 200, 200);
            $files[] = $name;
        }

        $parts = (new ProductDescriptionImageCollector(
            app(\App\Support\Admin\ProductImageStore::class),
            new ProductDescriptionImageProcessor(app(\App\Support\Admin\ProductImageStore::class)),
        ))->collect([
            'product_image_list' => json_encode($files),
        ], null);

        $this->assertLessThanOrEqual(2, count($parts));
    }

    private function writeJpeg(string $absolutePath, int $width, int $height): void
    {
        $pixels = $width * $height;
        if ($pixels > 16_000_000) {
            $this->markTestSkipped('Fixture too large for unit test.');
        }

        $img = imagecreatetruecolor($width, $height);
        imagefilledrectangle($img, 0, 0, max(0, $width - 1), max(0, $height - 1), imagecolorallocate($img, 90, 90, 90));
        imagejpeg($img, $absolutePath, 82);
        imagedestroy($img);
    }

}