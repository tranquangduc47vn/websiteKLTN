@extends('layouts.admin.app')

@section('content')
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ url('admin') }}">Trang chủ</a></li>
		<li class="breadcrumb-item active">Phiếu nhập</li>
	</ol>
</nav>
<div class="admin-page-header d-flex flex-wrap justify-content-between align-items-start gap-2">
	<div>
		<h1 class="admin-page-title">Phiếu nhập kho</h1>
		<p class="admin-page-subtitle">Phiếu nhập từ nhà cung cấp.</p>
	</div>
	@if ($canReceipt)
		<button type="button" class="btn btn-primary" id="rc-open-create-modal" data-bs-toggle="modal" data-bs-target="#rcCreateReceiptModal">
			<i class="fa-solid fa-plus" aria-hidden="true"></i> Nhập kho
		</button>
	@endif
</div>

@if ($canReceipt)
<link href="{{ url('assets/admin/css/stock-receipt-form.css') }}?v=5" rel="stylesheet">
<div class="modal fade" id="rcCreateReceiptModal" tabindex="-1" aria-labelledby="rcCreateReceiptModalTitle" aria-hidden="true" data-bs-backdrop="static">
	<div class="modal-dialog modal-dialog-centered rc-create-receipt-dialog">
		<div class="modal-content rc-create-receipt-modal shadow">
			<div class="modal-header rc-create-receipt-modal__head border-bottom-0">
				<div>
					<p class="rc-create-receipt-modal__eyebrow mb-0">Phiếu nhập kho</p>
					<h2 class="modal-title h5 mb-0" id="rcCreateReceiptModalTitle">Tạo phiếu nhập mới</h2>
				</div>
				<span class="badge bg-warning-subtle text-warning-emphasis d-none small me-2" id="rcCreateReceiptDirtyBadge">Đang nhập…</span>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng" id="rcCreateReceiptModalClose"></button>
			</div>
			<div class="modal-body p-0">
				<iframe id="rcCreateReceiptFrame" class="rc-create-receipt-frame" title="Form nhập kho" src="about:blank"></iframe>
			</div>
		</div>
	</div>
</div>
@endif

<form class="admin-card mb-3" method="get" action="{{ url('admin/receipts') }}">
	<div class="admin-card-body">
		<div class="row g-2 align-items-end">
			<div class="col-md-3">
				<label class="form-label" for="rc-status">Trạng thái</label>
				<select name="status" id="rc-status" class="form-select">
					<option value="">— Tất cả —</option>
					<option value="draft" @selected($filterStatus === 'draft')>Nháp</option>
					<option value="confirmed" @selected($filterStatus === 'confirmed')>Đã nhập</option>
					<option value="cancelled" @selected($filterStatus === 'cancelled')>Đã hủy</option>
				</select>
			</div>
			<div class="col-md-4">
				<label class="form-label" for="rc-code">Mã phiếu</label>
				<input type="search" name="code" id="rc-code" class="form-control" value="{{ $filterCode }}">
			</div>
			<div class="col-md-2"><button class="btn btn-primary" type="submit">Lọc</button></div>
		</div>
	</div>
</form>
<div class="admin-card">
	<div class="table-responsive adm-table-wrap">
		<table class="table admin-table table-hover mb-0">
			<thead><tr><th>Mã</th><th>Nhà cung cấp</th><th>SL</th><th>Tiền</th><th>Trạng thái</th><th></th></tr></thead>
			<tbody>
				@forelse ($list as $row)
					@php
						$tone = match ((string) $row->status) {
							'confirmed' => 'admin-status-3',
							'cancelled' => 'admin-status-4',
							default => 'admin-status-0',
						};
						$label = match ((string) $row->status) {
							'confirmed' => 'Đã nhập',
							'cancelled' => 'Đã hủy',
							default => 'Nháp',
						};
					@endphp
					<tr>
						<td><code>{{ $row->receipt_code }}</code></td>
						<td>{{ $row->supplier_name ?: '—' }}</td>
						<td>{{ (int) $row->total_qty }}</td>
						<td class="adm-price">{{ number_format((float) ($row->lines_total ?? $row->total_amount), 0, ',', '.') }}</td>
						<td><span class="admin-status-badge {{ $tone }}">{{ $label }}</span></td>
						<td><a class="btn btn-sm btn-outline-primary" href="{{ url('admin/stock-receipts/view/'.$row->id) }}">Xem</a></td>
					</tr>
				@empty
					<tr><td colspan="6" class="admin-empty">Không có phiếu.</td></tr>
				@endforelse
			</tbody>
		</table>
	</div>
</div>
@endsection

@if ($canReceipt)
@section('scripts')
<script>
(function () {
	const modal = document.getElementById('rcCreateReceiptModal');
	const frame = document.getElementById('rcCreateReceiptFrame');
	const dirtyBadge = document.getElementById('rcCreateReceiptDirtyBadge');
	if (!modal || !frame) return;
	const addUrl = @json(url('admin/stock-receipts/add?embed=1'));
	let embedDirty = false;
	let forceClose = false;

	function setDirtyUI(dirty) {
		embedDirty = !!dirty;
		if (dirtyBadge) {
			dirtyBadge.classList.toggle('d-none', !embedDirty);
		}
	}

	function closeModal() {
		const inst = window.bootstrap && bootstrap.Modal.getInstance(modal);
		if (inst) {
			forceClose = true;
			inst.hide();
		}
	}

	function confirmCloseIfNeeded(onYes) {
		if (!embedDirty) {
			onYes();
			return;
		}
		const msg = 'Bạn đang nhập phiếu nhập kho. Dữ liệu chưa xác nhận sẽ không ghi vào hệ thống. '
			+ 'Bản nháp vẫn được giữ trên trình duyệt này để mở lại sau. Vẫn đóng?';
		if (typeof window.admConfirm === 'function') {
			window.admConfirm(msg, onYes);
		} else if (window.confirm(msg)) {
			onYes();
		}
	}

	modal.addEventListener('show.bs.modal', function () {
		forceClose = false;
		setDirtyUI(false);
		frame.src = addUrl + '&_=' + Date.now();
	});

	modal.addEventListener('hide.bs.modal', function (e) {
		if (forceClose || !embedDirty) {
			return;
		}
		e.preventDefault();
		confirmCloseIfNeeded(closeModal);
	});

	modal.addEventListener('hidden.bs.modal', function () {
		forceClose = false;
		setDirtyUI(false);
		frame.src = 'about:blank';
		window.location.reload();
	});

	window.addEventListener('message', function (ev) {
		if (ev.origin !== window.location.origin || !ev.data) return;
		if (ev.data.type === 'stock-receipt-embed-dirty') {
			setDirtyUI(!!ev.data.dirty);
		}
		if (ev.data.type === 'stock-receipt-embed-request-close') {
			confirmCloseIfNeeded(closeModal);
		}
	});
})();
</script>
@endsection
@endif
