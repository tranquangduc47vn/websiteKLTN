@extends('layouts.admin.app')

@section('content')
@php
	$filters = $filters ?? [];
	$query = array_filter([
		'name' => $filters['name'] ?? '',
		'sku' => $filters['sku'] ?? '',
		'color' => $filters['color'] ?? '',
		'size' => $filters['size'] ?? '',
		'catalog_id' => ($filters['catalog_id'] ?? 0) > 0 ? $filters['catalog_id'] : '',
		'stock' => $filters['stock'] ?? '',
	], fn ($value) => $value !== '' && $value !== null);
@endphp
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ url('admin') }}">Trang chủ</a></li>
		<li class="breadcrumb-item"><a href="{{ url('admin/inventory') }}">Tồn kho</a></li>
		<li class="breadcrumb-item active">Cảnh báo tồn kho</li>
	</ol>
</nav>
<div class="admin-page-header d-flex flex-wrap justify-content-between align-items-start gap-2">
	<div>
		<h1 class="admin-page-title">Cảnh báo tồn kho theo biến thể</h1>
		<p class="admin-page-subtitle">Hết hàng khi tồn = 0. Sắp hết khi tồn &gt; 0 và tồn ≤ ngưỡng tối thiểu của biến thể. Trang này chỉ đọc số tồn hiện tại.</p>
	</div>
	<div class="d-flex flex-wrap gap-2">
		<a class="btn btn-outline-primary btn-sm" href="{{ url('admin/inventory') }}">Tồn kho</a>
		@if (! empty($canCount))
			<a class="btn btn-outline-primary btn-sm" href="{{ url('admin/inventory/reconciliation') }}">Đối soát</a>
		@endif
	</div>
</div>
<div class="row g-3 mb-3">
	<div class="col-6 col-lg-3">
		<div class="admin-stat-card">
			<div><div class="stat-value">{{ number_format($stats['out_of_stock']) }}</div><div class="stat-label">Hết hàng</div></div>
		</div>
	</div>
	<div class="col-6 col-lg-3">
		<div class="admin-stat-card">
			<div><div class="stat-value">{{ number_format($stats['low_stock']) }}</div><div class="stat-label">Sắp hết</div></div>
		</div>
	</div>
</div>
<div class="admin-card">
	<div class="admin-card-body">
		<form class="row g-2 align-items-end adm-filter" method="get" action="{{ url('admin/inventory/low-stock') }}">
			<div class="col-12 col-md-3">
				<label class="form-label" for="low-name">Tên SP</label>
				<input type="search" name="name" id="low-name" class="form-control" value="{{ $filters['name'] }}">
			</div>
			<div class="col-12 col-md-2">
				<label class="form-label" for="low-sku">SKU</label>
				<input type="search" name="sku" id="low-sku" class="form-control" value="{{ $filters['sku'] }}">
			</div>
			<div class="col-12 col-md-2">
				<label class="form-label" for="low-color">Màu</label>
				<input type="search" name="color" id="low-color" class="form-control" value="{{ $filters['color'] }}">
			</div>
			<div class="col-12 col-md-2">
				<label class="form-label" for="low-size">Size</label>
				<input type="search" name="size" id="low-size" class="form-control" value="{{ $filters['size'] }}">
			</div>
			<div class="col-12 col-md-2">
				<label class="form-label" for="low-stock">Trạng thái</label>
				<select name="stock" id="low-stock" class="form-select">
					<option value="alert" @selected(($filters['stock'] ?? '') === 'alert' || ($filters['stock'] ?? '') === '')>Hết hàng và sắp hết</option>
					<option value="out" @selected(($filters['stock'] ?? '') === 'out')>Hết hàng</option>
					<option value="low" @selected(($filters['stock'] ?? '') === 'low')>Sắp hết</option>
				</select>
			</div>
			<div class="col-12 col-md-1"><button class="btn btn-primary w-100" type="submit">Lọc</button></div>
		</form>
	</div>
</div>
<div class="admin-card">
	<div class="table-responsive adm-table-wrap">
		<table class="table admin-table table-hover mb-0">
			<thead>
				<tr>
					<th>SKU</th><th>Sản phẩm</th><th>Màu</th><th>Size</th><th>Tồn thực tế</th><th>Ngưỡng</th><th>Trạng thái</th>
				</tr>
			</thead>
			<tbody>
				@forelse ($rows as $row)
					@php
						$stock = (int) $row->stock;
						$min = (int) $row->min_stock;
						$label = $stock <= 0 ? 'Hết hàng' : 'Sắp hết';
						$tone = $stock <= 0 ? 'adm-stock--out' : 'adm-stock--low';
					@endphp
					<tr>
						<td><code>{{ $row->sku }}</code></td>
						<td>{{ $row->product_name }}</td>
						<td>{{ $row->color !== '' ? $row->color : '—' }}</td>
						<td>{{ $row->size !== '' ? $row->size : '—' }}</td>
						<td>{{ number_format($stock) }}</td>
						<td>{{ number_format($min) }}</td>
						<td><span class="admin-status-badge {{ $tone }}">{{ $label }}</span></td>
					</tr>
				@empty
					<tr><td colspan="7" class="admin-empty">Không có biến thể cần cảnh báo.</td></tr>
				@endforelse
			</tbody>
		</table>
	</div>
</div>
@endsection
