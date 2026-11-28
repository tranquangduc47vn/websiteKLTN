(function () {
	'use strict';

	var cfg = window.__SUPPORT_ADMIN_CHAT__ || {};
	var messagesEl = document.getElementById('support-admin-messages');
	var form = document.getElementById('support-admin-form');
	var input = document.getElementById('support-admin-input');
	var statusBadgeEl = document.getElementById('support-admin-status-badge');
	var takeBtn = document.getElementById('support-admin-take');
	var endBtn = document.getElementById('support-admin-end');
	var returnAiBtn = document.getElementById('support-admin-return-ai');
	var layoutEl = document.querySelector('.qd-sc-layout');
	var sidebarOpenBtn = document.getElementById('support-admin-sidebar-open');
	var sidebarCloseBtn = document.getElementById('support-admin-sidebar-close');
	var sidebarCollapseBtn = document.getElementById('support-admin-sidebar-collapse');
	var sidebarBackdrop = document.getElementById('support-admin-sidebar-backdrop');

	var lastMessageId = cfg.lastMessageId || 0;
	var pollTimer = null;
	var actionInFlight = false;

	function formatStatus(code) {
		var labels = cfg.statusLabels || {};
		return labels[code] || code || '—';
	}

	function statusBadgeClass(code) {
		var map = cfg.statusBadgeClasses || {};
		return 'adm-sc-badge ' + (map[code] || 'adm-sc-badge--default');
	}

	function escapeHtml(str) {
		var d = document.createElement('div');
		d.textContent = str == null ? '' : String(str);
		return d.innerHTML;
	}

	function formatTime(created) {
		var ts = parseInt(created, 10);
		if (!ts) return '';
		var d = new Date(ts * 1000);
		if (isNaN(d.getTime())) return '';
		var pad = function (n) { return n < 10 ? '0' + n : String(n); };
		return pad(d.getHours()) + ':' + pad(d.getMinutes()) + ' ' + pad(d.getDate()) + '/' + pad(d.getMonth() + 1) + '/' + d.getFullYear();
	}

	function initialsFromName(name) {
		name = String(name || '').trim();
		if (!name) return 'N';
		var parts = name.split(/\s+/);
		if (parts.length >= 2) {
			return (parts[0].charAt(0) + parts[parts.length - 1].charAt(0)).toUpperCase();
		}
		return name.charAt(0).toUpperCase();
	}

	function senderDisplayName(sender, staffName) {
		if (sender === 'customer') {
			return cfg.customerName || 'Khách hàng';
		}
		if (sender === 'ai') {
			return 'Trợ lý AI';
		}
		if (sender === 'staff') {
			if (staffName) return staffName;
			if (cfg.conversationStaffName) return cfg.conversationStaffName;
			return cfg.staffDisplayName || 'Nhân viên';
		}
		return 'Hệ thống';
	}

	function buildActionsHtml(actions) {
		if (!Array.isArray(actions) || !actions.length) return '';
		var html = '<div class="qd-sc-actions">';
		actions.forEach(function (a) {
			if (!a || !a.label) return;
			if (a.kind === 'link' && a.url) {
				html += '<a class="qd-sc-act qd-sc-act--link" href="' + escapeHtml(a.url) + '" target="_blank" rel="noopener">' + escapeHtml(a.label) + '</a>';
			} else {
				html += '<span class="qd-sc-act qd-sc-act--muted">' + escapeHtml(a.label) + '</span>';
			}
		});
		html += '</div>';
		return html;
	}

	function buildProductCardsHtml(products) {
		if (!Array.isArray(products) || !products.length) return '';
		var html = '<div class="qd-sc-product-grid">';
		products.forEach(function (p) {
			var pid = parseInt(p.id, 10) || 0;
			var img = p.image_url
				? '<img class="qd-sc-pcard__img" src="' + escapeHtml(p.image_url) + '" alt="" loading="lazy" decoding="async">'
				: '<div class="qd-sc-pcard__img qd-sc-pcard__img--empty" aria-hidden="true"></div>';
			var priceHtml = '';
			if (p.price_fmt) {
				priceHtml = '<span class="qd-sc-pcard__price">' + escapeHtml(p.price_fmt) + '</span>';
				if (p.list_price_fmt) {
					priceHtml += '<span class="qd-sc-pcard__price-old">' + escapeHtml(p.list_price_fmt) + '</span>';
				}
				priceHtml = '<div class="qd-sc-pcard__prices">' + priceHtml + '</div>';
			}
			var stock = p.stock_label
				? '<span class="qd-sc-pcard__stock ' + (p.in_stock ? 'qd-sc-pcard__stock--in' : 'qd-sc-pcard__stock--out') + '">' + escapeHtml(p.stock_label) + '</span>'
				: '';
			html += '<article class="qd-sc-pcard"' + (pid ? ' data-product-id="' + pid + '"' : '') + '>'
				+ '<a class="qd-sc-pcard__media" href="' + escapeHtml(p.url || '#') + '" target="_blank" rel="noopener">' + img + '</a>'
				+ '<div class="qd-sc-pcard__body">'
				+ '<a class="qd-sc-pcard__name" href="' + escapeHtml(p.url || '#') + '" target="_blank" rel="noopener">' + escapeHtml(p.name || '') + '</a>'
				+ priceHtml + stock
				+ '<div class="qd-sc-pcard__actions"><a class="qd-sc-act qd-sc-act--link" href="' + escapeHtml(p.url || '#') + '" target="_blank" rel="noopener">Xem sản phẩm</a></div>'
				+ '</div></article>';
		});
		html += '</div>';
		return html;
	}

	function appendMsg(m) {
		if (!m || !messagesEl) return;
		var hasContent = m.content && String(m.content).trim() !== '';
		var hasProducts = Array.isArray(m.products) && m.products.length > 0;
		var hasActions = Array.isArray(m.actions) && m.actions.length > 0;
		if (!hasContent && !hasProducts && !hasActions) return;
		if (m.id && document.querySelector('[data-msg-id="' + m.id + '"]')) return;

		var sender = m.sender_type || 'ai';
		var displayName = senderDisplayName(sender, m.staff_name || '');
		var initials = sender === 'customer'
			? (cfg.customerInitials || initialsFromName(displayName))
			: initialsFromName(displayName);
		var timeLabel = formatTime(m.created);
		var el = document.createElement('div');

		if (sender === 'system') {
			el.className = 'qd-sc-msg qd-sc-msg--system';
			if (m.id) el.setAttribute('data-msg-id', m.id);
			el.innerHTML = '<div class="qd-sc-msg__system">' + escapeHtml(m.content || '').replace(/\n/g, '<br>') + '</div>';
		} else {
			el.className = 'qd-sc-msg qd-sc-msg--' + sender;
			if (m.id) el.setAttribute('data-msg-id', m.id);
			var headExtra = sender === 'ai' ? '<span class="qd-sc-msg__ai-tag">Trợ lý AI</span>' : '';
			var avatarLeft = sender === 'customer'
				? '<div class="qd-sc-msg__avatar qd-sc-msg__avatar--customer" aria-hidden="true">' + escapeHtml(initials) + '</div>'
				: '';
			var avatarRight = (sender === 'staff' || sender === 'ai')
				? '<div class="qd-sc-msg__avatar qd-sc-msg__avatar--' + sender + '" aria-hidden="true">' + escapeHtml(initials) + '</div>'
				: '';
			var bubble = hasContent
				? '<div class="qd-sc-msg__bubble">' + escapeHtml(m.content).replace(/\n/g, '<br>') + '</div>'
				: '';
			el.innerHTML = '<div class="qd-sc-msg__inner">'
				+ avatarLeft
				+ '<div class="qd-sc-msg__stack">'
				+ '<div class="qd-sc-msg__head"><span class="qd-sc-msg__name">' + escapeHtml(displayName) + '</span>'
				+ headExtra
				+ (timeLabel ? '<time class="qd-sc-msg__time">' + escapeHtml(timeLabel) + '</time>' : '')
				+ '</div>'
				+ bubble
				+ buildProductCardsHtml(m.products)
				+ buildActionsHtml(m.actions)
				+ '</div>'
				+ avatarRight
				+ '</div>';
		}

		messagesEl.appendChild(el);
		messagesEl.scrollTop = messagesEl.scrollHeight;
		if (m.id && m.id > lastMessageId) lastMessageId = m.id;
	}

	function updateStatus(code) {
		if (!code) return;
		cfg.status = code;
		if (statusBadgeEl) {
			statusBadgeEl.textContent = formatStatus(code);
			statusBadgeEl.className = statusBadgeClass(code);
		}
		if (code === 'closed') {
			applyClosedUi();
		} else if (code === 'staff_joined') {
			if (takeBtn) takeBtn.disabled = true;
		}
	}

	function applyClosedUi() {
		if (form) {
			var composer = form.closest('.qd-sc-composer');
			if (composer) {
				composer.classList.add('qd-sc-composer--closed');
				composer.innerHTML = '<p class="mb-0 small text-muted"><i class="fa-solid fa-lock" aria-hidden="true"></i> Hội thoại đã đóng — không thể gửi tin nhắn mới.</p>';
			}
			form = null;
			input = null;
		}
		if (takeBtn) takeBtn.disabled = true;
		if (endBtn) endBtn.disabled = true;
		if (returnAiBtn) returnAiBtn.disabled = true;
	}

	function pollOnce() {
		if (!cfg.pollUrl || !cfg.conversationId) return;
		var url = cfg.pollUrl + '?conversation_id=' + cfg.conversationId + '&after_id=' + lastMessageId;
		fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
			.then(function (r) { return r.json(); })
			.then(function (data) {
				if (!data || !data.ok) return;
				if (data.status) {
					updateStatus(data.status);
				}
				if (data.staff_name) {
					cfg.conversationStaffName = data.staff_name;
				}
				if (Array.isArray(data.messages)) {
					data.messages.forEach(appendMsg);
				}
			})
			.catch(function () {});
	}

	function startPoll() {
		stopPoll();
		pollTimer = window.setInterval(pollOnce, cfg.pollIntervalMs || 1500);
	}

	function stopPoll() {
		if (pollTimer) { window.clearInterval(pollTimer); pollTimer = null; }
	}

	function appendCsrfBody(body) {
		if (window.CI_CSRF) {
			body += (body ? '&' : '') + encodeURIComponent(window.CI_CSRF.name) + '=' + encodeURIComponent(window.CI_CSRF.hash);
		}
		return body;
	}

	function postJson(url, body) {
		return fetch(url, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded',
				'X-Requested-With': 'XMLHttpRequest',
			},
			body: appendCsrfBody(body),
		}).then(function (r) { return r.json(); }).then(function (data) {
			if (typeof window.applyCsrfResponse === 'function') {
				window.applyCsrfResponse(data);
			}
			return data;
		});
	}

	function setButtonLoading(btn, loading) {
		if (!btn) return;
		btn.classList.toggle('is-loading', !!loading);
		btn.disabled = !!loading || (btn === takeBtn && cfg.status === 'staff_joined') || (btn !== takeBtn && cfg.status === 'closed');
	}

	function takeConversation(done) {
		if (actionInFlight) return Promise.resolve();
		actionInFlight = true;
		setButtonLoading(takeBtn, true);
		return postJson(cfg.takeUrl, '')
			.then(function (data) {
				if (data && data.ok) {
					updateStatus(data.status || 'staff_joined');
					if (takeBtn) takeBtn.disabled = true;
				}
				if (typeof done === 'function') done(data);
				return data;
			})
			.finally(function () {
				actionInFlight = false;
				setButtonLoading(takeBtn, false);
			});
	}

	function sendStaffMessage(text) {
		if (actionInFlight) return Promise.resolve();
		actionInFlight = true;
		if (form) {
			var sendBtn = form.querySelector('.qd-sc-composer__send');
			setButtonLoading(sendBtn, true);
		}
		return postJson(cfg.sendUrl, 'conversation_id=' + encodeURIComponent(cfg.conversationId) + '&message=' + encodeURIComponent(text))
			.then(function (data) {
				if (data && data.ok) {
					appendMsg({
						id: data.message_id,
						sender_type: 'staff',
						content: data.content,
						created: data.created,
						staff_name: cfg.staffDisplayName,
					});
					updateStatus('staff_joined');
					if (takeBtn) takeBtn.disabled = true;
					if (input) input.value = '';
				} else {
					alert((data && data.message) ? data.message : 'Không gửi được tin nhắn.');
				}
				return data;
			})
			.finally(function () {
				actionInFlight = false;
				if (form) {
					var sendBtn2 = form.querySelector('.qd-sc-composer__send');
					setButtonLoading(sendBtn2, false);
				}
			});
	}

	if (form) {
		form.addEventListener('submit', function (e) {
			e.preventDefault();
			if (cfg.status === 'closed') return;
			var text = input ? input.value.trim() : '';
			if (!text) return;

			var needsTake = cfg.status === 'waiting_staff' || cfg.status === 'ai_active' || cfg.status === 'handed_off' || cfg.status === 'open';
			if (needsTake && takeBtn && !takeBtn.disabled) {
				takeConversation(function (takeData) {
					if (takeData && takeData.ok) {
						sendStaffMessage(text);
					} else {
						alert((takeData && takeData.message) ? takeData.message : 'Không nhận được hội thoại.');
					}
				});
				return;
			}

			sendStaffMessage(text);
		});
	}

	if (takeBtn) {
		takeBtn.addEventListener('click', function () {
			if (takeBtn.disabled || actionInFlight) return;
			takeConversation(function (data) {
				if (data && data.ok) {
					pollOnce();
				} else {
					alert((data && data.message) ? data.message : 'Không nhận được hội thoại.');
				}
			});
		});
	}

	if (endBtn) {
		endBtn.addEventListener('click', function () {
			if (endBtn.disabled || actionInFlight) return;
			if (!confirm('Kết thúc phiên hỗ trợ này? Khách vẫn có thể nhắn lại để bắt đầu cuộc trò chuyện mới.')) return;
			actionInFlight = true;
			setButtonLoading(endBtn, true);
			postJson(cfg.endUrl, '')
				.then(function (data) {
					if (data && data.ok) {
						updateStatus(data.status || 'closed');
						pollOnce();
					} else {
						alert((data && data.message) ? data.message : 'Không kết thúc được hội thoại.');
					}
				})
				.finally(function () {
					actionInFlight = false;
					setButtonLoading(endBtn, false);
				});
		});
	}

	if (returnAiBtn) {
		returnAiBtn.addEventListener('click', function () {
			if (returnAiBtn.disabled || actionInFlight) return;
			if (!confirm('Trả lại AI xử lý? Bạn sẽ không còn là nhân viên phụ trách.')) return;
			actionInFlight = true;
			setButtonLoading(returnAiBtn, true);
			postJson(cfg.returnAiUrl, '')
				.then(function (data) {
					if (data && data.ok) {
						updateStatus(data.status);
						if (takeBtn) takeBtn.disabled = false;
						pollOnce();
					} else {
						alert((data && data.message) ? data.message : 'Không chuyển được về AI.');
					}
				})
				.finally(function () {
					actionInFlight = false;
					setButtonLoading(returnAiBtn, false);
				});
		});
	}

	function setSidebarOpen(open) {
		if (!layoutEl) return;
		layoutEl.classList.toggle('is-sidebar-open', !!open);
		if (sidebarOpenBtn) sidebarOpenBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
		if (sidebarBackdrop) sidebarBackdrop.hidden = !open;
	}

	if (sidebarOpenBtn) {
		sidebarOpenBtn.addEventListener('click', function () { setSidebarOpen(true); });
	}
	if (sidebarCloseBtn) {
		sidebarCloseBtn.addEventListener('click', function () { setSidebarOpen(false); });
	}
	if (sidebarBackdrop) {
		sidebarBackdrop.addEventListener('click', function () { setSidebarOpen(false); });
	}
	if (sidebarCollapseBtn && layoutEl) {
		sidebarCollapseBtn.addEventListener('click', function () {
			var collapsed = layoutEl.classList.toggle('is-sidebar-collapsed');
			sidebarCollapseBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
		});
	}

	if (cfg.status === 'closed') {
		applyClosedUi();
	}

	if (messagesEl) {
		messagesEl.scrollTop = messagesEl.scrollHeight;
	}

	startPoll();
})();