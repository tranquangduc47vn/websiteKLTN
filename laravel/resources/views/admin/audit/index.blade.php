@extends('layouts.admin.app')

@section('content')
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item active">Nhật ký thao tác</li>
	</ol>
</nav>
<div class="admin-page-header">
	<h1 class="admin-page-title">Nhật ký thao tác</h1>
	<p class="admin-page-subtitle">Chỉ đọc. Không sửa hoặc xóa nhật ký từ giao diện quản trị.</p>
</div>
<div class="admin-card mb-3">
	<form method="get" action="{{ url('admin/audit-logs') }}" class="row g-2 align-items-end">
		<div class="col-md-3">
			<label class="form-label" for="actor">Người thực hiện</label>
			<input class="form-control" id="actor" name="actor" value="{{ $filters['actor'] }}" placeholder="Tên hoặc ID">
		</div>
		<div class="col-md-2">
			<label class="form-label" for="action">Hành động</label>
			<select class="form-select" id="action" name="action">
				<option value="">Tất cả</option>
				@foreach ($actions as $action)
					<option value="{{ $action }}" @selected($filters['action'] === $action)>{{ $action }}</option>
				@endforeach
			</select>
		</div>
		<div class="col-md-2">
			<label class="form-label" for="target_type">Đối tượng</label>
			<select class="form-select" id="target_type" name="target_type">
				<option value="">Tất cả</option>
				@foreach ($targets as $target)
					<option value="{{ $target }}" @selected($filters['target_type'] === $target)>{{ $target }}</option>
				@endforeach
			</select>
		</div>
		<div class="col-md-2">
			<label class="form-label" for="date_from">Từ ngày</label>
			<input class="form-control" type="date" id="date_from" name="date_from" value="{{ $filters['date_from'] }}">
		</div>
		<div class="col-md-2">
			<label class="form-label" for="date_to">Đến ngày</label>
			<input class="form-control" type="date" id="date_to" name="date_to" value="{{ $filters['date_to'] }}">
		</div>
		<div class="col-md-1">
			<button class="btn btn-primary w-100" type="submit">Lọc</button>
		</div>
	</form>
</div>
<div class="admin-card">
	<div class="table-responsive adm-table-wrap">
		<table class="table admin-table table-hover mb-0">
			<thead>
				<tr>
					<th>Thời gian</th>
					<th>Người thực hiện</th>
					<th>Hành động</th>
					<th>Đối tượng</th>
					<th>Mô tả</th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				@forelse ($logs as $log)
					<tr>
						<td>{{ $log->created_at?->timezone(config('app.timezone'))->format('d/m/Y H:i:s') }}</td>
						<td>{{ $log->actor_name ?: '—' }} <span class="text-muted small">{{ $log->actor_role }}</span></td>
						<td><code>{{ $log->action }}</code></td>
						<td>{{ $log->target_type ?: '—' }}{{ $log->target_id ? ' #' . $log->target_id : '' }}</td>
						<td>{{ $log->description }}</td>
						<td><a class="btn btn-sm btn-outline-primary" href="{{ url('admin/audit-logs/'.$log->id) }}">Xem</a></td>
					</tr>
				@empty
					<tr><td colspan="6" class="admin-empty">Chưa có nhật ký phù hợp.</td></tr>
				@endforelse
			</tbody>
		</table>
	</div>
	@if ($logs->hasPages())
		<div class="p-3">{{ $logs->links() }}</div>
	@endif
</div>
@endsection
