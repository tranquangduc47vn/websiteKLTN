(function () {
	'use strict';

	function parseDigits(value) {
		return parseInt(String(value || '').replace(/\D/g, ''), 10) || 0;
	}

	function formatMoney(value) {
		var digits = String(value || '').replace(/\D/g, '');
		return digits ? Number(digits).toLocaleString('en-US') : '';
	}

	function fmtVnd(n) {
		return new Intl.NumberFormat('vi-VN').format(Math.round(n)) + ' ₫';
	}

	function bindMoneyInput(input) {
		if (!input || input.getAttribute('data-money-input') === '1') {
			return;
		}
		input.setAttribute('data-money-input', '1');
		input.setAttribute('data-non-negative', '1');
		input.setAttribute('data-non-negative-min', '0');
		if (typeof window.adminBindNonNegativeInput === 'function') {
			window.adminBindNonNegativeInput(input);
		}
		input.addEventListener('input', function () {
			var pos = input.selectionStart;
			var before = input.value.length;
			input.value = formatMoney(input.value);
			var after = input.value.length;
			if (pos !== null) {
				input.setSelectionRange(Math.max(0, pos + (after - before)), Math.max(0, pos + (after - before)));
			}
		});
		input.addEventListener('keydown', function (e) {
			if (e.key === '-' || e.key === 'Minus') {
				e.preventDefault();
			}
		});
	}

	function collectMarginWarnings(form) {
		var priceInput = form.querySelector('#price');
		if (!priceInput) {
			return [];
		}
		var listPrice = parseDigits(priceInput.value);
		var discountInput = form.querySelector('#discount');
		var pct = discountInput ? Math.min(100, parseDigits(discountInput.value)) : 0;
		var mult = Math.max(0, 1 - pct / 100);
		var warnings = [];

		form.querySelectorAll('tr[data-variant-row]').forEach(function (row) {
			var costInput = row.querySelector('input[name*="[cost_price]"]');
			var saleInput = row.querySelector('input[name*="[sale_price]"]');
			if (!costInput) {
				return;
			}
			var cost = parseDigits(costInput.value);
			if (cost <= 0) {
				return;
			}
			var ownList = saleInput ? parseDigits(saleInput.value) : 0;
			var base = ownList > 0 ? ownList : listPrice;
			if (base <= 0) {
				return;
			}
			var finalSale = Math.max(0, Math.round(base * mult));
			if (finalSale < cost) {
				var sku = row.getAttribute('data-sku') || '—';
				warnings.push({
					sku: sku,
					cost: cost,
					finalSale: finalSale,
					diff: cost - finalSale
				});
			}
		});

		return warnings;
	}

	function showLossModal(form, warnings, onConfirm) {
		var modalEl = document.getElementById('admLossPriceModal');
		var bodyEl = document.getElementById('admLossPriceModalBody');
		var confirmBtn = document.getElementById('admLossPriceConfirmBtn');
		if (!modalEl || !bodyEl || !confirmBtn || typeof bootstrap === 'undefined') {
			var lines = warnings.map(function (w) {
				return w.sku + ': bán ' + fmtVnd(w.finalSale) + ' < vốn ' + fmtVnd(w.cost);
			});
			if (window.confirm('Giá bán thấp hơn giá vốn:\n\n' + lines.join('\n') + '\n\nVẫn lưu?')) {
				onConfirm();
			}
			return;
		}

		bodyEl.innerHTML = warnings.map(function (w) {
			return '<tr><td><code>' + w.sku + '</code></td>' +
				'<td class="text-end">' + fmtVnd(w.cost) + '</td>' +
				'<td class="text-end text-danger">' + fmtVnd(w.finalSale) + '</td>' +
				'<td class="text-end text-danger">−' + fmtVnd(w.diff) + '</td></tr>';
		}).join('');

		var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
		var handler = function () {
			confirmBtn.removeEventListener('click', handler);
			modal.hide();
			onConfirm();
		};
		confirmBtn.addEventListener('click', handler);
		modal.show();
	}

	function initDiscountField(form) {
		var priceInput = form.querySelector('#price');
		var discountInput = form.querySelector('#discount');
		var preview = form.querySelector('[data-discount-preview]');

		if (!priceInput || !discountInput) {
			return;
		}

		function updatePreview() {
			if (!preview) {
				return;
			}
			var price = parseDigits(priceInput.value);
			var pct = parseDigits(discountInput.value);
			if (!price || !pct) {
				preview.textContent = '';
				return;
			}
			pct = Math.min(100, pct);
			var off = Math.round(price * pct / 100);
			var finalPrice = Math.max(0, price - off);
			preview.textContent = 'Giá sau giảm: ' + finalPrice.toLocaleString('en-US') + ' ₫ (giảm ' + pct + '%, tương đương ' + off.toLocaleString('en-US') + ' ₫)';
		}

		discountInput.addEventListener('input', function () {
			var digits = discountInput.value.replace(/\D/g, '');
			if (digits === '') {
				discountInput.value = '';
			} else {
				discountInput.value = String(Math.min(100, parseInt(digits, 10)));
			}
			updatePreview();
		});

		priceInput.addEventListener('input', updatePreview);
		updatePreview();
	}

	function initProductPriceForm(form) {
		if (!form || form.getAttribute('data-product-price-init') === '1') {
			return;
		}
		form.setAttribute('data-product-price-init', '1');
		bindMoneyInput(form.querySelector('#price'));
		initDiscountField(form);

		function resetLossConfirm() {
			var confirmField = form.querySelector('#loss_price_confirm');
			if (confirmField) {
				confirmField.value = '';
			}
		}
		form.querySelectorAll('#price, #discount, input[name*="[cost_price]"], input[name*="[sale_price]"]').forEach(function (el) {
			el.addEventListener('input', resetLossConfirm);
		});

		form.addEventListener('submit', function (e) {
			var priceInput = form.querySelector('#price');
			if (priceInput) {
				var price = parseDigits(priceInput.value);
				if (price < 0) {
					e.preventDefault();
					alert('Giá sản phẩm không được âm.');
					priceInput.focus();
					return;
				}
			}

			var confirmField = form.querySelector('#loss_price_confirm');
			if (confirmField && confirmField.value === '1') {
				return;
			}

			var warnings = collectMarginWarnings(form);
			if (warnings.length === 0) {
				return;
			}

			e.preventDefault();

			showLossModal(form, warnings, function () {
				if (confirmField) {
					confirmField.value = '1';
				}
				form.requestSubmit();
			});
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		document.querySelectorAll('form.admin-form, form.admin-product-form, form[data-product-price-form]').forEach(initProductPriceForm);
	});
})();