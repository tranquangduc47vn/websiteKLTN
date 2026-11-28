<div class="modal fade" id="admLossPriceModal" tabindex="-1" aria-labelledby="admLossPriceModalLabel" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered modal-lg">
		<div class="modal-content border-warning">
			<div class="modal-header bg-warning-subtle">
				<h5 class="modal-title text-warning-emphasis" id="admLossPriceModalLabel">
					<i class="fa-solid fa-triangle-exclamation me-1" aria-hidden="true"></i> Cảnh báo bán dưới giá vốn
				</h5>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
			</div>
			<div class="modal-body">
				<p class="mb-2">Giá bán sau giảm <strong>thấp hơn giá vốn</strong> tại các biến thể sau. Bạn có chắc vẫn muốn lưu?</p>
				<div class="table-responsive">
					<table class="table table-sm table-bordered mb-2">
						<thead class="table-light">
							<tr>
								<th>SKU</th>
								<th class="text-end">Giá vốn</th>
								<th class="text-end">Giá bán (sau giảm)</th>
								<th class="text-end">Chênh lệch</th>
							</tr>
						</thead>
						<tbody id="admLossPriceModalBody"></tbody>
					</table>
				</div>
				<p class="small text-muted mb-0">Kiểm tra lại giá bán chung, % giảm hoặc giá vốn trước khi tiếp tục.</p>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Quay lại chỉnh giá</button>
				<button type="button" class="btn btn-warning" id="admLossPriceConfirmBtn">Vẫn lưu (chấp nhận lỗ)</button>
			</div>
		</div>
	</div>
</div>