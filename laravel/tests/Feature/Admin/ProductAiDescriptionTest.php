<?php

namespace Tests\Feature\Admin;

use App\Models\Product;
use App\Services\Ai\AIModelManager;
use App\Support\Ai\AiModelCredentials;
use App\Support\Ai\AiFeature;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Http;
class ProductAiDescriptionTest extends AdminTestCase
{
    private const KEY = 'b16-ai-desc-key';

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai.gemini_api_key' => self::KEY]);
        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    public function test_guest_cannot_generate_description(): void
    {
        $this->postJson('/admin/products/ai-description', ['name' => 'SP test'])
            ->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_model_bullet_list_is_flattened_to_paragraphs(): void
    {
        $html = '<h2>Áo</h2><h3>Đặc điểm</h3><ul><li>Dòng một.</li><li>Dòng hai.</li></ul>';
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => $html]]]]],
            ], 200),
        ]);

        $this->actingAs($this->makeAdmin(), 'admin');
        $response = $this->postJson('/admin/products/ai-description', [
            'name' => 'Áo flatten test',
        ])->assertOk()->json();

        $this->assertTrue($response['ok']);
        $out = strtolower((string) $response['html']);
        $this->assertStringNotContainsString('<ul', $out);
        $this->assertStringNotContainsString('<li', $out);
        $this->assertStringContainsString('dòng một', $out);
    }

    public function test_staff_can_generate_with_sanitized_html(): void
    {
        $html = '<h2>Áo test</h2><p>Mô tả B16.</p><script>alert(1)</script>';
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => $html]]]]],
            ], 200),
        ]);

        $this->actingAs($this->makeAdmin(), 'admin');
        $product = Product::query()->where('status', 'active')->orderByDesc('id')->first();
        $this->assertNotNull($product);

        $response = $this->postJson('/admin/products/ai-description', [
            'product_id' => $product->id,
            'name' => $product->name,
            'catalog_id' => $product->category_id,
        ])->assertOk()->json();

        $this->assertTrue($response['ok']);
        $this->assertStringContainsString('Mô tả B16', (string) $response['html']);
        $this->assertStringNotContainsString('script', strtolower((string) $response['html']));
        Http::assertSentCount(1);
        Http::assertSent(function ($request) use ($product) {
            if (! $request->hasHeader('x-goog-api-key', self::KEY)) {
                return false;
            }
            $system = (string) data_get($request->data(), 'systemInstruction.parts.0.text', '');
            $user = (string) data_get($request->data(), 'contents.0.parts.0.text', '');

            return str_contains($system, 'chuyên gia sáng tạo nội dung thương mại điện tử')
                && str_contains($system, 'cấm <ul>')
                && str_contains($user, 'DỮ LIỆU HỆ THỐNG')
                && str_contains($user, (string) $product->name);
        });
    }

    public function test_model_markdown_fence_is_stripped(): void
    {
        $html = "```html\n<h2>Áo</h2><p>Mô tả.</p>\n```";
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => $html]]]]],
            ], 200),
        ]);

        $this->actingAs($this->makeAdmin(), 'admin');
        $response = $this->postJson('/admin/products/ai-description', [
            'name' => 'Áo fence test',
        ])->assertOk()->json();

        $this->assertTrue($response['ok']);
        $this->assertStringStartsWith('<h2>', (string) $response['html']);
        $this->assertStringNotContainsString('```', (string) $response['html']);
    }

    public function test_empty_model_html_returns_error(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => '   ']]]]],
            ], 200),
        ]);

        $this->actingAs($this->makeAdmin(), 'admin');
        $this->postJson('/admin/products/ai-description', ['name' => 'SP trống'])
            ->assertStatus(422)
            ->assertJson(['ok' => false, 'error' => 'empty_response']);
    }

    public function test_missing_name_returns_validation_error(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin');
        $this->postJson('/admin/products/ai-description', [])
            ->assertStatus(422)
            ->assertJson(['ok' => false, 'error' => 'missing_name']);
        Http::assertNothingSent();
    }

    public function test_missing_api_key_returns_friendly_message(): void
    {
        config(['ai.gemini_api_key' => '']);
        $this->actingAs($this->makeAdmin(), 'admin');

        $this->postJson('/admin/products/ai-description', ['name' => 'Áo B16 không key'])
            ->assertStatus(422)
            ->assertJson([
                'ok' => false,
                'error' => 'missing_api_key',
            ]);
        Http::assertNothingSent();
    }

    public function test_description_uses_env_gemini_when_ai_model_tables_not_ready(): void
    {
        config(['ai.gemini_api_key' => self::KEY, 'ai.gemini_model' => 'env-fallback-model']);

        $this->mock(AIModelManager::class, function ($mock) {
            $mock->shouldReceive('tablesReady')->andReturn(false);
            $mock->shouldReceive('importLegacyGeminiFromEnvIfNeeded')->never();
            $mock->shouldReceive('resolveForFeature')
                ->with(AiFeature::PRODUCT_DESCRIPTION)
                ->andReturn(AiModelCredentials::fromEnvGemini());
            $mock->shouldReceive('resolveConfigurationId')->andReturn(null);
        });

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => '<p>Mô tả env.</p>']]]]],
            ], 200),
        ]);

        $this->actingAs($this->makeAdmin(), 'admin');
        $response = $this->postJson('/admin/products/ai-description', ['name' => 'SP env fallback'])
            ->assertOk()
            ->json();

        $this->assertTrue($response['ok']);
        $this->assertStringNotContainsString(self::KEY, json_encode($response));
        Http::assertSent(fn ($r) => $r->hasHeader('x-goog-api-key', self::KEY));
    }
}