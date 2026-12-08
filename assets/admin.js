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
				pill.textContent = t.connected + ' · ' + res.data.label;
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

	/* Gateway choice: show only the chosen panel's fields */
	var gwForm = document.querySelector('[data-gateway-form]');
	if (gwForm) {
		var showFields = function () {
			var checked = gwForm.querySelector('input[name="gateway"]:checked');
			gwForm.querySelectorAll('[data-gateway-fields]').forEach(function (box) {
				box.hidden = !checked || box.getAttribute('data-gateway-fields') !== checked.value;
			});
		};
		gwForm.querySelectorAll('input[name="gateway"]').forEach(function (radio) {
			radio.addEventListener('change', showFields);
		});
		showFields();
	}

	/* Event rows */
	var dataEl = document.getElementById('parsisms-data');
	var data = dataEl ? JSON.parse(dataEl.textContent) : null;
	var gw = data ? data.gateway : null;
	var ZWNJ = '‌';

	function tokenRe() {
		return new RegExp(gw.syntax.regex, 'g');
	}

	function slotLabel(slot) {
		return gw.syntax.label.replace('{s}', slot);
	}

	function slotSpaces(slot) {
		return gw.spaces && Object.prototype.hasOwnProperty.call(gw.spaces, slot) ? parseInt(gw.spaces[slot], 10) : -1;
	}

	// Slots used in a template text, in send order.
	function slotsIn(text) {
		var found = [];
		String(text || '').replace(tokenRe(), function (m, slot) {
			if (found.indexOf(slot) === -1) { found.push(slot); }
			return m;
		});
		if (gw.syntax.numeric) {
			found.sort(function (a, b) { return a - b; });
		}
		return found;
	}

	// Same rules as ParsiSMS_Gateway::prepare_value().
	function prepare(slot, value) {
		value = String(value == null ? '' : value).replace(/\s+/g, ' ').trim();
		if (!value) { return '-'; }
		var limit = slotSpaces(slot);
		if (limit < 0) { return value; }
		var parts = value.split(' ');
		if (parts.length - 1 <= limit) { return value; }
		return (parts.slice(0, limit).join(' ') + ' ' + parts.slice(limit).join(ZWNJ)).trim();
	}

	function sampleValue(context, variable) {
		var samples = data.samples ? data.samples[context] : null;
		if (samples && Object.prototype.hasOwnProperty.call(samples, variable)) {
			return samples[variable];
		}
		return '[' + (data.labels[variable] || variable) + ']';
	}

	// A first guess for a named slot (%name%, #ORDER# …) so most templates work without changes.
	// Order matters: specific words first, so "order_total" or "order_status" is not taken for the order number.
	var GUESSES = [
		[/track|rahgiri|post|barcode/i, 'tracking_code'],
		[/total|price|amount|mablagh|sum|cost/i, 'order_total'],
		[/currency/i, 'currency'],
		[/date|tarikh/i, 'order_date'],
		[/status|vaziat/i, 'order_status'],
		[/product|kala|item/i, 'product_name'],
		[/stock|qty|count|mojodi/i, 'stock'],
		[/sku/i, 'sku'],
		[/full|kamel/i, 'full_name'], // Before first/last: "FULLNAME" contains "LNAME".
		[/first|^fname/i, 'first_name'],
		[/last|^lname|family/i, 'last_name'],
		[/order|sefaresh|factor|invoice|number|num|id$/i, 'order_number'],
		[/name|customer|user|nam/i, 'full_name'],
		[/site|shop|store|brand/i, 'site_name']
	];
	function guess(slot, context) {
		// A slot named exactly after a variable ({{order_number}}) is that variable.
		var exact = String(slot).toLowerCase();
		if (data.vars[context] && data.vars[context][exact]) { return exact; }
		for (var i = 0; i < GUESSES.length; i++) {
			if (GUESSES[i][0].test(slot) && data.vars[context] && data.vars[context][GUESSES[i][1]]) {
				return GUESSES[i][1];
			}
		}
		return '';
	}

	// Text of a template in the dropdown: title, id and review state.
	function optionLabel(id, tp) {
		var label = tp && tp.title ? tp.title + ' — ' + id : id;
		if (tp && tp.state === 'pending') { label += ' ' + t.waiting; }
		if (tp && tp.state === 'rejected') { label += ' ' + t.rejected; }
		return label;
	}

	// While a chosen template waits for review, ask the panel again every minute.
	var rowUpdaters = [];
	var pollTimer = null;
	function waitingInUse() {
		return Array.prototype.some.call(document.querySelectorAll('.parsisms-event [data-template]'), function (sel) {
			var tp = data && data.templates ? data.templates[sel.value] : null;
			return tp && tp.state === 'pending';
		});
	}
	function poll() {
		pollTimer = null;
		if (document.hidden) { schedulePoll(); return; }
		post('parsisms_templates_status', {}).then(function (res) {
			if (res.success) {
				var before = data.templates || {};
				data.templates = res.data.templates || {};
				rowUpdaters.forEach(function (fn) { fn(before); });
			}
			schedulePoll();
		});
	}
	function schedulePoll() {
		if (!pollTimer && waitingInUse()) { pollTimer = setTimeout(poll, 60000); }
	}

	document.querySelectorAll('.parsisms-event').forEach(function (row) {
		var toggle = row.querySelector('.parsisms-event__toggle');
		var body = row.querySelector('.parsisms-event__body');
		var sw = row.querySelector('.parsisms-switch input');
		var tpl = row.querySelector('[data-template]');
		var textBox = row.querySelector('[data-text]');
		var slotsBox = row.querySelector('[data-slots]');
		var summary = row.querySelector('.parsisms-event__summary');
		var context = row.getAttribute('data-context');
		var name = row.getAttribute('data-name');
		var saved = JSON.parse(row.getAttribute('data-tokens') || '{}');
		var previewBox = row.querySelector('[data-preview-box]');
		var preview = row.querySelector('[data-preview]');
		var warn = row.querySelector('[data-preview-warn]');
		var spaceNote = row.querySelector('[data-space-note]');
		var mapping = row.querySelector('[data-mapping]');
		var slotsTitle = row.querySelector('[data-slots-title]');
		var current = {}; // slot => chosen variable, kept while the template changes.

		Object.keys(saved).forEach(function (slot) { current[slot] = saved[slot]; });

		function open(state) {
			body.hidden = !state;
			toggle.setAttribute('aria-expanded', state ? 'true' : 'false');
			row.classList.toggle('is-open', state);
		}

		// Template text: typed by the user, or taken from the account's list.
		function templateText() {
			if (textBox && textBox.value.trim()) { return textBox.value; }
			var key = tpl.value.trim();
			if (data.templates && key && data.templates[key]) { return data.templates[key].text; }
			return '';
		}

		function usedSlots() {
			var text = templateText();
			if (text) { return slotsIn(text); }
			var key = tpl.value.trim();
			if (data.templates && key && data.templates[key] && data.templates[key].slots) { return data.templates[key].slots; }
			// Text unknown: gateways with fixed names (Kavenegar) show them all.
			return key ? (gw.fixed || []) : [];
		}

		function buildSlots() {
			var slots = usedSlots();
			slotsBox.textContent = '';
			slots.forEach(function (slot) {
				if (!current[slot]) { current[slot] = guess(slot, context); }

				var wrap = document.createElement('div');
				wrap.className = 'parsisms-slot';
				var code = document.createElement('code');
				code.dir = 'ltr';
				code.textContent = slotLabel(slot);
				var sel = document.createElement('select');
				sel.name = name + '[tokens][' + slot + ']';
				sel.setAttribute('data-slot', slot);
				sel.setAttribute('aria-label', slotLabel(slot));
				var none = document.createElement('option');
				none.value = '';
				none.textContent = '—';
				sel.appendChild(none);
				Object.keys(data.vars[context] || {}).forEach(function (v) {
					var opt = document.createElement('option');
					opt.value = v;
					opt.textContent = data.vars[context][v];
					if (current[slot] === v) { opt.selected = true; }
					sel.appendChild(opt);
				});
				sel.addEventListener('change', function () {
					current[slot] = sel.value;
					renderPreview();
				});
				wrap.appendChild(code);
				wrap.appendChild(sel);
				slotsBox.appendChild(wrap);
			});
			if (spaceNote) {
				spaceNote.hidden = !slots.some(function (s) { return slotSpaces(s) === 0; });
			}
			if (slotsTitle) { slotsTitle.hidden = !slots.length; }
			renderPreview();
		}

		function renderPreview() {
			var text = templateText();
			preview.textContent = '';
			if (!text) {
				previewBox.hidden = true;
				return;
			}
			previewBox.hidden = false;
			var missing = false;
			var last = 0;
			text.replace(tokenRe(), function (match, slot, offset) {
				preview.appendChild(document.createTextNode(text.slice(last, offset)));
				var el;
				if (current[slot]) {
					el = document.createElement('mark');
					// Without sample data the variable's label is shown as is.
					el.textContent = data.samples && data.samples[context] ? prepare(slot, sampleValue(context, current[slot])) : sampleValue(context, current[slot]);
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

		// "Not in the list? Enter a pattern code…": fetch one pattern by code (Mediana lists only its newest).
		var lookup = row.querySelector('[data-lookup]');
		if (tpl.value === '__lookup') { tpl.value = ''; } // A browser may restore the "enter a code" entry.
		var lastChoice = tpl.value;
		if (lookup) {
			var codeInput = lookup.querySelector('[data-lookup-code]');
			var goBtn = lookup.querySelector('[data-lookup-go]');
			var lookupResult = lookup.querySelector('[data-lookup-result]');
			var closeLookup = function () { lookup.hidden = true; setResult(lookupResult, '', true); };
			tpl.addEventListener('change', function (e) {
				if (tpl.value !== '__lookup') { lastChoice = tpl.value; closeLookup(); return; }
				e.stopImmediatePropagation();
				tpl.value = lastChoice;
				lookup.hidden = false;
				codeInput.focus();
			});
			lookup.querySelector('[data-lookup-cancel]').addEventListener('click', closeLookup);
			codeInput.addEventListener('keydown', function (e) {
				if (e.key === 'Enter') { e.preventDefault(); goBtn.click(); }
			});
			goBtn.addEventListener('click', function () {
				goBtn.disabled = true;
				setResult(lookupResult, t.fetching, true);
				post('parsisms_template_lookup', { code: codeInput.value }).then(function (res) {
					goBtn.disabled = false;
					if (!res.success) { setResult(lookupResult, msg(res), false); return; }
					var d = res.data;
					data.templates = data.templates || {};
					data.templates[d.id] = d.template;
					// Offer it in every message's list, above the "enter a code" entry.
					document.querySelectorAll('.parsisms-event select[data-template]').forEach(function (sel) {
						if (sel.querySelector('option[value="' + d.id + '"]')) { return; }
						var opt = document.createElement('option');
						opt.value = d.id;
						opt.textContent = d.label;
						sel.insertBefore(opt, sel.querySelector('option[value="__lookup"]'));
					});
					tpl.value = d.id;
					codeInput.value = '';
					closeLookup();
					tpl.dispatchEvent(new Event('change'));
					schedulePoll();
				});
			});
		}

		tpl.addEventListener(tpl.tagName === 'SELECT' ? 'change' : 'input', function () {
			summary.textContent = tpl.value.trim() || t.notSet;
			buildSlots();
		});
		if (textBox) {
			textBox.addEventListener('input', buildSlots);
		}

		// Create or edit a template in the panel (only for panels that support it).
		var create = row.querySelector('[data-create]');
		var editOpen = create ? create.querySelector('[data-edit-open]') : null;
		var updateEditLink = function () {};
		if (create) {
			var createOpen = create.querySelector('[data-create-open]');
			var box = create.querySelector('[data-create-box]');
			var submit = create.querySelector('[data-create-submit]');
			var titleInput = create.querySelector('[data-create-title]');
			var textInput = create.querySelector('[data-create-text]');
			var editNote = create.querySelector('[data-edit-note]');
			var createResult = create.querySelector('[data-create-result]');
			var cancel = create.querySelector('[data-create-cancel]');
			var heading = create.querySelector('[data-editor-heading]');
			var countEl = create.querySelector('[data-create-count]');
			var footer = (data.gateway && data.gateway.footer) || '';
			var mode = '';

			// The fixed last line (SMS.ir: site address) is shown under the box, not inside it.
			var stripFooter = function (text) {
				text = String(text || '').replace(/\r\n?/g, '\n');
				if (!footer) { return text; }
				var lines = text.split('\n');
				while (lines.length && (lines[lines.length - 1].trim() === '' || lines[lines.length - 1].trim().toLowerCase() === footer.toLowerCase())) {
					lines.pop();
				}
				return lines.join('\n');
			};
			var fullText = function () {
				var text = textInput.value.replace(/\s+$/, '');
				return footer && text.toLowerCase().indexOf(footer.toLowerCase()) === -1 ? text + '\n' + footer : text;
			};
			// Persian SMS: 70 characters, or 67 per part when longer; Latin only: 160 / 153.
			var updateCount = function () {
				if (!countEl) { return; }
				var text = fullText();
				var wide = /[^\x00-\x7F]/.test(text);
				var n = text.length;
				var parts = n <= (wide ? 70 : 160) ? 1 : Math.ceil(n / (wide ? 67 : 153));
				var fa = function (num) { return String(num).replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; }); };
				var local = document.documentElement.lang && document.documentElement.lang.indexOf('fa') === 0;
				countEl.textContent = t.count.replace('%1$s', local ? fa(n) : n).replace('%2$s', local ? fa(parts) : parts);
				countEl.classList.toggle('is-long', parts > 1);
			};
			textInput.addEventListener('input', updateCount);
			cancel.addEventListener('click', function () { closeBox(); });

			var selected = function () {
				var key = tpl.value.trim();
				return data.templates && key && data.templates[key] ? data.templates[key] : null;
			};

			// Editing is offered for a chosen template the panel is not reviewing right now.
			var deleteOpen = create.querySelector('[data-delete-open]');
			var deleteResult = create.querySelector('[data-delete-result]');
			updateEditLink = function () {
				if (deleteOpen) {
					var dt = selected();
					deleteOpen.hidden = !dt || dt.state !== 'rejected';
				}
				if (!editOpen) { return; }
				var tp = selected();
				editOpen.hidden = !tp || tp.state === 'pending';
				if (editOpen.hidden && mode === 'edit') { closeBox(); }
			};

			var closeBox = function () {
				box.hidden = true;
				if (mapping) { mapping.hidden = false; }
				mode = '';
				if (createOpen) { createOpen.setAttribute('aria-expanded', 'false'); }
				if (editOpen) { editOpen.setAttribute('aria-expanded', 'false'); }
			};

			var openBox = function (next) {
				if (!box.hidden && mode === next) { closeBox(); return; }
				mode = next;
				var tp = selected();
				var rules = (data.gateway && data.gateway.title) || {};
				titleInput.readOnly = next === 'edit' && rules.renames === false;
				if (next === 'edit' && tp) {
					titleInput.value = rules.renames === false ? tpl.value : (tp.title || '');
					textInput.value = stripFooter(tp.text);
					heading.textContent = t.edEdit.replace('%s', tp.title ? tp.title + ' — ' + tpl.value : tpl.value);
				} else {
					titleInput.value = create.getAttribute('data-draft-title');
					textInput.value = stripFooter(create.getAttribute('data-draft-text'));
					heading.textContent = t.edNew;
				}
				updateCount();
				cancel.textContent = cancel.getAttribute('data-label-cancel');
				if (mapping) { mapping.hidden = true; }
				editNote.hidden = next !== 'edit';
				submit.hidden = false;
				setResult(createResult, '', true);
				submit.textContent = submit.getAttribute(next === 'edit' ? 'data-label-edit' : 'data-label-create');
				box.hidden = false;
				if (createOpen) { createOpen.setAttribute('aria-expanded', next === 'create' ? 'true' : 'false'); }
				if (editOpen) { editOpen.setAttribute('aria-expanded', next === 'edit' ? 'true' : 'false'); }
				box.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
				titleInput.focus();
			};

			if (createOpen) { createOpen.addEventListener('click', function () { openBox('create'); }); }
			if (editOpen) { editOpen.addEventListener('click', function () { openBox('edit'); }); }

			// Only rejected templates are deleted here (checked again on the server).
			if (deleteOpen) {
				deleteOpen.addEventListener('click', function () {
					var id = tpl.value.trim();
					var tp = selected();
					if (!tp) { return; }
					var others = Array.prototype.filter.call(document.querySelectorAll('.parsisms-event [data-template]'), function (sel) {
						return sel !== tpl && sel.value === id;
					}).length;
					var question = t.confirmDel.replace('%s', tp.title ? tp.title + ' — ' + id : id);
					if (others) { question += '\n' + t.confirmDelUsed.replace('%d', others); }
					if (!window.confirm(question)) { return; }
					deleteOpen.disabled = true;
					setResult(deleteResult, t.deleting, true);
					post('parsisms_delete_template', { template_id: id }).then(function (res) {
						deleteOpen.disabled = false;
						setResult(deleteResult, msg(res), res.success);
						if (!res.success) { return; }
						if (mode === 'edit') { closeBox(); }
						deleteResult.dataset.keep = '1';
						if (data.templates) { delete data.templates[id]; }
						document.querySelectorAll('.parsisms-event [data-template]').forEach(function (sel) {
							var opt = sel.querySelector('option[value="' + id + '"]');
							var wasChosen = sel.value === id;
							if (opt) { opt.remove(); }
							if (wasChosen) {
								sel.value = '';
								sel.dispatchEvent(new Event('change'));
							}
						});
					});
				});
			}

			submit.addEventListener('click', function () {
				// The fixed last line (SMS.ir: the website address) is added to what is sent.
				// Variables the panel refuses (SMS.ir: the site) are taken out in view.
				var refuse = (data.gateway && data.gateway.refuse) || [];
				if (refuse.length) {
					var label = data.gateway.syntax.label;
					var cleaned = textInput.value;
					refuse.forEach(function (slot) {
						var token = label.replace('{s}', slot).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
						cleaned = cleaned.replace(new RegExp(token, 'gi'), '');
					});
					if (cleaned !== textInput.value) {
						textInput.value = cleaned.split('\n').map(function (l) { return l.replace(/\s+$/, ''); }).join('\n').replace(/\n{3,}/g, '\n\n').trim();
					}
				}
				updateCount();
				var tr = (data.gateway && data.gateway.title) || {};
				if (tr.pattern && !(new RegExp(tr.pattern)).test(titleInput.value.trim())) {
					setResult(createResult, tr.help, false);
					titleInput.focus();
					return;
				}
				var payload = {
					event: row.getAttribute('data-event'),
					title: titleInput.value,
					text: fullText()
				};
				if (mode === 'edit') { payload.template_id = tpl.value; }
				submit.disabled = true;
				setResult(createResult, t.sending, true);
				post('parsisms_create_template', payload).then(function (res) {
					submit.disabled = false;
					setResult(createResult, msg(res), res.success);
					if (!res.success) { return; }
					var d = res.data;
					data.templates = data.templates || {};
					data.templates[d.id] = d.template;
					var opt = tpl.querySelector('option[value="' + d.id + '"]');
					if (!opt) {
						opt = document.createElement('option');
						opt.value = d.id;
						tpl.appendChild(opt);
					}
					opt.textContent = d.label;
					opt.disabled = false;
					tpl.value = d.id;
					if (!d.edited) {
						current = {};
						Object.keys(d.tokens || {}).forEach(function (slot) { current[slot] = d.tokens[slot]; });
					}
					buildSlots();
					updateEditLink();
					tpl.dispatchEvent(new Event('change'));
					// Keep the form open so the message stays right under the button that was clicked;
					// hide the button so a second click cannot submit the same template twice.
					submit.hidden = true;
					cancel.textContent = cancel.getAttribute('data-label-close');
				});
			});
		}
		tpl.addEventListener('change', function () { updateEditLink(); });
		updateEditLink();

		// Review state under the dropdown and next to the message name.
		var stateEl = row.querySelector('[data-tpl-state]');
		var renderState = function (before) {
			var key = tpl.value.trim();
			var tp = data.templates && key ? data.templates[key] : null;
			var old = before && key ? before[key] : null;
			var sum = key || t.notSet;
			if (tp && tp.state === 'pending') { sum += ' · ' + t.sumWait; }
			if (tp && tp.state === 'rejected') { sum += ' · ' + t.sumNo; }
			summary.textContent = sum;
			if (!stateEl) { return; }
			stateEl.className = 'parsisms-tplstate';
			if (tp && tp.state === 'pending') {
				stateEl.textContent = t.stateWait;
				stateEl.classList.add('is-wait');
			} else if (tp && tp.state === 'rejected') {
				var canFix = data.gateway && data.gateway.edits;
				stateEl.textContent = tp.reason
					? t.stateNo.replace('%s', tp.reason.replace(/\s+$/, '') + (/[.!?؟]$/.test(tp.reason.trim()) ? '' : '.')) + (canFix ? ' ' + t.stateFix : '')
					: (canFix ? t.stateRej + ' ' + t.stateFix : t.stateNoBare);
				stateEl.classList.add('is-no');
			} else if (tp && old && old.state === 'pending' && tp.approved) {
				stateEl.textContent = t.stateOk;
				stateEl.classList.add('is-ok');
			} else {
				stateEl.textContent = '';
			}
			stateEl.hidden = !stateEl.textContent;
		};
		rowUpdaters.push(function (before) {
			Array.prototype.forEach.call(tpl.options, function (opt) {
				if (opt.value && data.templates[opt.value]) {
					opt.textContent = optionLabel(opt.value, data.templates[opt.value]);
				}
			});
			renderState(before);
			updateEditLink();
			buildSlots();
		});
		tpl.addEventListener('change', function () {
			renderState(null);
			schedulePoll();
			var dr = row.querySelector('[data-delete-result]');
			if (dr && !dr.dataset.keep) { dr.textContent = ''; }
			if (dr) { delete dr.dataset.keep; }
		});
		renderState(null);

		buildSlots();
	});

	schedulePoll();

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
			// The result next to this button (the row has other result boxes, e.g. in the template editor).
			var result = btn.closest('.parsisms-test-row').querySelector('.parsisms-result');
			var payload = {
				event: row.getAttribute('data-event'),
				phone: row.querySelector('[data-test-phone]').value,
				template: row.querySelector('[data-template]').value,
				text: row.querySelector('[data-text]') ? row.querySelector('[data-text]').value : ''
			};
			row.querySelectorAll('[data-slot]').forEach(function (sel) {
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
