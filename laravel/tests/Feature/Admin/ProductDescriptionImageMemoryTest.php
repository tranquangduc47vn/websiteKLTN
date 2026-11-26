<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Http;

class ProductDescriptionImageMemoryTest extends AdminTestCase
{
    private const KEY = 'b16-ai-desc-key';

    private string $tmpDir = '';

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai.gemini_api_key' => self::KEY]);
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $this->tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ai_feat_' . bin2hex(random_bytes(4));
        mkdir($this->tmpDir, 0755, true);
        config(['shop.product_upload_path' => $this->tmpDir]);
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

    public function test_description_succeeds_text_only_when_images_unsafe(): void
    {
        if (! function_exists('imagejpeg')) {
            $this->markTestSkipped('GD required.');
        }
        @ini_set('memory_limit', '512M');

        $path = $this->tmpDir . DIRECTORY_SEPARATOR . 'huge.jpg';
        $img = imagecreatetruecolor(4000, 3001);
        imagejpeg($img, $path, 82);
        imagedestroy($img);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => '<h2>T</h2><p>Chỉ text.</p>']]]]],
            ], 200),
        ]);

        $this->actingAs($this->makeAdmin(), 'admin');
        $response = $this->postJson('/admin/products/ai-description', [
            'name' => 'Quần jean test OOM',
            'product_image_main' => 'huge.jpg',
        ])->assertOk()->json();

        $this->assertTrue($response['ok']);
        Http::assertSent(function ($request) {
            foreach (data_get($request->data(), 'contents.0.parts', []) as $part) {
                if (isset($part['inlineData'])) {
                    return false;
                }
            }
            $user = (string) data_get($request->data(), 'contents.0.parts.0.text', '');

            return str_contains($user, 'Không có ảnh');
        });
    }
}