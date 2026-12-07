/* Thumbrule: Automated Presets rule table. */
(function () {
	'use strict';

	var QPIFI = window.QPIFI || {};
	var data = QPIFI.presets || {};
	var values = data.values || {};
	var t = data.i18n || {};
	var body = document.getElementById('qpifi-rules-body');
	if (!body) { return; }

	var SEARCH_FROM = 15;

	function fmt(text, value) {
		return String(text || '').replace('%s', value);
	}

	/* Value dropdowns are filled from the shared lists only when first used. */
	function fill(row, keepCurrent) {
		var type = row.querySelector('.qpifi-rule-type').value;
		var select = row.querySelector('.qpifi-rule-value');
		var search = row.querySelector('.qpifi-value-search');
		var list = values[type] || [];
		var current = keepCurrent ? select.value : '';
		var currentOption = keepCurrent ? select.querySelector('option[value="' + CSS.escape(current) + '"]') : null;
		var currentLabel = currentOption ? currentOption.textContent : current;
		var query = search && !search.hidden ? search.value.trim().toLowerCase() : '';
		var frag = document.createDocumentFragment();
		var found = false;

		var first = document.createElement('option');
		first.value = '';
		first.textContent = t.select || 'Select';
		frag.appendChild(first);

		list.forEach(function (item) {
			var match = !query || item[1].toLowerCase().indexOf(query) !== -1;
			if (!match && item[0] !== current) { return; }
			var opt = document.createElement('option');
			opt.value = item[0];
			opt.textContent = item[1];
			if (item[0] === current) {
				opt.selected = true;
				found = true;
			}
			frag.appendChild(opt);
		});
		if (current && !found) {
			var keep = document.createElement('option');
			keep.value = current;
			keep.textContent = currentLabel;
			keep.selected = true;
			keep.setAttribute('data-missing', '1');
			frag.appendChild(keep);
		}
		select.innerHTML = '';
		select.appendChild(frag);
		select.setAttribute('data-filled', '1');
		if (search) {
			search.hidden = list.length < SEARCH_FROM;
		}
	}

	function ensureFilled(row) {
		var select = row.querySelector('.qpifi-rule-value');
		if (select.getAttribute('data-filled') !== '1') {
			fill(row, true);
		}
	}

	/* Searchable value picker. The native select stays in the form and holds the value. */
	var MAX_SHOWN = 200;
	var combo = null;

	function comboLabel(row) {
		var select = row.querySelector('.qpifi-rule-value');
		var btn = row.querySelector('.qpifi-combo-btn');
		if (!btn) { return; }
		var opt = select.options[select.selectedIndex];
		var text = opt && opt.value ? opt.textContent : '';
		btn.querySelector('.qpifi-combo-text').textContent = text || t.select || 'Select';
		btn.classList.toggle('is-placeholder', !text);
		btn.title = text;
	}

	function enhance(row) {
		var wrap = row.querySelector('.qpifi-value-wrap');
		if (!wrap || wrap.querySelector('.qpifi-combo-btn')) { return; }
		var old = wrap.querySelector('.qpifi-value-search');
		if (old) { old.remove(); }
		var select = wrap.querySelector('.qpifi-rule-value');
		select.classList.add('qpifi-combo-native');
		select.tabIndex = -1;
		select.setAttribute('aria-hidden', 'true');
		var btn = document.createElement('button');
		btn.type = 'button';
		btn.className = 'qpifi-input qpifi-combo-btn';
		btn.setAttribute('aria-haspopup', 'listbox');
		btn.setAttribute('aria-expanded', 'false');
		btn.setAttribute('aria-label', t.valueLabel || '');
		btn.innerHTML = '<span class="qpifi-combo-text"></span>';
		wrap.insertBefore(btn, select);
		comboLabel(row);
	}

	function place() {
		if (!combo) { return; }
		var r = combo.btn.getBoundingClientRect();
		var pop = combo.pop;
		var width = Math.max(r.width, 300);
		var left = Math.min(r.left, window.innerWidth - width - 12);
		pop.style.width = width + 'px';
		pop.style.left = Math.max(12, left) + 'px';
		var below = window.innerHeight - r.bottom;
		if (below < 260 && r.top > below) {
			pop.style.top = '';
			pop.style.bottom = (window.innerHeight - r.top + 4) + 'px';
		} else {
			pop.style.bottom = '';
			pop.style.top = (r.bottom + 4) + 'px';
		}
	}

	function closeCombo(focusBtn) {
		if (!combo) { return; }
		var btn = combo.btn;
		combo.pop.remove();
		btn.setAttribute('aria-expanded', 'false');
		combo = null;
		document.removeEventListener('mousedown', outside, true);
		window.removeEventListener('scroll', place, true);
		window.removeEventListener('resize', place);
		if (focusBtn) { btn.focus(); }
	}

	function outside(e) {
		if (combo && !combo.pop.contains(e.target) && !combo.btn.contains(e.target)) { closeCombo(false); }
	}

	function setActive(i) {
		var items = combo.list.querySelectorAll('[role="option"]');
		if (!items.length) { combo.active = -1; return; }
		combo.active = Math.max(0, Math.min(items.length - 1, i));
		items.forEach(function (li, n) { li.classList.toggle('is-active', n === combo.active); });
		var cur = items[combo.active];
		combo.input.setAttribute('aria-activedescendant', cur.id);
		cur.scrollIntoView({ block: 'nearest' });
	}

	function render() {
		var row = combo.row;
		var type = row.querySelector('.qpifi-rule-type').value;
		var current = row.querySelector('.qpifi-rule-value').value;
		var words = combo.input.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
		var list = (values[type] || []).filter(function (item) {
			var label = String(item[1]).toLowerCase();
			return words.every(function (w) { return label.indexOf(w) !== -1; });
		});
		if (words.length) {
			var q = words.join(' ');
			list.sort(function (a, b) {
				var x = String(a[1]).toLowerCase(), y = String(b[1]).toLowerCase();
				var ra = x === q ? 0 : (x.indexOf(q) === 0 ? 1 : 2);
				var rb = y === q ? 0 : (y.indexOf(q) === 0 ? 1 : 2);
				return ra - rb;
			});
		}
		combo.list.innerHTML = '';
		var activeAt = 0;
		list.slice(0, MAX_SHOWN).forEach(function (item, n) {
			var li = document.createElement('li');
			li.id = 'qpifi-combo-opt-' + n;
			li.setAttribute('role', 'option');
			li.setAttribute('data-value', item[0]);
			li.textContent = item[1];
			if (String(item[0]) === current) {
				li.setAttribute('aria-selected', 'true');
				li.classList.add('is-selected');
				if (!words.length) { activeAt = n; }
			}
			combo.list.appendChild(li);
		});
		if (!list.length) {
			var none = document.createElement('li');
			none.className = 'qpifi-combo-note';
			none.textContent = t.noMatches || 'Nothing matches.';
			combo.list.appendChild(none);
		} else if (list.length > MAX_SHOWN) {
			var more = document.createElement('li');
			more.className = 'qpifi-combo-note';
			more.textContent = fmt(t.moreMatches || '%s more. Keep typing to narrow the list.', (list.length - MAX_SHOWN).toLocaleString());
			combo.list.appendChild(more);
		}
		setActive(activeAt);
	}

	function pick(li) {
		var row = combo.row;
		var select = row.querySelector('.qpifi-rule-value');
		var value = li.getAttribute('data-value');
		fill(row, false);
		var opt = select.querySelector('option[value="' + CSS.escape(value) + '"]');
		if (!opt) {
			opt = document.createElement('option');
			opt.value = value;
			opt.textContent = li.textContent;
			select.appendChild(opt);
		}
		select.value = value;
		select.dispatchEvent(new Event('change', { bubbles: true }));
		row.classList.remove('is-missing');
		var badge = row.querySelector('.qpifi-cond .qpifi-badge-err');
		if (badge) { badge.remove(); }
		comboLabel(row);
		closeCombo(true);
	}

	function openCombo(btn) {
		closeCombo(false);
		var row = btn.closest('tr');
		var pop = document.createElement('div');
		pop.className = 'qpifi-combo-pop';
		var input = document.createElement('input');
		input.type = 'text';
		input.className = 'qpifi-combo-search';
		input.placeholder = t.search || 'Search';
		input.setAttribute('role', 'combobox');
		input.setAttribute('aria-expanded', 'true');
		input.setAttribute('aria-controls', 'qpifi-combo-list');
		input.setAttribute('aria-autocomplete', 'list');
		input.setAttribute('autocomplete', 'off');
		input.setAttribute('aria-label', t.search || 'Search');
		var list = document.createElement('ul');
		list.id = 'qpifi-combo-list';
		list.className = 'qpifi-combo-list';
		list.setAttribute('role', 'listbox');
		pop.appendChild(input);
		pop.appendChild(list);
		document.body.appendChild(pop);
		combo = { row: row, btn: btn, pop: pop, input: input, list: list, active: -1 };
		btn.setAttribute('aria-expanded', 'true');
		render();
		place();
		input.focus();

		input.addEventListener('input', render);
		input.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowDown') { e.preventDefault(); setActive(combo.active + 1); }
			else if (e.key === 'ArrowUp') { e.preventDefault(); setActive(combo.active - 1); }
			else if (e.key === 'PageDown') { e.preventDefault(); setActive(combo.active + 8); }
			else if (e.key === 'PageUp') { e.preventDefault(); setActive(combo.active - 8); }
			else if (e.key === 'Enter') {
				e.preventDefault();
				var cur = list.querySelectorAll('[role="option"]')[combo.active];
				if (cur) { pick(cur); }
			} else if (e.key === 'Escape') { e.preventDefault(); closeCombo(true); }
			else if (e.key === 'Tab') { closeCombo(false); }
		});
		list.addEventListener('mousedown', function (e) { e.preventDefault(); });
		list.addEventListener('click', function (e) {
			var li = e.target.closest('[role="option"]');
			if (li) { pick(li); }
		});
		list.addEventListener('mousemove', function (e) {
			var li = e.target.closest('[role="option"]');
			if (!li) { return; }
			var items = [].slice.call(list.querySelectorAll('[role="option"]'));
			var n = items.indexOf(li);
			if (n !== combo.active) {
				combo.active = n;
				items.forEach(function (x, k) { x.classList.toggle('is-active', k === n); });
				input.setAttribute('aria-activedescendant', li.id);
			}
		});
		document.addEventListener('mousedown', outside, true);
		window.addEventListener('scroll', place, true);
		window.addEventListener('resize', place);
	}

	body.querySelectorAll('tr.qpifi-rule').forEach(enhance);

	body.addEventListener('click', function (e) {
		var btn = e.target.closest('.qpifi-combo-btn');
		if (!btn) { return; }
		e.preventDefault();
		if (combo && combo.btn === btn) { closeCombo(false); } else { openCombo(btn); }
	});
	body.addEventListener('keydown', function (e) {
		var btn = e.target.closest && e.target.closest('.qpifi-combo-btn');
		if (btn && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
			e.preventDefault();
			openCombo(btn);
		}
	});
	body.addEventListener('change', function (e) {
		if (e.target.classList.contains('qpifi-rule-type')) {
			var row = e.target.closest('tr');
			if (combo && combo.row === row) { closeCombo(false); }
			fill(row, false);
			row.classList.remove('is-missing');
			comboLabel(row);
		}
	});

	/* Image tiles. */
	function markLoaded(img) {
		var tile = img.closest('.qpifi-rule-tile');
		if (tile) { tile.classList.remove('is-loading'); }
	}
	body.querySelectorAll('.qpifi-rule-tile img').forEach(function (img) {
		if (img.complete) {
			markLoaded(img);
		} else {
			img.addEventListener('load', function () { markLoaded(img); });
			img.addEventListener('error', function () { markLoaded(img); });
		}
	});

	function pickImage(tile) {
		if (!window.wp || !wp.media) { return; }
		var row = tile.closest('tr');
		var field = row.querySelector('.qpifi-rule-image');
		var frame = wp.media({
			title: t.modalTitle,
			button: { text: t.modalButton },
			library: { type: 'image' },
			multiple: false
		});
		frame.on('open', function () {
			var id = parseInt(field.value, 10);
			if (id) {
				var att = wp.media.attachment(id);
				att.fetch();
				frame.state().get('selection').reset([att]);
			}
		});
		frame.on('select', function () {
			var att = frame.state().get('selection').first().toJSON();
			var url = att.sizes && att.sizes.thumbnail ? att.sizes.thumbnail.url : att.url;
			field.value = att.id;
			tile.innerHTML = '';
			tile.className = 'qpifi-rule-tile';
			tile.title = att.title || '';
			var img = document.createElement('img');
			img.alt = '';
			img.decoding = 'async';
			img.src = url;
			tile.appendChild(img);
			var over = document.createElement('span');
			over.className = 'qpifi-tile-over';
			over.innerHTML = t.swapIcon || '';
			tile.appendChild(over);
			QPIFI.markDirty();
		});
		frame.open();
	}

	body.addEventListener('click', function (e) {
		var tile = e.target.closest('.qpifi-rule-tile');
		if (tile) {
			e.preventDefault();
			pickImage(tile);
			return;
		}
		var del = e.target.closest('.qpifi-rule-delete');
		if (del) {
			e.preventDefault();
			QPIFI.confirm({ title: t.deleteTitle, text: t.deleteText, ok: t.deleteOk, danger: true }).then(function (yes) {
				if (!yes) { return; }
				del.closest('tr').remove();
				QPIFI.markDirty();
			});
		}
	});

	/* Add rule: next free number on this page. */
	function nextNumber() {
		var max = 0;
		body.querySelectorAll('tr[data-num]').forEach(function (row) {
			max = Math.max(max, parseInt(row.getAttribute('data-num'), 10) || 0);
		});
		if (!max) {
			var offset = document.querySelector('input[name="qpifi_offset"]');
			max = offset ? parseInt(offset.value, 10) || 0 : 0;
		}
		return max + 1;
	}

	function buildRow(num) {
		var name = 'qpifi_rules[' + num + ']';
		var tpl = document.getElementById('qpifi-type-options');
		var row = document.createElement('tr');
		row.className = 'qpifi-rule';
		row.setAttribute('data-num', String(num));

		var tdNum = document.createElement('td');
		tdNum.className = 'qpifi-col-num';
		tdNum.textContent = num.toLocaleString(document.documentElement.lang || undefined);

		var tdImg = document.createElement('td');
		tdImg.className = 'qpifi-col-image';
		var tile = document.createElement('button');
		tile.type = 'button';
		tile.className = 'qpifi-rule-tile is-empty';
		tile.setAttribute('aria-label', fmt(t.imageLabel, num));
		tile.innerHTML = t.plusIcon || '';
		var tileText = document.createElement('span');
		tileText.textContent = t.image || 'Image';
		tile.appendChild(tileText);
		var hidden = document.createElement('input');
		hidden.type = 'hidden';
		hidden.className = 'qpifi-rule-image';
		hidden.name = name + '[image]';
		tdImg.appendChild(tile);
		tdImg.appendChild(hidden);

		var tdCond = document.createElement('td');
		tdCond.className = 'qpifi-col-cond';
		var cond = document.createElement('div');
		cond.className = 'qpifi-cond';
		var when = document.createElement('span');
		when.className = 'qpifi-cond-word';
		when.textContent = t.when || 'When';
		var type = document.createElement('select');
		type.className = 'qpifi-input qpifi-rule-type';
		type.name = name + '[type]';
		type.setAttribute('aria-label', t.typeLabel || '');
		type.innerHTML = tpl ? tpl.innerHTML : '';
		var is = document.createElement('span');
		is.className = 'qpifi-cond-word';
		is.textContent = t.is || 'is';
		var wrap = document.createElement('span');
		wrap.className = 'qpifi-value-wrap';
		var search = document.createElement('input');
		search.type = 'search';
		search.className = 'qpifi-input qpifi-value-search';
		search.placeholder = t.search || 'Search';
		search.setAttribute('aria-label', t.search || 'Search');
		search.hidden = true;
		var value = document.createElement('select');
		value.className = 'qpifi-input qpifi-rule-value';
		value.name = name + '[value]';
		value.setAttribute('aria-label', t.valueLabel || '');
		var blank = document.createElement('option');
		blank.value = '';
		blank.textContent = t.select || 'Select';
		value.appendChild(blank);
		wrap.appendChild(search);
		wrap.appendChild(value);
		cond.appendChild(when);
		cond.appendChild(type);
		cond.appendChild(is);
		cond.appendChild(wrap);
		tdCond.appendChild(cond);

		var tdDel = document.createElement('td');
		tdDel.className = 'qpifi-col-del';
		var del = document.createElement('button');
		del.type = 'button';
		del.className = 'qpifi-icon-btn qpifi-rule-delete';
		del.title = fmt(t.deleteLabel, num);
		del.setAttribute('aria-label', fmt(t.deleteLabel, num));
		del.innerHTML = t.trashIcon || '';
		tdDel.appendChild(del);

		row.appendChild(tdNum);
		row.appendChild(tdImg);
		row.appendChild(tdCond);
		row.appendChild(tdDel);
		return row;
	}

	var add = document.getElementById('qpifi-add-rule');
	if (add) {
		add.addEventListener('click', function (e) {
			e.preventDefault();
			var empty = body.querySelector('.qpifi-rules-empty');
			if (empty) { empty.remove(); }
			var row = buildRow(nextNumber());
			body.appendChild(row);
			enhance(row);
			row.classList.add('is-new');
			setTimeout(function () { row.classList.remove('is-new'); }, 1600);
			row.scrollIntoView({ block: 'center', behavior: 'smooth' });
			row.querySelector('.qpifi-rule-tile').focus({ preventScroll: true });
			QPIFI.markDirty();
		});
	}

	/* A new rule asked for from the Rule Helper: fill the type and value of a fresh row. */
	if (data.prefill && add) {
		var target = null;
		var rows = body.querySelectorAll('tr.qpifi-rule');
		var last = rows.length ? rows[rows.length - 1] : null;
		if (last && !last.querySelector('.qpifi-rule-image').value && !last.querySelector('.qpifi-rule-type').value) {
			target = last;
		} else {
			add.click();
			rows = body.querySelectorAll('tr.qpifi-rule');
			target = rows[rows.length - 1];
		}
		if (target) {
			var typeSelect = target.querySelector('.qpifi-rule-type');
			typeSelect.value = data.prefill.type;
			if (typeSelect.value === data.prefill.type) {
				fill(target, false);
				target.querySelector('.qpifi-rule-value').value = data.prefill.value;
				comboLabel(target);
				target.classList.add('is-new');
				setTimeout(function () { target.classList.remove('is-new'); }, 1600);
				target.scrollIntoView({ block: 'center' });
				QPIFI.markDirty();
			}
		}
	}

	/* Rule search: its own GET form, guarded like the pager links. */
	var searchForm = document.getElementById('qpifi-search-form');
	if (searchForm) {
		searchForm.addEventListener('submit', function (e) {
			if (!QPIFI.isDirty()) { return; }
			e.preventDefault();
			QPIFI.guard().then(function (yes) { if (yes) { searchForm.submit(); } });
		});
	}

	/* Live sample of the title image colours. */
	var sample = document.querySelector('.qpifi-fallback-sample');
	if (sample) {
		var bg = document.querySelector('input[name="qpifi_fallback_bg"]');
		var fg = document.querySelector('input[name="qpifi_fallback_fg"]');
		var paint = function () {
			sample.style.background = bg.value;
			sample.style.color = fg.value;
		};
		bg.addEventListener('input', paint);
		fg.addEventListener('input', paint);
	}

	/* Rules per page (its own form; asks first when there are unsaved changes). */
	var perPage = document.getElementById('qpifi-perpage');
	if (perPage) {
		perPage.addEventListener('change', function () {
			var previous = perPage.getAttribute('data-qpifi-current');
			QPIFI.guard().then(function (yes) {
				if (yes) {
					perPage.form.submit();
				} else {
					perPage.value = previous;
				}
			});
		});
	}
})();
