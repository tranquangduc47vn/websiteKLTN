(function () {
	'use strict';

	function parseDigits(value) {
		return parseInt(String(value || '').replace(/\D/g, ''), 10) || 0;
	}

	function initCommonCost(form) {
		var commonInput = form.querySelector('#common_cost_price');
		if (!commonInput) {
			return;
		}
		var variantInputs = function () {
			return form.querySelectorAll('input[data-variant-cost]');
		};

		commonInput.addEventListener('input', function () {
			var v = parseDigits(commonInput.value);
			variantInputs().forEach(function (inp) {
				inp.value = v > 0 ? String(v) : '';
			});
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		document.querySelectorAll('form[data-submission-cost-form]').forEach(initCommonCost);
	});
})();