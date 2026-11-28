(function () {
	'use strict';

	var cfg = window.ADM_AI_MODEL_FORM || {};
	var discoverUrl = cfg.discoverUrl || '';
	var models = [];
	var selectedId = '';
	var proofToken = '';

	function $(id) {
		return document.getElementById(id);
	}

	function proofFromDom() {
		var proofInput = $('discovery_proof');
		return proofInput ? String(proofInput.value || '').trim() : '';
	}

	function modelIdFromDom() {
		var hidden = $('model_id');
		return hidden ? String(hidden.value || '').trim() : '';
	}

	function syncProofFromDom() {
		if (!proofToken) {
			proofToken = proofFromDom();
		}
	}

	function setStatus(type, html) {
		var el = $('admAiDiscoverStatus');
		if (!el) return;
		el.className = 'adm-ai-discover-status alert alert-' + type + ' py-2 px-3 mb-0';
		el.innerHTML = html;
		el.hidden = false;
		el.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
	}

	function capabilityBadges(cap) {
		if (!cap || typeof cap !== 'object') return '';
		var map = { chat: 'Chat', vision: 'Vision', embeddings: 'Embedding', audio: 'Audio', tools: 'Tools' };
		var html = '';
		Object.keys(map).forEach(function (k) {
			var v = cap[k] || 'unknown';
			if (v === 'unknown') return;
			var cls = v === 'supported' ? 'text-bg-success' : 'text-bg-secondary';
			html += '<span class="badge ' + cls + ' me-1 mb-1">' + map[k] + ': ' + (v === 'supported' ? 'Có' : 'Không') + '</span>';
		});
		return html || '<span class="text-muted small">Khả năng: chưa rõ</span>';
	}

	function selectModelId(id, announce) {
		if (!id) return false;
		var inList = models.some(function (m) {
			return m.id === id;
		});
		if (models.length > 0 && !inList) return false;
		selectedId = id;
		var hidden = $('model_id');
		if (hidden) hidden.value = id;
		return true;
	}

	function pickDefaultAfterDiscover() {
		if (models.length === 1) {
			selectModelId(models[0].id, false);
			return;
		}
		var prefer = cfg.isEdit ? String(cfg.editModelId || '').trim() : '';
		if (prefer && selectModelId(prefer, false)) {
			return;
		}
	}

	function renderList(filter) {
		var list = $('admAiModelList');
		var empty = $('admAiModelListEmpty');
		if (!list) return;
		var q = (filter || '').toLowerCase().trim();
		var items = models.filter(function (m) {
			if (!q) return true;
			var id = (m.id || '').toLowerCase();
			var name = (m.display_name || '').toLowerCase();
			return id.indexOf(q) !== -1 || name.indexOf(q) !== -1;
		});
		list.innerHTML = '';
		if (items.length === 0) {
			empty.hidden = false;
			return;
		}
		empty.hidden = true;
		items.forEach(function (m) {
			var row = document.createElement('label');
			row.className = 'adm-ai-model-pick list-group-item list-group-item-action d-flex gap-2 align-items-start';
			var id = String(m.id || '');
			var checked = selectedId === id ? ' checked' : '';
			row.innerHTML =
				'<input type="radio" class="form-check-input mt-1" name="adm_ai_model_pick" value="' +
				id.replace(/"/g, '&quot;') +
				'"' +
				checked +
				'>' +
				'<div class="flex-grow-1 min-w-0">' +
				'<div class="fw-semibold text-break font-monospace small">' +
				id +
				'</div>' +
				(m.display_name ? '<div class="small text-muted">' + m.display_name + '</div>' : '') +
				'<div class="mt-1">' +
				capabilityBadges(m.capabilities) +
				'</div></div>';
			list.appendChild(row);
		});
		list.querySelectorAll('input[name="adm_ai_model_pick"]').forEach(function (radio) {
			radio.addEventListener('change', function () {
				if (!radio.checked) return;
				selectModelId(radio.value, false);
			});
		});
	}

	function configNeedsDiscovery() {
		var editing = !!cfg.isEdit;
		var provider = $('provider');
		var key = $('api_key');
		var modelId = $('model_id');
		if (!editing) return true;
		var keyTouched = key ? key.value.trim() !== '' : false;
		return (
			(cfg.editProvider && provider && cfg.editProvider !== provider.value) ||
			(cfg.editModelId && modelId && cfg.editModelId !== modelId.value) ||
			keyTouched
		);
	}

	function discoverySatisfied() {
		syncProofFromDom();
		return proofFromDom() !== '' && modelIdFromDom() !== '';
	}

	function toggleKeyVisibility() {
		var key = $('api_key');
		var btn = $('admAiToggleKey');
		if (!key || !btn) return;
		var show = key.type === 'password';
		key.type = show ? 'text' : 'password';
		btn.setAttribute('aria-pressed', show ? 'true' : 'false');
		btn.textContent = show ? 'Ẩn' : 'Hiện';
	}

	function resolveDiscoverKey() {
		var key = $('api_key');
		var keyVal = key ? String(key.value || '').trim() : '';
		if (keyVal !== '') {
			return keyVal;
		}
		if (cfg.isEdit && cfg.editHasStoredKey && cfg.editConfigId) {
			return { useStored: true, configId: cfg.editConfigId };
		}
		return '';
	}

	function discover() {
		var provider = $('provider');
		var btn = $('admAiDiscoverBtn');
		if (!provider || !discoverUrl) return;
		var resolved = resolveDiscoverKey();
		if (resolved === '' || resolved === null) {
			setStatus('warning', 'Nhập API Key mới hoặc dùng key đã lưu (tích «Đổi API Key» nếu cần đổi).');
			return;
		}
		var params = { provider: provider.value, api_key: '' };
		if (typeof resolved === 'object' && resolved.useStored) {
			params.ai_model_id = String(resolved.configId);
		} else {
			params.api_key = resolved;
		}
		var body = new URLSearchParams(window.appendCsrf ? window.appendCsrf(params) : params);
		btn.disabled = true;
		setStatus('info', '<i class="fa-solid fa-spinner fa-spin"></i> Đang kiểm tra API Key và lấy danh sách model…');
		fetch(discoverUrl, {
			method: 'POST',
			headers: {
				'X-Requested-With': 'XMLHttpRequest',
				Accept: 'application/json',
				'Content-Type': 'application/x-www-form-urlencoded',
			},
			body: body,
		})
			.then(function (res) {
				return res.json().then(function (data) {
					return { res: res, data: data };
				});
			})
			.then(function (pack) {
				if (typeof window.applyCsrfResponse === 'function') {
					window.applyCsrfResponse(pack.data);
				}
				var data = pack.data;
				if (!data.ok) {
					proofToken = '';
					var proofInput = $('discovery_proof');
					if (proofInput) proofInput.value = '';
					models = [];
					selectedId = '';
					var hidden = $('model_id');
					if (hidden) hidden.value = '';
					renderList('');
					setStatus(
						'danger',
						(data.message || 'Không lấy được danh sách model.') + (data.error_code ? ' <span class="small opacity-75">(' + data.error_code + ')</span>' : '')
					);
					return;
				}
				models = data.models || [];
				proofToken = data.proof_token || '';
				var proofInput = $('discovery_proof');
				if (proofInput) proofInput.value = proofToken;
				var hidden = $('model_id');
				var keepId = hidden && hidden.value ? hidden.value : '';
				if (!keepId && cfg.isEdit && cfg.editModelId) {
					keepId = cfg.editModelId;
				}
				selectedId = keepId;
				if (hidden) hidden.value = keepId;
				var panel = $('admAiModelPanel');
				if (panel) panel.hidden = false;
				pickDefaultAfterDiscover();
				var when = data.checked_at ? new Date(data.checked_at).toLocaleString('vi-VN') : '';
				var picked = modelIdFromDom();
				setStatus(
					'success',
					'Kết nối thành công. Tìm thấy <strong>' +
						(data.model_count || models.length) +
						'</strong> model.' +
						(when ? ' Kiểm tra lúc: ' + when + '.' : '') +
						(picked ? ' Đã chọn: <code>' + picked + '</code>.' : ' Vui lòng chọn một model bên dưới.')
				);
				renderList(($('admAiModelSearch') || {}).value || '');
			})
			.catch(function () {
				proofToken = '';
				setStatus('danger', 'Lỗi mạng. Vui lòng thử lại.');
			})
			.finally(function () {
				btn.disabled = false;
			});
	}

	document.addEventListener('DOMContentLoaded', function () {
		var hidden = $('model_id');
		if (hidden && hidden.value) {
			selectedId = hidden.value;
		}
		syncProofFromDom();

		var changeKey = $('admAiChangeKey');
		var keyWrap = $('admAiKeyInputWrap');
		if (changeKey && keyWrap) {
			changeKey.addEventListener('change', function () {
				keyWrap.hidden = !changeKey.checked;
				var key = $('api_key');
				if (key && !changeKey.checked) {
					key.value = '';
				}
			});
		}

		var search = $('admAiModelSearch');
		if (search) {
			search.addEventListener('input', function () {
				renderList(search.value);
			});
		}
		var discoverBtn = $('admAiDiscoverBtn');
		if (discoverBtn) {
			discoverBtn.addEventListener('click', discover);
		}
		var toggle = $('admAiToggleKey');
		if (toggle) toggle.addEventListener('click', toggleKeyVisibility);

		var form = document.querySelector('form.adm-ai-model-form');
		if (form) {
			form.addEventListener('submit', function (e) {
				if (!configNeedsDiscovery()) {
					return;
				}
				if (cfg.editHasVerifiedModel && modelIdFromDom() === String(cfg.editModelId || '')) {
					return;
				}
				if (!modelIdFromDom()) {
					e.preventDefault();
					setStatus('warning', 'Hãy kiểm tra API Key và chọn model từ danh sách trước khi lưu.');
					return;
				}
				if (!discoverySatisfied()) {
					e.preventDefault();
					setStatus('warning', 'Thiếu xác thực discovery. Hãy kiểm tra API Key, chọn model trong danh sách, rồi lưu lại.');
				}
			});
		}
	});
})();