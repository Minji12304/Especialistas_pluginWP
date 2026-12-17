/* CIMA Especialistas — búsqueda y filtros en el navegador (sin dependencias) */
(function () {
	'use strict';

	function norm(s) { return (s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/\s+/g, ' ').trim(); }
	function matchAll(hay, q) {
		if (!q) { return true; }
		var t = q.split(' '), i;
		for (i = 0; i < t.length; i++) { if (hay.indexOf(t[i]) === -1) { return false; } }
		return true;
	}
	function qs(r, s) { return r.querySelector(s); }
	function qsa(r, s) { return Array.prototype.slice.call(r.querySelectorAll(s)); }
	function urlQuery() { try { return new URLSearchParams(location.search).get('q') || ''; } catch (e) { return ''; } }

	function init(root) {
		var form = qs(root, '.ep-bar'), input = qs(root, '.ep-input'), selS = qs(root, '.ep-sel-spec'), selP = qs(root, '.ep-sel-pav'),
			count = qs(root, '.ep-count'), clear = qs(root, '.ep-clear'), empty = qs(root, '.ep-empty'), more = qs(root, '.ep-more');
		var pp = parseInt(root.getAttribute('data-pp'), 10) || 12, limit = pp;
		var cards = qsa(root, '.ep-card').map(function (li) {
			return {
				el: li,
				name: norm(li.getAttribute('data-n')),
				specs: (li.getAttribute('data-s') || '').split(' ').filter(Boolean),
				pavs: (li.getAttribute('data-p') || '').split(' ').filter(Boolean)
			};
		});

		function apply() {
			var q = norm(input.value), s = selS.value, p = selP.value;
			var f = cards.filter(function (c) {
				return matchAll(c.name, q) && (!s || c.specs.indexOf(s) !== -1) && (!p || c.pavs.indexOf(p) !== -1);
			});
			cards.forEach(function (c) { c.el.hidden = true; });
			f.slice(0, limit).forEach(function (c) { c.el.hidden = false; });
			var shown = Math.min(limit, f.length);
			count.textContent = 'Mostrando ' + (shown === f.length ? shown : shown + ' de ' + f.length) + (f.length === 1 ? ' especialista' : ' especialistas');
			empty.hidden = f.length > 0;
			more.hidden = f.length <= limit;
			clear.hidden = !(q || s || p || limit > pp);
		}
		function reset() { limit = pp; apply(); }

		input.addEventListener('input', reset);
		selS.addEventListener('change', reset);
		selP.addEventListener('change', reset);
		form.addEventListener('submit', function (e) {
			e.preventDefault(); reset();
			var first = qs(root, '.ep-card:not([hidden])');
			if (first && first.getBoundingClientRect().top > window.innerHeight) { first.scrollIntoView({ block: 'center' }); }
		});
		more.addEventListener('click', function () { limit += pp; apply(); });
		clear.addEventListener('click', function () {
			input.value = ''; selS.value = ''; selP.value = ''; limit = pp; apply();
			var top = root.getBoundingClientRect().top;
			if (top < 0) { root.scrollIntoView({ block: 'start' }); }
			input.focus({ preventScroll: true });
		});

		var q0 = urlQuery();
		if (q0) { input.value = q0; }
		apply();
	}

	function boot() { qsa(document, '.cima-ep[data-ep]').forEach(init); }
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', boot); } else { boot(); }
})();
