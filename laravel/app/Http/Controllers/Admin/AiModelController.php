<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiModel;
use App\Services\Ai\AIModelManager;
use App\Services\Ai\AiCompletionService;
use App\Services\Ai\AiModelDiscoveryGate;
use App\Services\Ai\AiModelDiscoveryProofService;
use App\Services\Ai\AiProviderDiscoveryService;
use App\Services\Ai\GeminiOnlyConfigurator;
use App\Services\AuditLogService;
use App\Support\Ai\AiFeature;
use App\Support\Ai\AiProviderType;
use App\Support\Ai\AiUsageDashboardCache;
use App\Support\Storefront\Csrf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AiModelController extends Controller
{
    private const TABLES_MISSING_MESSAGE = 'Chưa cài bảng AI Model Manager. Chạy migration theo tài liệu triển khai (chưa áp dụng trên live).';

    public function __construct(
        private readonly AIModelManager $models,
        private readonly AiCompletionService $completion,
        private readonly AiProviderDiscoveryService $discovery,
        private readonly AiModelDiscoveryGate $discoveryGate,
        private readonly AiModelDiscoveryProofService $discoveryProof,
        private readonly GeminiOnlyConfigurator $geminiOnly,
        private readonly AuditLogService $audit,
    ) {}

    public function index(): View|RedirectResponse
    {
        if ($redirect = $this->redirectIfTablesMissing()) {
            return $redirect;
        }

        $this->models->importLegacyGeminiFromEnvIfNeeded();
        $this->geminiOnly->reconcile();

        return view('admin.ai.models.index', [
            'models' => $this->geminiOnly->managerModelsQuery()->get(),
            'providers' => AiProviderType::allowedForManager(),
            'geminiOnlyActive' => count(AiProviderType::allowedForManager()) === 1
                && AiProviderType::allowedForManager()[0] === AiProviderType::GEMINI,
        ]);
    }

    public function create(): View|RedirectResponse
    {
        if ($redirect = $this->redirectIfTablesMissing()) {
            return $redirect;
        }

        return view('admin.ai.models.form', [
            'model' => null,
            'providers' => AiProviderType::allowedForManager(),
            'hasStoredKey' => false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if ($redirect = $this->redirectIfTablesMissing()) {
            return $redirect;
        }

        $data = $this->validated($request, true);
        if ($data['name'] === '' || $data['model_id'] === '') {
            return back()->with('message_fail', 'Vui lòng nhập tên và chọn model.')->withInput();
        }
        if ($data['api_key'] === null || $data['api_key'] === '') {
            return back()->with('message_fail', 'Vui lòng nhập API Key.')->withInput();
        }
        if (! $this->discoveryAllows($request, $data['provider'], $data['api_key'], $data['model_id'])) {
            return back()->with('message_fail', 'Vui lòng kiểm tra API Key và chọn model từ danh sách nhà cung cấp trước khi lưu.')->withInput();
        }
        $model = new AiModel;
        $model->name = $data['name'];
        $model->provider = $data['provider'];
        $model->model_id = $data['model_id'];
        $model->is_active = $data['is_active'];
        $model->notes = $data['notes'];
        $this->models->storeApiKeyOnModel($model, $data['api_key']);
        if ($model->api_key_encrypted === '') {
            return back()->with('message_fail', 'Vui lòng nhập API Key.')->withInput();
        }
        $model->save();

        if ($request->boolean('is_default') || ! AiModel::query()->where('is_default', true)->exists()) {
            $this->models->setDefault((int) $model->id);
        }

        $this->audit->record(
            'ai.model.create',
            'Tạo cấu hình AI ' . $model->name,
            'ai_model',
            (int) $model->id,
            null,
            [
                'name' => (string) $model->name,
                'provider' => (string) $model->provider,
                'model_id' => (string) $model->model_id,
                'is_active' => (bool) $model->is_active,
                'api_key_changed' => true,
            ],
            'ai.model.create:' . $model->id
        );

        AiUsageDashboardCache::forgetDistinctModelIds();

        return redirect('/admin/ai-models')->with('message_success', 'Đã thêm cấu hình model.');
    }

    public function edit(int $id): View|RedirectResponse
    {
        if ($redirect = $this->redirectIfTablesMissing()) {
            return $redirect;
        }

        $model = AiModel::query()->find($id);
        if (! $model) {
            return redirect('/admin/ai-models')->with('message_fail', 'Không tìm thấy model.');
        }
        if (! $this->geminiOnly->isManagerProvider((string) $model->provider)) {
            return redirect('/admin/ai-models')->with('message_fail', 'Cấu hình provider này không còn trong AI Model Manager (chỉ Google Gemini).');
        }

        return view('admin.ai.models.form', [
            'model' => $model,
            'providers' => AiProviderType::allowedForManager(),
            'hasStoredKey' => trim((string) ($model->api_key_encrypted ?? '')) !== '',
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        if ($redirect = $this->redirectIfTablesMissing()) {
            return $redirect;
        }

        $model = AiModel::query()->find($id);
        if (! $model) {
            return redirect('/admin/ai-models')->with('message_fail', 'Không tìm thấy model.');
        }

        $data = $this->validated($request, false);
        if ($this->modelConfigChanged($model, $data) && ! $this->discoveryAllowsForUpdate($request, $model, $data)) {
            return back()->with('message_fail', 'Vui lòng kiểm tra API Key và chọn model từ danh sách nhà cung cấp trước khi lưu.')->withInput();
        }
        $before = [
            'name' => (string) $model->name,
            'provider' => (string) $model->provider,
            'model_id' => (string) $model->model_id,
            'is_active' => (bool) $model->is_active,
        ];
        $keyChanged = $data['api_key'] !== null && $data['api_key'] !== '';
        $model->name = $data['name'];
        $model->provider = $data['provider'];
        $model->model_id = $data['model_id'];
        $model->is_active = $data['is_active'];
        $model->notes = $data['notes'];
        $this->models->storeApiKeyOnModel($model, $data['api_key']);
        $model->save();

        if ($request->boolean('is_default')) {
            $this->models->setDefault((int) $model->id);
        }

        $this->audit->record(
            $keyChanged ? 'ai.api_key.change' : 'ai.model.update',
            $keyChanged ? 'Đổi API key cấu hình AI #' . $model->id : 'Cập nhật cấu hình AI #' . $model->id,
            'ai_model',
            (int) $model->id,
            $before,
            [
                'name' => (string) $model->name,
                'provider' => (string) $model->provider,
                'model_id' => (string) $model->model_id,
                'is_active' => (bool) $model->is_active,
                'api_key_changed' => $keyChanged,
            ]
        );

        AiUsageDashboardCache::forgetDistinctModelIds();

        return redirect('/admin/ai-models')->with('message_success', 'Đã cập nhật model.');
    }

    public function destroy(int $id): RedirectResponse
    {
        if ($redirect = $this->redirectIfTablesMissing()) {
            return $redirect;
        }

        $model = AiModel::query()->find($id);
        if (! $model) {
            return redirect('/admin/ai-models')->with('message_fail', 'Không tìm thấy model.');
        }
        if ($model->is_default) {
            return redirect('/admin/ai-models')->with('message_fail', 'Không xóa model mặc định. Hãy đặt model khác làm mặc định trước.');
        }
        $snapshot = [
            'name' => (string) $model->name,
            'provider' => (string) $model->provider,
            'model_id' => (string) $model->model_id,
        ];
        $modelId = (int) $model->id;
        $model->delete();

        $this->audit->record(
            'ai.model.delete',
            'Xóa cấu hình AI #' . $modelId,
            'ai_model',
            $modelId,
            $snapshot,
            null,
            'ai.model.delete:' . $modelId
        );

        AiUsageDashboardCache::forgetDistinctModelIds();

        return redirect('/admin/ai-models')->with('message_success', 'Đã xóa cấu hình model.');
    }

    public function setDefault(int $id): RedirectResponse
    {
        if ($redirect = $this->redirectIfTablesMissing()) {
            return $redirect;
        }

        $model = AiModel::query()->find($id);
        if (! $model || ! $model->is_active) {
            return redirect('/admin/ai-models')->with('message_fail', 'Model không hợp lệ hoặc đang tắt.');
        }
        $this->models->setDefault((int) $model->id);

        $this->audit->record(
            'ai.model.default',
            'Đặt model mặc định #' . $model->id,
            'ai_model',
            (int) $model->id,
            null,
            ['name' => (string) $model->name, 'model_id' => (string) $model->model_id]
        );

        AiUsageDashboardCache::forgetDistinctModelIds();

        return redirect('/admin/ai-models')->with('message_success', 'Đã đặt model mặc định.');
    }

    public function discoverModels(Request $request): JsonResponse
    {
        if ($json = $this->jsonIfTablesMissing()) {
            return $json;
        }

        $provider = strtolower(trim((string) $request->input('provider', '')));
        if (! in_array($provider, AiProviderType::allowedForManager(), true)) {
            return response()->json(array_merge([
                'ok' => false,
                'error_code' => 'UNKNOWN_ERROR',
                'message' => 'Provider không hợp lệ.',
            ], Csrf::jsonMeta()), 422);
        }

        $apiKey = trim((string) $request->input('api_key', ''));
        $configId = (int) $request->input('ai_model_id', 0);
        if ($apiKey === '' && $configId > 0) {
            $stored = AiModel::query()->find($configId);
            if ($stored) {
                try {
                    $apiKey = trim($stored->decryptedApiKey());
                } catch (\Throwable) {
                    $apiKey = '';
                }
            }
        }
        if ($apiKey === '') {
            return response()->json(array_merge([
                'ok' => false,
                'error_code' => 'INVALID_API_KEY',
                'message' => 'Vui lòng nhập API Key hoặc lưu cấu hình trước khi kiểm tra lại.',
            ], Csrf::jsonMeta()), 422);
        }

        $timeout = max(5, (int) config('ai.discovery_timeout', 25));
        $result = $this->discovery->discover($provider, $apiKey, $timeout);
        $proofToken = '';
        if ($result['ok']) {
            $ids = array_column($result['models'], 'id');
            $fp = AiProviderDiscoveryService::keyFingerprint($provider, $apiKey);
            $this->discoveryGate->remember($provider, $fp, $ids);
            $proofToken = $this->discoveryProof->issue($provider, $fp, $ids);
        }

        $status = $result['ok'] ? 200 : 422;

        return response()->json(array_merge([
            'ok' => $result['ok'],
            'error_code' => $result['error_code'],
            'message' => $result['message'],
            'provider' => $result['provider'],
            'models' => $result['models'],
            'model_count' => count($result['models']),
            'checked_at' => $result['checked_at'],
            'proof_token' => $proofToken,
        ], Csrf::jsonMeta()), $status);
    }

    public function testConnection(int $id): JsonResponse
    {
        if ($json = $this->jsonIfTablesMissing()) {
            return $json;
        }

        $model = AiModel::query()->find($id);
        if (! $model) {
            return response()->json(array_merge(['ok' => false, 'message' => 'Không tìm thấy model.'], Csrf::jsonMeta()), 404);
        }

        $result = $this->completion->testModel($model);

        return response()->json(array_merge([
            'ok' => $result['ok'],
            'message' => $result['message'],
        ], Csrf::jsonMeta()), $result['ok'] ? 200 : 422);
    }

    public function saveBindings(Request $request): RedirectResponse
    {
        if ($redirect = $this->redirectIfTablesMissing()) {
            return $redirect;
        }

        $bindings = [];
        foreach (AiFeature::all() as $feature) {
            $modelId = (int) $request->input('feature_' . $feature, 0);
            if ($modelId > 0) {
                $bound = AiModel::query()->find($modelId);
                if (! $bound || ! $bound->is_active || ! $this->geminiOnly->isManagerProvider((string) $bound->provider)) {
                    return redirect('/admin/ai-models')->with('message_fail', 'Gán model không hợp lệ hoặc không thuộc Google Gemini.');
                }
            }
            $bindings[$feature] = $modelId;
        }
        $this->models->saveFeatureBindings($bindings);

        $this->audit->record(
            'ai.bindings.update',
            'Cập nhật gán model theo tính năng',
            'ai_binding',
            null,
            null,
            ['features' => array_keys($bindings)]
        );

        AiUsageDashboardCache::forgetDistinctModelIds();

        return redirect('/admin/ai-models')->with('message_success', 'Đã lưu gán model theo tính năng.');
    }

    private function redirectIfTablesMissing(): ?RedirectResponse
    {
        if ($this->models->tablesReady()) {
            return null;
        }

        return redirect('/admin/ai-assistant/settings')
            ->with('message_fail', self::TABLES_MISSING_MESSAGE);
    }

    private function jsonIfTablesMissing(): ?JsonResponse
    {
        if ($this->models->tablesReady()) {
            return null;
        }

        return response()->json(array_merge([
            'ok' => false,
            'message' => self::TABLES_MISSING_MESSAGE,
        ], Csrf::jsonMeta()), 503);
    }

    /**
     * @return array{name: string, provider: string, model_id: string, api_key: ?string, is_active: bool, notes: ?string}
     */
    private function validated(Request $request, bool $requireKey): array
    {
        $provider = strtolower(trim((string) $request->input('provider', '')));
        if (! in_array($provider, AiProviderType::allowedForManager(), true)) {
            abort(422, 'Provider không hợp lệ.');
        }

        $key = trim((string) $request->input('api_key', ''));

        return [
            'name' => mb_substr(trim((string) $request->input('name', '')), 0, 120),
            'provider' => $provider,
            'model_id' => mb_substr(trim((string) $request->input('model_id', '')), 0, 128),
            'api_key' => ($requireKey && $key === '') ? null : ($key !== '' ? $key : null),
            'is_active' => $request->boolean('is_active'),
            'notes' => mb_substr(trim((string) $request->input('notes', '')), 0, 2000) ?: null,
        ];
    }

    private function discoveryAllows(Request $request, string $provider, string $apiKey, string $modelId): bool
    {
        $fp = AiProviderDiscoveryService::keyFingerprint($provider, $apiKey);
        $proof = (string) $request->input('discovery_proof', '');

        return $this->discoveryProof->verify($proof, $provider, $fp, $modelId)
            || $this->discoveryGate->allows($provider, $fp, trim($modelId));
    }

    /**
     * @param  array{name: string, provider: string, model_id: string, api_key: ?string, is_active: bool, notes: ?string}  $data
     */
    private function modelConfigChanged(AiModel $existing, array $data): bool
    {
        if ($existing->provider !== $data['provider']) {
            return true;
        }
        if ($existing->model_id !== $data['model_id']) {
            return true;
        }

        return $data['api_key'] !== null && $data['api_key'] !== '';
    }

    /**
     * @param  array{name: string, provider: string, model_id: string, api_key: ?string, is_active: bool, notes: ?string}  $data
     */
    private function discoveryAllowsForUpdate(Request $request, AiModel $existing, array $data): bool
    {
        $plain = $data['api_key'] !== null && $data['api_key'] !== ''
            ? $data['api_key']
            : $existing->decryptedApiKey();

        return $this->discoveryAllows($request, $data['provider'], $plain, $data['model_id']);
    }
}