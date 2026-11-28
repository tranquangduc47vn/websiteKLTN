@extends('layouts.admin.app')

@section('content')
@php
	$colorSizes = is_array($expansion->color_sizes) ? $expansion->color_sizes : [];
@endphp
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ route('admin.product-submissions.expand.index', ['queue' => 'review']) }}">Duyệt bổ sung</a></li>
		<li class="breadcrumb-item active">#{{ $expansion->id }}</li>
	</ol>
</nav>
<div class="admin-page-header">
	<h1 class="admin-page-title">{{ $admin_header_title }}</h1>
	<p class="admin-page-subtitle">{{ $product->name ?? '—' }} · Người gửi: {{ $expansion->creator->name ?? '—' }}</p>
</div>
@if (! empty($existingMap))
	<div class="admin-card mb-3">
		<div class="admin-card-header"><span class="adm-section-title">Biến thể đang có trên SP</span></div>
		<div class="admin-card-body small">
			@foreach ($existingMap as $color => $sizes)
				<div><strong>{{ $color }}</strong>: {{ implode(', ', $sizes) }}</div>
			@endforeach
		</div>
	</div>
@endif
<div class="admin-card mb-3">
	<div class="admin-card-header"><span class="adm-section-title">Đề xuất thêm ({{ $pairCount }} biến thể)</span></div>
	<div class="admin-card-body">
		<ul class="mb-3">
			@foreach ($colorSizes as $color => $sizes)
				@if (is_array($sizes) && $sizes !== [])
					<li><strong>{{ $color }}</strong>: {{ implode(', ', $sizes) }}</li>
				@endif
			@endforeach
		</ul>
		<p class="mb-0">Giá vốn: <strong>{{ $expansion->common_cost_price !== null ? number_format((float) $expansion->common_cost_price, 0, ',', '.') . ' đ' : '—' }}</strong></p>
	</div>
</div>
@if ($canDecide ?? false)
	<div class="d-flex flex-wrap gap-2 mb-3">
		<form method="post" action="{{ route('admin.product-submissions.expand.review.approve', $expansion->id) }}" class="d-inline">
			@csrf
			<button type="submit" class="btn btn-success" onclick="return confirm('Duyệt và tạo biến thể mới trên sản phẩm?');">Duyệt</button>
		</form>
	</div>
	<div class="admin-card">
		<div class="admin-card-header"><span class="adm-section-title">Từ chối</span></div>
		<div class="admin-card-body">
			<form method="post" action="{{ route('admin.product-submissions.expand.review.reject', $expansion->id) }}">
				@csrf
				<div class="mb-3">
					<label for="rejection_reason" class="form-label">Lý do</label>
					<textarea name="rejection_reason" id="rejection_reason" class="form-control @error('rejection_reason') is-invalid @enderror" rows="3" required>{{ old('rejection_reason') }}</textarea>
					@error('rejection_reason')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
				</div>
				<button type="submit" class="btn btn-outline-danger">Từ chối</button>
			</form>
		</div>
	</div>
@elseif ((string) $expansion->status === \App\Models\ProductVariantExpansion::STATUS_REJECTED && $expansion->rejection_reason)
	<div class="alert alert-warning">Đã từ chối: {{ $expansion->rejection_reason }}</div>
@endif
@endsection