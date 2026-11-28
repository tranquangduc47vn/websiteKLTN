@extends('layouts.admin.app')

@section('content')
@php
	$colorSizes = is_array($expansion->color_sizes) ? $expansion->color_sizes : [];
@endphp
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ route('admin.product-submissions.expand.index') }}">Bổ sung biến thể</a></li>
		<li class="breadcrumb-item active">#{{ $expansion->id }}</li>
	</ol>
</nav>
<div class="admin-page-header">
	<h1 class="admin-page-title">{{ $admin_header_title }}</h1>
	<p class="admin-page-subtitle">{{ $product->name ?? '—' }} · {{ \App\Models\ProductVariantExpansion::statusLabel($expansion->status) }}</p>
</div>
@if ((string) $expansion->status === \App\Models\ProductVariantExpansion::STATUS_REJECTED && $expansion->rejection_reason)
	<div class="alert alert-warning">Lý do từ chối: {{ $expansion->rejection_reason }}</div>
@endif
<div class="admin-card mb-3">
	<div class="admin-card-body">
		<dl class="row mb-0">
			<dt class="col-sm-3">Sản phẩm</dt>
			<dd class="col-sm-9">{{ $product->name ?? '—' }}</dd>
			<dt class="col-sm-3">Số biến thể mới</dt>
			<dd class="col-sm-9">{{ $pairCount }}</dd>
			<dt class="col-sm-3">Giá vốn</dt>
			<dd class="col-sm-9">{{ $expansion->common_cost_price !== null ? number_format((float) $expansion->common_cost_price, 0, ',', '.') . ' đ' : '—' }}</dd>
			<dt class="col-sm-3">Gửi lúc</dt>
			<dd class="col-sm-9">{{ $expansion->created_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') ?? '—' }}</dd>
		</dl>
	</div>
</div>
<div class="admin-card mb-3">
	<div class="admin-card-header"><span class="adm-section-title">Cặp màu / size đề xuất</span></div>
	<div class="admin-card-body">
		<ul class="mb-0">
			@foreach ($colorSizes as $color => $sizes)
				@if (is_array($sizes) && $sizes !== [])
					<li><strong>{{ $color }}</strong>: {{ implode(', ', $sizes) }}</li>
				@endif
			@endforeach
		</ul>
	</div>
</div>
<a href="{{ route('admin.product-submissions.expand.index') }}" class="btn btn-outline-secondary">Quay lại danh sách</a>
@endsection