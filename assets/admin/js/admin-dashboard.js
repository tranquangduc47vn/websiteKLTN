/**
 * Admin dashboard — filter khoảng ngày + Chart.js 4 + KPI loading skeleton
 */
(function () {
	'use strict';

	var customWrap = document.getElementById('admDashCustomRange');
	var periodInputs = document.querySelectorAll('.adm-dash-filter__pills input[name="period"]');
	var kpiRows = document.getElementById('admDashKpiRows');
	var filterForm = document.querySelector('.adm-dash-filter');

	function syncCustomRange() {
		if (!customWrap || !periodInputs.length) {
			return;
		}

		var showCustom = false;
		periodInputs.forEach(function (radio) {
			if (radio.checked && radio.value === 'custom') {
				showCustom = true;
			}
		});

		customWrap.hidden = !showCustom;

		if (showCustom) {
			var fromInput = customWrap.querySelector('input[name="from"]');
			if (fromInput) {
				fromInput.focus();
			}
		}
	}

	function showKpiLoading() {
		if (kpiRows) {
			kpiRows.classList.add('is-loading');
		}
	}

	function submitFilter() {
		if (!filterForm) {
			return;
		}
		showKpiLoading();
		if (typeof filterForm.requestSubmit === 'function') {
			filterForm.requestSubmit();
		} else {
			filterForm.submit();
		}
	}

	if (customWrap && periodInputs.length) {
		periodInputs.forEach(function (radio) {
			radio.addEventListener('change', function () {
				syncCustomRange();
				if (radio.value !== 'custom') {
					submitFilter();
				}
			});
		});
		syncCustomRange();
	}

	if (filterForm) {
		filterForm.addEventListener('submit', showKpiLoading);
		if (customWrap) {
			customWrap.querySelectorAll('input[name="from"], input[name="to"]').forEach(function (input) {
				input.addEventListener('change', function () {
					var from = customWrap.querySelector('input[name="from"]');
					var to = customWrap.querySelector('input[name="to"]');
					var customSelected = false;
					periodInputs.forEach(function (radio) {
						if (radio.checked && radio.value === 'custom') {
							customSelected = true;
						}
					});
					if (customSelected && from && to && from.value && to.value) {
						submitFilter();
					}
				});
			});
		}
	}

	var cfg = window.admDashboardChart;
	if (!cfg || typeof Chart === 'undefined') {
		return;
	}

	var revCtx = document.getElementById('admChartRevenue');
	if (revCtx && revCtx.getContext) {
		new Chart(revCtx.getContext('2d'), {
			type: 'line',
			data: {
				labels: cfg.labels || [],
				datasets: [{
					label: 'Doanh thu',
					data: cfg.revenue || [],
					borderColor: '#2563eb',
					backgroundColor: 'rgba(37, 99, 235, 0.12)',
					fill: true,
					tension: 0.25,
				}],
			},
			options: {
				responsive: true,
				maintainAspectRatio: false,
				animation: false,
				scales: { y: { beginAtZero: true } },
			},
		});
	}

	var ordersCtx = document.getElementById('admChartOrders');
	if (ordersCtx && ordersCtx.getContext) {
		new Chart(ordersCtx.getContext('2d'), {
			type: 'bar',
			data: {
				labels: cfg.labels || [],
				datasets: [{
					label: 'Số đơn',
					data: cfg.orders || [],
					backgroundColor: 'rgba(15, 118, 110, 0.7)',
				}],
			},
			options: {
				responsive: true,
				maintainAspectRatio: false,
				animation: false,
				scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
			},
		});
	}

	var statusCtx = document.getElementById('admChartStatus');
	if (statusCtx && statusCtx.getContext) {
		new Chart(statusCtx.getContext('2d'), {
			type: 'doughnut',
			data: {
				labels: cfg.statusLabels || [],
				datasets: [{
					data: cfg.statusValues || [],
					backgroundColor: ['#f59e0b', '#2563eb', '#0f766e', '#16a34a', '#dc2626'],
				}],
			},
			options: {
				responsive: true,
				maintainAspectRatio: false,
				animation: false,
			},
		});
	}
})();
