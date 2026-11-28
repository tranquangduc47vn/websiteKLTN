@extends('layouts.admin.app')

@section('content')
@php
	$isEdit = $product !== null;
	$action = $isEdit ? url('admin/products/edit/'.$product->id) : url('admin/products/add');
	$selectedColors = old('color', $product ? $product->colorList() : []);
	$selectedSizes = old('size', $product ? $product->sizeList() : []);
	$listPrice = $product ? $product->adminDisplayListPrice() : 0;
	$displayDisc = $product ? $product->adminDisplayDiscountAmount() : 0;
	$discountValue = old('discount', ($product && $listPrice > 0) ? (int) round(($displayDisc / $listPrice) * 100) : '');
	$adminDirectPrice = \App\Support\Admin\AdminPermission::can($login ?? null, 'product.price');
	$saleStatus = $product && \Illuminate\Support\Facades\Schema::hasColumn('products', 'sale_price_status')
		? (string) ($product->sale_price_status ?? '')
		: '';
	$gallery = $product ? $product->imageList() : [];
@endphp
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ url('admin/products') }}">Sản phẩm</a></li>
		<li class="breadcrumb-item active">{{ $isEdit ? 'Chỉnh sửa sản phẩm' : 'Thêm sản phẩm' }}</li>
	</ol>
</nav>
<div class="admin-page-header">
	<h1 class="admin-page-title">{{ $isEdit ? 'Chỉnh sửa sản phẩm' : 'Thêm sản phẩm' }}</h1>
	<p class="admin-page-subtitle">Thông tin, giá, ảnh, màu, size và biến thể dùng cùng quy tắc lưu hiện tại.</p>
