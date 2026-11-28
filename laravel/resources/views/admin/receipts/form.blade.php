@extends(($embed ?? false) ? 'layouts.admin.embed' : 'layouts.admin.app')

@section('content')
@php
	$isEdit = $receipt !== null;
	$receiptBase = url('admin/stock-receipts');
	$embed = $embed ?? false;
@endphp
@if ($embed ?? false)
@push('head')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css">
<link rel="stylesheet" href="{{ url('assets/admin/css/stock-receipt-form.css') }}?v=5">
@endpush
@else
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css">
<link rel="stylesheet" href="{{ url('assets/admin/css/stock-receipt-form.css') }}?v=5">
@endif

@if (! $embed)
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ $receiptBase }}">Phiếu nhập kho</a></li>
		<li class="breadcrumb-item active">{{ $isEdit ? 'Sửa phiếu nháp' : 'Nhập kho' }}</li>
	</ol>
</nav>
@endif

@if (! $embed)
<div class="admin-page-header">
	<h1 class="admin-page-title">{{ $isEdit ? 'Sửa phiếu nháp' : 'Nhập kho' }}</h1>
	<p class="admin-page-subtitle text-muted mb-0">Chọn nhà cung cấp, tìm sản phẩm, thêm biến thể và xác nhận nhập kho.</p>
</div>
@endif

