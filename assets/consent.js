/**
 * Clear Consent: banner, preferences dialog and consent enforcement.
 * No dependencies. All consent state lives in a first-party cookie so the
 * page HTML can be cached.
 */
(function () {
	'use strict';

	var cfg = window.clrcConfig;
	if (!cfg || window.ClearConsent) {
		return;
	}

	var COOKIE = 'clrc_consent';
	var OPTIONAL = cfg.categories.filter(function (c) { return !c.locked; }).map(function (c) { return c.id; });

	// Cookie name prefixes removed when a category is withdrawn.
	var CLEAR = {
		preferences: [],
		statistics: ['_ga', '_gid', '_gat', '__utm', '_hj', '_clck', '_clsk', '_pk_', 'mp_', 'ajs_', '_fs_', '_ym_'],
		marketing: ['_fbp', '_fbc', '_gcl_', '_uet', '_ttp', '_tt_', 'li_', 'lidc', 'bcookie', '_pin_', '_scid', '__hs', 'hubspotutk', '__kla_id', '_mcid']
	};

	var staleId = null;
	var state = readState();
	var ui = {};
	var lastFocus = null;

	/* ---------- cookie state ---------- */

	function readState() {
		var m = document.cookie.match(/(?:^|; )clrc_consent=([^;]*)/);
		if (!m) { return null; }
		try {
			var d = JSON.parse(decodeURIComponent(m[1]));
			if (d && d.id && d.c) {
				if (d.v === cfg.version) { return d; }
				staleId = d.id; // Policy changed: ask again, keep the same ID.
			}
		} catch (e) { /* unreadable cookie: treat as no consent */ }
		return null;
	}

	function writeState() {
		document.cookie = COOKIE + '=' + encodeURIComponent(JSON.stringify(state)) +
			'; path=/; max-age=' + (cfg.cookieDays * 86400) + '; SameSite=Lax' +
			(location.protocol === 'https:' ? '; Secure' : '');
	}

	function uuid() {
		if (window.crypto && crypto.randomUUID) { return crypto.randomUUID(); }
		var b = new Uint8Array(16);
		(window.crypto || window.msCrypto).getRandomValues(b);
		b[6] = (b[6] & 0x0f) | 0x40;
		b[8] = (b[8] & 0x3f) | 0x80;
		var h = Array.prototype.map.call(b, function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');
		return h.slice(0, 8) + '-' + h.slice(8, 12) + '-' + h.slice(12, 16) + '-' + h.slice(16, 20) + '-' + h.slice(20);
	}

	function normalize(choices) {
		var out = {};
		OPTIONAL.forEach(function (id) { out[id] = !!(choices && choices[id]); });
		return out;
	}

	function all(value) {
		var out = {};
		OPTIONAL.forEach(function (id) { out[id] = value; });
		return out;
	}

	/* ---------- enforcing consent ---------- */

	var queue = [];
	var running = false;

	function activate(cat) {
		document.querySelectorAll('script[type="text/plain"][data-consent="' + cat + '"]').forEach(function (n) {
			queue.push(n);
		});
		runQueue();
		document.querySelectorAll('iframe[data-cc-src][data-consent="' + cat + '"]').forEach(loadIframe);
	}

	// Re-create blocked scripts in document order. Scripts that were not
	// async wait for the previous one, as they would have originally.
	function runQueue() {
		if (running) { return; }
		var old = queue.shift();
		if (!old) { return; }
		if (!old.parentNode) { runQueue(); return; }
		running = true;

		var s = document.createElement('script');
		Array.prototype.forEach.call(old.attributes, function (a) {
			if (a.name !== 'type' && a.name !== 'data-consent' && a.name !== 'data-cc-type') {
				s.setAttribute(a.name, a.value);
			}
		});
		var type = old.getAttribute('data-cc-type');
		if (type) { s.type = type; }

		function next() { running = false; runQueue(); }

		if (old.getAttribute('src')) {
			if (old.hasAttribute('async')) {
				old.parentNode.replaceChild(s, old);
				next();
			} else {
				s.async = false;
				s.onload = s.onerror = next;
				old.parentNode.replaceChild(s, old);
			}
		} else {
			s.text = old.text;
			old.parentNode.replaceChild(s, old);
			next();
		}
	}

	function loadIframe(frame) {
		var src = frame.getAttribute('data-cc-src');
		if (!src) { return; }
		frame.removeAttribute('data-cc-src');
		frame.setAttribute('src', src);
		if (frame._clrcPlaceholder) {
			frame._clrcPlaceholder.remove();
			frame._clrcPlaceholder = null;
			frame.style.display = frame._clrcDisplay || '';
		}
	}

	function placeholders() {
		document.querySelectorAll('iframe[data-cc-src]').forEach(function (frame) {
			if (frame._clrcPlaceholder) { return; }
			var box = el('div', { 'class': 'clrc-root clrc-placeholder' }, [
				el('p', {}, [cfg.text.iframe]),
				el('div', { 'class': 'clrc-actions' }, [
					el('button', { type: 'button', 'class': 'clrc-btn clrc-btn-primary', onclick: function () { loadIframe(frame); } }, [cfg.text.iframeButton]),
					el('button', { type: 'button', 'class': 'clrc-btn clrc-btn-secondary', onclick: openModal }, [cfg.text.floatLabel])
				])
			]);
			applyColors(box);
			if (window.getComputedStyle(frame).position === 'absolute') {
				box.classList.add('clrc-placeholder-fill');
			}
			frame._clrcDisplay = frame.style.display;
			frame._clrcPlaceholder = box;
			frame.style.display = 'none';
			frame.parentNode.insertBefore(box, frame);
		});
	}

	function clearCookies(cat) {
		var prefixes = CLEAR[cat] || [];
		if (!prefixes.length) { return; }
		var parts = location.hostname.split('.');
		var domains = [''];
		for (var i = 0; i < parts.length - 1; i++) {
			domains.push(parts.slice(i).join('.'));
			domains.push('.' + parts.slice(i).join('.'));
		}
		document.cookie.split(';').forEach(function (pair) {
			var name = pair.split('=')[0].trim();
			if (!prefixes.some(function (p) { return name.indexOf(p) === 0; })) { return; }
			domains.forEach(function (d) {
				document.cookie = name + '=; path=/; expires=Thu, 01 Jan 1970 00:00:00 GMT' + (d ? '; domain=' + d : '');
			});
		});
	}

	function consentModeUpdate(c) {
		if (!cfg.consentMode) { return; }
		window.dataLayer = window.dataLayer || [];
		function g() { window.dataLayer.push(arguments); }
		function v(x) { return c[x] ? 'granted' : 'denied'; }
		g('consent', 'update', {
			ad_storage: v('marketing'),
			ad_user_data: v('marketing'),
			ad_personalization: v('marketing'),
			analytics_storage: v('statistics'),
			functionality_storage: v('preferences'),
			personalization_storage: v('preferences')
		});
		g('set', 'ads_data_redaction', !c.marketing);
	}

	// WP Consent API, when that plugin is active.
	function wpConsent(c) {
		window.wp_consent_type = 'optin';
		function push() {
			if (typeof window.wp_set_consent !== 'function') { return false; }
			window.wp_set_consent('functional', 'allow');
			window.wp_set_consent('preferences', c.preferences ? 'allow' : 'deny');
			window.wp_set_consent('statistics', c.statistics ? 'allow' : 'deny');
			window.wp_set_consent('statistics-anonymous', c.statistics ? 'allow' : 'deny');
			window.wp_set_consent('marketing', c.marketing ? 'allow' : 'deny');
			return true;
		}
		try {
			document.dispatchEvent(new CustomEvent('wp_consent_type_defined'));
			if (!push()) { window.addEventListener('load', push, { once: true }); }
		} catch (e) { /* never let another plugin break the banner */ }
	}

	function announce(c) {
		window.dataLayer = window.dataLayer || [];
		window.dataLayer.push({
			event: 'clrc_consent_update',
			clrc_preferences: !!c.preferences,
			clrc_statistics: !!c.statistics,
			clrc_marketing: !!c.marketing
		});
		document.dispatchEvent(new CustomEvent('clrc:consent', { detail: { id: state.id, choices: c } }));
	}

	function apply(c, initial) {
		OPTIONAL.forEach(function (id) { if (c[id]) { activate(id); } });
		if (!initial) { consentModeUpdate(c); }
		wpConsent(c);
		announce(c);
		showId();
	}

	function log(action) {
		if (!cfg.logUrl || !window.fetch) { return; }
		try {
			fetch(cfg.logUrl, {
				method: 'POST',
				keepalive: true,
				credentials: 'omit',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify({ id: state.id, v: state.v, c: state.c, action: action, url: location.pathname })
			}).catch(function () {});
		} catch (e) { /* logging must never block the choice */ }
	}

	function save(choices, action) {
		var prev = state;
		var c = normalize(choices);
		state = { id: (prev && prev.id) || staleId || uuid(), v: cfg.version, t: Math.floor(Date.now() / 1000), c: c };
		writeState();
		log(action);
		hideBanner();
		closeModal();

		var revoked = prev ? OPTIONAL.filter(function (id) { return prev.c[id] && !c[id]; }) : [];
		if (revoked.length) {
			// Scripts that already ran cannot be unloaded: clear their cookies and start clean.
			revoked.forEach(clearCookies);
			consentModeUpdate(c);
			wpConsent(c);
			location.reload();
			return;
		}
		apply(c, false);
		showFloat(true);
	}

	/* ---------- UI ---------- */

	function el(tag, attrs, children) {
		var node = document.createElement(tag);
		Object.keys(attrs || {}).forEach(function (k) {
			if (k === 'onclick') { node.addEventListener('click', attrs[k]); }
			else if (attrs[k] !== false && attrs[k] != null) { node.setAttribute(k, attrs[k] === true ? '' : attrs[k]); }
		});
		(children || []).forEach(function (child) {
			if (child == null) { return; }
			node.appendChild(typeof child === 'string' ? document.createTextNode(child) : child);
		});
		return node;
	}

	function applyColors(node) {
		node.style.setProperty('--clrc-bg', cfg.colors.bg);
		node.style.setProperty('--clrc-text', cfg.colors.text);
		node.style.setProperty('--clrc-primary', cfg.colors.primary);
		node.style.setProperty('--clrc-primary-text', cfg.colors.primaryText);
	}

	function button(label, cls, handler) {
		return el('button', { type: 'button', 'class': 'clrc-btn ' + cls, onclick: handler }, [label]);
	}

	function build() {
		var t = cfg.text;
		var policy = cfg.policyUrl ? el('a', { href: cfg.policyUrl, 'class': 'clrc-link' }, [t.policyLabel]) : null;

		ui.banner = el('div', {
			'class': 'clrc-banner clrc-pos-' + cfg.position,
			role: 'region',
			'aria-label': t.title,
			hidden: true
		}, [
			el('div', { 'class': 'clrc-body' }, [
				el('p', { 'class': 'clrc-title' }, [t.title]),
				el('p', { 'class': 'clrc-text' }, [t.message, policy ? ' ' : null, policy])
			]),
			// Accept and reject carry equal weight; neither is styled as the lesser option.
			el('div', { 'class': 'clrc-actions' }, [
				button(t.customise, 'clrc-btn-secondary', openModal),
				button(t.reject, 'clrc-btn-primary', function () { save(all(false), 'reject_all'); }),
				button(t.accept, 'clrc-btn-primary', function () { save(all(true), 'accept_all'); })
			])
		]);

		ui.toggles = {};
		var list = el('div', { 'class': 'clrc-cats' }, cfg.categories.map(function (cat) {
			var inputId = 'clrc-cat-' + cat.id;
			var input = el('input', {
				type: 'checkbox',
				id: inputId,
				'class': 'clrc-switch',
				role: 'switch',
				checked: cat.locked,
				disabled: cat.locked,
				'aria-describedby': inputId + '-desc'
			});
			if (!cat.locked) { ui.toggles[cat.id] = input; }
			return el('div', { 'class': 'clrc-cat' }, [
				el('div', { 'class': 'clrc-cat-head' }, [
					el('label', { 'for': inputId, 'class': 'clrc-cat-title' }, [cat.title]),
					cat.locked ? el('span', { 'class': 'clrc-always' }, [t.alwaysOn]) : null,
					input
				]),
				el('p', { 'class': 'clrc-cat-desc', id: inputId + '-desc' }, [cat.desc])
			]);
		}));

		ui.idLine = el('p', { 'class': 'clrc-id-line', hidden: true }, [t.consentId + ': ', el('code', { 'data-cc-id': true }, [])]);

		ui.modal = el('div', {
			'class': 'clrc-modal',
			role: 'dialog',
			'aria-modal': 'true',
			'aria-labelledby': 'clrc-modal-title',
			tabindex: '-1'
		}, [
			el('div', { 'class': 'clrc-modal-head' }, [
				el('h2', { id: 'clrc-modal-title', 'class': 'clrc-title' }, [t.modalTitle]),
				el('button', { type: 'button', 'class': 'clrc-close', 'aria-label': t.close, onclick: closeModal }, ['×'])
			]),
			el('div', { 'class': 'clrc-modal-body' }, [
				el('p', { 'class': 'clrc-text' }, [t.modalIntro, policy ? ' ' : null, policy ? policy.cloneNode(true) : null]),
				list,
				ui.idLine
			]),
			el('div', { 'class': 'clrc-actions' }, [
				button(t.reject, 'clrc-btn-primary', function () { save(all(false), 'reject_all'); }),
				button(t.accept, 'clrc-btn-primary', function () { save(all(true), 'accept_all'); }),
				button(t.save, 'clrc-btn-secondary', function () {
					var c = {};
					OPTIONAL.forEach(function (id) { c[id] = ui.toggles[id].checked; });
					save(c, 'custom');
				})
			])
		]);

		ui.overlay = el('div', { 'class': 'clrc-overlay', hidden: true }, [ui.modal]);
		ui.overlay.addEventListener('mousedown', function (e) { if (e.target === ui.overlay) { closeModal(); } });
		ui.overlay.addEventListener('keydown', trapFocus);

		ui.float = el('button', {
			type: 'button',
			'class': 'clrc-float',
			'aria-label': t.floatLabel,
			title: t.floatLabel,
			hidden: true,
			onclick: openModal
		}, [t.floatLabel]);

		ui.root = el('div', { 'class': 'clrc-root', id: 'clrc-root' }, [ui.banner, ui.overlay, ui.float]);
		applyColors(ui.root);
		document.body.appendChild(ui.root);
	}

	function showBanner() { ui.banner.hidden = false; }
	function hideBanner() { ui.banner.hidden = true; }
	function showFloat(on) { ui.float.hidden = !(on && cfg.showFloat); }

	function showId() {
		if (!state) { return; }
		document.querySelectorAll('[data-cc-id]').forEach(function (n) { n.textContent = state.id; });
		ui.idLine.hidden = false;
	}

	function openModal(e) {
		if (e && e.preventDefault) { e.preventDefault(); }
		OPTIONAL.forEach(function (id) { ui.toggles[id].checked = !!(state && state.c[id]); });
		lastFocus = document.activeElement;
		ui.overlay.hidden = false;
		document.documentElement.classList.add('clrc-modal-open');
		ui.modal.focus();
	}

	function closeModal() {
		if (!ui.overlay || ui.overlay.hidden) { return; }
		ui.overlay.hidden = true;
		document.documentElement.classList.remove('clrc-modal-open');
		if (lastFocus && lastFocus.focus) { lastFocus.focus(); }
	}

	function trapFocus(e) {
		if (e.key === 'Escape') { closeModal(); return; }
		if (e.key !== 'Tab') { return; }
		var items = ui.modal.querySelectorAll('button, a[href], input:not([disabled])');
		if (!items.length) { return; }
		var first = items[0];
		var last = items[items.length - 1];
		if (e.shiftKey && (document.activeElement === first || document.activeElement === ui.modal)) {
			e.preventDefault();
			last.focus();
		} else if (!e.shiftKey && document.activeElement === last) {
			e.preventDefault();
			first.focus();
		}
	}

	/* ---------- start ---------- */

	function init() {
		build();

		// Any link to #cookie-settings, or element with .clrc-open-settings, opens the dialog.
		document.addEventListener('click', function (e) {
			var target = e.target.closest ? e.target.closest('.clrc-open-settings, a[href$="#cookie-settings"]') : null;
			if (target && !ui.root.contains(target)) { openModal(e); }
		});

		if (state) {
			apply(state.c, true);
			showFloat(true);
		} else {
			wpConsent(all(false));
			showBanner();
		}
		placeholders();
	}

	window.ClearConsent = {
		open: function () { openModal(); },
		get: function () { return state ? { id: state.id, version: state.v, choices: normalize(state.c) } : null; },
		has: function (cat) { return cat === 'necessary' || !!(state && state.c[cat]); }
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
