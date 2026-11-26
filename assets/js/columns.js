/* Featured Image Autopilot: set, change and remove featured images from the post list column. */
(function ($) {
	'use strict';

	var QPIFI = window.QPIFI || {};
	var t = QPIFI.i18n || {};

	function note(cell, text, isError) {
		var old = cell.querySelector('.qpifi-cell-note');
		if (old) { old.remove(); }
		var span = document.createElement('span');
		span.className = 'qpifi-cell-note' + (isError ? ' is-error' : '');
		span.textContent = text;
		cell.appendChild(span);
	}

	function send(cell, action, extra, fallback) {
		cell.classList.add('is-busy');
		var payload = $.extend({ action: action, nonce: QPIFI.nonce, post_id: cell.getAttribute('data-post') }, extra || {});
		$.post(QPIFI.ajax, payload, null, 'json').done(function (res) {
			if (res && res.success && res.data && res.data.html) {
				var holder = document.createElement('div');
				holder.innerHTML = res.data.html;
				var fresh = holder.firstElementChild;
				fresh.classList.add('is-fresh');
				cell.replaceWith(fresh);
				return;
			}
			cell.classList.remove('is-busy');
			note(cell, res && res.data && res.data.message ? res.data.message : fallback, true);
		}).fail(function (xhr) {
			cell.classList.remove('is-busy');
			note(cell, xhr && xhr.status === 403 ? t.notAllowed : fallback, true);
		});
	}

	$(document).on('click', '.qpifi-cell .qpifi-pick', function (e) {
		e.preventDefault();
		if (!window.wp || !wp.media) { return; }
		var cell = this.closest('.qpifi-cell');
		var label = this.getAttribute('data-label') || '';
		var frame = wp.media({
			title: label,
			button: { text: label || t.use },
			library: { type: 'image' },
			multiple: false
		});
		frame.on('select', function () {
			var att = frame.state().get('selection').first();
			if (att) {
				send(cell, 'qpifi_column_set', { attachment_id: att.id }, t.notAdded);
			}
		});
		frame.open();
	});

	$(document).on('click', '.qpifi-cell .qpifi-remove', function (e) {
		e.preventDefault();
		send(this.closest('.qpifi-cell'), 'qpifi_column_remove', {}, t.notUpdated);
	});
})(jQuery);
