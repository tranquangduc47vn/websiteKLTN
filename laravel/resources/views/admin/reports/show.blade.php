@extends('layouts.admin.app')

@section('content')
@php
	$filters = $page['filters'];
	$query = request()->except('page');
	$format = function ($value, string $type): string {
		if ($type === 'money' && is_numeric($value)) {
			return number_format((float) $value, 0, ',', '.') . ' ₫';
		}
		if ($type === 'int' && is_numeric($value)) {
			return number_format((int) $value, 0, ',', '.');
		}

		return (string) $value;
	};
@endphp
<link rel="stylesheet" href="{{ url('assets/admin/css/admin-reports.css') }}?v=1">
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ url('admin') }}">Trang chủ</a></li>
		<li class="breadcrumb-item"><a href="{{ url('admin/reports') }}">Report Center</a></li>
		<li class="breadcrumb-item active">{{ $page['title'] }}</li>
	</ol>
</nav>
<div class="admin-page-header">
	<h1 class="admin-page-title">{{ $page['title'] }}</h1>
	<p class="admin-page-subtitle mb-0">{{ $page['summary'] }} · lịch <span data-timezone="{{ $page['timezone'] }}">{{ $page['timezone'] }}</span></p>
	@if (! empty($canExport) && ! empty($page['deployed']) && empty($page['error']) && in_array($page['slug'], \App\Services\Reporting\ReportCenterService::EXPORTABLE, true))
		<a class="btn btn-sm btn-success" href="{{ url('admin/reports/' . $page['slug'] . '/excel?' . http_build_query(request()->except('page'))) }}">Xuất Excel</a>
		<a class="btn btn-sm btn-outline-primary" href="{{ url('admin/reports/' . $page['slug'] . '/preview?' . http_build_query(request()->except('page'))) }}">Preview</a>
		<a class="btn btn-sm btn-outline-secondary" href="{{ url('admin/reports/' . $page['slug'] . '/preview?' . http_build_query(array_merge(request()->except('page'), ['print' => 1]))) }}">Print</a>
		<a class="btn btn-sm btn-outline-danger" href="{{ url('admin/reports/' . $page['slug'] . '/pdf?' . http_build_query(request()->except('page'))) }}">Download PDF</a>
		<a class="btn btn-sm btn-outline-success" href="{{ url('admin/reports/' . $page['slug'] . '/csv?' . http_build_query(request()->except('page'))) }}">Xuất CSV</a>
	@endif
</div>

@if (! empty($page['error']))
	<div class="alert alert-danger" data-report-error>{{ $page['error'] }}</div>
@endif

@if (empty($page['deployed']))
	<div class="adm-report-undeployed" data-undeployed="1">Chưa triển khai trên production</div>
