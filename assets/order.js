/* ParsiSMS order box */
(function () {
	'use strict';

	var cfg = window.parsismsOrder || {};
	var box = document.querySelector('.parsisms-box');
	if (!box) { return; }

	var result = box.querySelector('.parsisms-box__result');

	function post(action, data) {
		var body = new FormData();
		body.append('action', action);
		body.append('nonce', cfg.nonce);
		body.append('order_id', box.getAttribute('data-order'));
		Object.keys(data).forEach(function (k) { body.append(k, data[k]); });
		return fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) { return r.json(); })
			.catch(function () { return { success: false, data: { message: cfg.i18n.error } }; });
	}

	function run(btn, action, data) {
		var buttons = box.querySelectorAll('button');
		buttons.forEach(function (b) { b.disabled = true; });
		result.className = 'parsisms-box__result';
		result.textContent = cfg.i18n.sending;
		post(action, data).then(function (res) {
			buttons.forEach(function (b) { b.disabled = b.hasAttribute('data-locked'); });
			result.textContent = (res.data && res.data.message) || cfg.i18n.error;
			result.classList.add(res.success ? 'is-ok' : 'is-error');
		});
	}

	// Remember buttons disabled by the server so they stay disabled.
	box.querySelectorAll('button[disabled]').forEach(function (b) { b.setAttribute('data-locked', ''); });

	box.addEventListener('click', function (e) {
		var btn = e.target.closest('button[data-action]');
		if (!btn) { return; }
		var action = btn.getAttribute('data-action');
		var code = box.querySelector('#parsisms-tracking').value;

		if (action === 'tracking-save') {
			run(btn, 'parsisms_order_tracking', { code: code });
		} else if (action === 'tracking-send') {
			run(btn, 'parsisms_order_tracking', { code: code, send: 1 });
		} else if (action === 'manual') {
			run(btn, 'parsisms_order_manual', { event: box.querySelector('#parsisms-manual').value });
		}
	});
})();
