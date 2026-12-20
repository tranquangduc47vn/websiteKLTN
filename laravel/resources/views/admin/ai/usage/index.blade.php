@extends('layouts.admin.app')

@section('content')
@php
	use App\Support\Ai\AiUsageFeature;
	$f = $filters;
@endphp
<link href="{{ url('assets/admin/css/admin-ai-usage.css') }}?v=1" rel="stylesheet">
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ url('admin') }}">Trang chủ</a></li>
		<li class="breadcrumb-item active">AI Usage</li>
	</ol>
</nav>
<div class="admin-page-header d-flex flex-wrap align-items-start justify-content-between gap-2">
	<div>
		<h1 class="admin-page-title">AI Usage Dashboard</h1>
		<p class="admin-page-subtitle mb-0">Số liệu Webshop ghi nhận từ API Gemini — không thay thế Google AI Studio Billing.</p>
	</div>
	<span class="badge text-bg-success adm-ai-usage-provider">Gemini</span>
</div>

<div class="admin-card mb-3">
	<div class="admin-card-header">Bộ lọc</div>
	<div class="admin-card-body">
		<div class="adm-report-pills mb-3">
			@foreach (['today' => 'Hôm nay', '7d' => '7 ngày', '30d' => '30 ngày', 'month' => 'Tháng này', 'custom' => 'Tùy chọn'] as $key => $label)
				<a href="{{ url('admin/ai-usage?'.http_build_query(array_merge(request()->except('preset', 'page'), ['preset' => $key]))) }}"
					class="{{ ($f['preset'] ?? '') === $key ? 'is-active' : '' }}">{{ $label }}</a>
			@endforeach
		</div>
		<form method="get" action="{{ url('admin/ai-usage') }}" class="row g-2 align-items-end">
			<input type="hidden" name="preset" value="custom">
			<div class="col-md-2">
				<label class="form-label" for="date_from">Từ ngày</label>
				<input type="date" name="date_from" id="date_from" class="form-control form-control-sm" value="{{ $f['from']->format('Y-m-d') }}">
			</div>
			<div class="col-md-2">
				<label class="form-label" for="date_to">Đến ngày</label>
				<input type="date" name="date_to" id="date_to" class="form-control form-control-sm" value="{{ $f['to']->format('Y-m-d') }}">
			</div>
			<div class="col-md-2">
				<label class="form-label" for="model_id">Model</label>
				<select name="model_id" id="model_id" class="form-select form-select-sm">
					<option value="">Tất cả</option>
					@foreach ($modelOptions as $mid)
						<option value="{{ $mid }}" @selected(($f['model_id'] ?? '') === $mid)>{{ $mid }}</option>
					@endforeach
				</select>
			</div>
			<div class="col-md-2">
				<label class="form-label" for="feature">Chức năng</label>
				<select name="feature" id="feature" class="form-select form-select-sm">
					<option value="">Tất cả</option>
					@foreach ($featureOptions as $feat)
						<option value="{{ $feat }}" @selected(($f['feature'] ?? '') === $feat)>{{ AiUsageFeature::label($feat) }}</option>
					@endforeach
				</select>
			</div>
			<div class="col-md-2">
				<label class="form-label" for="status">Trạng thái</label>
				<select name="status" id="status" class="form-select form-select-sm">
					<option value="">Tất cả</option>
					<option value="ok" @selected(($f['status'] ?? '') === 'ok')>Thành công</option>
					<option value="fail" @selected(($f['status'] ?? '') === 'fail')>Lỗi</option>
				</select>
			</div>
			<div class="col-md-2">
				<button type="submit" class="btn btn-primary btn-sm w-100">Áp dụng</button>
			</div>
		</form>
	</div>
</div>

<div class="row g-3 mb-3">
	@php
		$cards = [
			['label' => 'Tổng request', 'value' => $summary['total_requests'], 'icon' => 'fa-chart-line'],
			['label' => 'Thành công', 'value' => $summary['success_requests'], 'icon' => 'fa-circle-check'],
			['label' => 'Lỗi', 'value' => $summary['failed_requests'], 'icon' => 'fa-circle-xmark'],
			['label' => 'Input tokens', 'value' => $summary['input_tokens'], 'icon' => 'fa-arrow-right-to-bracket'],
			['label' => 'Output tokens', 'value' => $summary['output_tokens'], 'icon' => 'fa-arrow-right-from-bracket'],
			['label' => 'Total tokens', 'value' => $summary['total_tokens'], 'icon' => 'fa-coins'],
		];
	@endphp
	@foreach ($cards as $card)
		<div class="col-6 col-lg-4 col-xl-2">
			<div class="admin-stat-card adm-ai-stat">
				<div>
					<div class="stat-value">{{ number_format($card['value']) }}</div>
					<div class="stat-label">{{ $card['label'] }}</div>
				</div>
				<span class="admin-stat-icon icon-primary"><i class="fa-solid {{ $card['icon'] }}"></i></span>
			</div>
		</div>
	@endforeach
</div>

<div class="admin-card mb-3">
	<div class="admin-card-header">Chi phí ước tính</div>
	<div class="admin-card-body">
		@if ($summary['estimated_cost_usd'] !== null)
			<p class="mb-0"><strong>${{ number_format($summary['estimated_cost_usd'], 4) }}</strong> <span class="text-muted small">— {{ $summary['estimated_cost_label'] }}. Không phải hóa đơn chính thức Google.</span></p>
		@else
			<p class="mb-0 text-muted">{{ $summary['estimated_cost_label'] }}</p>
		@endif
		<p class="small text-muted mb-0 mt-2">{{ $summary['cost_kind_label'] ?? 'Chi phí ước tính. Không có chi phí thực tế đã xác minh.' }}</p>
		<p class="small text-muted mb-0">{{ $summary['token_source_label'] ?? 'Token thực tế do provider trả về.' }} Request có token thực tế: {{ number_format($summary['actual_token_rows'] ?? 0) }}. Thời gian xử lý trung bình: {{ number_format($summary['avg_duration_ms'] ?? 0) }} ms.</p>
	</div>
