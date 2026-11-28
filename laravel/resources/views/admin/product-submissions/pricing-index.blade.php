@extends('layouts.admin.app')

@section('content')
@php $rows = $page['rows']; $total = (int) $page['total']; @endphp
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ url('admin') }}">Trang chủ</a></li>
		<li class="breadcrumb-item active">Định giá đề xuất</li>
	</ol>
</nav>
<div class="admin-page-header">
	<h1 class="admin-page-title">Định giá & công khai</h1>
	<p class="admin-page-subtitle">Sản phẩm đã duyệt nội dung — Tìm thấy: {{ $total }}</p>
</div>
<ul class="nav nav-tabs mb-3 flex-wrap">
	<li class="nav-item"><a class="nav-link @if(($filters['tab'] ?? '') === 'awaiting_price') active @endif" href="{{ route('admin.product-submissions.pricing.index', ['tab' => 'awaiting_price']) }}">Chờ định giá</a></li>
	<li class="nav-item"><a class="nav-link @if(($filters['tab'] ?? '') === 'price_pending_approval') active @endif" href="{{ route('admin.product-submissions.pricing.index', ['tab' => 'price_pending_approval']) }}">Chờ duyệt giá</a></li>
	<li class="nav-item"><a class="nav-link @if(($filters['tab'] ?? '') === 'ready_to_publish') active @endif" href="{{ route('admin.product-submissions.pricing.index', ['tab' => 'ready_to_publish']) }}">Sẵn sàng công khai</a></li>
</ul>
<div class="admin-card">
	<table class="table admin-table table-hover mb-0">
		<thead>
			<tr>
				<th>Ảnh</th>
				<th>Tên</th>
				<th>Danh mục</th>
				<th>Người đề xuất</th>
				<th>Duyệt nội dung</th>
				<th>Giá bán</th>
				<th>Biến thể</th>
				<th></th>
			</tr>
		</thead>
		<tbody>
			@forelse ($rows as $row)
				<tr>
					<td>@if($row->image_link)<img src="{{ \App\Support\Storefront\Product::imageUrl($row->image_link) }}" width="48" height="48" class="rounded" alt="">@endif</td>
					<td>{{ $row->name }}</td>
					<td>{{ $row->category_name }}</td>
					<td>{{ $row->creator_name ?? '—' }}</td>
					<td>{{ $row->reviewed_at ? \Illuminate\Support\Carbon::parse($row->reviewed_at)->format('d/m/Y H:i') : '—' }}</td>
					<td>
						@if (!empty($row->sale_price_status))
							{{ \App\Support\Catalog\ProductSalePriceStatus::label((string) $row->sale_price_status) }}
						@else
							—
						@endif
					</td>
					<td>{{ (int) $row->variant_count }}</td>
					<td><a class="btn btn-sm btn-primary" href="{{ route('admin.product-submissions.pricing.show', $row->id) }}">Định giá</a></td>
				</tr>
			@empty
				<tr><td colspan="8" class="text-center text-muted py-4">Không có sản phẩm trong tab này.</td></tr>
			@endforelse
		</tbody>
	</table>
</div>
@endsection