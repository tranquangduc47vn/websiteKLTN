@extends('layouts.admin.app')

@section('content')
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ route('admin.product-submissions.index') }}">Đề xuất</a></li>
		<li class="breadcrumb-item active">{{ $product->name }}</li>
	</ol>
</nav>
<div class="admin-page-header d-flex flex-wrap justify-content-between gap-2">
	<div>
		<h1 class="admin-page-title">{{ $product->name }}</h1>
		<p class="mb-0"><span class="badge bg-secondary">{{ \App\Support\Catalog\ProductSubmissionStatus::label((string) $product->submission_status) }}</span></p>
	</div>
	@if ($canEdit ?? false)
		<a class="btn btn-primary" href="{{ route('admin.product-submissions.edit', $product->id) }}">Chỉnh sửa</a>
	@endif
</div>
@if ($product->rejection_reason)
	<div class="alert alert-warning">Lý do từ chối: {{ $product->rejection_reason }}</div>
@endif
<div class="row g-3">
	<div class="col-lg-8">
		<div class="admin-card">
			<div class="admin-card-body">
				@if ($product->image_link)
					<p class="small text-muted mb-1">Ảnh đại diện</p>
					<img src="{{ \App\Support\Storefront\Product::imageUrl($product->image_link) }}" alt="" class="img-fluid rounded mb-3" style="max-height:280px">
				@endif
				@php $galleryImages = $product->imageList(); @endphp
				@if ($galleryImages !== [])
					<p class="small text-muted mb-2">Ảnh phụ ({{ count($galleryImages) }})</p>
					<div class="d-flex flex-wrap gap-2 mb-3">
						@foreach ($galleryImages as $file)
							<img src="{{ \App\Support\Storefront\Product::imageUrl($file) }}" alt="" class="rounded border" style="max-height:100px; object-fit:cover">
						@endforeach
					</div>
				@endif
				<div class="mb-2">{!! $product->content !!}</div>
				<p class="small text-muted mb-0">Danh mục: {{ $product->catalog?->name ?? '—' }}</p>
			</div>
		</div>
		@include('admin.product-submissions.partials.submission-cost-readonly', ['product' => $product, 'variants' => $product->variants])
	</div>
	<div class="col-lg-4">
		<div class="admin-card">
			<div class="admin-card-header">Lịch sử</div>
			@include('admin.product-submissions.partials.submission-history-list', ['history' => $history])
		</div>
		@if ($canEdit && in_array((string) $product->submission_status, \App\Services\Catalog\ProductSubmissionService::editableBySubmitterStatuses(), true))
			<form method="post" action="{{ route('admin.product-submissions.submit', $product->id) }}" class="mt-3">
				@csrf
				<button type="submit" class="btn btn-success w-100">Gửi duyệt</button>
			</form>
		@endif
	</div>
</div>
@endsection