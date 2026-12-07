/* Thumbrule: shared behaviour of the plugin pages (confirm dialog, toasts, unsaved changes bar). */
(function () {
	'use strict';

	var QPIFI = window.QPIFI = window.QPIFI || {};
	var i18n = QPIFI.i18n || {};
	var dirty = false;
	var leaving = false;
	var bar = null;
	var mainForm = document.querySelector('form[data-qpifi-dirty]');

	function el(tag, cls) {
		var node = document.createElement(tag);
		if (cls) { node.className = cls; }
		return node;
	}

	/* Collapsible sidebar */
	var app = document.getElementById('qpifi-app');
	var collapseBtn = document.getElementById('qpifi-collapse');
	function setSide(collapsed, save) {
		app.classList.toggle('is-collapsed', collapsed);
		document.body.classList.toggle('qpifi-collapsed', collapsed);
		collapseBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
		collapseBtn.setAttribute('aria-label', collapsed ? (i18n.expand || 'Expand sidebar') : (i18n.collapse || 'Collapse sidebar'));
		collapseBtn.title = collapsed ? (i18n.expand || 'Expand sidebar') : '';
		app.querySelectorAll('.qpifi-side [data-tip]').forEach(function (node) {
			if (collapsed) { node.title = node.getAttribute('data-tip'); } else { node.removeAttribute('title'); }
		});
		if (save && window.setUserSetting) { window.setUserSetting('qpifi_side', collapsed ? 'on' : 'off'); }
	}
	if (app && collapseBtn) {
		setSide(app.classList.contains('is-collapsed'), false);
		collapseBtn.addEventListener('click', function () {
			setSide(!app.classList.contains('is-collapsed'), true);
		});
	}

	/* Toasts */
	QPIFI.toast = function (text, kind) {
		kind = kind || 'info';
		var box = document.querySelector('.qpifi-toasts');
		if (!box) {
			box = el('div', 'qpifi-toasts');
			box.setAttribute('aria-live', 'polite');
			document.body.appendChild(box);
		}
		box.classList.toggle('is-raised', !!(bar && !bar.hidden));
		var key = kind + '|' + text;
		var same = [].slice.call(box.children).filter(function (x) { return x.getAttribute('data-msg') === key; })[0];
		var toast = same || el('div', 'qpifi-toast is-' + kind);

		function close() {
			clearTimeout(toast.qpifiTimer);
			toast.classList.add('is-leaving');
			setTimeout(function () { toast.remove(); }, 180);
		}

		if (same) {
			toast.classList.remove('is-bump');
			void toast.offsetWidth;
			toast.classList.add('is-bump');
		} else {
			toast.setAttribute('data-msg', key);
			toast.setAttribute('role', 'error' === kind ? 'alert' : 'status');
			var icon = el('span', 'qpifi-toast-icon');
			icon.innerHTML = 'ok' === kind ? (i18n.okIcon || '') : ('error' === kind ? (i18n.alertIcon || '') : (i18n.infoIcon || ''));
			var msg = el('span', 'qpifi-toast-text');
			msg.textContent = text;
			var x = el('button', 'qpifi-toast-close');
			x.type = 'button';
			x.setAttribute('aria-label', i18n.dismiss || 'Dismiss');
			x.innerHTML = i18n.closeIcon || '';
			x.addEventListener('click', close);
			toast.appendChild(icon);
			toast.appendChild(msg);
			toast.appendChild(x);
			box.appendChild(toast);
			while (box.children.length > 3) { box.firstElementChild.remove(); }
		}
		clearTimeout(toast.qpifiTimer);
		toast.qpifiTimer = setTimeout(close, 'error' === kind ? 6000 : 4500);
	};

	/* Confirm dialog. Resolves true on OK. */
	QPIFI.confirm = function (opts) {
		opts = opts || {};
		var opener = document.activeElement;
		return new Promise(function (resolve) {
			var back = el('div', 'qpifi-dialog-back');
			var box = el('div', 'qpifi-dialog' + (opts.danger ? ' is-danger' : ''));
			box.setAttribute('role', 'alertdialog');
			box.setAttribute('aria-modal', 'true');
			box.tabIndex = -1;

			var body = el('div', 'qpifi-dialog-body');
			var icon = el('div', 'qpifi-dialog-icon');
			icon.innerHTML = opts.danger ? (i18n.trashIcon || '') : (i18n.infoIcon || '');
			var textWrap = el('div');
			var title = el('h2');
			title.id = 'qpifi-dialog-title';
			title.textContent = opts.title || i18n.confirmTitle || 'Are you sure?';
			textWrap.appendChild(title);
			if (opts.text) {
				var text = el('p');
				text.id = 'qpifi-dialog-text';
				text.textContent = opts.text;
				textWrap.appendChild(text);
				box.setAttribute('aria-describedby', 'qpifi-dialog-text');
			}
			box.setAttribute('aria-labelledby', 'qpifi-dialog-title');
			body.appendChild(icon);
			body.appendChild(textWrap);

			var actions = el('div', 'qpifi-dialog-actions');
			var cancel = el('button', 'qpifi-btn qpifi-btn-ghost');
			cancel.type = 'button';
			cancel.textContent = i18n.cancel || 'Cancel';
			var ok = el('button', 'qpifi-btn qpifi-btn-primary');
			ok.type = 'button';
			ok.textContent = opts.ok || i18n.ok || 'OK';
			actions.appendChild(cancel);
			actions.appendChild(ok);

			box.appendChild(body);
			box.appendChild(actions);
			back.appendChild(box);
			document.body.appendChild(back);
			ok.focus();

			function close(answer) {
				document.removeEventListener('keydown', onKey, true);
				back.remove();
				if (opener && typeof opener.focus === 'function') { opener.focus(); }
				resolve(answer);
			}
			function onKey(e) {
				if (e.key === 'Escape') {
					e.preventDefault();
					close(false);
				} else if (e.key === 'Tab') {
					e.preventDefault();
					(document.activeElement === ok ? cancel : ok).focus();
				}
			}
			document.addEventListener('keydown', onKey, true);
			cancel.addEventListener('click', function () { close(false); });
			ok.addEventListener('click', function () { close(true); });
			back.addEventListener('mousedown', function (e) { if (e.target === back) { close(false); } });
		});
	};

	/* Unsaved changes */
	function showBar() {
		if (!mainForm) { return; }
		if (!bar) {
			bar = el('div', 'qpifi-savebar');
			bar.setAttribute('role', 'region');
			bar.setAttribute('aria-label', i18n.unsaved || '');
			bar.innerHTML = i18n.pencilIcon || '';
			var text = el('span', 'qpifi-savebar-text');
			text.textContent = i18n.unsaved || 'You have unsaved changes.';
			var discard = el('button', 'qpifi-btn qpifi-btn-outline');
			discard.type = 'button';
			discard.textContent = i18n.discard || 'Discard';
			discard.addEventListener('click', function () {
				leaving = true;
				window.location.reload();
			});
			var save = el('button', 'qpifi-btn qpifi-btn-primary');
			save.type = 'button';
			save.textContent = i18n.save || 'Save changes';
			save.addEventListener('click', function () {
				if (typeof mainForm.requestSubmit === 'function') {
					mainForm.requestSubmit();
				} else {
					leaving = true;
					mainForm.submit();
				}
			});
			bar.appendChild(text);
			bar.appendChild(discard);
			bar.appendChild(save);
			document.body.appendChild(bar);
		}
		bar.hidden = false;
		document.body.classList.add('qpifi-has-savebar');
		fitBar();
	}

	/* Line the bar up with the cards in the content column. */
	function fitBar() {
		var content = document.querySelector('.qpifi-content');
		if (!bar || bar.hidden || !content || window.innerWidth <= 782) {
			if (bar) { bar.style.left = ''; bar.style.width = ''; }
			return;
		}
		var r = content.getBoundingClientRect();
		var cs = window.getComputedStyle(content);
		var left = r.left + parseFloat(cs.paddingLeft);
		var width = r.width - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight);
		bar.style.left = left + 'px';
		bar.style.width = width + 'px';
		bar.style.maxWidth = 'none';
	}
	window.addEventListener('resize', fitBar);
	if (window.ResizeObserver) {
		var watched = document.querySelector('.qpifi-content');
		if (watched) { new ResizeObserver(fitBar).observe(watched); }
	}

	QPIFI.markDirty = function () {
		dirty = true;
		showBar();
	};
	QPIFI.isDirty = function () { return dirty && !leaving; };

	if (mainForm) {
		var onEdit = function (e) {
			var t = e.target;
			if (!t || t.form !== mainForm || t.classList.contains('qpifi-value-search')) { return; }
			QPIFI.markDirty();
		};
		mainForm.addEventListener('change', onEdit);
		mainForm.addEventListener('input', onEdit);
		mainForm.addEventListener('submit', function () {
			leaving = true;
			if (bar) { bar.hidden = true; }
		});
		window.addEventListener('beforeunload', function (e) {
			if (QPIFI.isDirty()) {
				e.preventDefault();
				e.returnValue = '';
			}
		});
	}

	/* Leave guard for sidebar and pager links. */
	QPIFI.guard = function () {
		if (!QPIFI.isDirty()) { return Promise.resolve(true); }
		return QPIFI.confirm({ title: i18n.leaveTitle, text: i18n.leaveText, ok: i18n.leaveOk }).then(function (yes) {
			if (yes) { leaving = true; }
			return yes;
		});
	};

	document.addEventListener('click', function (e) {
		var link = e.target.closest('a[data-qpifi-guard]');
		if (link && QPIFI.isDirty()) {
			e.preventDefault();
			QPIFI.guard().then(function (yes) { if (yes) { window.location.href = link.href; } });
			return;
		}

		var trigger = e.target.closest('[data-qpifi-confirm]');
		if (!trigger || trigger.disabled) { return; }
		e.preventDefault();
		QPIFI.confirm({
			title: trigger.getAttribute('data-qpifi-confirm'),
			text: trigger.getAttribute('data-qpifi-text') || '',
			ok: trigger.getAttribute('data-qpifi-ok') || '',
			danger: trigger.getAttribute('data-qpifi-danger') === '1'
		}).then(function (yes) {
			if (!yes) { return; }
			if (trigger.tagName === 'A') {
				window.location.href = trigger.href;
			} else if (trigger.form) {
				leaving = true;
				trigger.form.submit();
			}
		});
	});

	/* Selects that send their GET form on change. */
	document.querySelectorAll('select[data-qpifi-autosubmit]').forEach(function (select) {
		select.addEventListener('change', function () { if (select.form) { select.form.submit(); } });
	});

	/* "Select all" boxes. */
	document.querySelectorAll('input[data-qpifi-check-all]').forEach(function (all) {
		var group = all.getAttribute('data-qpifi-check-all');
		var boxes = function () { return document.querySelectorAll('input[data-qpifi-check="' + group + '"]'); };
		all.addEventListener('change', function () {
			boxes().forEach(function (box) { box.checked = all.checked; });
		});
		boxes().forEach(function (box) {
			box.addEventListener('change', function () {
				var list = Array.prototype.slice.call(boxes());
				var on = list.filter(function (b) { return b.checked; }).length;
				all.checked = on === list.length;
				all.indeterminate = on > 0 && on < list.length;
			});
		});
	});

	/* Switches that show or hide a related section. */
	document.querySelectorAll('input[data-qpifi-reveal]').forEach(function (input) {
		var target = document.getElementById(input.getAttribute('data-qpifi-reveal'));
		if (!target) { return; }
		input.addEventListener('change', function () { target.hidden = !input.checked; });
	});
})();
