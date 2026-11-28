@extends('layouts.admin.app')

@section('content')
@php $rows = $page['rows']; $total = (int) $page['total']; @endphp
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ url('admin') }}">Trang chủ</a></li>
		<li class="breadcrumb-item active">Duyệt đề xuất</li>
	</ol>
</nav>
<div class="admin-page-header">
	<h1 class="admin-page-title">Hàng đợi duyệt nội dung</h1>
	<p class="admin-page-subtitle">Tìm thấy: {{ $total }}</p>
</div>
<ul class="nav nav-tabs mb-3 flex-wrap">
	@foreach ($tabs as $key => $label)
		<li class="nav-item">
			<a class="nav-link @if(($filters['tab'] ?? '') === (string) $key) active @endif" href="{{ route('admin.product-submissions.review.index', ['tab' => $key]) }}">{{ $label }}</a>
		</li>
	@endforeach
</ul>
<div class="admin-card">
	<table class="table admin-table table-hover mb-0">
		<thead>
			<tr>
				<th>Ảnh</th>
				<th>Tên</th>
				<th>Danh mục</th>
				<th>Người tạo</th>
				<th>Gửi lúc</th>
				<th>Trạng thái</th>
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
					<td>{{ $row->submitted_at ? \Illuminate\Support\Carbon::parse($row->submitted_at)->format('d/m/Y H:i') : '—' }}</td>
					<td>{{ \App\Support\Catalog\ProductSubmissionStatus::label((string) $row->submission_status) }}</td>
					<td>{{ (int) $row->variant_count }}</td>
					<td><a class="btn btn-sm btn-primary" href="{{ route('admin.product-submissions.review.show', $row->id) }}">Xem</a></td>
				</tr>
			@empty
				<tr><td colspan="8" class="text-center text-muted py-4">Không có bản ghi.</td></tr>
			@endforelse
		</tbody>
	</table>
</div>
@endsection