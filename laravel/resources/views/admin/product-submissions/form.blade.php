@extends('layouts.admin.app')

@section('content')
@php
	$isEdit = $product !== null;
	$action = $isEdit ? route('admin.product-submissions.update', $product->id) : route('admin.product-submissions.store');
	$colorSizeMap = [];
	$oldColorSizes = old('color_sizes');
	if (is_array($oldColorSizes)) {
		$colorSizeMap = $oldColorSizes;
	} elseif ($isEdit && isset($variants) && $variants->isNotEmpty()) {
		foreach ($variants as $v) {
			if ((string) $v->status !== \App\Models\ProductVariant::STATUS_ACTIVE) {
				continue;
			}
			$c = (string) $v->color_name;
			$s = (string) $v->size_name;
			if ($c === '') {
				continue;
			}
			$colorSizeMap[$c] ??= [];
			if ($s !== '' && ! in_array($s, $colorSizeMap[$c], true)) {
				$colorSizeMap[$c][] = $s;
			}
		}
	}
	$selectedColors = old('color', $colorSizeMap !== [] ? array_keys($colorSizeMap) : ($product ? $product->colorList() : []));
	$variantCosts = $isEdit && isset($variants)
		? $variants->map(fn ($v) => (int) $v->cost_price)->unique()->values()
		: collect();
	$commonCostDefault = old('common_cost_price', ($variantCosts->count() === 1) ? (string) $variantCosts->first() : '');
@endphp
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ route('admin.product-submissions.index') }}">Đề xuất</a></li>
		<li class="breadcrumb-item active">{{ $isEdit ? 'Chỉnh sửa' : 'Tạo mới' }}</li>
	</ol>
</nav>
<div class="admin-page-header">
	<h1 class="admin-page-title">{{ $admin_header_title ?? 'Đề xuất sản phẩm' }}</h1>
	<p class="admin-page-subtitle text-muted mb-0">Nhập <strong>giá vốn</strong> (giá bán do Admin định giá sau). Giá vốn chung áp dụng cho mọi biến thể; có thể chỉnh riêng từng dòng.</p>
</div>
@if ($isEdit && (string) $product->submission_status === \App\Support\Catalog\ProductSubmissionStatus::REJECTED && $product->rejection_reason)
	<div class="alert alert-warning">Lý do từ chối: {{ $product->rejection_reason }}</div>