@else
	<div class="admin-card mb-3">
		<div class="admin-card-header">Bộ lọc</div>
		<div class="admin-card-body">
			<div class="adm-report-pills mb-3">
				@foreach (['day' => 'Hôm nay', 'week' => 'Tuần này', 'month' => 'Tháng này', 'year' => 'Năm nay'] as $key => $label)
					<a href="{{ url('admin/reports/' . $page['slug'] . '?type=' . $key) }}" class="{{ ($filters['type'] ?? '') === $key ? 'is-active' : '' }}">{{ $label }}</a>
				@endforeach
			</div>
			<form method="get" action="{{ url('admin/reports/' . $page['slug']) }}" class="row g-2 align-items-end" id="admReportFilter">
				<div class="col-md-2">
					<label class="form-label" for="date_from">Từ ngày</label>
					<input type="date" name="date_from" id="date_from" class="form-control form-control-sm" value="{{ $filters['date_from'] ?? '' }}">
				</div>
				<div class="col-md-2">
					<label class="form-label" for="date_to">Đến ngày</label>
					<input type="date" name="date_to" id="date_to" class="form-control form-control-sm" value="{{ $filters['date_to'] ?? '' }}">
				</div>
				<div class="col-md-2">
					<label class="form-label" for="q">Tìm kiếm</label>
					<input type="search" name="q" id="q" class="form-control form-control-sm" value="{{ $filters['q'] ?? '' }}">
				</div>
				@if ($page['slug'] === 'orders')
					<div class="col-md-2">
						<label class="form-label" for="status">Trạng thái</label>
						<select name="status" id="status" class="form-select form-select-sm">
							<option value="">Tất cả</option>
							@foreach (['pending' => 'Chờ xử lý', 'confirmed' => 'Đã xác nhận', 'packed' => 'Đang giao', 'completed' => 'Hoàn thành', 'cancelled' => 'Đã hủy'] as $status => $label)
								<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ $label }}</option>
							@endforeach
						</select>
					</div>
				@endif
				<div class="col-md-2">
					<label class="form-label" for="sort">Sắp xếp</label>
					<select name="sort" id="sort" class="form-select form-select-sm">
						<option value="">Mặc định</option>
						@foreach ($page['sort_options'] as $key => $label)
							<option value="{{ $key }}" @selected(($filters['sort'] ?? '') === $key)>{{ $label }}</option>
						@endforeach
					</select>
				</div>
				<div class="col-md-1">
					<label class="form-label" for="dir">Chiều</label>
					<select name="dir" id="dir" class="form-select form-select-sm">
						<option value="desc" @selected(($filters['dir'] ?? '') === 'desc')>Giảm</option>
						<option value="asc" @selected(($filters['dir'] ?? '') === 'asc')>Tăng</option>
					</select>
				</div>
				<div class="col-md-1">
					<button type="submit" class="btn btn-primary btn-sm w-100">Lọc</button>
				</div>
			</form>
			<div class="adm-report-conditions mt-3">
				@foreach ($page['filter_lines'] as $line)
					<span>{{ $line['label'] }}: <strong>{{ $line['value'] }}</strong></span>
				@endforeach
			</div>
		</div>
	</div>

	<div id="admReportBody">
		<div class="adm-report-loading" hidden>Đang tải số liệu…</div>
		@if (! empty($page['kpis']))
			<div class="row g-3 mb-3">
				@foreach ($page['kpis'] as $kpi)
					<div class="col-6 col-lg-3">
						<article class="adm-report-kpi" data-kpi="{{ $kpi['key'] }}">
							<div class="adm-report-kpi__label">{{ $kpi['label'] }}</div>
							<div class="adm-report-kpi__value" @if (($kpi['value'] ?? null) !== null) data-kpi-value="{{ (int) $kpi['value'] }}" @endif>
								@if (($kpi['value'] ?? null) === null)
									{{ $kpi['unavailable'] !== '' ? $kpi['unavailable'] : 'Chưa đầy đủ' }}
								@else
									{{ $format($kpi['value'], $kpi['format']) }}
								@endif
							</div>
						</article>
					</div>
				@endforeach
			</div>
		@endif

		<div class="admin-card">
			<div class="table-responsive">
				<table class="table admin-table mb-0">
					<thead>
						<tr>
							@foreach ($page['columns'] as $column)
								<th>{{ $column['label'] }}</th>
							@endforeach
						</tr>
					</thead>
					<tbody>
						@forelse ($page['rows'] as $row)
							<tr>
								@foreach ($page['columns'] as $column)
									<td>{{ $format($row[$column['key']] ?? '—', $column['type']) }}</td>
								@endforeach
							</tr>
						@empty
							<tr><td colspan="{{ max(1, count($page['columns'])) }}" class="admin-empty">Không có dữ liệu phù hợp bộ lọc.</td></tr>
						@endforelse
					</tbody>
				</table>
			</div>
			<div class="admin-card-body border-top">
				@foreach ($page['page_totals'] as $total)
					<div> {{ $total['label'] }}: <strong>{{ $format($total['value'], $total['type']) }}</strong></div>
				@endforeach
				@foreach ($page['totals'] as $total)
					<div>{{ $total['label'] }}: <strong>{{ $format($total['value'], $total['type']) }}</strong></div>
				@endforeach
				@foreach ($page['notes'] as $note)
					<p class="small text-muted mb-1">{{ $note }}</p>
				@endforeach
			</div>
		</div>

		@if (($page['pagination']['last_page'] ?? 1) > 1)
			<nav class="adm-report-pager mt-3" aria-label="Phân trang">
				@for ($i = 1; $i <= $page['pagination']['last_page']; $i++)
					<a class="{{ $i === (int) $page['pagination']['page'] ? 'is-active' : '' }}" href="{{ url('admin/reports/' . $page['slug'] . '?' . http_build_query(array_merge($query, ['page' => $i]))) }}">{{ $i }}</a>
				@endfor
			</nav>
		@endif
	</div>
@endif
@endsection

@section('scripts')
<script src="{{ url('assets/admin/js/admin-reports.js') }}?v=1"></script>
@endsection
