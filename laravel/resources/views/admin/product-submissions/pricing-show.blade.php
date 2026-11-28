@extends('layouts.admin.app')

@section('content')
@php
	$listPrice = (int) $product->adminDisplayListPrice();
	$discPct = $listPrice > 0 ? (int) round(((float) $product->adminDisplayDiscountAmount() / $listPrice) * 100) : 0;
@endphp
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ route('admin.product-submissions.pricing.index') }}">Định giá</a></li>
		<li class="breadcrumb-item active">{{ $product->name }}</li>
	</ol>
</nav>
<div class="admin-page-header d-flex flex-wrap justify-content-between gap-2">
	<div>
		<h1 class="admin-page-title">{{ $product->name }}</h1>
		<p class="mb-0 small text-muted">Trạng thái nội dung: {{ \App\Support\Catalog\ProductSubmissionStatus::label((string) $product->submission_status) }} · Giá: {{ $saleStatusLabel }}</p>
	</div>
</div>
@if (!empty($publishBlockers) && !$canPublish)
	<div class="alert alert-info"><strong>Chưa thể công khai:</strong> {{ implode(' ', $publishBlockers) }}</div>
@endif
<form method="post" action="{{ route('admin.product-submissions.pricing.save', $product->id) }}" class="admin-form" data-product-price-form="1">
	@csrf
	<input type="hidden" name="loss_price_confirm" id="loss_price_confirm" value="{{ old('loss_price_confirm', '') }}">
	<div class="admin-card mb-3">
		<div class="admin-card-header">Giá bán chung</div>
		<div class="admin-card-body row g-3">
			<div class="col-md-4">
				<label class="form-label">Giá bán chung</label>
				<input type="text" name="price" id="price" class="form-control" value="{{ old('price', $listPrice ?: '') }}" inputmode="numeric">
			</div>
			<div class="col-md-4">
				<label class="form-label">Giảm giá (%)</label>
				<input type="text" name="discount" id="discount" class="form-control" value="{{ old('discount', $discPct) }}">
			</div>
		</div>
	</div>
	<div class="admin-card mb-3">
		<div class="admin-card-header">Giá theo biến thể</div>
		<div class="table-responsive">
			<table class="table table-sm admin-table">
				<thead>
					<tr><th>SKU</th><th>Màu</th><th>Size</th><th>Giá nhập</th><th>Giá bán riêng</th><th>Giá thực tế</th><th>Nguồn</th></tr>
				</thead>
				<tbody>
					@foreach ($variants as $variant)
						@php $q = $quotes[(int) $variant->id] ?? null; @endphp
						<tr data-variant-row="1" data-sku="{{ $variant->sku }}">
							<td><code>{{ $variant->sku }}</code></td>
							<td>{{ $variant->color_name }}</td>
							<td>{{ $variant->size_name }}</td>
							<td><input class="form-control form-control-sm" name="variant[{{ $variant->id }}][cost_price]" value="{{ (int) $variant->cost_price }}"></td>
							<td><input class="form-control form-control-sm" name="variant[{{ $variant->id }}][sale_price]" value="{{ (int) $variant->sale_price }}" title="0 = dùng giá chung"></td>
							<td>@if($q){{ number_format($q['final_unit_price'], 0, ',', '.') }} @endif</td>
							<td class="small text-muted">@if($q && $q['uses_variant_list']) Riêng @else Chung @endif</td>
						</tr>
					@endforeach
				</tbody>
			</table>
		</div>
		<p class="small text-muted px-3">Giảm giá % áp dụng mọi biến thể (UnifiedProductPricingService).</p>
	</div>
	@include('admin.products.partials.loss-price-modal')
	<div class="d-flex flex-wrap gap-2 mb-4">
		<button type="submit" class="btn btn-primary">Lưu định giá</button>
	</div>
</form>
<script src="{{ url('assets/admin/js/product-price.js') }}?v=2" defer></script>
<div class="d-flex flex-wrap gap-2 mb-4">
	@if ($saleStatus === \App\Support\Catalog\ProductSalePriceStatus::PENDING_APPROVAL)
		<form method="post" action="{{ route('admin.product-submissions.pricing.approve-price', $product->id) }}">@csrf
			<button type="submit" class="btn btn-success">Duyệt giá đề xuất</button>
		</form>
		<form method="post" action="{{ route('admin.product-submissions.pricing.reject-price', $product->id) }}">@csrf
			<button type="submit" class="btn btn-outline-danger">Từ chối giá</button>
		</form>
	@endif
	@if ($canPublish)
		<form method="post" action="{{ route('admin.product-submissions.pricing.publish', $product->id) }}">@csrf
			<button type="submit" class="btn btn-warning">Công khai sản phẩm</button>
		</form>
	@endif
</div>
@endsection