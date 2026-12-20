(function () {
	'use strict';
	var form = document.getElementById('admReportFilter');
	var loading = document.querySelector('.adm-report-loading');
	if (!form || !loading) {
		return;
	}
	form.addEventListener('submit', function () {
		loading.hidden = false;
	});
})();
