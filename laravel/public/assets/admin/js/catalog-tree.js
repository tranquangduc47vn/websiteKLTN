(function () {
	'use strict';

	var tree = document.getElementById('qd-cat-tree');
	if (!tree) return;

	function forEachToggle(fn) {
		tree.querySelectorAll('.qd-cat-tree__toggle:not(.qd-cat-tree__toggle--spacer)').forEach(fn);
	}

	function setExpanded(item, expanded) {
		if (!item) return;
		item.classList.toggle('is-collapsed', !expanded);
		var btn = item.querySelector(':scope > .qd-cat-tree__row .qd-cat-tree__toggle');
		if (btn) {
			btn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
		}
	}

	forEachToggle(function (btn) {
		btn.addEventListener('click', function () {
			var item = btn.closest('.qd-cat-tree__item');
			if (!item) return;
			var expanded = item.classList.contains('is-collapsed');
			setExpanded(item, expanded);
		});
	});

	var expandAll = document.getElementById('qd-cat-expand-all');
	var collapseAll = document.getElementById('qd-cat-collapse-all');

	if (expandAll) {
		expandAll.addEventListener('click', function () {
			tree.querySelectorAll('.qd-cat-tree__item').forEach(function (item) {
				setExpanded(item, true);
			});
		});
	}

	if (collapseAll) {
		collapseAll.addEventListener('click', function () {
			tree.querySelectorAll('.qd-cat-tree__item').forEach(function (item) {
				if (item.querySelector(':scope > .qd-cat-tree__children')) {
					setExpanded(item, false);
				}
			});
		});
	}

	var searchInput = document.getElementById('qd-cat-search');
	if (searchInput && searchInput.form && searchInput.value.trim() === '') {
		searchInput.addEventListener('input', function () {
			var q = searchInput.value.trim().toLowerCase();
			if (q === '') {
				tree.querySelectorAll('.qd-cat-tree__item').forEach(function (item) {
					item.hidden = false;
					if (q === '') {
						return;
					}
				});
				return;
			}

			tree.querySelectorAll('.qd-cat-tree__item').forEach(function (item) {
				var name = (item.getAttribute('data-cat-name') || '').toLowerCase();
				var childMatch = false;
				item.querySelectorAll(':scope .qd-cat-tree__item').forEach(function (child) {
					if (!child.hidden && (child.getAttribute('data-cat-name') || '').toLowerCase().indexOf(q) !== -1) {
						childMatch = true;
					}
				});
				var selfMatch = name.indexOf(q) !== -1;
				var show = selfMatch || childMatch;
				item.hidden = !show;
				if (show && item.querySelector(':scope > .qd-cat-tree__children')) {
					setExpanded(item, true);
				}
			});
		});
	}
})();