@endif
<form method="post" action="{{ $action }}" enctype="multipart/form-data" class="admin-form adm-form" data-submission-cost-form="1" data-submission-variant-picker="1">
	@csrf
	<div class="admin-card mb-3">
		<div class="admin-card-header"><span class="adm-section-title">Thông tin</span></div>
		<div class="admin-card-body">
			<div class="mb-3">
				<label for="name" class="form-label">Tên sản phẩm</label>
				<input type="text" name="name" id="name" class="form-control @error('name') is-invalid @enderror" maxlength="255" value="{{ old('name', $product->name ?? '') }}" required>
				@error('name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
			</div>
			<div class="mb-3">
				<label for="catalog_id" class="form-label">Danh mục</label>
				<select name="catalog_id" id="catalog_id" class="form-select @error('catalog_id') is-invalid @enderror" required>
					<option value="">Chọn danh mục</option>
					@foreach ($catalog as $group)
						@if (! empty($group->sub))
							<optgroup label="{{ $group->name }}">
								@foreach ($group->sub as $child)
									<option value="{{ $child->id }}" @selected((string) old('catalog_id', $product->catalog_id ?? '') === (string) $child->id)>{{ $child->name }}</option>
								@endforeach
							</optgroup>
						@else
							<option value="{{ $group->id }}" @selected((string) old('catalog_id', $product->catalog_id ?? '') === (string) $group->id)>{{ $group->name }}</option>
						@endif
					@endforeach
				</select>
				@error('catalog_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
			</div>
			<label for="content" class="form-label">Mô tả</label>
			<textarea name="content" id="content" class="form-control" rows="6">{{ old('content', $product->content ?? '') }}</textarea>
		</div>
	</div>
	<div class="admin-card mb-3">
		<div class="admin-card-header"><span class="adm-section-title">Ảnh</span></div>
		<div class="admin-card-body">
			<div class="mb-3">
				<label for="image" class="form-label">Ảnh đại diện</label>
				@if ($isEdit && $product->image_link)
					<div class="mb-2"><img src="{{ \App\Support\Storefront\Product::imageUrl($product->image_link) }}" alt="" style="max-height:120px" class="rounded"></div>
				@endif
				<input type="file" name="image" id="image" class="form-control @error('image') is-invalid @enderror" accept="image/*">
				@error('image')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
			</div>
			<label for="list_image" class="form-label">Ảnh khác (tuỳ chọn)</label>
			<input type="file" name="list_image[]" id="list_image" class="form-control" multiple accept="image/*">
		</div>
	</div>
	<link href="{{ url('assets/admin/css/product-submission-picker.css') }}?v=1" rel="stylesheet">
	<div class="admin-card mb-3">
		<div class="admin-card-header"><span class="adm-section-title">Màu &amp; size sản phẩm</span></div>
		<div class="admin-card-body">
			<p class="small fw-semibold text-muted mb-2">Bước 1 — Chọn màu có trong sản phẩm</p>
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
				{!! json_encode(['sizes' => array_values($sizes), 'colorSizes' => $colorSizeMap], JSON_UNESCAPED_UNICODE) !!}
			</script>
			<div class="border rounded-3 p-3">
				<div class="d-flex justify-content-between align-items-center mb-2">
					<span class="fw-semibold">Biến thể dự kiến</span>
					<span class="badge bg-primary rounded-pill"><span id="submission-variant-preview-count">0</span> biến thể</span>
				</div>
				<ul class="list-group list-group-flush" id="submission-variant-preview-list"></ul>
			</div>
		</div>
	</div>
	<div class="admin-card mb-3">
		<div class="admin-card-header"><span class="adm-section-title">Giá vốn</span></div>
		<div class="admin-card-body row g-3">
			<div class="col-md-6">
				<label for="common_cost_price" class="form-label">Giá vốn chung</label>
				<input type="text" name="common_cost_price" id="common_cost_price" class="form-control" inputmode="numeric"
					value="{{ $commonCostDefault }}"
					placeholder="Nhập để áp dụng cho tất cả biến thể">
				<p class="small text-muted mb-0 mt-1">Thay đổi ô này sẽ cập nhật giá vốn từng biến thể bên dưới; vẫn có thể sửa lại từng dòng.</p>
			</div>
			@if ($isEdit && $variants->isNotEmpty())
				<div class="col-12">
					<div class="table-responsive">
						<table class="table table-sm admin-table mb-0">
							<thead>
								<tr>
									<th>SKU</th>
									<th>Màu</th>
									<th>Size</th>
									<th style="width:9rem">Giá vốn</th>
								</tr>
							</thead>
							<tbody>
								@foreach ($variants as $v)
									@php
										$costVal = old('variant.'.$v->id.'.cost_price', (int) $v->cost_price);
									@endphp
									<tr>
										<td><code>{{ $v->sku }}</code></td>
										<td>{{ $v->color_name ?: '—' }}</td>
										<td>{{ $v->size_name ?: '—' }}</td>
										<td>
											<input type="text" class="form-control form-control-sm" name="variant[{{ $v->id }}][cost_price]"
												data-variant-cost="1" inputmode="numeric" value="{{ $costVal > 0 ? $costVal : '' }}">
										</td>
									</tr>
								@endforeach
							</tbody>
						</table>
					</div>
				</div>
			@elseif (! $isEdit)
				<div class="col-12">
					<p class="small text-muted mb-0"><strong>Lưu nháp</strong> lần đầu để tạo SKU theo biến thể đã chọn — sau đó chỉnh giá vốn từng dòng hoặc dùng giá vốn chung.</p>
				</div>
			@endif
		</div>
	</div>
	<div class="d-flex flex-wrap gap-2">
		<button type="submit" name="intent" value="draft" class="btn btn-outline-secondary">Lưu nháp</button>
		<button type="submit" name="intent" value="submit" class="btn btn-primary">Gửi duyệt</button>
		<a href="{{ route('admin.product-submissions.index') }}" class="btn btn-link">Hủy</a>
	</div>
</form>
<script src="{{ url('assets/admin/js/product-submission-variant-picker.js') }}?v=1" defer></script>
<script src="{{ url('assets/admin/js/product-submission-variant-cost.js') }}?v=1" defer></script>
@endsection