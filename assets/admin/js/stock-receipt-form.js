(function () {
	'use strict';

	var cfg = window.STOCK_RECEIPT_FORM || {};
	var urls = cfg.urls || {};
	var embedMode = !!cfg.embed;
	var DRAFT_KEY = 'webshop.stock_receipt.embed_draft';
	var draftSaveTimer = null;
	var pendingDraft = null;
	var state = {
		page: 1,
		pages: 1,
		total: 0,
		loading: false,
		lines: {},
		variantSearchQ: '',
	};

	var els = {};

	function $(id) {
		return document.getElementById(id);
	}

	function escHtml(str) {
		return String(str == null ? '' : str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function formatMoney(n) {
		return (Number(n) || 0).toLocaleString('vi-VN');
	}

	function debounce(fn, ms) {
		var t;
		return function () {
			var args = arguments;
			var ctx = this;
			clearTimeout(t);
			t = setTimeout(function () {
				fn.apply(ctx, args);
			}, ms);
		};
	}

	function isFormDirty() {
		var noteEl = $('rc-note');
		if (noteEl && String(noteEl.value || '').trim() !== '') {
			return true;
		}
		if (els.supplier && String(els.supplier.value || '').trim() !== '') {
			return true;
		}
		return Object.keys(state.lines).length > 0;
	}

	function notifyParentDirty() {
		if (!embedMode) {
			return;
		}
		try {
			window.parent.postMessage({
				type: 'stock-receipt-embed-dirty',
				dirty: isFormDirty(),
			}, window.location.origin);
		} catch (err) { /* noop */ }
	}

	function clearDraft() {
		try {
			sessionStorage.removeItem(DRAFT_KEY);
		} catch (e) { /* noop */ }
		notifyParentDirty();
	}

	function saveDraft() {
		if (!embedMode) {
			return;
		}
		if (!isFormDirty()) {
			clearDraft();
			return;
		}
		var noteEl = $('rc-note');
		var payload = {
			note: noteEl ? String(noteEl.value || '') : '',
			supplier_id: els.supplier ? String(els.supplier.value || '') : '',
			lines: state.lines,
			saved_at: Date.now(),
		};
		try {
			sessionStorage.setItem(DRAFT_KEY, JSON.stringify(payload));
		} catch (e) { /* noop */ }
		notifyParentDirty();
	}

	function scheduleDraftSave() {
		if (!embedMode) {
			return;
		}
		clearTimeout(draftSaveTimer);
		draftSaveTimer = setTimeout(saveDraft, 350);
		notifyParentDirty();
	}

	function readDraft() {
		try {
			var raw = sessionStorage.getItem(DRAFT_KEY);
			if (!raw) {
				return null;
			}
			var data = JSON.parse(raw);
			if (!data || typeof data !== 'object') {
				return null;
			}
			if (Date.now() - (Number(data.saved_at) || 0) > 86400000) {
				clearDraft();
				return null;
			}
			return data;
		} catch (e) {
			return null;
		}
	}

	function applyDraft(data) {
		if (!data) {
			return;
		}
		var noteEl = $('rc-note');
		if (noteEl && data.note) {
			noteEl.value = data.note;
		}
		if (els.supplier && data.supplier_id) {
			els.supplier.value = data.supplier_id;
		}
		state.lines = {};
		if (data.lines && typeof data.lines === 'object') {
			Object.keys(data.lines).forEach(function (id) {
				state.lines[id] = data.lines[id];
			});
		}
		renderReceiptLines();
		scheduleDraftSave();
	}

	function peekDraftOnLoad() {
		if (!embedMode) {
			return;
		}
		pendingDraft = readDraft();
		if (!pendingDraft) {
			return;
		}
		if (Object.keys(state.lines).length > 0) {
			return;
		}
		var banner = $('rc-draft-restore-banner');
		var text = $('rc-draft-restore-text');
		if (!banner) {
			applyDraft(pendingDraft);
			return;
		}
		var when = pendingDraft.saved_at
			? new Date(pendingDraft.saved_at).toLocaleString('vi-VN')
			: '';
		if (text && when) {
			text.textContent = 'Có bản nhập kho đang dở (' + when + ').';
		}
		banner.classList.remove('d-none');
	}

	function bindDraftBanner() {
		var resume = $('rc-draft-resume');
		var discard = $('rc-draft-discard');
		var banner = $('rc-draft-restore-banner');
		if (resume) {
			resume.addEventListener('click', function () {
				applyDraft(pendingDraft || readDraft());
				if (banner) {
					banner.classList.add('d-none');
				}
			});
		}
		if (discard) {
			discard.addEventListener('click', function () {
				clearDraft();
				pendingDraft = null;
				if (banner) {
					banner.classList.add('d-none');
				}
			});
		}
	}

	function requestEmbedClose() {
		if (!embedMode) {
			return;
		}
		try {
			window.parent.postMessage({ type: 'stock-receipt-embed-request-close' }, window.location.origin);
		} catch (err) { /* noop */ }
	}

	function currentFilters() {
		var productId = els.productTom ? (els.productTom.getValue() || '') : ((els.product && els.product.value) || '');
		return {
			catalog_id: els.catalog.value || '',
			product_id: productId,
			color: els.color.value || '',
			size: els.size.value || '',
			q: productId ? '' : (state.variantSearchQ || ''),
		};
	}

	function buildQuery(params) {
		var parts = [];
		Object.keys(params).forEach(function (key) {
			var val = params[key];
			if (val !== '' && val != null) {
				parts.push(encodeURIComponent(key) + '=' + encodeURIComponent(val));
			}
		});
		return parts.join('&');
	}

	function fetchJson(url) {
		return fetch(url, {
			headers: { 'X-Requested-With': 'XMLHttpRequest' },
			credentials: 'same-origin',
		}).then(function (res) {
			if (!res.ok) {
				throw new Error('HTTP ' + res.status);
			}
			return res.json();
		});
	}

	function pickerSubtotal(qty, cost) {
		return (parseFloat(qty) || 0) * (parseFloat(cost) || 0);
	}

	function requireSupplierSelected(focus) {
		if (!els.supplier) {
			return true;
		}
		var val = parseInt(els.supplier.value, 10);
		if (val > 0) {
			return true;
		}
		alert('Vui lòng chọn nhà cung cấp trước khi thêm sản phẩm vào phiếu nhập.');
		if (focus !== false) {
			els.supplier.focus();
		}
		return false;
	}

	function pickerRowCost(row) {
		var costEl = row.querySelector('.rc-picker-cost');
		if (!costEl) {
			return 0;
		}
		return parseFloat(costEl.getAttribute('data-cost') || '0') || 0;
	}

	function updatePickerRowSubtotal(row) {
		var qtyInput = row.querySelector('.picker-qty');
		var subtotalEl = row.querySelector('.picker-subtotal');
		if (!subtotalEl) return;
		subtotalEl.textContent = formatMoney(pickerSubtotal(qtyInput.value, pickerRowCost(row))) + ' ₫';
	}

	function stockCell(item) {
		var cls = 'text-' + (item.stock_class || 'secondary');
		var warn = item.stock <= 0
			? ' <span class="badge bg-danger ms-1 stock-badge-out" title="Tồn kho = 0">!</span>'
			: '';
		return '<span class="' + cls + '">' + formatMoney(item.stock) + '</span>' + warn;
	}

	function renderPickerRows(items) {
		window.__pickerItems = window.__pickerItems || {};
		if (!items.length) {
			els.pickerBody.innerHTML = '<tr class="picker-empty"><td colspan="9" class="text-center text-muted py-4">Không tìm thấy biến thể phù hợp.</td></tr>';
			renderProductSpotlight([]);
			return;
		}

		items.forEach(function (item) {
			window.__pickerItems[item.id] = item;
		});

		renderProductSpotlight(items);

		els.pickerBody.innerHTML = items.map(function (item) {
			var cost = parseFloat(item.cost_price) || 0;
			var qty = 1;
			var sub = pickerSubtotal(qty, cost);
			var costCell = cost > 0
				? '<span class="rc-picker-cost text-nowrap" data-cost="' + cost + '">' + formatMoney(cost) + ' ₫</span>'
				: '<span class="text-danger small">Chưa có giá vốn</span>';
			var inReceipt = !!state.lines[item.id];
			var btnClass = inReceipt ? 'btn-outline-secondary' : 'btn-outline-primary';
			var btnLabel = inReceipt ? 'Đã thêm' : 'Thêm';
			var btnDisabled = inReceipt ? ' disabled' : '';
			return '<tr data-variant-id="' + item.id + '">' +
				'<td><code class="small">' + escHtml(item.sku) + '</code></td>' +
				'<td>' + escHtml(item.product_name) + '</td>' +
				'<td>' + escHtml(item.color || '—') + '</td>' +
				'<td>' + escHtml(item.size || '—') + '</td>' +
				'<td class="text-end">' + stockCell(item) + '</td>' +
				'<td class="text-end">' + costCell + '</td>' +
				'<td><input type="number" class="form-control form-control-sm picker-qty" min="1" max="999999" value="1" data-validate="skip"></td>' +
				'<td class="text-end picker-subtotal small">' + formatMoney(sub) + ' ₫</td>' +
				'<td><button type="button" class="btn btn-sm ' + btnClass + ' btn-picker-add"' + btnDisabled + '>' + btnLabel + '</button></td>' +
				'</tr>';
		}).join('');

		els.pickerBody.querySelectorAll('tr[data-variant-id]').forEach(bindPickerRowInputs);
	}

	function bindQtyCostInput(input) {
		if (!input || typeof window.adminBindNonNegativeInput !== 'function') {
			return;
		}
		window.adminBindNonNegativeInput(input);
	}

	function bindPickerRowInputs(row) {
		row.querySelectorAll('.picker-qty').forEach(function (input) {
			bindQtyCostInput(input);
			input.addEventListener('input', function () {
				updatePickerRowSubtotal(row);
			});
		});
	}

	function setPickerPaginationVisible(visible) {
		if (!els.pagination) {
			return;
		}
		els.pagination.classList.toggle('d-none', !visible);
		els.pagination.setAttribute('aria-hidden', visible ? 'false' : 'true');
	}

	function updatePickerMeta() {
		if (state.total === 0) {
			els.summary.textContent = 'Không có biến thể nào khớp bộ lọc.';
		} else {
			els.summary.textContent = 'Tìm thấy ' + formatMoney(state.total) + ' biến thể · trang ' + state.page + '/' + state.pages;
		}
		var showPager = state.total > 0 && state.pages > 1;
		setPickerPaginationVisible(showPager);
		els.pageLabel.textContent = state.page + '/' + state.pages;
		els.prev.disabled = state.page <= 1 || state.loading;
		els.next.disabled = state.page >= state.pages || state.loading;
	}

	function loadVariants(page) {
		if (state.loading) return;
		state.loading = true;
		state.page = page || 1;
		var params = currentFilters();
		params.page = state.page;
		params.per_page = 25;

		els.summary.textContent = 'Đang tải…';
		fetchJson(urls.search_variants + '?' + buildQuery(params))
			.then(function (data) {
				if (!data.ok) throw new Error(data.message || 'Lỗi tìm kiếm');
				state.total = data.total || 0;
				state.pages = data.pages || 1;
				renderPickerRows(data.items || []);
				updatePickerMeta();
			})
			.catch(function () {
				state.total = 0;
				state.pages = 1;
				els.pickerBody.innerHTML = '<tr><td colspan="9" class="text-center text-danger py-4">Không tải được danh sách biến thể.</td></tr>';
				els.summary.textContent = 'Lỗi tải dữ liệu.';
				setPickerPaginationVisible(false);
			})
			.finally(function () {
				state.loading = false;
				updatePickerMeta();
			});
	}

	function refreshPickerAddButtons() {
		els.pickerBody.querySelectorAll('tr[data-variant-id]').forEach(function (row) {
			var id = parseInt(row.getAttribute('data-variant-id'), 10);
			var btn = row.querySelector('.btn-picker-add');
			if (!btn) {
				return;
			}
			if (state.lines[id]) {
				btn.disabled = true;
				btn.textContent = 'Đã thêm';
				btn.classList.remove('btn-outline-primary');
				btn.classList.add('btn-outline-secondary');
			} else {
				btn.disabled = false;
				btn.textContent = 'Thêm';
				btn.classList.remove('btn-outline-secondary');
				btn.classList.add('btn-outline-primary');
			}
		});
	}

	function recalcRow(row) {
		var id = parseInt(row.getAttribute('data-variant-id'), 10);
		var line = state.lines[id];
		var qty = parseFloat(row.querySelector('.line-qty').value) || 0;
		var cost = line ? (line.unit_cost || 0) : 0;
		row.querySelector('.line-subtotal').textContent = formatMoney(qty * cost) + ' ₫';
	}

	function syncReceiptLinesFromDom() {
		if (!els.linesBody) {
			return;
		}
		els.linesBody.querySelectorAll('.receipt-line').forEach(function (row) {
			var id = parseInt(row.getAttribute('data-variant-id'), 10);
			if (!id || !state.lines[id]) {
				return;
			}
			var qtyInput = row.querySelector('.line-qty');
			if (qtyInput) {
				var qty = parseInt(qtyInput.value, 10);
				state.lines[id].qty = isNaN(qty) || qty < 1 ? 1 : qty;
			}
		});
	}

	function recalcTotal() {
		var total = 0;
		var qtySum = 0;
		Object.keys(state.lines).forEach(function (id) {
			var line = state.lines[id];
			qtySum += line.qty || 0;
			total += (line.qty || 0) * (line.unit_cost || 0);
		});
		els.total.textContent = formatMoney(total);
		els.lineCount.textContent = Object.keys(state.lines).length + ' dòng';
		if (els.totalQty) {
			els.totalQty.textContent = formatMoney(qtySum);
		}
		scheduleDraftSave();
	}

	function variantLineTitle(line) {
		var parts = [line.product_name];
		if (line.color || line.size) {
			parts.push([(line.color || '—'), (line.size || '—')].join(' – '));
		}
		return parts.join(' · ');
	}

	function renderProductSpotlight(items) {
		if (!els.spotlight) {
			return;
		}
		if (!items || !items.length) {
			els.spotlight.hidden = true;
			els.spotlight.innerHTML = '';
			return;
		}
		var first = items[0];
		var pid = first.product_id;
		var sameProduct = items.every(function (item) {
			return item.product_id === pid;
		});
		if (!sameProduct || !els.product || !els.productTom.getValue()) {
			els.spotlight.hidden = true;
			els.spotlight.innerHTML = '';
			return;
		}
		var statusClass = 'bg-success';
		els.spotlight.hidden = false;
		els.spotlight.innerHTML =
			'<div class="rc-product-spotlight__inner">' +
				'<div class="rc-product-spotlight__main">' +
					'<strong class="rc-product-spotlight__name">' + escHtml(first.product_name) + '</strong>' +
					'<span class="text-muted small ms-2"><code>' + escHtml(first.sku.split('-').slice(0, 1).join('-') || first.sku) + '</code></span>' +
				'</div>' +
				'<span class="badge ' + statusClass + '">Đang kinh doanh</span>' +
			'</div>';
	}

	function renderReceiptLines() {
		var ids = Object.keys(state.lines);
		if (!ids.length) {
			els.linesBody.innerHTML = '<tr class="receipt-empty" id="receipt-empty-row"><td colspan="5" class="text-center text-muted py-4">Chưa có dòng nhập. Chọn biến thể phía trên.</td></tr>';
			recalcTotal();
			return;
		}

		els.linesBody.innerHTML = ids.map(function (id) {
			var line = state.lines[id];
			var sub = (line.qty || 0) * (line.unit_cost || 0);
			var basis = line.unit_cost_basis != null ? line.unit_cost_basis : line.unit_cost;
			return '<tr class="receipt-line" data-variant-id="' + id + '">' +
				'<td><div class="fw-medium">' + escHtml(variantLineTitle(line)) + '</div><code class="small text-muted">' + escHtml(line.sku) + '</code></td>' +
				'<td><input type="number" name="qty[]" class="form-control form-control-sm line-qty" min="1" max="999999" value="' + line.qty + '" required></td>' +
				'<td class="text-end text-nowrap">' + formatMoney(line.unit_cost || 0) + ' ₫' +
					'<input type="hidden" name="unit_cost[]" value="' + (line.unit_cost || 0) + '">' +
					'<input type="hidden" name="unit_cost_basis[]" value="' + basis + '">' +
				'</td>' +
				'<td class="line-subtotal text-end">' + formatMoney(sub) + ' ₫</td>' +
				'<td class="text-end">' +
					'<input type="hidden" name="variant_id[]" value="' + id + '">' +
					'<button type="button" class="btn btn-sm btn-outline-danger btn-remove-line" title="Xóa" aria-label="Xóa">&times;</button>' +
				'</td>' +
				'</tr>';
		}).join('');

		els.linesBody.querySelectorAll('.receipt-line').forEach(bindReceiptRow);
		recalcTotal();
	}

	function bindReceiptRow(row) {
		var id = parseInt(row.getAttribute('data-variant-id'), 10);
		var qtyInput = row.querySelector('.line-qty');
		bindQtyCostInput(qtyInput);
		qtyInput.addEventListener('input', function () {
			var parsed = parseInt(this.value, 10);
			if (isNaN(parsed) || parsed < 1) {
				state.lines[id].qty = parsed < 1 ? 1 : 0;
			} else {
				state.lines[id].qty = parsed;
			}
			recalcRow(row);
			recalcTotal();
		});
		row.querySelector('.btn-remove-line').addEventListener('click', function () {
			delete state.lines[id];
			renderReceiptLines();
			refreshPickerAddButtons();
		});
		recalcRow(row);
	}

	function addLineFromItem(item, qty, unitCost) {
		if (!requireSupplierSelected()) {
			return false;
		}
		var id = item.id;
		var cost = parseFloat(item.cost_price) || 0;
		if (!(cost > 0)) {
			alert('Biến thể chưa có giá vốn trên sản phẩm. Cập nhật giá vốn trước khi nhập kho.');
			return false;
		}
		var parsedQty = Math.max(1, parseInt(qty, 10) || 1);
		if (parsedQty <= 0 || parsedQty > 999999) {
			alert('Số lượng nhập phải từ 1 đến 999.999.');
			return false;
		}
		if (state.lines[id]) {
			state.lines[id].qty = Math.min(999999, (state.lines[id].qty || 0) + parsedQty);
			renderReceiptLines();
			refreshPickerAddButtons();
			scheduleDraftSave();
			return true;
		}
		state.lines[id] = {
			variant_id: id,
			sku: item.sku,
			product_name: item.product_name,
			color: item.color,
			size: item.size,
			stock: item.stock,
			qty: parsedQty,
			unit_cost: cost,
			unit_cost_basis: cost,
		};
		renderReceiptLines();
		refreshPickerAddButtons();
		return true;
	}

	function renderRecentVariants(items) {
		if (!items || !items.length) {
			els.recentWrap.hidden = true;
			els.recentList.innerHTML = '';
			return;
		}
		els.recentWrap.hidden = false;
		els.recentList.innerHTML = items.map(function (item) {
			var meta = [item.color || '—', item.size || '—'].join(' / ');
			return '<div class="recent-variant-chip" data-variant-id="' + item.id + '">' +
				'<span><code class="small">' + escHtml(item.sku) + '</code></span>' +
				'<span class="chip-meta">' + escHtml(item.product_name) + ' · ' + escHtml(meta) + '</span>' +
				'<button type="button" class="btn btn-sm btn-outline-primary btn-recent-add">Thêm</button>' +
				'</div>';
		}).join('');
	}

	function loadRecentVariants() {
		if (!urls.recent_variants) return;
		fetchJson(urls.recent_variants)
			.then(function (data) {
				if (!data.ok) return;
				window.__recentVariantCache = data.items || [];
				renderRecentVariants(data.items || []);
			})
			.catch(function () {
				els.recentWrap.hidden = true;
			});
	}

	function refillFilterOptions() {
		var params = {
			catalog_id: els.catalog.value || '',
			product_id: els.product.value || '',
		};
		return fetchJson(urls.filter_options + '?' + buildQuery(params))
			.then(function (data) {
				if (!data.ok) return;
				var colorVal = els.color.value;
				var sizeVal = els.size.value;
				els.color.innerHTML = '<option value="">— Tất cả —</option>' +
					(data.colors || []).map(function (c) {
						return '<option value="' + escHtml(c) + '">' + escHtml(c) + '</option>';
					}).join('');
				els.size.innerHTML = '<option value="">— Tất cả —</option>' +
					(data.sizes || []).map(function (s) {
						return '<option value="' + escHtml(s) + '">' + escHtml(s) + '</option>';
					}).join('');
				if (colorVal && (data.colors || []).indexOf(colorVal) >= 0) els.color.value = colorVal;
				if (sizeVal && (data.sizes || []).indexOf(sizeVal) >= 0) els.size.value = sizeVal;
			});
	}

	function fetchProductFilterResults(query, page) {
		var catalogId = els.catalog ? els.catalog.value : '';
		var q = String(query || '').trim();
		if (q === '' && !catalogId) {
			return Promise.resolve([]);
		}
		return fetchJson(urls.filter_products + '?' + buildQuery({
			q: q,
			page: page || 1,
			catalog_id: catalogId,
		})).then(function (data) {
			return data.results || [];
		});
	}

	function preloadProductsForCatalog() {
		if (!els.productTom || !els.catalog || !els.catalog.value) {
			return Promise.resolve();
		}
		return fetchProductFilterResults('', 1).then(function (results) {
			results.forEach(function (item) {
				els.productTom.addOption(item);
			});
			els.productTom.refreshOptions(false);
		}).catch(function () { /* noop */ });
	}

	function initTomSelect() {
		els.productTom = new TomSelect('#filter-product', {
			valueField: 'id',
			labelField: 'text',
			searchField: ['text'],
			placeholder: 'Gõ tên SP, mã hoặc SKU biến thể — chọn danh mục để xem danh sách…',
			maxItems: 1,
			loadThrottle: 300,
			shouldLoad: function (query) {
				var q = String(query || '').trim();
				var catalogId = els.catalog ? els.catalog.value : '';
				return q.length > 0 || !!catalogId;
			},
			load: function (query, callback) {
				fetchProductFilterResults(query, 1)
					.then(function (results) {
						callback(results);
					})
					.catch(function () {
						callback();
					});
			},
			onDropdownOpen: function () {
				var catalogId = els.catalog ? els.catalog.value : '';
				if (catalogId) {
					this.load('');
				}
			},
			render: {
				option: function (data, escape) {
					return '<div>' + escape(data.text) + '</div>';
				},
				item: function (data, escape) {
					return '<div>' + escape(data.text) + '</div>';
				},
				no_results: function () {
					var catalogId = els.catalog ? els.catalog.value : '';
					if (!catalogId) {
						return '<div class="no-results px-2 py-1 text-muted small">Chọn danh mục hoặc gõ để tìm sản phẩm.</div>';
					}
					return '<div class="no-results">Không có kết quả.</div>';
				},
			},
		});
	}

	function bindEvents() {
		var noteEl = $('rc-note');
		if (noteEl) {
			noteEl.addEventListener('input', scheduleDraftSave);
		}
		if (els.supplier) {
			els.supplier.addEventListener('change', scheduleDraftSave);
		}
		var embedCloseBtn = $('rc-embed-close');
		if (embedCloseBtn) {
			embedCloseBtn.addEventListener('click', requestEmbedClose);
		}

		var triggerVariantSearch = debounce(function (text) {
			state.variantSearchQ = String(text || '').trim();
			loadVariants(1);
		}, 350);

		els.catalog.addEventListener('change', function () {
			state.variantSearchQ = '';
			els.productTom.clear(true);
			els.productTom.clearOptions();
			preloadProductsForCatalog().then(function () {
				return refillFilterOptions();
			}).then(function () {
				loadVariants(1);
			});
		});

		els.productTom.on('change', function () {
			state.variantSearchQ = '';
			refillFilterOptions().then(function () {
				loadVariants(1);
			});
		});

		els.productTom.on('type', function (text) {
			var val = els.productTom.getValue();
			if (val) {
				els.productTom.clear(true);
				els.productTom.clearOptions();
				preloadProductsForCatalog();
			}
			triggerVariantSearch(text);
		});

		els.productTom.on('clear', function () {
			state.variantSearchQ = '';
			loadVariants(1);
		});

		els.color.addEventListener('change', function () {
			loadVariants(1);
		});
		els.size.addEventListener('change', function () {
			loadVariants(1);
		});

		els.prev.addEventListener('click', function () {
			if (state.page > 1) loadVariants(state.page - 1);
		});
		els.next.addEventListener('click', function () {
			if (state.page < state.pages) loadVariants(state.page + 1);
		});

		els.pickerBody.addEventListener('click', function (e) {
			var btn = e.target.closest('.btn-picker-add');
			if (!btn || btn.disabled) return;
			var row = btn.closest('tr[data-variant-id]');
			if (!row) return;
			var id = parseInt(row.getAttribute('data-variant-id'), 10);
			var item = (window.__pickerItems || {})[id];
			if (!item) return;
			var qty = row.querySelector('.picker-qty').value;
			addLineFromItem(item, qty, item.cost_price);
		});

		els.recentList.addEventListener('click', function (e) {
			var btn = e.target.closest('.btn-recent-add');
			if (!btn) return;
			var chip = btn.closest('.recent-variant-chip');
			var id = parseInt(chip.getAttribute('data-variant-id'), 10);
			var items = (window.__recentVariantCache || []).filter(function (x) {
				return x.id === id;
			});
			if (!items.length) return;
			var item = items[0];
			if (!(parseFloat(item.cost_price) > 0)) {
				alert('Biến thể này chưa có giá nhập. Hãy tìm trong bảng phía trên và nhập giá trước khi thêm.');
				return;
			}
			addLineFromItem(item, 1, item.cost_price);
		});

		function syncMarginConfirmFields(warnings) {
			var wrap = $('rc-margin-confirm-fields');
			if (!wrap) {
				return;
			}
			wrap.innerHTML = '';
			(warnings || []).forEach(function (w) {
				var id = typeof w === 'object' ? w.variant_id : w;
				var input = document.createElement('input');
				input.type = 'hidden';
				input.name = 'margin_confirm[]';
				input.value = String(id);
				wrap.appendChild(input);
				if (typeof w === 'object' && w.sale_price != null) {
					var basis = document.createElement('input');
					basis.type = 'hidden';
					basis.name = 'margin_confirm_basis[' + id + ']';
					basis.value = String(w.sale_price);
					wrap.appendChild(basis);
				}
			});
		}

		function submitReceiptNative() {
			clearDraft();
			els.form.setAttribute('data-rc-submitting', '1');
			els.form.classList.add('is-busy');
			var submitBtn = els.form.querySelector('button[type="submit"]');
			if (submitBtn) {
				submitBtn.disabled = true;
			}
			HTMLFormElement.prototype.submit.call(els.form);
		}

		function renderMarginWarnings(warnings) {
			var list = $('rc-margin-warning-list');
			if (!list) {
				return;
			}
			list.innerHTML = (warnings || []).map(function (w) {
				return '<motion-div class="rc-margin-warning-item mb-3">' +
					'<div class="fw-semibold">' + escHtml(w.product_name) + ' · <code>' + escHtml(w.sku) + '</code></div>' +
					'<ul class="small mb-0 ps-3">' +
					'<li>Giá bán hiện tại: <strong>' + formatMoney(w.sale_price) + ' đ</strong></li>' +
					'<li>Giá nhập kho: <strong>' + formatMoney(w.unit_cost) + ' đ</strong></li>' +
					'<li>Chênh lệch: <strong class="text-danger">' + formatMoney(w.diff) + ' đ</strong></li>' +
					'</ul></motion-div>';
			}).join('').replace(/<motion-div/g, '<div').replace(/<\/motion-div>/g, '</div>');
		}

		function renderConfirmSummary() {
			var body = $('rc-confirm-receipt-body');
			if (!body) {
				return;
			}
			var supplierOpt = els.supplier.options[els.supplier.selectedIndex];
			var supplierName = supplierOpt ? supplierOpt.text : '—';
			var kinds = Object.keys(state.lines).length;
			var qtySum = 0;
			var total = 0;
			Object.keys(state.lines).forEach(function (id) {
				var line = state.lines[id];
				qtySum += line.qty || 0;
				total += (line.qty || 0) * (line.unit_cost || 0);
			});
			var codeEl = $('rc-header-code');
			var code = codeEl ? codeEl.textContent : 'Tự động';
			body.innerHTML = '<ul class="list-unstyled mb-0 small">' +
				'<li><strong>Mã phiếu:</strong> ' + escHtml(code) + '</li>' +
				'<li><strong>Nhà cung cấp:</strong> ' + escHtml(supplierName) + '</li>' +
				'<li><strong>Số loại / SL:</strong> ' + kinds + ' · ' + formatMoney(qtySum) + '</li>' +
				'<li><strong>Tổng tiền nhập:</strong> ' + formatMoney(total) + ' ₫</li>' +
				'</ul><p class="small text-muted mt-2 mb-0">Xác nhận sẽ cộng tồn kho và tạo lô FIFO theo giá vốn hiện tại.</p>';
		}

		function openConfirmSummaryModal(thenSubmit) {
			renderConfirmSummary();
			var modalEl = $('rcConfirmReceiptModal');
			if (!modalEl || typeof bootstrap === 'undefined') {
				if (window.confirm('Xác nhận nhập kho với tổng tiền đã hiển thị?')) {
					thenSubmit();
				}
				return;
			}
			var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
			var goBtn = $('rc-confirm-receipt-go');
			if (goBtn) {
				goBtn.onclick = function () {
					modal.hide();
					thenSubmit();
				};
			}
			modal.show();
		}

		function previewMarginThenSubmit() {
			if (!urls.preview_margin) {
				submitReceiptNative();
				return;
			}
			var fd = new FormData(els.form);
			var csrf = els.form.querySelector('input[name="_token"]');
			if (csrf) {
				fd.set('_token', csrf.value);
			}
			fetch(urls.preview_margin, {
				method: 'POST',
				body: fd,
				credentials: 'same-origin',
				headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
			})
				.then(function (res) {
					return res.json().then(function (data) {
						return { ok: res.ok, data: data };
					});
				})
				.then(function (payload) {
					var data = payload.data || {};
					if (!payload.ok) {
						alert(data.message || 'Không kiểm tra được cảnh báo giá.');
						return;
					}
					var warnings = data.warnings || [];
					if (!warnings.length) {
						syncMarginConfirmFields([]);
						submitReceiptNative();
						return;
					}
					renderMarginWarnings(warnings);
					var modalEl = $('rcMarginWarningModal');
					if (!modalEl || typeof bootstrap === 'undefined') {
						if (window.confirm('Có ' + warnings.length + ' dòng giá nhập cao hơn giá bán. Tiếp tục?')) {
							syncMarginConfirmFields(warnings);
							submitReceiptNative();
						}
						return;
					}
					var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
					var confirmBtn = $('rc-margin-confirm-btn');
					var onConfirm = function () {
						confirmBtn.removeEventListener('click', onConfirm);
						syncMarginConfirmFields(warnings);
						modal.hide();
						submitReceiptNative();
					};
					confirmBtn.addEventListener('click', onConfirm);
					modal.show();
				})
				.catch(function () {
					alert('Không kiểm tra được cảnh báo giá. Vui lòng thử lại.');
				});
		}

		function bindQuickProductModal() {
			var modalEl = $('rcQuickProductModal');
			var submitBtn = $('rc-quick-product-submit');
			var qpForm = $('rc-quick-product-form');
			if (!modalEl || !submitBtn || !qpForm || !urls.quick_product) {
				return;
			}
			submitBtn.addEventListener('click', function () {
				var alertEl = $('rc-qp-alert');
				if (alertEl) {
					alertEl.classList.add('d-none');
				}
				var name = ($('rc-qp-name') || {}).value || '';
				var catalog = parseInt(($('rc-qp-catalog') || {}).value, 10);
				var sku = ($('rc-qp-sku') || {}).value || '';
				if (!name.trim() || !(catalog > 0) || !sku.trim()) {
					if (alertEl) {
						alertEl.textContent = 'Vui lòng điền tên, danh mục và SKU.';
						alertEl.classList.remove('d-none');
					}
					return;
				}
				submitBtn.disabled = true;
				qpForm.querySelectorAll('.rc-qp-submit-label, .rc-qp-submit-loading').forEach(function (el) {
					el.classList.toggle('d-none');
				});
				var body = new FormData(qpForm);
				var csrf = els.form.querySelector('input[name="_token"]');
				if (csrf) {
					body.set('_token', csrf.value);
				}
				fetch(urls.quick_product, {
					method: 'POST',
					body: body,
					credentials: 'same-origin',
					headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
				})
					.then(function (res) {
						return res.json().then(function (data) {
							return { ok: res.ok, data: data };
						});
					})
					.then(function (payload) {
						var data = payload.data || {};
						if (!payload.ok || !data.ok) {
							if (alertEl) {
								alertEl.textContent = data.message || 'Không tạo được sản phẩm.';
								alertEl.classList.remove('d-none');
							}
							return;
						}
						var item = data.variant;
						if (els.productTom && item.product_id) {
							els.productTom.addOption({ id: item.product_id, text: item.product_name });
							els.productTom.setValue(String(item.product_id), true);
						}
						if (els.catalog && item.product_id) {
							var cat = $('rc-qp-catalog');
							if (cat && cat.value) {
								els.catalog.value = cat.value;
							}
						}
						refillFilterOptions().then(function () {
							return loadVariants(1);
						}).then(function () {
							if (item) {
								addLineFromItem(item, 1, '');
							}
						});
						if (typeof bootstrap !== 'undefined') {
							bootstrap.Modal.getOrCreateInstance(modalEl).hide();
						}
						qpForm.reset();
					})
					.catch(function () {
						if (alertEl) {
							alertEl.textContent = 'Lỗi kết nối khi tạo sản phẩm.';
							alertEl.classList.remove('d-none');
						}
					})
					.finally(function () {
						submitBtn.disabled = false;
						qpForm.querySelectorAll('.rc-qp-submit-label, .rc-qp-submit-loading').forEach(function (el) {
							el.classList.toggle('d-none');
						});
					});
			});
		}

		els.form.addEventListener('submit', function (e) {
			if (els.form.getAttribute('data-rc-submitting') === '1') {
				return;
			}
			e.preventDefault();
			e.stopPropagation();
			syncReceiptLinesFromDom();
			if (!requireSupplierSelected()) {
				return;
			}
			if (!Object.keys(state.lines).length) {
				alert('Vui lòng thêm ít nhất một dòng biến thể vào phiếu nhập.');
				return;
			}
			var badLineId = Object.keys(state.lines).find(function (lineId) {
				var line = state.lines[lineId];
				return !(line.qty > 0) || !(line.unit_cost > 0);
			});
			if (badLineId) {
				alert('Mỗi dòng nhập phải có số lượng và giá vốn lớn hơn 0.');
				return;
			}
			openConfirmSummaryModal(previewMarginThenSubmit);
		});
	}

	function loadInitialLines() {
		(cfg.initialLines || []).forEach(function (line) {
			state.lines[line.variant_id] = {
				variant_id: line.variant_id,
				sku: line.sku,
				product_name: line.product_name,
				color: line.color,
				size: line.size,
				qty: line.qty,
				unit_cost: line.unit_cost,
				unit_cost_basis: line.unit_cost_basis != null ? line.unit_cost_basis : line.unit_cost,
			};
		});
		renderReceiptLines();
	}

	function init() {
		els.form = $('stock-receipt-form');
		if (!els.form || !urls.search_variants) return;

		els.supplier = $('supplier_id');
		els.catalog = $('filter-catalog');
		els.product = $('filter-product');
		els.color = $('filter-color');
		els.size = $('filter-size');
		els.pickerBody = $('variant-picker-body');
		els.summary = $('variant-picker-summary');
		els.pagination = $('variant-picker-pagination');
		els.prev = $('picker-prev');
		els.next = $('picker-next');
		els.pageLabel = $('picker-page-label');
		els.linesBody = $('receipt-lines-body');
		els.total = $('receipt-total');
		els.totalQty = $('receipt-total-qty');
		els.lineCount = $('receipt-line-count');
		els.recentWrap = $('recent-variants-wrap');
		els.recentList = $('recent-variants-list');
		els.spotlight = $('rc-product-spotlight');
		els.product = $('filter-product');

		if (typeof TomSelect === 'undefined') {
			console.error('TomSelect is required for stock receipt form.');
			return;
		}

		initTomSelect();
		bindEvents();
		bindQuickProductModal();
		bindDraftBanner();
		loadInitialLines();
		peekDraftOnLoad();
		loadRecentVariants();

		refillFilterOptions().then(function () {
			loadVariants(1);
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