</div>

<div class="row g-3 mb-3">
	<div class="col-lg-8">
		<div class="admin-card h-100">
			<div class="admin-card-header">Request &amp; token theo ngày</div>
			<div class="admin-card-body">
				<canvas id="admAiUsageChart" height="120" aria-label="Biểu đồ usage"></canvas>
			</div>
		</div>
	</div>
	<div class="col-lg-4">
		<div class="admin-card h-100">
			<div class="admin-card-header">Theo chức năng AI</div>
			<div class="admin-card-body">
				@forelse ($features as $row)
					@php $pct = ($summary['total_requests'] ?? 0) > 0 ? round(100 * $row['requests'] / $summary['total_requests']) : 0; @endphp
					<div class="mb-3">
						<div class="d-flex justify-content-between small mb-1">
							<span>{{ $row['label'] }}</span>
							<span>{{ number_format($row['requests']) }} ({{ $pct }}%)</span>
						</div>
						<div class="progress" role="progressbar" style="height: 8px;">
							<div class="progress-bar" style="width: {{ $pct }}%"></div>
						</div>
					</div>
				@empty
					<p class="text-muted small mb-0">Chưa có dữ liệu trong khoảng đã chọn.</p>
				@endforelse
			</div>
		</div>
	</div>
</div>

<div class="admin-card mb-3">
	<div class="admin-card-header">Google Gemini (thông tin cấu hình)</div>
	<div class="admin-card-body row g-3">
		<div class="col-md-6">
			<dl class="row mb-0 small adm-ai-meta">
				<dt class="col-5">Nhà cung cấp</dt><dd class="col-7">{{ $gemini['provider_label'] }}</dd>
				<dt class="col-5">Tên cấu hình</dt><dd class="col-7">{{ $gemini['config_name'] ?? '— (từ .env)' }}</dd>
				<dt class="col-5">Model hiện tại</dt><dd class="col-7"><code>{{ $gemini['model_id'] ?: '—' }}</code></dd>
				<dt class="col-5">Test gần nhất</dt>
				<dd class="col-7">
					@if ($gemini['last_tested_at'])
						{{ $gemini['last_tested_at'] }} — {{ $gemini['last_test_status'] ?? '—' }}
					@else
						Chưa test
					@endif
				</dd>
			</dl>
		</div>
		<div class="col-md-6">
			<p class="small text-muted">Webshop chỉ ghi nhận request/token khi gọi qua ứng dụng. Quota và billing toàn project xem trên Google AI Studio.</p>
			<div class="d-flex flex-wrap gap-2">
				<a class="btn btn-outline-primary btn-sm" href="{{ $gemini['ai_studio_url'] }}" target="_blank" rel="noopener noreferrer">Mở Google AI Studio</a>
				<a class="btn btn-outline-secondary btn-sm" href="{{ $gemini['rate_limits_url'] }}" target="_blank" rel="noopener noreferrer">Rate limits</a>
			</div>
		</div>
	</div>
</div>

<div class="admin-card">
	<div class="admin-card-header">Lịch sử request (trang {{ $logs->currentPage() }}/{{ $logs->lastPage() }})</div>
	<div class="admin-card-body p-0">
		<div class="table-responsive">
			<table class="table table-sm table-hover mb-0 align-middle">
				<thead class="table-light">
					<tr>
						<th>Thời gian</th>
						<th>Chức năng</th>
						<th>Model</th>
						<th class="text-end">Input</th>
						<th class="text-end">Output</th>
						<th class="text-end">Thời gian (ms)</th>
						<th>Trạng thái</th>
					</tr>
				</thead>
				<tbody>
					@forelse ($logs as $log)
						<tr>
							<td class="text-nowrap small">{{ $log->created_at?->format('d/m/Y H:i') }}</td>
							<td class="small">{{ AiUsageFeature::label($log->feature) }}</td>
							<td><code class="small">{{ $log->model_id }}</code></td>
							<td class="text-end">{{ $log->input_tokens !== null ? number_format($log->input_tokens) : '—' }}</td>
							<td class="text-end">{{ $log->output_tokens !== null ? number_format($log->output_tokens) : '—' }}</td>
							<td class="text-end">{{ $log->duration_ms !== null ? number_format($log->duration_ms) : '—' }}</td>
							<td>
								@if ($log->success)
									<span class="badge text-bg-success">OK</span>
								@else
									<span class="badge text-bg-danger" title="{{ $log->error_code }}">Lỗi</span>
								@endif
							</td>
						</tr>
					@empty
						<tr><td colspan="7" class="text-center text-muted py-4">Chưa có log trong khoảng thời gian đã chọn.</td></tr>
					@endforelse
				</tbody>
			</table>
		</div>
	</div>
	@if ($logs->hasPages())
		<div class="admin-card-body border-top py-2">{{ $logs->links() }}</div>
	@endif
</div>

<script src="{{ url('assets/admin/js/chart.min.js') }}"></script>
<script>
window.ADM_AI_USAGE_CHART = @json(['daily' => $daily]);
</script>
<script src="{{ url('assets/admin/js/admin-ai-usage.js') }}?v=1"></script>
@endsection