@extends('layouts.admin.app')

@section('content')
@php
	$colorSizeMap = [];
	$oldColorSizes = old('color_sizes');
	if (is_array($oldColorSizes)) {
		$colorSizeMap = $oldColorSizes;
	}
	$selectedColors = old('color', array_keys($colorSizeMap));
@endphp
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ route('admin.product-submissions.expand.index') }}">Bổ sung biến thể</a></li>
		<li class="breadcrumb-item"><a href="{{ route('admin.product-submissions.expand.pick') }}">Chọn SP</a></li>
		<li class="breadcrumb-item active">{{ $product->name }}</li>
	</ol>
</nav>
<div class="admin-page-header">
	<h1 class="admin-page-title">{{ $admin_header_title }}</h1>
	<p class="admin-page-subtitle text-muted mb-0">Chỉ chọn <strong>cặp màu/size chưa có</strong> trên sản phẩm. Sau khi gửi, Admin sẽ duyệt và tạo SKU mới.</p>
</div>
@if (! empty($existingMap))
	<div class="admin-card mb-3">
		<div class="admin-card-header"><span class="adm-section-title">Biến thể hiện có</span></div>
		<div class="admin-card-body">
			<ul class="mb-0 small">
				@foreach ($existingMap as $color => $sizes)
					<li><strong>{{ $color }}</strong>: {{ implode(', ', $sizes) }}</li>
				@endforeach
			</ul>
		</div>
	</div>
@endif
<form method="post" action="{{ route('admin.product-submissions.expand.store', $product->id) }}" class="admin-form adm-form" data-submission-cost-form="1" data-submission-variant-picker="1">
	@csrf
	<link href="{{ url('assets/admin/css/product-submission-picker.css') }}?v=1" rel="stylesheet">
	<div class="admin-card mb-3">
		<div class="admin-card-header"><span class="adm-section-title">Màu &amp; size mới</span></div>
		<div class="admin-card-body">
			<p class="small fw-semibold text-muted mb-2">Bước 1 — Chọn màu (có thể là màu đã có, nhưng size phải là size mới cho màu đó)</p>
			<div id="submission-color-pickers" class="d-flex flex-wrap mb-3">
				@foreach ($colors as $cName => $hex)
					<label class="submission-color-chip">
						<input type="checkbox" class="js-submission-color" name="color[]" value="{{ $cName }}" @checked(in_array($cName, $selectedColors, true))>
						{{ $cName }}
					</label>
				@endforeach
			</div>
			<p class="small fw-semibold text-muted mb-2">Bước 2 — Chọn size riêng cho từng màu</p>
			<div id="submission-size-by-color" class="mb-3"></div>
			<script type="application/json" id="submission-picker-config">
				{!! json_encode([
					'sizes' => array_values($sizes),
					'colorSizes' => $colorSizeMap,
					'excludePairs' => $excludePairs ?? [],
				], JSON_UNESCAPED_UNICODE) !!}
			</script>
			<div class="border rounded-3 p-3">
				<div class="d-flex justify-content-between align-items-center mb-2">
					<span class="fw-semibold">Biến thể mới dự kiến</span>
					<span class="badge bg-primary rounded-pill"><span id="submission-variant-preview-count">0</span> biến thể</span>
				</div>
				<ul class="list-group list-group-flush" id="submission-variant-preview-list"></ul>
			</div>
		</div>
	</div>
	<div class="admin-card mb-3">
		<div class="admin-card-header"><span class="adm-section-title">Giá vốn</span></div>
		<div class="admin-card-body">
			<label for="common_cost_price" class="form-label">Giá vốn cho các biến thể mới</label>
			<input type="text" name="common_cost_price" id="common_cost_price" class="form-control @error('common_cost_price') is-invalid @enderror" inputmode="numeric"
				value="{{ old('common_cost_price') }}" required>
			@error('common_cost_price')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
		</div>
	</div>
	<div class="d-flex flex-wrap gap-2">
		<button type="submit" class="btn btn-primary">Gửi duyệt</button>
		<a href="{{ route('admin.product-submissions.expand.pick') }}" class="btn btn-link">Hủy</a>
	</div>
</form>
<script src="{{ url('assets/admin/js/product-submission-variant-picker.js') }}?v=2" defer></script>
@endsection