/* ParsiSMS admin */
(function () {
	'use strict';

	var cfg = window.parsismsAdmin || {};
	var t = cfg.i18n || {};

	function post(action, data) {
		var body = new FormData();
		body.append('action', action);
		body.append('nonce', cfg.nonce);
		Object.keys(data || {}).forEach(function (k) {
			body.append(k, data[k]);
		});
		return fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) { return r.json(); })
			.catch(function () { return { success: false, data: { message: t.error } }; });
	}

	function msg(res) {
		return (res && res.data && res.data.message) || (res && res.success ? '' : t.error);
	}

	function setResult(el, text, ok) {
		if (!el) { return; }
		el.textContent = text;
		el.classList.toggle('is-ok', !!ok);
		el.classList.toggle('is-error', !ok);
	}

	/* Connection pill */
	var pill = document.querySelector('[data-parsisms-status]');
	function checkBalance(force) {
		if (!pill || !cfg.configured) { return; }
		pill.className = 'parsisms-pill';
		pill.textContent = t.checking;
		post('parsisms_balance', force ? { force: 1 } : {}).then(function (res) {
			if (res.success) {
				pill.classList.add('is-ok');
				pill.textContent = t.connected + ' · ' + t.balance.replace('%s', res.data.amount);
			} else {
				pill.classList.add('is-error');
				pill.textContent = t.notConnected + (msg(res) ? ' · ' + msg(res) : '');
			}
		});
	}
	checkBalance(false);
	if (pill && cfg.configured) {
		pill.addEventListener('click', function () { checkBalance(true); });
	}

	/* Event rows */
	var dataEl = document.getElementById('parsisms-data');
	var data = dataEl ? JSON.parse(dataEl.textContent) : null;
	var ZWNJ = '‌';
	var TOKEN_RE = /%(token(?:20|10|2|3)?)(?![0-9A-Za-z_])/g;

	// Same rules as ParsiSMS_Gateway::prepare_value().
	function prepare(slot, value) {
		value = String(value == null ? '' : value).replace(/\s+/g, ' ').trim();
		if (!value) { return '-'; }
		var limit = data && data.slots[slot] ? parseInt(data.slots[slot].spaces, 10) : -1;
		if (limit < 0) { return value; }
		var parts = value.split(' ');
		if (parts.length - 1 <= limit) { return value; }
		return (parts.slice(0, limit).join(' ') + ' ' + parts.slice(limit).join(ZWNJ)).trim();
	}

	function sampleValue(context, variable) {
		var samples = data && data.samples ? data.samples[context] : null;
		if (samples && Object.prototype.hasOwnProperty.call(samples, variable)) {
			return samples[variable];
		}
		return '[' + (data && data.labels[variable] ? data.labels[variable] : variable) + ']';
	}

	document.querySelectorAll('.parsisms-event').forEach(function (row) {
		var toggle = row.querySelector('.parsisms-event__toggle');
		var body = row.querySelector('.parsisms-event__body');
		var sw = row.querySelector('.parsisms-switch input');
		var tpl = row.querySelector('[data-template]');
		var summary = row.querySelector('.parsisms-event__summary');
		var context = row.getAttribute('data-context');
		var previewBox = row.querySelector('[data-preview-box]');
		var preview = row.querySelector('[data-preview]');
		var warn = row.querySelector('[data-preview-warn]');
		var spaceNote = row.querySelector('[data-space-note]');

		function open(state) {
			body.hidden = !state;
			toggle.setAttribute('aria-expanded', state ? 'true' : 'false');
			row.classList.toggle('is-open', state);
		}

		function template() {
			var name = tpl.value.trim();
			return data && data.templates && name && data.templates[name] ? data.templates[name] : null;
		}

		function refresh() {
			var tp = template();
			var listed = !!(data && data.templates);
			// With a template list: nothing to map until a template is chosen.
			// Unknown text (manual name, or template missing from the list): show every token.
			var used = tp ? tp.slots : (listed && !tpl.value.trim() ? [] : null);

			// Show only the tokens the template uses (all of them when the text is unknown).
			row.querySelectorAll('[data-slot-row]').forEach(function (el) {
				var slot = el.getAttribute('data-slot-row');
				el.hidden = !!used && used.indexOf(slot) === -1;
				// Unused tokens are not saved or sent.
				el.querySelector('select').disabled = el.hidden;
			});
			var noSpaceShown = Array.prototype.some.call(row.querySelectorAll('[data-slot-row]'), function (el) {
				return !el.hidden && parseInt((data && data.slots[el.getAttribute('data-slot-row')] || {}).spaces, 10) === 0;
			});
			spaceNote.hidden = !noSpaceShown;

			// Preview.
			preview.textContent = '';
			if (!tp) {
				previewBox.hidden = true;
				return;
			}
			previewBox.hidden = false;
			var missing = false;
			var last = 0;
			var text = tp.text;
			text.replace(TOKEN_RE, function (match, slot, offset) {
				preview.appendChild(document.createTextNode(text.slice(last, offset)));
				var sel = row.querySelector('[data-slot="' + slot + '"]');
				var el;
				if (sel && sel.value) {
					el = document.createElement('mark');
					el.textContent = prepare(slot, sampleValue(context, sel.value));
				} else {
					el = document.createElement('bdi');
					el.className = 'is-missing';
					el.dir = 'ltr';
					el.textContent = match;
					missing = true;
				}
				preview.appendChild(el);
				last = offset + match.length;
				return match;
			});
			preview.appendChild(document.createTextNode(text.slice(last)));
			warn.hidden = !missing;
		}

		toggle.addEventListener('click', function () { open(body.hidden); });

		sw.addEventListener('change', function () {
			row.classList.toggle('is-on', sw.checked);
			if (sw.checked && !tpl.value.trim()) {
				open(true);
				tpl.focus();
			}
		});

		tpl.addEventListener(tpl.tagName === 'SELECT' ? 'change' : 'input', function () {
			summary.textContent = tpl.value.trim() || t.notSet;
			refresh();
		});
		row.querySelectorAll('[data-slot]').forEach(function (sel) {
			sel.addEventListener('change', refresh);
		});

		refresh();
	});

	/* Reload template list */
	document.querySelectorAll('[data-parsisms-refresh]').forEach(function (btn) {
		btn.addEventListener('click', function () {
			btn.disabled = true;
			btn.textContent = t.loading;
			post('parsisms_templates', {}).then(function (res) {
				if (res.success) {
					window.location.reload();
				} else {
					btn.disabled = false;
					btn.textContent = msg(res);
				}
			});
		});
	});

	/* Tests */
	document.querySelectorAll('[data-parsisms-test]').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var row = btn.closest('.parsisms-event');
			var result = row.querySelector('.parsisms-result');
			var payload = {
				event: row.getAttribute('data-event'),
				phone: row.querySelector('[data-test-phone]').value,
				template: row.querySelector('[data-template]').value
			};
			row.querySelectorAll('[data-slot]:not(:disabled)').forEach(function (sel) {
				payload['tokens[' + sel.getAttribute('data-slot') + ']'] = sel.value;
			});

			btn.disabled = true;
			setResult(result, t.sending, true);
			post('parsisms_test', payload).then(function (res) {
				btn.disabled = false;
				setResult(result, msg(res), res.success);
				if (res.success) { checkBalance(true); }
			});
		});
	});

	/* Log details */
	document.querySelectorAll('.parsisms-log__row').forEach(function (tr) {
		function show() {
			var next = tr.nextElementSibling;
			if (next && next.classList.contains('parsisms-log__detail')) {
				next.remove();
				return;
			}
			var detail = document.createElement('tr');
			detail.className = 'parsisms-log__detail';
			var td = document.createElement('td');
			td.colSpan = tr.children.length;
			td.textContent = t.loading;
			detail.appendChild(td);
			tr.after(detail);

			post('parsisms_log_detail', { id: tr.getAttribute('data-log') }).then(function (res) {
				td.textContent = '';
				if (!res.success) {
					td.textContent = msg(res);
					return;
				}
				[
					[t.messageId, res.data.message_id],
					[t.attempts, String(res.data.attempts)],
					[t.values, res.data.values],
					[t.request, res.data.request],
					[t.response, res.data.response]
				].forEach(function (item) {
					var h = document.createElement('strong');
					h.textContent = item[0];
					var pre = document.createElement('pre');
					pre.dir = 'ltr';
					pre.textContent = item[1];
					td.appendChild(h);
					td.appendChild(pre);
				});
			});
		}
		tr.addEventListener('click', function (e) {
			if (e.target.closest('a')) { return; }
			show();
		});
		tr.addEventListener('keydown', function (e) {
			if (e.key === 'Enter') { show(); }
		});
	});

	/* Confirm clear */
	var clear = document.querySelector('[data-confirm]');
	if (clear) {
		clear.addEventListener('click', function (e) {
			if (!window.confirm(t.confirmClear)) { e.preventDefault(); }
		});
	}
})();