</div>
<form method="post" action="{{ $action }}" enctype="multipart/form-data" class="admin-form adm-form" data-product-price-form="1">
	@csrf
	<input type="hidden" name="loss_price_confirm" id="loss_price_confirm" value="{{ old('loss_price_confirm', '') }}">
	<div class="admin-card">
		<div class="admin-card-header"><span class="adm-section-title">Thông tin cơ bản</span></div>
		<div class="admin-card-body">
			<div class="mb-3">
				<label for="name" class="form-label">Tên sản phẩm</label>
				<input type="text" name="name" id="name" class="form-control @error('name') is-invalid @enderror" maxlength="255" value="{{ old('name', $product->name ?? '') }}">
				@error('name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
			</div>
			<div class="mb-0">
				<label for="catalog_id" class="form-label">Danh mục</label>
				<select name="catalog_id" id="catalog_id" class="form-select @error('catalog_id') is-invalid @enderror">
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
		</div>
	</div>
	<div class="admin-card">
		<div class="admin-card-header"><span class="adm-section-title">Giá và trạng thái bán</span></div>
		<div class="admin-card-body">
			@php
				$commonList = $isEdit ? (float) $product->adminDisplayListPrice() : 0;
				$discPct = ($commonList > 0 && $isEdit)
					? (int) round(((float) $product->adminDisplayDiscountAmount() / $commonList) * 100)
					: (int) ($discountValue !== '' ? $discountValue : 0);
				$commonFinal = $commonList > 0 ? (int) round($commonList * (1 - min(100, max(0, $discPct)) / 100)) : 0;
			@endphp
			<div class="row">
				<div class="col-md-4 mb-3">
					<label for="price" class="form-label">Giá bán chung</label>
					<input type="text" name="price" id="price" class="form-control @error('price') is-invalid @enderror @error('price_value') is-invalid @enderror" inputmode="numeric" value="{{ old('price', $product ? (int) $listPrice : '') }}">
					@error('price')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
					@error('price_value')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
				</div>
				<div class="col-md-4 mb-3">
					<label for="discount" class="form-label">Giảm giá (%)</label>
					<input type="text" name="discount" id="discount" class="form-control" value="{{ $discountValue }}">
					<input type="hidden" name="discount_type" value="percent">
				</div>
				@if ($isEdit && $saleStatus !== '' && ! $adminDirectPrice)
					<div class="col-12 mb-2">
						<span class="badge bg-secondary">Giá bán: {{ \App\Support\Catalog\ProductSalePriceStatus::label($saleStatus) }}</span>
						@if ($saleStatus === \App\Support\Catalog\ProductSalePriceStatus::APPROVED && (float) $product->list_price > 0)
							<span class="small text-muted ms-2">Đang bán: {{ number_format($product->finalPrice(), 0, ',', '.') }} đ</span>
						@endif
						@if ($saleStatus === \App\Support\Catalog\ProductSalePriceStatus::PENDING_APPROVAL)
							@if ((float) $product->finalPrice() > 0)
								<span class="small text-muted ms-2">Giá đang bán vẫn là {{ number_format($product->finalPrice(), 0, ',', '.') }} đ</span>
							@endif
						@endif
					</div>
				@elseif ($isEdit && $adminDirectPrice && (float) $product->finalPrice() > 0)
					<div class="col-12 mb-2">
						<span class="small text-muted">Giá đang bán: <strong>{{ number_format($product->finalPrice(), 0, ',', '.') }} đ</strong> — chỉnh ô trên và bấm <strong>Cập nhật</strong> để áp dụng ngay.</span>
					</div>
				@endif
				@if ($isEdit)
					<div class="col-md-4 mb-3">
						<label for="product_status" class="form-label">Trạng thái bán</label>
						<select name="status" id="product_status" class="form-select">
							<option value="1" @selected(in_array((string) old('status', $product->status), ['1', 'active'], true))>Còn kinh doanh</option>
							<option value="0" @selected(in_array((string) old('status', $product->status), ['0', 'inactive'], true))>Ngừng kinh doanh</option>
						</select>
					</div>
				@endif
				<div class="col-12">
					<p class="small text-muted mb-0">
						@if ($isEdit && $commonList > 0)
							Giá sau giảm tham khảo (chung, chưa có giá riêng biến thể): <strong>{{ number_format($commonFinal, 0, ',', '.') }} ₫</strong>.
						@endif
						Mức giảm giá (%) áp dụng cho <strong>mọi biến thể</strong>, kể cả biến thể có giá bán riêng.
					</p>
				</div>
			</div>
		</div>
	</div>
	<div class="admin-card">
		<div class="admin-card-header"><span class="adm-section-title">Hình ảnh</span></div>
		<div class="admin-card-body">
			<div class="mb-3">
				<label for="image" class="form-label">Ảnh đại diện</label>
				<div class="adm-preview" id="admMainPreview">
					@if ($isEdit && $product->image_link)
						<img src="{{ \App\Support\Storefront\Product::imageUrl($product->image_link) }}" alt="">
					@endif
				</div>
				@if ($isEdit && $product->image_link)
					<input type="hidden" name="product_image_main" value="{{ $product->image_link }}">
					<input type="hidden" name="product_image_list" value="{{ json_encode($gallery, JSON_UNESCAPED_UNICODE) }}">
				@endif
				<input type="file" name="image" id="image" class="form-control @error('image') is-invalid @enderror" accept="image/jpeg,image/png,image/gif,image/webp,image/bmp,.jpg,.jpeg,.png,.webp,.gif,.bmp" @unless($isEdit) required @endunless>
				@error('image')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
			</div>
			<div class="mb-0">
				<label for="list_image" class="form-label">Ảnh kèm theo</label>
				<input type="file" name="list_image[]" id="list_image" class="form-control" multiple accept="image/jpeg,image/png,image/gif,image/webp,image/bmp,.jpg,.jpeg,.png,.webp,.gif,.bmp">
				@if ($gallery !== [])
					<ul class="adm-gallery">
						@foreach ($gallery as $file)
							<li>
								<img src="{{ \App\Support\Storefront\Product::imageUrl($file) }}" alt="">
								<span>{{ $file }}</span>
								<label class="mb-0"><input type="checkbox" name="product_images_remove[]" value="{{ $file }}"> Gỡ</label>
							</li>
						@endforeach
					</ul>
				@endif
			</div>
		</div>
	</div>
	<div class="admin-card">
		<div class="admin-card-header"><span class="adm-section-title">Màu sắc và kích thước</span></div>
		<div class="admin-card-body">
			<div class="mb-3">
				<div class="form-label">Màu</div>
				<div class="adm-choice-grid">
					@foreach ($colors as $colorName => $hex)
						@php $swatch = is_string($hex) && preg_match('/^#[0-9a-fA-F]{3,8}$/', $hex) ? $hex : ''; @endphp
						<label class="adm-choice">
							<input type="checkbox" name="color[]" value="{{ $colorName }}" @checked(in_array($colorName, $selectedColors, true))>
							@if ($swatch !== '')<span class="adm-choice__swatch" style="background: {{ $swatch }}"></span>@endif
							<span>{{ $colorName }}</span>
						</label>
					@endforeach
				</div>
			</div>
			<div class="mb-0">
				<div class="form-label">Size</div>
				<div class="adm-choice-grid">
					@foreach ($sizes as $sizeName)
						<label class="adm-choice">
							<input type="checkbox" name="size[]" value="{{ $sizeName }}" @checked(in_array($sizeName, $selectedSizes, true))>
							<span>{{ $sizeName }}</span>
						</label>
					@endforeach
				</div>
			</div>
		</div>
	</div>
	<div class="admin-card">
		<div class="admin-card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
			<span class="adm-section-title">Chi tiết</span>
			<span class="adm-ai-tags">
				<span class="badge text-bg-success">AI hỗ trợ</span>
				<span class="badge text-bg-primary">AI Writer</span>
			</span>
		</div>
		<div class="admin-card-body">
			<div class="adm-ai-desc-panel" id="admAiDescPanel" data-ai-url="{{ url('admin/products/ai-description') }}" data-product-id="{{ $isEdit ? (int) $product->id : 0 }}">
				<div class="adm-ai-desc-panel__head">
					<div class="adm-ai-desc-panel__title"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i> Tạo mô tả bằng AI</div>
					<p class="adm-ai-desc-panel__hint mb-0">AI dùng thông tin trên form và tối đa 2 ảnh (tự nén). Có thể mất 1–2 phút; nếu quá tải sẽ thử lại không ảnh.</p>
				</div>
				<button type="button" class="btn adm-ai-desc-generate" id="admAiDescGenerate">
					<i class="fa-solid fa-sparkles" aria-hidden="true"></i>
					<span class="adm-ai-desc-generate__label">Tạo mô tả tự động</span>
				</button>
				<div class="adm-ai-desc-alert d-none" id="admAiDescAlert" role="status"></div>
				<div class="adm-ai-desc-preview d-none" id="admAiDescPreview">
					<div class="adm-ai-desc-preview__label">Xem trước &amp; chỉnh sửa</div>
					<textarea class="form-control adm-ai-desc-preview__editor" id="admAiDescPreviewHtml" rows="10" aria-label="Nội dung mô tả do AI tạo"></textarea>
					<div class="adm-ai-desc-preview__render" id="admAiDescPreviewRender" aria-hidden="true"></div>
					<div class="adm-ai-desc-preview__actions">
						<button type="button" class="btn btn-success btn-sm" id="admAiDescInsert">Chèn vào mô tả</button>
						<button type="button" class="btn btn-outline-primary btn-sm" id="admAiDescRegenerate">Tạo lại</button>
						<button type="button" class="btn btn-outline-secondary btn-sm" id="admAiDescDismiss">Đóng</button>
					</div>
				</div>
			</div>
			<label for="content" class="form-label mt-3">Mô tả</label>
			<textarea name="content" id="content" class="form-control" rows="6">{{ old('content', $product->content ?? '') }}</textarea>
		</div>
	</div>
	@if ($isEdit && $variants->isNotEmpty())
		@if (! ($variantSalePriceEnabled ?? \App\Services\Catalog\UnifiedProductPricingService::variantSaleColumnReady()))
			<div class="alert alert-warning py-2 small">
				Chưa có cột <code>sale_price</code> trên database — giá bán riêng biến thể <strong>không được lưu</strong> cho đến khi chạy migration <code>2026_11_28_160000_add_sale_price_to_product_variants</code>.
			</div>
		@endif
		<div class="admin-card">
			<div class="admin-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
				<span class="adm-section-title">Biến thể</span>
				<span class="small text-muted fw-normal">Ngưỡng «sắp hết» mặc định shop: <strong>{{ (int) config('stock.default_min_stock', 5) }}</strong> (cấu hình <code>STOCK_DEFAULT_MIN</code>)</span>
			</div>
			<div class="table-responsive adm-table-wrap">
				<table class="table admin-table table-sm mb-0">
					<thead><tr><th>SKU</th><th>Màu</th><th>Size</th><th>Giá bán riêng</th><th>Giá vốn</th><th>Tồn</th><th>Bán</th></tr></thead>
					<tbody>
						@php
							$historyIds = $variantCostHistoryIds ?? [];
							$historyOn = ($variantCostHistoryEnabled ?? false) && $historyIds !== [];
						@endphp
						@foreach ($variants as $variant)
							<tr data-variant-row="1" data-sku="{{ $variant->sku }}">
								<td class="text-nowrap">
									<code>{{ $variant->sku }}</code>
									@if ($historyOn && in_array((int) $variant->id, $historyIds, true))
										<button type="button"
											class="btn btn-link btn-sm p-0 ms-1 align-baseline rc-variant-cost-history-btn"
											data-variant-id="{{ $variant->id }}"
											data-sku="{{ $variant->sku }}"
											title="Xem lịch sử giá vốn"
											aria-label="Xem lịch sử giá vốn cho {{ $variant->sku }}">
											<i class="fa-solid fa-circle-info text-primary" aria-hidden="true"></i>
										</button>
									@endif
								</td>
								<td>{{ $variant->color }}</td>
								<td>{{ $variant->size }}</td>
								@php
									$variantSale = \Illuminate\Support\Facades\Schema::hasColumn('product_variants', 'sale_price')
										? (int) $variant->sale_price
										: 0;
								@endphp
								<td><input class="form-control form-control-sm" name="variant[{{ $variant->id }}][sale_price]" value="{{ $variantSale }}" title="0 = dùng giá bán chung"></td>
								<td><input class="form-control form-control-sm" name="variant[{{ $variant->id }}][cost_price]" value="{{ (int) $variant->cost_price }}"></td>
								<td>{{ (int) $variant->stock }}</td>
								<td>
									<select class="form-select form-select-sm" name="variant[{{ $variant->id }}][status]">
										<option value="1" @selected((string) $variant->status === 'active')>Bán</option>
										<option value="0" @selected((string) $variant->status !== 'active')>Ẩn</option>
									</select>
								</td>
							</tr>
						@endforeach
					</tbody>
				</table>
				<p class="small text-muted px-3 py-2 mb-0 border-top">Để <strong>giá bán riêng = 0</strong> nếu muốn dùng giá bán chung. Giảm giá của sản phẩm áp dụng cho tất cả biến thể.</p>
			</div>
		</div>
	@endif
	@if ($isEdit && ($variantCostHistoryEnabled ?? false))
		<div class="modal fade" id="rcVariantCostHistoryModal" tabindex="-1" aria-labelledby="rcVariantCostHistoryModalLabel" aria-hidden="true">
			<div class="modal-dialog modal-dialog-centered modal-lg">
				<div class="modal-content">
					<div class="modal-header py-2">
						<h5 class="modal-title fs-6" id="rcVariantCostHistoryModalLabel">Lịch sử giá vốn</h5>
						<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
					</div>
					<div class="modal-body py-3">
						<p class="mb-2 small text-muted mb-0" id="rcVariantCostHistorySku"></p>
						<div class="alert alert-light border py-2 px-3 mb-3" id="rcVariantCostHistoryCurrent" role="status"></div>
						<div class="table-responsive">
							<table class="table table-sm table-striped mb-0">
								<thead>
									<tr>
										<th>Giá vốn cũ</th>
										<th>Giá vốn mới</th>
										<th>Thời gian</th>
										<th>Người thực hiện</th>
									</tr>
								</thead>
								<tbody id="rcVariantCostHistoryBody"></tbody>
							</table>
						</div>
						<p class="small text-danger mb-0 d-none" id="rcVariantCostHistoryError"></p>
					</div>
				</div>
			</div>
		</div>
	@endif
	@include('admin.products.partials.loss-price-modal')
	<div class="d-flex flex-wrap gap-2 mb-4">
		<button class="btn btn-primary" type="submit">{{ $isEdit ? 'Cập nhật' : 'Thêm mới' }}</button>
		<a class="btn btn-outline-secondary" href="{{ url('admin/products') }}">Hủy</a>
	</div>
</form>
<script src="{{ url('assets/admin/js/product-price.js') }}?v=2" defer></script>
<link href="{{ url('assets/admin/css/product-ai-description.css') }}?v=1" rel="stylesheet">
<script src="{{ url('assets/admin/vendor/ckeditor/ckeditor.js') }}"></script>
<script>window.PRODUCT_AI_DESC = { ckeditorField: 'content' };</script>
<script src="{{ url('assets/admin/js/product-ai-description.js') }}?v=3" defer></script>
@if ($isEdit && ($variantCostHistoryEnabled ?? false))
<script>
(function () {
	var modalEl = document.getElementById('rcVariantCostHistoryModal');
	if (!modalEl) return;
	var modal = typeof bootstrap !== 'undefined' ? new bootstrap.Modal(modalEl) : null;
	var bodyEl = document.getElementById('rcVariantCostHistoryBody');
	var skuEl = document.getElementById('rcVariantCostHistorySku');
	var currentEl = document.getElementById('rcVariantCostHistoryCurrent');
	var errEl = document.getElementById('rcVariantCostHistoryError');
	var titleEl = document.getElementById('rcVariantCostHistoryModalLabel');
	var fmt = function (n) {
		return new Intl.NumberFormat('vi-VN').format(Math.round(n));
	};
	document.querySelectorAll('.rc-variant-cost-history-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var id = btn.getAttribute('data-variant-id');
			var sku = btn.getAttribute('data-sku') || '';
			if (!id || !modal) return;
			titleEl.textContent = 'Lịch sử giá vốn';
			skuEl.textContent = 'SKU: ' + sku;
			currentEl.textContent = 'Đang tải…';
			bodyEl.innerHTML = '';
			errEl.classList.add('d-none');
			modal.show();
			fetch('{{ url('admin/products/variant-cost-history') }}/' + id, {
				headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
			}).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
				.then(function (res) {
					if (!res.ok || !res.j.ok) {
						throw new Error((res.j && res.j.message) ? res.j.message : 'Không tải được lịch sử.');
					}
					var d = res.j;
					currentEl.innerHTML = '<strong>Giá vốn hiện tại:</strong> ' + fmt(d.current_cost_price) + ' ₫';
					currentEl.className = 'alert alert-primary py-2 px-3 mb-3';
					var html = '';
					(d.entries || []).forEach(function (row) {
						var trClass = row.is_current ? ' class="table-primary fw-semibold"' : '';
						html += '<tr' + trClass + '><td>' + fmt(row.old_cost_price) + '</td><td>' + fmt(row.new_cost_price) + '</td><td>' + row.changed_at + '</td><td>' + row.changed_by + '</td></tr>';
					});
					bodyEl.innerHTML = html || '<tr><td colspan="4" class="text-muted">Chưa có lịch sử.</td></tr>';
				})
				.catch(function (e) {
					currentEl.textContent = '';
					currentEl.className = 'alert alert-light border py-2 px-3 mb-3 d-none';
					errEl.textContent = e.message || 'Lỗi tải lịch sử.';
					errEl.classList.remove('d-none');
				});
		});
	});
})();
</script>
@endif
<script>if (window.CKEDITOR) { CKEDITOR.replace('content'); }</script>
@endsection
