@extends('layouts.admin.app')

@section('content')
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ route('admin.product-submissions.index', ['queue' => 'review']) }}">Hàng đợi duyệt</a></li>
		<li class="breadcrumb-item active">{{ $product->name }}</li>
	</ol>
</nav>
<div class="admin-page-header">
	<h1 class="admin-page-title">{{ $product->name }}</h1>
	<p class="admin-page-subtitle">Người tạo: {{ $creatorName }} · {{ \App\Support\Catalog\ProductSubmissionStatus::label((string) $product->submission_status) }}</p>
</div>
@if ($canDecide)
	<div class="d-flex flex-wrap gap-2 mb-3">
		<form method="post" action="{{ route('admin.product-submissions.review.approve', $product->id) }}">@csrf
			<button type="submit" class="btn btn-success">Chấp nhận nội dung</button>
		</form>
		<button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#rejectModal">Từ chối</button>
	</div>
@endif
<div class="row g-3">
	<div class="col-lg-7">
		@if ($canDecide)
			@include('admin.product-submissions.partials.review-edit-form')
		@else
			<div class="admin-card"><div class="admin-card-body">{!! $product->content !!}</div></div>
		@endif
		@include('admin.product-submissions.partials.submission-cost-readonly', ['product' => $product, 'variants' => $variants])
	</div>
	<div class="col-lg-5">
		@php $galleryImages = $product->imageList(); @endphp
		<div class="admin-card mb-3">
			<div class="admin-card-header">Ảnh sản phẩm</div>
			<div class="admin-card-body">
				@if ($product->image_link)
					<p class="small text-muted mb-1">Ảnh đại diện</p>
					<img src="{{ \App\Support\Storefront\Product::imageUrl($product->image_link) }}" class="img-fluid rounded mb-3" alt="" style="max-height:360px; object-fit:contain; width:100%">
				@else
					<p class="text-muted small mb-0">Chưa có ảnh đại diện.</p>
				@endif
				@if ($galleryImages !== [])
					<p class="small text-muted mb-2 mt-2">Ảnh phụ ({{ count($galleryImages) }})</p>
					<div class="d-flex flex-wrap gap-2">
						@foreach ($galleryImages as $file)
							<a href="{{ \App\Support\Storefront\Product::imageUrl($file) }}" target="_blank" rel="noopener" class="d-block">
								<img src="{{ \App\Support\Storefront\Product::imageUrl($file) }}" alt="" class="rounded border" style="max-height:120px; max-width:120px; object-fit:cover">
							</a>
						@endforeach
					</div>
				@endif
			</div>
		</div>
		<div class="admin-card">
			<div class="admin-card-header">Lịch sử duyệt</div>
			@include('admin.product-submissions.partials.submission-history-list', ['history' => $history])
		</div>
	</div>
</div>
@if ($canDecide)
<div class="modal fade" id="rejectModal" tabindex="-1"><div class="modal-dialog"><form method="post" action="{{ route('admin.product-submissions.review.reject', $product->id) }}" class="modal-content">@csrf
	<div class="modal-header"><h5 class="modal-title">Từ chối đề xuất</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
	<div class="modal-body">
		<label class="form-label">Lý do <span class="text-danger">*</span></label>
		<textarea name="rejection_reason" class="form-control" rows="4" required minlength="3"></textarea>
	</div>
	<div class="modal-footer"><button type="submit" class="btn btn-danger">Xác nhận từ chối</button></div>
</form></div></div>
@endif
@endsection