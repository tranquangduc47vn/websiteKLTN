@extends('layouts.admin.app')

@section('content')
@php
	use App\Support\Ai\AiProviderType;
	$isEdit = $model !== null;
	$hasStoredKey = $isEdit && ($hasStoredKey ?? trim((string) ($model->api_key_encrypted ?? '')) !== '');
@endphp
<link rel="stylesheet" href="{{ url('assets/admin/css/ai-model-form.css') }}?v=2">
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ url('admin/ai-models') }}">AI Model</a></li>
		<li class="breadcrumb-item active">{{ $isEdit ? 'Chỉnh sửa' : 'Thêm mới' }}</li>
	</ol>
</nav>
<div class="admin-page-header">
	<h1 class="admin-page-title">{{ $isEdit ? 'Chỉnh sửa model' : 'Thêm model AI' }}</h1>
	<p class="admin-page-subtitle text-muted mb-0">Kiểm tra API Key, chọn model từ danh sách nhà cung cấp — không cần gõ Model ID thủ công.</p>
</div>
<form method="post" action="{{ $isEdit ? url('admin/ai-models/'.$model->id) : url('admin/ai-models') }}" class="adm-form adm-ai-model-form admin-card admin-card-body">@csrf
	<input type="hidden" name="discovery_proof" id="discovery_proof" value="">
	<div class="mb-3">
		<label for="name" class="form-label">Tên cấu hình</label>
		<input type="text" name="name" id="name" class="form-control" maxlength="120" required value="{{ old('name', $model->name ?? '') }}">
	</div>
	<div class="row g-3 mb-3">
		<div class="col-12 col-md-5">
			<label for="provider" class="form-label">Provider</label>
			<select name="provider" id="provider" class="form-select" required>
				@foreach ($providers as $p)
					<option value="{{ $p }}" @selected(old('provider', $model->provider ?? 'gemini') === $p)>{{ AiProviderType::label($p) }}</option>
				@endforeach
			</select>
		</div>
		<div class="col-12 col-md-7">
			<label class="form-label">API Key</label>
			@if ($hasStoredKey)
				<div class="adm-ai-key-saved rounded border bg-light px-3 py-2 mb-2">
					<div class="d-flex flex-wrap align-items-center gap-2">
						<span class="font-monospace adm-ai-key-mask user-select-none" aria-hidden="true">{{ $model->maskedApiKey() }}</span>
						<span class="badge text-bg-secondary">Đã lưu trên server</span>
					</div>
					<p class="small text-muted mb-0 mt-1">Key không hiển thị và không thể sao chép. Lưu form mà không đổi key thì không cần nhập lại.</p>
				</div>
				<label class="form-check mb-2">
					<input type="checkbox" class="form-check-input" id="admAiChangeKey" value="1">
					<span class="form-check-label">Đổi API Key</span>
				</label>
				<div class="input-group" id="admAiKeyInputWrap" hidden>
					<input type="password" name="api_key" id="api_key" class="form-control" autocomplete="new-password" placeholder="Nhập key mới">
					<button type="button" class="btn btn-outline-secondary" id="admAiToggleKey" aria-pressed="false">Hiện</button>
				</div>
			@else
				<div class="input-group">
					<input type="password" name="api_key" id="api_key" class="form-control" autocomplete="new-password" required placeholder="Nhập key để kiểm tra">
					<button type="button" class="btn btn-outline-secondary" id="admAiToggleKey" aria-pressed="false">Hiện</button>
				</div>
			@endif
		</div>
	</div>
	<div class="mb-3 d-flex flex-wrap gap-2 align-items-center">
		<button type="button" class="btn btn-primary" id="admAiDiscoverBtn">
			<i class="fa-solid fa-plug-circle-bolt me-1" aria-hidden="true"></i> Kiểm tra kết nối &amp; lấy model
		</button>
		<span class="small text-muted">Backend gọi API nhà cung cấp; key không hiển thị trong log.</span>
	</div>
	<div id="admAiDiscoverStatus" class="mb-3" hidden></div>

	<div id="admAiModelPanel" class="mb-3" @unless($isEdit) hidden @endunless>
		<label class="form-label" for="admAiModelSearch">Chọn Model</label>
		<input type="search" id="admAiModelSearch" class="form-control form-control-sm mb-2" placeholder="Tìm theo Model ID…">
		<input type="hidden" name="model_id" id="model_id" value="{{ old('model_id', $model->model_id ?? '') }}" aria-required="true">
		@if ($isEdit && old('model_id', $model->model_id ?? '') !== '')
			<p class="small text-muted">Model hiện tại: <code>{{ old('model_id', $model->model_id) }}</code>. Chạy kiểm tra lại nếu đổi provider, key hoặc model.</p>
		@endif
		<div class="list-group adm-ai-model-list-wrap" id="admAiModelList"></div>
		<p id="admAiModelListEmpty" class="small text-muted mb-0 mt-2" hidden>Không có model khớp bộ lọc.</p>
	</div>

	<div class="mb-3">
		<label class="form-check form-switch">
			<input type="hidden" name="is_active" value="0">
			<input type="checkbox" name="is_active" value="1" class="form-check-input" @checked(old('is_active', $model->is_active ?? true))>
			<span class="form-check-label">Kích hoạt</span>
		</label>
	</div>
	<div class="mb-3">
		<label class="form-check">
			<input type="checkbox" name="is_default" value="1" class="form-check-input" @checked(old('is_default', $model->is_default ?? false))>
			<span class="form-check-label">Đặt làm model mặc định</span>
		</label>
		<div class="form-text">Không tự đổi model mặc định khi chỉ thêm cấu hình mới (trừ khi bạn tích vào đây).</div>
	</div>
	<div class="mb-3">
		<label for="notes" class="form-label">Ghi chú</label>
		<textarea name="notes" id="notes" class="form-control" rows="2" maxlength="2000">{{ old('notes', $model->notes ?? '') }}</textarea>
	</div>
	<div class="adm-ai-form-actions">
		<button type="submit" class="btn btn-primary" id="admAiSaveBtn">Lưu</button>
		<a href="{{ url('admin/ai-models') }}" class="btn btn-link">Hủy</a>
	</div>
</form>
<script>
window.ADM_AI_MODEL_FORM = {
	discoverUrl: @json(url('admin/ai-models/discover')),
	isEdit: @json($isEdit),
	editConfigId: @json($isEdit ? (int) $model->id : 0),
	editProvider: @json($isEdit ? $model->provider : ''),
	editModelId: @json($isEdit ? $model->model_id : ''),
	editHasStoredKey: @json($hasStoredKey),
	editHasVerifiedModel: @json($isEdit && trim((string) ($model->model_id ?? '')) !== '' && $hasStoredKey),
	editSkipDiscoverCheck: false
};
</script>
<script src="{{ url('assets/admin/js/ai-models-form.js') }}?v=3"></script>
@endsection