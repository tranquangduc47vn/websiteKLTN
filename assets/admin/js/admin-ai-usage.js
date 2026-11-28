(function () {
	'use strict';
	var cfg = window.ADM_AI_USAGE_CHART || {};
	var daily = cfg.daily || [];
	var el = document.getElementById('admAiUsageChart');
	if (!el || typeof Chart === 'undefined' || daily.length === 0) {
		return;
	}
	var labels = daily.map(function (r) {
		return r.day;
	});
	new Chart(el.getContext('2d'), {
		type: 'line',
		data: {
			labels: labels,
			datasets: [
				{
					label: 'Requests',
					data: daily.map(function (r) {
						return r.requests;
					}),
					borderColor: '#2563eb',
					tension: 0.25,
					yAxisID: 'y',
				},
				{
					label: 'Input tokens',
					data: daily.map(function (r) {
						return r.input_tokens;
					}),
					borderColor: '#10b981',
					tension: 0.25,
					yAxisID: 'y1',
					hidden: true,
				},
				{
					label: 'Output tokens',
					data: daily.map(function (r) {
						return r.output_tokens;
					}),
					borderColor: '#f59e0b',
					tension: 0.25,
					yAxisID: 'y1',
					hidden: true,
				},
			],
		},
		options: {
			responsive: true,
			interaction: { mode: 'index', intersect: false },
			scales: {
				y: { type: 'linear', position: 'left', beginAtZero: true },
				y1: { type: 'linear', position: 'right', beginAtZero: true, grid: { drawOnChartArea: false } },
			},
		},
	});
})();