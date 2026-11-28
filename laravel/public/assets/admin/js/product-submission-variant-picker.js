(function () {
	'use strict';

	function readConfig(form) {
		var el = form.querySelector('#submission-picker-config');
		if (!el) {
			return { sizes: [], colorSizes: {} };
		}
		try {
			return JSON.parse(el.textContent || '{}');
		} catch (e) {
			return { sizes: [], colorSizes: {} };
		}
	}

	function selectedColors(form) {
		return Array.prototype.filter.call(
			form.querySelectorAll('.js-submission-color:checked'),
			function (n) { return n.value !== ''; }
		).map(function (n) { return n.value; });
	}

	function sizesForColor(config, color) {
		var fromOld = config.colorSizes && config.colorSizes[color];
		return Array.isArray(fromOld) ? fromOld.slice() : [];
	}

	function isExcludedPair(config, color, size) {
		var list = config.excludePairs;
		if (!Array.isArray(list)) {
			return false;
		}
		return list.some(function (p) {
			return p && p.color === color && p.size === size;
		});
	}

	function renderPanels(form, config) {
		var host = form.querySelector('#submission-size-by-color');
		if (!host) {
			return;
		}
		var colors = selectedColors(form);
		var kept = {};
		colors.forEach(function (color) {
			kept[color] = true;
			var panel = host.querySelector('[data-color-panel="' + CSS.escape(color) + '"]');
			if (!panel) {
				panel = document.createElement('div');
				panel.className = 'submission-color-panel border rounded-3 p-3 mb-2';
				panel.setAttribute('data-color-panel', color);
				panel.innerHTML = '<div class="fw-semibold mb-2"></div><div class="d-flex flex-wrap gap-2 submission-size-chips"></div>';
				host.appendChild(panel);
			}
			panel.querySelector('.fw-semibold').textContent = color;
			var chips = panel.querySelector('.submission-size-chips');
			var picked = {};
			chips.querySelectorAll('input:checked').forEach(function (inp) {
				picked[inp.value] = true;
			});
			if (Object.keys(picked).length === 0) {
				sizesForColor(config, color).forEach(function (s) {
					picked[s] = true;
				});
			}
			chips.innerHTML = '';
			(config.sizes || []).forEach(function (size) {
				var excluded = isExcludedPair(config, color, size);
				var id = 'cs-' + color + '-' + size;
				var label = document.createElement('label');
				label.className = 'form-check-label border rounded px-2 py-1 mb-0' + (excluded ? ' text-muted opacity-75' : '');
				var input = document.createElement('input');
				input.type = 'checkbox';
				input.className = 'form-check-input me-1 js-submission-size';
				input.name = 'color_sizes[' + color + '][]';
				input.value = size;
				input.id = id;
				if (excluded) {
					input.disabled = true;
					input.title = 'Biến thể đã có trên sản phẩm';
				} else if (picked[size]) {
					input.checked = true;
				}
				label.appendChild(input);
				label.appendChild(document.createTextNode(size + (excluded ? ' (đã có)' : '')));
				chips.appendChild(label);
			});
		});
		host.querySelectorAll('[data-color-panel]').forEach(function (panel) {
			var c = panel.getAttribute('data-color-panel');
			if (!kept[c]) {
				panel.remove();
			}
		});
		renderPreview(form);
	}

	function renderPreview(form) {
		var list = form.querySelector('#submission-variant-preview-list');
		var countEl = form.querySelector('#submission-variant-preview-count');
		if (!list || !countEl) {
			return;
		}
		var pairs = [];
		var config = readConfig(form);
		form.querySelectorAll('[data-color-panel]').forEach(function (panel) {
			var color = panel.getAttribute('data-color-panel');
			panel.querySelectorAll('.js-submission-size:checked').forEach(function (inp) {
				if (!isExcludedPair(config, color, inp.value)) {
					pairs.push({ color: color, size: inp.value });
				}
			});
		});
		pairs.sort(function (a, b) {
			return (a.color + a.size).localeCompare(b.color + b.size);
		});
		countEl.textContent = String(pairs.length);
		list.innerHTML = '';
		if (pairs.length === 0) {
			list.innerHTML = '<li class="list-group-item text-muted small">Chọn màu và size để xem biến thể.</li>';
			return;
		}
		pairs.forEach(function (p) {
			var li = document.createElement('li');
			li.className = 'list-group-item d-flex justify-content-between align-items-center py-2';
			li.innerHTML = '<span>' + p.color + ' / ' + p.size + '</span><span class="badge bg-success-subtle text-success border">Đã chọn</span>';
			list.appendChild(li);
		});
	}

	function initForm(form) {
		if (form.getAttribute('data-submission-picker-init') === '1') {
			return;
		}
		form.setAttribute('data-submission-picker-init', '1');
		var config = readConfig(form);

		form.querySelectorAll('.js-submission-color').forEach(function (cb) {
			cb.addEventListener('change', function () {
				renderPanels(form, config);
			});
		});

		form.addEventListener('change', function (e) {
			if (e.target && e.target.classList && e.target.classList.contains('js-submission-size')) {
				renderPreview(form);
			}
		});

		renderPanels(form, config);
	}

	document.addEventListener('DOMContentLoaded', function () {
		document.querySelectorAll('form[data-submission-variant-picker]').forEach(initForm);
	});
})();