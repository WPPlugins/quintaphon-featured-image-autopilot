/* Featured Image Autopilot: Automated Presets rule table. */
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

	body.addEventListener('focusin', function (e) {
		if (e.target.classList.contains('qpifi-rule-value')) { ensureFilled(e.target.closest('tr')); }
	});
	body.addEventListener('mousedown', function (e) {
		if (e.target.classList.contains('qpifi-rule-value')) { ensureFilled(e.target.closest('tr')); }
	});
	body.addEventListener('change', function (e) {
		if (e.target.classList.contains('qpifi-rule-type')) {
			var row = e.target.closest('tr');
			var search = row.querySelector('.qpifi-value-search');
			if (search) { search.value = ''; }
			fill(row, false);
			row.classList.remove('is-missing');
		}
	});
	body.addEventListener('input', function (e) {
		if (e.target.classList.contains('qpifi-value-search')) {
			fill(e.target.closest('tr'), true);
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
			var row = buildRow(nextNumber());
			body.appendChild(row);
			row.querySelector('.qpifi-rule-tile').focus();
			QPIFI.markDirty();
		});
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
