@extends('layouts.admin.app')

@section('content')
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ url('admin/inventory/reconciliation') }}">Đối soát</a></li>
		<li class="breadcrumb-item active">{{ $sheet->code }}</li>
	</ol>
</nav>
<div class="admin-page-header">
	<h1 class="admin-page-title">Phiếu {{ $sheet->code }}</h1>
	<p class="admin-page-subtitle">
		Trạng thái: <strong>{{ $sheet->status === 'approved' ? 'Đã duyệt' : 'Chờ duyệt' }}</strong>.
		Người kiểm đếm: {{ $sheet->counter?->name ?? '—' }} lúc {{ $sheet->counted_at?->format('d/m/Y H:i') ?? '—' }}.
		Người duyệt: {{ $sheet->approver?->name ?? '—' }} lúc {{ $sheet->approved_at?->format('d/m/Y H:i') ?? '—' }}.
	</p>
</div>
@if ($sheet->note)
	<p>{{ $sheet->note }}</p>
@endif
<div class="admin-card">
	<div class="table-responsive adm-table-wrap">
		<table class="table admin-table mb-0">
			<thead>
				<tr>
					<th>SKU</th><th>Tồn hệ thống</th><th>FIFO còn</th><th>Kiểm đếm</th><th>Chênh lệch</th><th>Lý do</th><th>Movement</th>
				</tr>
			</thead>
			<tbody>
				@foreach ($sheet->lines as $line)
					<tr>
						<td><code>{{ $line->variant?->sku ?? ('#'.$line->variant_id) }}</code></td>
						<td>{{ number_format((int) $line->system_qty) }}</td>
						<td>{{ number_format((int) $line->fifo_remaining) }}</td>
						<td>{{ number_format((int) $line->counted_qty) }}</td>
						<td>{{ number_format((int) $line->variance) }}</td>
						<td>{{ $line->reason }}</td>
						<td>{{ $line->stock_movement_id ? '#'.$line->stock_movement_id : '—' }}</td>
					</tr>
				@endforeach
			</tbody>
		</table>
	</div>
</div>
@if ($sheet->status !== 'approved')
	@if ($canAdjust)
		<form method="post" action="{{ url('admin/inventory/reconciliation/'.$sheet->id.'/approve') }}" class="my-3">
			@csrf
			<button type="submit" class="btn btn-primary">Phê duyệt và điều chỉnh kho</button>
		</form>
	@else
		<div class="alert alert-info my-3">Bạn chỉ được xem phiếu. Phê duyệt điều chỉnh kho cần quyền Admin.</div>
	@endif
@endif
<a class="btn btn-outline-secondary" href="{{ url('admin/inventory/reconciliation') }}">Quay lại</a>
@endsection