<form method="post" id="stock-receipt-form" class="rc-stock-form" novalidate
	action="{{ $isEdit ? $receiptBase.'/edit/'.$receipt->id : $receiptBase.'/add' }}">
	@csrf
	<input type="hidden" name="submit" value="1">
	@if ($embed)
		<input type="hidden" name="embed" value="1">
		<div class="alert alert-info py-2 px-3 small mb-3 d-none" id="rc-draft-restore-banner" role="status">
			<span id="rc-draft-restore-text">Có bản nhập kho đang dở trên trình duyệt này.</span>
			<button type="button" class="btn btn-sm btn-primary ms-2" id="rc-draft-resume">Tiếp tục</button>
			<button type="button" class="btn btn-sm btn-outline-secondary ms-1" id="rc-draft-discard">Bỏ bản nháp</button>
		</div>
	@endif

	<div class="admin-card rc-section mb-3">
		<div class="admin-card-body">
			<h2 class="rc-section-title">Thông tin phiếu</h2>
			<div class="row g-3">
				<div class="col-6 col-md-3">
					<label class="form-label text-muted small mb-0">Mã phiếu</label>
					<div class="fw-semibold" id="rc-header-code">{{ $receiptCodeLabel ?? 'Tự động khi xác nhận' }}</div>
				</div>
				<div class="col-6 col-md-3">
					<label class="form-label text-muted small mb-0">Ngày nhập</label>
					<div class="fw-semibold">{{ $receiptDateLabel ?? date('d/m/Y') }}</div>
				</div>
				<div class="col-6 col-md-3">
					<label class="form-label text-muted small mb-0">Người nhập</label>
					<div class="fw-semibold">{{ $importerName ?? '—' }}</div>
				</div>
				<div class="col-12 col-md-6 col-lg-5">
					<label class="form-label" for="supplier_id">Nhà cung cấp <span class="text-danger">*</span></label>
					<select name="supplier_id" id="supplier_id" class="form-select" required>
						<option value="">— Chọn nhà cung cấp —</option>
						@foreach ($suppliers as $supplier)
							<option value="{{ $supplier->id }}" @selected($isEdit && (int) $receipt->supplier_id === (int) $supplier->id)>{{ $supplier->name }}</option>
						@endforeach
					</select>
					<p class="small text-muted mb-0 mt-1">Mỗi phiếu chỉ gắn một nhà cung cấp.</p>
				</div>
				<div class="col-12">
					<label class="form-label" for="rc-note">Ghi chú</label>
					<textarea name="note" id="rc-note" class="form-control" rows="2" placeholder="Ghi chú phiếu nhập kho (không bắt buộc)…">{{ $isEdit ? $receipt->note : '' }}</textarea>
				</div>
			</div>
		</div>
	</div>

	<div class="admin-card rc-section receipt-picker-card mb-3">
		<div class="admin-card-body">
			<h2 class="rc-section-title mb-2">Thêm sản phẩm nhập kho</h2>
			<div class="receipt-filter-bar row g-2 align-items-end mb-2">
				<div class="col-12 col-md-4 col-lg-3">
					<label class="form-label small" for="filter-catalog">Danh mục</label>
					<select id="filter-catalog" class="form-select form-select-sm">
						<option value="">— Tất cả —</option>
						@foreach ($catalogs as $parent)
							<optgroup label="{{ $parent->name }}">
								@foreach ($parent->sub ?? [] as $sub)
									<option value="{{ $sub->id }}">{{ $sub->name }}</option>
								@endforeach
							</optgroup>
						@endforeach
					</select>
				</div>
				<div class="col-12 col-md-8 col-lg-9">
					<label class="form-label small" for="filter-product">Tìm sản phẩm / SKU biến thể</label>
					<select id="filter-product" class="form-select form-select-sm" placeholder="Gõ tên, mã SP hoặc SKU biến thể…"></select>
				</div>
			</div>
			<div class="receipt-filter-bar row g-2 align-items-end mb-3">
				<div class="col-6 col-md-4 col-lg-3">
					<label class="form-label small" for="filter-color">Màu</label>
					<select id="filter-color" class="form-select form-select-sm"><option value="">— Tất cả —</option></select>
				</div>
				<div class="col-6 col-md-4 col-lg-3">
					<label class="form-label small" for="filter-size">Size</label>
					<select id="filter-size" class="form-select form-select-sm"><option value="">— Tất cả —</option></select>
				</div>
			</div>

			<div id="rc-product-spotlight" class="rc-product-spotlight" hidden></div>

			<div id="recent-variants-wrap" class="mb-3" hidden>
				<h3 class="rc-subsection-title">Vừa nhập gần đây</h3>
				<div id="recent-variants-list" class="recent-variants-list"></div>
			</div>

			<div id="variant-picker" class="table-responsive adm-table-wrap">
				<p id="variant-picker-summary" class="variant-picker-meta small text-muted mb-2">Đang tải…</p>
				<table class="table table-sm admin-table mb-0">
					<thead>
						<tr>
							<th>SKU</th>
							<th>Sản phẩm</th>
							<th>Màu</th>
							<th>Size</th>
							<th class="text-end">Tồn hiện tại</th>
							<th class="text-end">Giá vốn</th>
							<th>SL nhập</th>
							<th class="text-end">Tạm tính</th>
							<th></th>
						</tr>
					</thead>
					<tbody id="variant-picker-body"></tbody>
				</table>
				<div id="variant-picker-pagination" class="d-none d-flex align-items-center gap-2 mt-2" aria-hidden="true">
					<button type="button" class="btn btn-sm btn-outline-secondary" id="picker-prev">Trước</button>
					<span class="small text-muted" id="picker-page-label">1/1</span>
					<button type="button" class="btn btn-sm btn-outline-secondary" id="picker-next">Sau</button>
				</div>
			</div>
		</div>
	</div>

	<div class="admin-card rc-section mb-3">
		<div class="admin-card-body">
			<h2 class="rc-section-title">Danh sách sản phẩm nhập</h2>
			<p class="small text-muted">Giá vốn lấy từ sản phẩm (hợp đồng NCC) — không chỉnh trên phiếu nhập.</p>
			<div class="table-responsive adm-table-wrap">
				<table class="table admin-table mb-0" id="receipt-lines">
					<thead>
						<tr>
							<th>Sản phẩm / Biến thể</th>
							<th style="width:7rem">SL nhập</th>
							<th style="width:9rem" class="text-end">Giá vốn</th>
							<th class="text-end" style="width:8rem">Thành tiền</th>
							<th style="width:3rem"></th>
						</tr>
					</thead>
					<tbody id="receipt-lines-body"></tbody>
					<tfoot>
						<tr class="rc-totals-row">
							<td class="text-muted small"><span id="receipt-line-count">0</span> loại · SL <span id="receipt-total-qty">0</span></td>
							<td colspan="2" class="text-muted small text-end">Tổng tiền nhập</td>
							<td class="text-end fw-semibold"><span id="receipt-total">0</span> ₫</td>
							<td></td>
						</tr>
					</tfoot>
				</table>
			</div>
		</div>
	</div>

	<div id="rc-margin-confirm-fields" class="d-none" aria-hidden="true"></div>

	<div class="d-flex flex-wrap align-items-center gap-2 mb-4 {{ $embed ? 'rc-form-actions rc-form-actions--embed' : '' }}">
		@if ($embed)
			<button class="btn btn-primary" type="submit">{{ $isEdit ? 'Lưu phiếu nháp' : 'Xác nhận nhập kho' }}</button>
			<button type="button" class="btn btn-outline-secondary" id="rc-embed-close">Đóng</button>
		@else
			<button class="btn btn-primary btn-lg px-4" type="submit">{{ $isEdit ? 'Lưu phiếu nháp' : 'Xác nhận nhập kho' }}</button>
			<a class="btn btn-outline-secondary btn-lg" href="{{ $receiptBase }}">Quay lại</a>
		@endif
	</div>
