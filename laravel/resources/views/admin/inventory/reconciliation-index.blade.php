@extends('layouts.admin.app')

@section('content')
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ url('admin/inventory') }}">Tồn kho</a></li>
		<li class="breadcrumb-item active">Đối soát</li>
	</ol>
</nav>
<div class="admin-page-header d-flex flex-wrap justify-content-between align-items-start gap-2">
	<div>
		<h1 class="admin-page-title">Đối soát tồn kho</h1>
		<p class="admin-page-subtitle">Phiếu kiểm đếm không tự đổi tồn. Chỉ Admin phê duyệt mới điều chỉnh kho và ghi lịch sử.</p>
	</div>
	<a class="btn btn-primary btn-sm" href="{{ url('admin/inventory/reconciliation/create') }}">Lập phiếu kiểm đếm</a>
</div>
<div class="admin-card">
	<div class="table-responsive adm-table-wrap">
		<table class="table admin-table table-hover mb-0">
			<thead>
				<tr>
					<th>Mã</th><th>Trạng thái</th><th>Người kiểm đếm</th><th>Thời gian kiểm</th><th>Người duyệt</th><th>Thời gian duyệt</th><th></th>
				</tr>
			</thead>
			<tbody>
				@forelse ($rows as $row)
					<tr>
						<td><code>{{ $row->code }}</code></td>
						<td>{{ $row->status === 'approved' ? 'Đã duyệt' : 'Chờ duyệt' }}</td>
						<td>{{ $row->counter?->name ?? '—' }}</td>
						<td>{{ $row->counted_at?->format('d/m/Y H:i') ?? '—' }}</td>
						<td>{{ $row->approver?->name ?? '—' }}</td>
						<td>{{ $row->approved_at?->format('d/m/Y H:i') ?? '—' }}</td>
						<td><a class="btn btn-sm btn-outline-primary" href="{{ url('admin/inventory/reconciliation/'.$row->id) }}">Xem</a></td>
					</tr>
				@empty
					<tr><td colspan="7" class="admin-empty">Chưa có phiếu đối soát.</td></tr>
				@endforelse
			</tbody>
		</table>
	</div>
</div>
@endsection
