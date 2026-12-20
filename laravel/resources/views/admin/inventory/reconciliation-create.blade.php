@extends('layouts.admin.app')

@section('content')
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ url('admin/inventory/reconciliation') }}">Đối soát</a></li>
		<li class="breadcrumb-item active">Kiểm đếm</li>
	</ol>
</nav>
<div class="admin-page-header">
	<h1 class="admin-page-title">Kiểm đếm tồn thực tế</h1>
	<p class="admin-page-subtitle">Ghi số kiểm đếm và lý do. Tồn hệ thống chỉ đổi sau khi Admin phê duyệt.</p>
</div>
<div class="admin-card mb-3">
	<div class="admin-card-body">
		<form class="row g-2 align-items-end" method="get" action="{{ url('admin/inventory/reconciliation/create') }}">
			<div class="col-12 col-md-4">
				<label class="form-label" for="recon-sku">SKU</label>
				<input type="search" name="sku" id="recon-sku" class="form-control" value="{{ $sku }}">
			</div>
			<div class="col-12 col-md-2"><button class="btn btn-outline-primary w-100" type="submit">Lọc</button></div>
		</form>
	</div>
</div>
<form method="post" action="{{ url('admin/inventory/reconciliation') }}">
	@csrf
	<div class="admin-card mb-3">
		<div class="admin-card-body">
			<label class="form-label" for="recon-note">Ghi chú phiếu</label>
			<input type="text" name="note" id="recon-note" class="form-control" maxlength="500" value="{{ old('note') }}">
		</div>
	</div>
	<div class="admin-card">
		<div class="table-responsive adm-table-wrap">
			<table class="table admin-table mb-0">
				<thead>
					<tr>
						<th>SKU</th><th>Sản phẩm</th><th>Màu</th><th>Size</th><th>Tồn hệ thống</th><th>Kiểm đếm</th><th>Lý do</th>
					</tr>
				</thead>
				<tbody>
					@forelse ($rows as $row)
						<tr>
							<td>
								<code>{{ $row->sku }}</code>
								<input type="hidden" name="variant_id[]" value="{{ (int) $row->id }}">
							</td>
							<td>{{ $row->product_name }}</td>
							<td>{{ $row->color_name !== '' ? $row->color_name : '—' }}</td>
							<td>{{ $row->size_name !== '' ? $row->size_name : '—' }}</td>
							<td>{{ number_format((int) $row->stock) }}</td>
							<td><input type="number" name="counted_qty[]" class="form-control form-control-sm" min="0" step="1" value="{{ (int) $row->stock }}" required></td>
							<td><input type="text" name="reason[]" class="form-control form-control-sm" maxlength="255" placeholder="Bắt buộc nếu lệch"></td>
						</tr>
					@empty
						<tr><td colspan="7" class="admin-empty">Không có biến thể.</td></tr>
					@endforelse
				</tbody>
			</table>
		</div>
	</div>
	<div class="d-flex flex-wrap gap-2 my-3">
		<button type="submit" class="btn btn-primary">Lưu phiếu kiểm đếm</button>
		<a class="btn btn-outline-secondary" href="{{ url('admin/inventory/reconciliation') }}">Hủy</a>
	</div>
</form>
@endsection
