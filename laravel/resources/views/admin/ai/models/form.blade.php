@extends('layouts.admin.app')

@section('content')
@php
	use App\Support\Ai\AiProviderType;
	$isEdit = $model !== null;
@endphp
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ url('admin/ai-models') }}">AI Model</a></li>
		<li class="breadcrumb-item active">{{ $isEdit ? 'Chỉnh sửa' : 'Thêm mới' }}</li>
	</ol>
</nav>
<div class="admin-page-header">
	<h1 class="admin-page-title">{{ $isEdit ? 'Chỉnh sửa model' : 'Thêm model AI' }}</h1>
</div>
<form method="post" action="{{ $isEdit ? url('admin/ai-models/'.$model->id) : url('admin/ai-models') }}" class="adm-form admin-card admin-card-body">@csrf
	<div class="mb-3">
		<label for="name" class="form-label">Tên cấu hình</label>
		<input type="text" name="name" id="name" class="form-control" maxlength="120" required value="{{ old('name', $model->name ?? '') }}">
	</div>
	<div class="mb-3">
		<label for="provider" class="form-label">Provider</label>
		<select name="provider" id="provider" class="form-select" required>
			@foreach ($providers as $p)
				<option value="{{ $p }}" @selected(old('provider', $model->provider ?? 'gemini') === $p)>{{ AiProviderType::label($p) }}</option>
			@endforeach
		</select>
	</div>
	<div class="mb-3">
		<label for="model_id" class="form-label">Model ID</label>
		<input type="text" name="model_id" id="model_id" class="form-control" maxlength="128" required
			placeholder="vd. gemini-3.1-flash-lite hoặc gpt-4o-mini"
			value="{{ old('model_id', $model->model_id ?? '') }}">
	</div>
	<div class="mb-3">
		<label for="api_key" class="form-label">API Key @if ($isEdit)<span class="text-muted small">(để trống nếu giữ key hiện tại)</span>@endif</label>
		<input type="password" name="api_key" id="api_key" class="form-control" autocomplete="new-password" @unless($isEdit) required @endunless
			placeholder="{{ $isEdit ? '••••••••' : '' }}">
		@if ($isEdit)
			<div class="form-text">Key hiện tại: {{ $model->maskedApiKey() }}</div>
		@endif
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
	</div>
	<div class="mb-3">
		<label for="notes" class="form-label">Ghi chú</label>
		<textarea name="notes" id="notes" class="form-control" rows="2" maxlength="2000">{{ old('notes', $model->notes ?? '') }}</textarea>
	</div>
	<button type="submit" class="btn btn-primary">Lưu</button>
	<a href="{{ url('admin/ai-models') }}" class="btn btn-link">Hủy</a>
</form>
@endsection