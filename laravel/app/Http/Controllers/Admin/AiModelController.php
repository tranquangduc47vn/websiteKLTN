<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiModel;
use App\Services\Ai\AIModelManager;
use App\Services\Ai\AiCompletionService;
use App\Support\Ai\AiFeature;
use App\Support\Ai\AiProviderType;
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
    ) {}

    public function index(): View|RedirectResponse
    {
        if ($redirect = $this->redirectIfTablesMissing()) {
            return $redirect;
        }

        $this->models->importLegacyGeminiFromEnvIfNeeded();

        return view('admin.ai.models.index', [
            'models' => AiModel::query()->orderByDesc('is_default')->orderBy('name')->get(),
            'bindings' => $this->models->featureBindings(),
            'features' => AiFeature::all(),
            'providers' => AiProviderType::allowed(),
        ]);
    }

    public function create(): View|RedirectResponse
    {
        if ($redirect = $this->redirectIfTablesMissing()) {
            return $redirect;
        }

        return view('admin.ai.models.form', [
            'model' => null,
            'providers' => AiProviderType::allowed(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if ($redirect = $this->redirectIfTablesMissing()) {
            return $redirect;
        }

        $data = $this->validated($request, true);
        if ($data['name'] === '' || $data['model_id'] === '') {
            return back()->with('message_fail', 'Vui lòng nhập tên và Model ID.')->withInput();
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

        return view('admin.ai.models.form', [
            'model' => $model,
            'providers' => AiProviderType::allowed(),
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
        $model->delete();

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

        return redirect('/admin/ai-models')->with('message_success', 'Đã đặt model mặc định.');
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
            $bindings[$feature] = (int) $request->input('feature_' . $feature, 0);
        }
        $this->models->saveFeatureBindings($bindings);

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
        if (! in_array($provider, AiProviderType::allowed(), true)) {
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
}