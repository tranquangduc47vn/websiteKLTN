<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\AiModel;
use App\Support\Ai\AiFeature;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class AiModelManagerPermissionTest extends AdminTestCase
{
    private const KEY = 'perm-test-ai-model-key-32chars';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        if (! Schema::hasTable('ai_models')) {
            Artisan::call('migrate', [
                '--path' => 'database/migrations/2026_11_26_140000_create_ai_model_manager_tables.php',
                '--force' => true,
            ]);
        }
    }

    protected function tearDown(): void
    {
        if (Schema::hasTable('ai_models')) {
            AiModel::query()->delete();
        }
        parent::tearDown();
    }

    public function test_user_cannot_access_ai_model_routes(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_USER), 'admin');
        $fail = 'Bạn không có quyền truy cập khu vực này!';

        $this->get('/admin/ai-models')
            ->assertRedirect(route('admin.home'))
            ->assertSessionHas('message_fail', $fail);
        $this->get('/admin/ai-models/create')
            ->assertRedirect(route('admin.home'))
            ->assertSessionHas('message_fail', $fail);
        $this->post('/admin/ai-models', [
            'name' => 'Blocked',
            'provider' => 'gemini',
            'model_id' => 'x',
            'api_key' => self::KEY,
        ])
            ->assertRedirect(route('admin.home'))
            ->assertSessionHas('message_fail', $fail);

        $model = AiModel::query()->create([
            'name' => 'Hidden',
            'provider' => 'gemini',
            'model_id' => 'hidden',
            'api_key_encrypted' => AiModel::encryptApiKey(self::KEY),
            'is_active' => true,
        ]);

        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $modelId = (int) $model->id;

        $this->actingAs($this->makeAdmin(Admin::ROLE_USER), 'admin');
        $this->get('/admin/ai-models/'.$modelId.'/edit')
            ->assertRedirect(route('admin.home'))
            ->assertSessionHas('message_fail', $fail);
        $this->post('/admin/ai-models/'.$modelId, ['name' => 'X', 'provider' => 'gemini', 'model_id' => 'y'])
            ->assertRedirect(route('admin.home'))
            ->assertSessionHas('message_fail', $fail);
        $this->delete('/admin/ai-models/'.$modelId.'/delete')
            ->assertRedirect(route('admin.home'))
            ->assertSessionHas('message_fail', $fail);
        $this->post('/admin/ai-models/'.$modelId.'/default')
            ->assertRedirect(route('admin.home'))
            ->assertSessionHas('message_fail', $fail);
        $this->postJson('/admin/ai-models/'.$modelId.'/test')
            ->assertRedirect(route('admin.home'));
        $this->postJson('/admin/ai-models/discover', [
            'provider' => 'gemini',
            'api_key' => self::KEY,
        ])->assertRedirect(route('admin.home'));
        $this->post('/admin/ai-models/bindings', [
            'feature_'.AiFeature::PRODUCT_DESCRIPTION => 0,
            'feature_'.AiFeature::CHAT => 0,
            'feature_'.AiFeature::CONTENT_WRITER => 0,
        ])
            ->assertRedirect(route('admin.home'))
            ->assertSessionHas('message_fail', $fail);

        $this->assertSame(1, AiModel::query()->whereKey($modelId)->count());
    }

    private function fakeGeminiDiscover(string $modelId): string
    {
        Http::fake(function (\Illuminate\Http\Client\Request $request) use ($modelId) {
            if (! str_contains($request->url(), 'generativelanguage.googleapis.com')) {
                return Http::response([], 404);
            }

            return Http::response([
                'models' => [
                    [
                        'name' => 'models/'.$modelId,
                        'supportedGenerationMethods' => ['generateContent'],
                    ],
                ],
            ], 200);
        });
        $json = $this->post('/admin/ai-models/discover', [
            'provider' => 'gemini',
            'api_key' => self::KEY,
        ], ['Accept' => 'application/json'])->json();
        $this->assertTrue($json['ok']);

        return (string) ($json['proof_token'] ?? '');
    }

    public function test_mod_can_manage_ai_models(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_MOD), 'admin');

        $this->get('/admin/ai-models')->assertOk();
        $this->get('/admin/ai-models/create')->assertOk();

        Http::fake(function (\Illuminate\Http\Client\Request $request) {
            if (! str_contains($request->url(), 'generativelanguage.googleapis.com')) {
                return Http::response([], 404);
            }

            return Http::response([
                'models' => [
                    ['name' => 'models/mod-gemini', 'supportedGenerationMethods' => ['generateContent']],
                    ['name' => 'models/mod-gemini-2', 'supportedGenerationMethods' => ['generateContent']],
                ],
            ], 200);
        });
        $json = $this->post('/admin/ai-models/discover', [
            'provider' => 'gemini',
            'api_key' => self::KEY,
        ], ['Accept' => 'application/json'])->json();
        $this->assertTrue($json['ok']);
        $proofBoth = (string) $json['proof_token'];

        $this->post('/admin/ai-models', [
            'name' => 'Mod model',
            'provider' => 'gemini',
            'model_id' => 'mod-gemini',
            'api_key' => self::KEY,
            'discovery_proof' => $proofBoth,
            'is_active' => '1',
        ])->assertRedirect('/admin/ai-models');

        $model = AiModel::query()->where('name', 'Mod model')->firstOrFail();
        $this->get('/admin/ai-models/'.$model->id.'/edit')->assertOk();

        $this->post('/admin/ai-models/'.$model->id, [
            'name' => 'Mod model renamed',
            'provider' => 'gemini',
            'model_id' => 'mod-gemini-2',
            'discovery_proof' => $proofBoth,
            'is_active' => '1',
        ])->assertRedirect('/admin/ai-models');

        $second = AiModel::query()->create([
            'name' => 'Mod default target',
            'provider' => 'gemini',
            'model_id' => 'mod-default',
            'api_key_encrypted' => AiModel::encryptApiKey(self::KEY),
            'is_active' => true,
        ]);

        $this->post('/admin/ai-models/'.$second->id.'/default')->assertRedirect('/admin/ai-models');

        $this->post('/admin/ai-models/bindings', [
            'feature_'.AiFeature::CHAT => $model->id,
            'feature_'.AiFeature::PRODUCT_DESCRIPTION => 0,
            'feature_'.AiFeature::CONTENT_WRITER => 0,
        ])->assertRedirect('/admin/ai-models');

        $model->refresh();
        $this->assertFalse($model->is_default);
        $this->assertTrue($second->fresh()->is_default);

        $this->delete('/admin/ai-models/'.$model->id.'/delete')
            ->assertRedirect('/admin/ai-models');
        $this->assertNull(AiModel::query()->find($model->id));
    }

    public function test_admin_can_manage_ai_models_list_and_bindings(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $this->get('/admin/ai-models')->assertOk();

        $proof = $this->fakeGeminiDiscover('admin-gemini');
        $this->post('/admin/ai-models', [
            'name' => 'Admin model',
            'provider' => 'gemini',
            'model_id' => 'admin-gemini',
            'api_key' => self::KEY,
            'discovery_proof' => $proof,
            'is_active' => '1',
            'is_default' => '1',
        ])->assertRedirect('/admin/ai-models');

        $model = AiModel::query()->where('name', 'Admin model')->firstOrFail();
        $this->assertTrue($model->is_default);

        $this->post('/admin/ai-models/bindings', [
            'feature_'.AiFeature::PRODUCT_DESCRIPTION => $model->id,
            'feature_'.AiFeature::CHAT => 0,
            'feature_'.AiFeature::CONTENT_WRITER => 0,
        ])->assertRedirect('/admin/ai-models');

        $index = $this->get('/admin/ai-models')->assertOk();
        $this->assertStringNotContainsString(self::KEY, (string) $index->getContent());
    }
}