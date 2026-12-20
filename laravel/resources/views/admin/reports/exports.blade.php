@extends('layouts.admin.app')

@section('content')
@php
	$filters = $page['filters'];
@endphp
<link rel="stylesheet" href="{{ url('assets/admin/css/admin-reports.css') }}?v=2">
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ url('admin') }}">Trang chủ</a></li>
		<li class="breadcrumb-item"><a href="{{ url('admin/reports') }}">Report Center</a></li>
		<li class="breadcrumb-item active">Export History</li>
	</ol>
</nav>
<div class="admin-page-header">
	<h1 class="admin-page-title">Export History</h1>
	<p class="admin-page-subtitle mb-0">Lịch sử xuất CSV, Excel và PDF. Không lưu nội dung file. Múi giờ Asia/Ho_Chi_Minh.</p>
</div>

@if (empty($page['deployed']))
	<div class="adm-report-undeployed" data-undeployed="1">Chưa triển khai trên production</div>
@else
	<div class="admin-card mb-3">
		<div class="admin-card-header">Bộ lọc</div>
		<div class="admin-card-body">
			<form method="get" action="{{ url('admin/reports/exports') }}" class="row g-2 align-items-end">
				<div class="col-md-3">
					<label class="form-label" for="history-report">Báo cáo</label>
					<select class="form-select" id="history-report" name="report">
						<option value="">Tất cả</option>
						@foreach (['sales' => 'Sales Report', 'orders' => 'Order Report', 'products' => 'Product Performance Report', 'inventory' => 'Inventory Report', 'fifo' => 'FIFO & Cost Report', 'customers' => 'Customer Report', 'vouchers' => 'Voucher Report', 'ai-usage' => 'AI Usage Report'] as $key => $label)
							<option value="{{ $key }}" @selected(($filters['report'] ?? '') === $key)>{{ $label }}</option>
						@endforeach
					</select>
				</div>
				<div class="col-md-2">
					<label class="form-label" for="history-format">Định dạng</label>
					<select class="form-select" id="history-format" name="format">
						<option value="">Tất cả</option>
						@foreach (['csv' => 'CSV', 'excel' => 'Excel', 'pdf' => 'PDF'] as $key => $label)
							<option value="{{ $key }}" @selected(($filters['format'] ?? '') === $key)>{{ $label }}</option>
						@endforeach
					</select>
				</div>
				<div class="col-md-2">
					<label class="form-label" for="history-from">Từ ngày</label>
					<input class="form-control" id="history-from" type="date" name="date_from" value="{{ $filters['date_from'] }}">
				</div>
				<div class="col-md-2">
					<label class="form-label" for="history-to">Đến ngày</label>
					<input class="form-control" id="history-to" type="date" name="date_to" value="{{ $filters['date_to'] }}">
				</div>
				<div class="col-md-2">
					<button class="btn btn-primary" type="submit">Lọc</button>
				</div>
			</form>
		</div>
	</div>

	<div class="admin-card">
		<div class="admin-card-body table-responsive">
			<table class="table table-sm align-middle">
				<thead>
					<tr>
						<th>Thời điểm</th>
						<th>Báo cáo</th>
						<th>Định dạng</th>
						<th>Người thực hiện</th>
						<th>Bộ lọc</th>
						<th>Trạng thái</th>
						<th>Số dòng</th>
						<th>File</th>
					</tr>
				</thead>
				<tbody>
					@forelse ($page['rows'] as $row)
						<tr>
							<td>{{ $row['created_at'] }}</td>
							<td>{{ $row['report_title'] }}</td>
							<td>{{ strtoupper($row['format']) }}</td>
							<td>{{ $row['admin_name'] }}</td>
							<td>
								@forelse ($row['filters'] as $key => $value)
									<span class="adm-report-history-filter">{{ $key }}={{ $value }}</span>
								@empty
									—
								@endforelse
							</td>
							<td>
								@if ($row['status'] === 'success')
									<span class="adm-report-status-ok">Thành công</span>
								@else
									<span class="adm-report-status-fail">Thất bại</span>
									@if ($row['error_summary'] !== '')
										<div class="small text-muted">{{ $row['error_summary'] }}</div>
									@endif
								@endif
							</td>
							<td>{{ $row['row_count'] ?? '—' }}</td>
							<td>{{ $row['filename'] !== '' ? $row['filename'] : '—' }}</td>
						</tr>
					@empty
						<tr><td colspan="8">Chưa có lịch sử xuất.</td></tr>
					@endforelse
				</tbody>
			</table>
			@if (($page['pagination']['last_page'] ?? 1) > 1)
				<div class="adm-report-pager">
					@for ($i = 1; $i <= $page['pagination']['last_page']; $i++)
						<a class="{{ $i === $page['pagination']['page'] ? 'is-active' : '' }}" href="{{ url('admin/reports/exports?' . http_build_query(array_merge(request()->except('page'), ['page' => $i]))) }}">{{ $i }}</a>
					@endfor
				</div>
			@endif
		</div>
	</div>
@endif
@endsection
