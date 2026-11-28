@extends('layouts.admin.app')

@section('content')
@php
	use App\Support\Ai\AiFeature;
	use App\Support\Ai\AiProviderType;
@endphp
<link href="{{ url('assets/admin/css/ai-model-guide.css') }}?v=1" rel="stylesheet">
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ url('admin') }}">Trang chủ</a></li>
		<li class="breadcrumb-item active">Quản lý AI Model</li>
	</ol>
</nav>
<div class="admin-page-header d-flex flex-wrap align-items-center justify-content-between gap-2">
	<div>
		<h1 class="admin-page-title">Quản lý AI Model</h1>
		<p class="admin-page-subtitle">Chỉ Google Gemini — cấu hình Model ID, API Key và gán model theo tính năng.</p>
	</div>
	<div class="d-flex flex-wrap gap-2">
		<button type="button" class="btn btn-outline-secondary btn-sm adm-ai-guide-open" data-bs-toggle="offcanvas" data-bs-target="#admAiModelSetupGuide" aria-controls="admAiModelSetupGuide">
			<i class="fa-solid fa-circle-question" aria-hidden="true"></i> Hướng dẫn cấu hình
		</button>
		<a href="{{ url('admin/ai-models/create') }}" class="btn btn-primary btn-sm"><i class="fa-solid fa-plus" aria-hidden="true"></i> Thêm model</a>
	</div>
</div>

<div class="admin-card mb-4">
	<div class="admin-card-header"><span class="adm-section-title">Danh sách model</span></div>
	<div class="admin-card-body p-0">
		<div class="table-responsive">
			<table class="table table-hover mb-0 align-middle">
				<thead class="table-light">
					<tr>
						<th>Tên</th>
						<th>Provider</th>
						<th>Model ID</th>
						<th>API Key</th>
						<th>Trạng thái</th>
						<th>Kiểm tra</th>
						<th>Mặc định</th>
						<th></th>
					</tr>
				</thead>
				<tbody>
					@forelse ($models as $row)
						<tr data-model-id="{{ $row->id }}">
							<td>{{ $row->name }}</td>
							<td>{{ AiProviderType::label($row->provider) }}</td>
							<td><code>{{ $row->model_id }}</code></td>
							<td><span class="font-monospace">{{ $row->maskedApiKey() }}</span></td>
							<td>
								@if ($row->is_active)
									<span class="badge text-bg-success">Bật</span>
								@else
									<span class="badge text-bg-secondary">Tắt</span>
								@endif
							</td>
							<td class="js-test-status">
								@if ($row->last_test_status === 'ok')
									<span class="text-success small">OK</span>
								@elseif ($row->last_test_status)
									<span class="text-danger small">{{ $row->last_test_status }}</span>
								@else
									<span class="text-muted small">Chưa test</span>
								@endif
							</td>
							<td>
								@if ($row->is_default)
									<span class="badge text-bg-primary">Mặc định</span>
								@else
									<form method="post" action="{{ url('admin/ai-models/'.$row->id.'/default') }}" class="d-inline">@csrf<button type="submit" class="btn btn-link btn-sm p-0">Đặt mặc định</button></form>
								@endif
							</td>
							<td class="text-end text-nowrap">
								<button type="button" class="btn btn-outline-secondary btn-sm js-ai-test" data-url="{{ url('admin/ai-models/'.$row->id.'/test') }}">Test</button>
								<a href="{{ url('admin/ai-models/'.$row->id.'/edit') }}" class="btn btn-outline-primary btn-sm">Sửa</a>
								@if (! $row->is_default)
									<form method="post" action="{{ url('admin/ai-models/'.$row->id.'/delete') }}" class="d-inline" onsubmit="return confirm('Xóa cấu hình này?');">@csrf @method('DELETE')<button type="submit" class="btn btn-outline-danger btn-sm">Xóa</button></form>
								@endif
							</td>
						</tr>
					@empty
						<tr><td colspan="8" class="text-center text-muted py-4">Chưa có model. Thêm mới hoặc import từ .env khi có GEMINI_API_KEY.</td></tr>
					@endforelse
				</tbody>
			</table>
		</div>
	</div>
</div>

<div class="admin-card">
	<div class="admin-card-header"><span class="adm-section-title">Gán model theo tính năng</span></div>
	<div class="admin-card-body">
		<form method="post" action="{{ url('admin/ai-models/bindings') }}" class="adm-form">@csrf
			@foreach ($features as $feature)
				<div class="mb-3">
					<label class="form-label" for="feature_{{ $feature }}">{{ AiFeature::label($feature) }}</label>
					<select name="feature_{{ $feature }}" id="feature_{{ $feature }}" class="form-select">
						<option value="0">— Dùng model mặc định —</option>
						@foreach ($models as $row)
							@if ($row->is_active)
								<option value="{{ $row->id }}" @selected(($bindings[$feature] ?? null) === (int) $row->id)>{{ $row->name }} ({{ $row->provider }})</option>
							@endif
						@endforeach
					</select>
				</div>
			@endforeach
			<button type="submit" class="btn btn-primary">Lưu gán tính năng</button>
		</form>
	</div>
</div>

@include('admin.ai.models.partials.api-key-setup-guide')

<script>
document.querySelectorAll('.js-ai-test').forEach(btn => {
	btn.addEventListener('click', async () => {
		const row = btn.closest('tr');
		const url = btn.dataset.url;
		btn.disabled = true;
		try {
			const res = await fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' }, credentials: 'same-origin' });
			const data = await res.json();
			const cell = row.querySelector('.js-test-status');
			cell.innerHTML = data.ok ? '<span class="text-success small">OK</span>' : '<span class="text-danger small">' + (data.message || 'Lỗi') + '</span>';
		} catch (e) {
			alert('Không gọi được kiểm tra kết nối.');
		} finally {
			btn.disabled = false;
		}
	});
});
</script>
@endsection