</form>

	<div class="modal fade" id="rcConfirmReceiptModal" tabindex="-1" aria-labelledby="rcConfirmReceiptTitle" aria-hidden="true">
		<div class="modal-dialog modal-dialog-centered">
			<div class="modal-content">
				<div class="modal-header">
					<h2 class="modal-title h5" id="rcConfirmReceiptTitle">Xác nhận nhập kho</h2>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
				</div>
				<div class="modal-body" id="rc-confirm-receipt-body"></div>
				<div class="modal-footer">
					<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Quay lại</button>
					<button type="button" class="btn btn-primary" id="rc-confirm-receipt-go">Xác nhận nhập kho</button>
				</div>
			</div>
		</div>
	</div>

	<div class="modal fade" id="rcMarginWarningModal" tabindex="-1" aria-labelledby="rcMarginWarningTitle" aria-hidden="true">
		<div class="modal-dialog modal-dialog-centered">
			<div class="modal-content border-warning">
				<div class="modal-header bg-warning-subtle">
					<h2 class="modal-title h5 text-warning-emphasis" id="rcMarginWarningTitle">Cảnh báo giá nhập cao hơn giá bán</h2>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
				</div>
				<div class="modal-body">
					<div id="rc-margin-warning-list" class="rc-margin-warning-list"></div>
					<p class="small text-muted mb-0 mt-2">Hệ thống sẽ kiểm tra lại khi lưu phiếu. Giá bán hiện tại không bị thay đổi.</p>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Quay lại chỉnh sửa</button>
					<button type="button" class="btn btn-warning" id="rc-margin-confirm-btn">Vẫn xác nhận nhập kho</button>
				</div>
			</div>
		</div>
	</div>

@if ($embed)
@push('scripts')
<script>
window.STOCK_RECEIPT_FORM = {
	embed: true,
	initialLines: @json($initialLines ?? []),
	urls: {
		search_variants: @json($receiptBase.'/search_variants'),
		filter_products: @json($receiptBase.'/filter_products'),
		filter_options: @json($receiptBase.'/filter_options'),
		recent_variants: @json($receiptBase.'/recent_variants'),
		preview_margin: @json($receiptBase.'/preview_margin'),
	}
};
</script>
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
<script src="{{ url('assets/admin/js/stock-receipt-form.js') }}?v=13"></script>
@endpush
@else
<script>
window.STOCK_RECEIPT_FORM = {
	initialLines: @json($initialLines ?? []),
	urls: {
		search_variants: @json($receiptBase.'/search_variants'),
		filter_products: @json($receiptBase.'/filter_products'),
		filter_options: @json($receiptBase.'/filter_options'),
		recent_variants: @json($receiptBase.'/recent_variants'),
		preview_margin: @json($receiptBase.'/preview_margin'),
	}
};
</script>
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
<script src="{{ url('assets/admin/js/stock-receipt-form.js') }}?v=13"></script>
@endif
@endsection