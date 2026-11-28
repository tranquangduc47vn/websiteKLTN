@extends('layouts.admin.app')

@section('content')
@php
	$rows = $page['rows'];
@endphp
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ route('admin.product-submissions.expand.index') }}">Bổ sung biến thể</a></li>
		<li class="breadcrumb-item active">Chọn sản phẩm</li>
	</ol>
</nav>
<div class="admin-page-header">
	<h1 class="admin-page-title">{{ $admin_header_title }}</h1>
	<p class="admin-page-subtitle text-muted mb-0">Chỉ hiển thị sản phẩm đã công khai, đang kinh doanh.</p>
</div>
<form class="row g-2 mb-3" method="get" action="{{ route('admin.product-submissions.expand.pick') }}">
	<div class="col-md-8">
		<input type="search" name="name" class="form-control" placeholder="Tìm theo tên…" value="{{ $filters['name'] ?? '' }}">
	</div>
	<div class="col-md-4 d-flex gap-2">
		<button type="submit" class="btn btn-primary">Tìm</button>
		<a href="{{ route('admin.product-submissions.expand.index') }}" class="btn btn-link">Quay lại</a>
	</div>
</form>
<div class="admin-card">
	<div class="table-responsive">
		<table class="table admin-table table-hover mb-0">
			<thead>
				<tr>
					<th>Ảnh</th>
					<th>Tên</th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				@forelse ($rows as $p)
					<tr>
						<td>
							@if ($p->image_link)
								<img src="{{ \App\Support\Storefront\Product::imageUrl($p->image_link) }}" alt="" width="48" height="48" class="rounded">
							@endif
						</td>
						<td>{{ $p->name }}</td>
						<td class="text-end">
							<a class="btn btn-sm btn-primary" href="{{ route('admin.product-submissions.expand.create', $p->id) }}">Bổ sung biến thể</a>
						</td>
					</tr>
				@empty
					<tr><td colspan="3" class="text-center text-muted py-4">Không có sản phẩm phù hợp.</td></tr>
				@endforelse
			</tbody>
		</table>
	</div>
</div>
@endsection