/**
 * Clear Consent: settings screen behaviour.
 * Everything here is an enhancement. Without it, all sections show at once
 * and tooltips still open on hover and keyboard focus.
 */
(function () {
	'use strict';

	var root = document.querySelector('.clrc-admin');
	if (!root) { return; }

	/* ---------- sections as tabs ---------- */

	var links = root.querySelectorAll('.clrc-sections a[data-section]');
	var cards = root.querySelectorAll('.clrc-card[data-section]');
	var KEY = 'clrcSection';

	function remember(slug) {
		try { window.sessionStorage.setItem(KEY, slug); } catch (e) { /* storage unavailable */ }
	}

	function recall() {
		try { return window.sessionStorage.getItem(KEY); } catch (e) { return null; }
	}

	function show(slug) {
		var found = false;
		links.forEach(function (a) {
			var on = a.getAttribute('data-section') === slug;
			a.classList.toggle('is-active', on);
			if (on) { a.setAttribute('aria-current', 'true'); found = true; } else { a.removeAttribute('aria-current'); }
		});
		if (!found) { return false; }
		cards.forEach(function (card) { card.hidden = card.getAttribute('data-section') !== slug; });
		// Export and import have their own buttons; there is nothing to save.
		var bar = root.querySelector('.clrc-savebar');
		if (bar) { bar.hidden = slug === 'transfer'; }
		remember(slug);
		return true;
	}

	if (links.length) {
		var fromHash = (window.location.hash || '').replace('#clrc-sec-', '');
		if (!show(fromHash) && !show(recall() || '')) {
			show(links[0].getAttribute('data-section'));
		}
		links.forEach(function (a) {
			a.addEventListener('click', function (e) {
				e.preventDefault();
				var slug = a.getAttribute('data-section');
				show(slug);
				if (window.history && history.replaceState) { history.replaceState(null, '', '#clrc-sec-' + slug); }
			});
		});

		// A field the browser refuses (for example a bad URL) may sit in a
		// hidden section: switch to it so the message is visible.
		var form = document.getElementById('clrc-settings-form');
		if (form) {
			form.addEventListener('invalid', function (e) {
				var card = e.target.closest('.clrc-card[data-section]');
				if (card && card.hidden) { show(card.getAttribute('data-section')); }
			}, true);
		}
	}

	/* ---------- tooltips ---------- */

	function closeAll(except) {
		root.querySelectorAll('.clrc-tip.is-open').forEach(function (tip) {
			if (tip !== except) { setOpen(tip, false); }
		});
	}

	function setOpen(tip, open) {
		tip.classList.toggle('is-open', open);
		var btn = tip.querySelector('.clrc-tip-btn');
		if (btn) { btn.setAttribute('aria-expanded', open ? 'true' : 'false'); }
	}

	// Keep the bubble on screen: flip it to open leftwards near the right edge.
	function place(tip) {
		var text = tip.querySelector('.clrc-tip-text');
		if (!text) { return; }
		tip.classList.remove('is-flipped');
		var width = text.offsetWidth || 280;
		var left = tip.getBoundingClientRect().left;
		if (left + width > document.documentElement.clientWidth - 12) {
			tip.classList.add('is-flipped');
		}
	}

	root.querySelectorAll('.clrc-tip').forEach(function (tip) {
		var btn = tip.querySelector('.clrc-tip-btn');

		tip.addEventListener('mouseenter', function () { place(tip); });
		tip.addEventListener('focusin', function () { place(tip); });
		tip.addEventListener('mouseleave', function () { tip.classList.remove('is-dismissed'); });
		tip.addEventListener('focusout', function () {
			tip.classList.remove('is-dismissed');
			setOpen(tip, false);
		});

		// Tap or click pins the tooltip open, for touch screens.
		btn.addEventListener('click', function (e) {
			e.preventDefault();
			var open = !tip.classList.contains('is-open');
			closeAll(tip);
			tip.classList.remove('is-dismissed');
			place(tip);
			setOpen(tip, open);
		});
	});

	document.addEventListener('keydown', function (e) {
		if (e.key !== 'Escape') { return; }
		root.querySelectorAll('.clrc-tip').forEach(function (tip) {
			if (tip.matches(':hover, :focus-within') || tip.classList.contains('is-open')) {
				setOpen(tip, false);
				tip.classList.add('is-dismissed');
			}
		});
	});

	document.addEventListener('click', function (e) {
		if (!e.target.closest || !e.target.closest('.clrc-tip')) { closeAll(null); }
	});

	/* ---------- banner preview ---------- */

	var preview = document.getElementById('clrc-preview');
	if (preview) {
		var colorMap = {
			'clrc-color-bg': '--p-bg',
			'clrc-color-text': '--p-text',
			'clrc-color-primary': '--p-primary',
			'clrc-color-primary-text': '--p-primary-text'
		};
		Object.keys(colorMap).forEach(function (id) {
			var input = document.getElementById(id);
			if (!input) { return; }
			function sync() { preview.style.setProperty(colorMap[id], input.value); }
			input.addEventListener('input', sync);
			sync();
		});

		preview.querySelectorAll('[data-preview]').forEach(function (node) {
			var input = document.getElementById('clrc-' + node.getAttribute('data-preview').replace(/_/g, '-'));
			if (!input) { return; }
			var fallback = node.textContent;
			input.addEventListener('input', function () {
				node.textContent = input.value.trim() || fallback;
			});
		});
	}
})();
