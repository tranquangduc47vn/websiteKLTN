<div class="modal fade" id="admSuccessModal" tabindex="-1" aria-labelledby="admSuccessTitle" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered">
		<div class="modal-content border-0 shadow">
			<div class="modal-header border-0 pb-0">
				<h2 class="modal-title h5 text-success" id="admSuccessTitle"><i class="fa-solid fa-circle-check me-2" aria-hidden="true"></i>Thành công</h2>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
			</div>
			<div class="modal-body pt-2" data-adm-success-text></div>
			<div class="modal-footer border-0 pt-0">
				<button type="button" class="btn btn-success" data-adm-success-ok data-bs-dismiss="modal">Đóng</button>
			</div>
		</div>
	</div>
</div>

<div class="modal fade" id="admConfirmModal" tabindex="-1" aria-labelledby="admConfirmTitle" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered">
		<div class="modal-content">
			<div class="modal-header">
				<h2 class="modal-title h5" id="admConfirmTitle">Xác nhận</h2>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
			</div>
			<div class="modal-body" data-adm-confirm-text>Bạn có chắc chắn?</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
				<button type="button" class="btn btn-danger" data-adm-confirm-yes>Đồng ý</button>
			</div>
		</div>
	</div>
</div>
