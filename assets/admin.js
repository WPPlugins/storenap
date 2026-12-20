/* StoreNap — settings screen. */
(function () {
	'use strict';
	var cfg = window.ShopClosures || {};

	// Closure rows.
	var tbody = document.querySelector('.sc-ranges tbody');
	var tpl = document.getElementById('sc-range-template');
	var addBtn = document.getElementById('sc-add-range');
	var counter = tbody ? tbody.children.length : 0;

	if (addBtn && tpl && tbody) {
		addBtn.addEventListener('click', function () {
			var html = tpl.innerHTML.replace(/__i__/g, 'n' + counter++);
			tbody.insertAdjacentHTML('beforeend', html);
		});
		tbody.addEventListener('click', function (e) {
			if (e.target.classList.contains('sc-remove')) {
				e.target.closest('tr').remove();
			}
		});
	}

	// Holidays.
	var country = document.getElementById('sc-country');
	var region = document.getElementById('sc-region');
	var list = document.getElementById('sc-holiday-list');
	if (!country || !region || !list) return;

	var skip = [];
	try { skip = JSON.parse(list.getAttribute('data-skip') || '[]'); } catch (e) { skip = []; }

	function el(tag, attrs, text) {
		var n = document.createElement(tag);
		Object.keys(attrs || {}).forEach(function (k) { n.setAttribute(k, attrs[k]); });
		if (text) n.textContent = text;
		return n;
	}

	function load(keepRegion) {
		list.textContent = '';
		if (!country.value) {
			region.innerHTML = '';
			region.appendChild(el('option', { value: '' }, cfg.i18n.none));
			return;
		}
		list.appendChild(el('p', { 'class': 'description' }, cfg.i18n.loading));
		var body = new URLSearchParams({
			action: 'shop_closures_holidays',
			_ajax_nonce: cfg.nonce,
			country: country.value,
			region: keepRegion ? region.value : ''
		});
		fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (!res || !res.success) throw new Error('fail');
				var current = keepRegion ? (region.value || region.getAttribute('data-value')) : '';
				region.innerHTML = '';
				region.appendChild(el('option', { value: '' }, cfg.i18n.none));
				res.data.regions.forEach(function (code) {
					var names = cfg.regionNames || {};
					var o = el('option', { value: code }, names[code] || code);
					if (code === current) o.selected = true;
					region.appendChild(o);
				});
				list.textContent = '';
				var ul = el('ul', { 'class': 'sc-holidays' });
				res.data.dates.forEach(function (h) {
					var li = el('li');
					li.appendChild(el('span', { 'class': 'sc-h-date' }, h.label));
					li.appendChild(el('span', { 'class': 'sc-h-name' }, h.name));
					var lab = el('label', { 'class': 'sc-h-skip' });
					var cb = el('input', { type: 'checkbox', name: 'sc[holidays][skip][]', value: h.date });
					if (skip.indexOf(h.date) !== -1) cb.checked = true;
					lab.appendChild(cb);
					lab.appendChild(document.createTextNode(' ' + cfg.i18n.skip));
					li.appendChild(lab);
					ul.appendChild(li);
				});
				list.appendChild(ul);
			})
			.catch(function () {
				list.textContent = '';
				list.appendChild(el('p', { 'class': 'notice notice-error inline' }, cfg.i18n.error));
			});
	}

	country.addEventListener('change', function () { load(false); });
	region.addEventListener('change', function () { load(true); });
	if (country.value) load(true);
})();
