/* Featured Image Autopilot: Bulk Manager media pickers and the batch runner. */
(function ($) {
	'use strict';

	var QPIFI = window.QPIFI || {};
	var data = QPIFI.bulk || {};
	var t = data.i18n || {};

	function byId(id) { return document.getElementById(id); }

	function thumbUrl(att) {
		if (att.sizes && att.sizes.thumbnail) { return att.sizes.thumbnail.url; }
		if (att.sizes && att.sizes.medium) { return att.sizes.medium.url; }
		return att.url;
	}

	function miniThumb(att) {
		var span = document.createElement('span');
		span.className = 'qpifi-mini-thumb';
		span.title = att.title || '';
		var img = document.createElement('img');
		img.src = thumbUrl(att);
		img.alt = '';
		img.decoding = 'async';
		span.appendChild(img);
		return span;
	}

	function checkTask(values, fallback) {
		var checked = document.querySelector('input[name="qpifi_task"]:checked');
		if (checked && values.indexOf(checked.value) !== -1) { return; }
		var target = document.querySelector('input[name="qpifi_task"][value="' + fallback + '"]');
		if (target) { target.checked = true; }
	}

	/**
	 * Wire a media modal to a button, a hidden field and a preview element.
	 */
	function picker(buttonId, fieldId, previewId, multiple, title, button, onPick) {
		var btn = byId(buttonId);
		var field = byId(fieldId);
		if (!btn || !field || !window.wp || !wp.media) { return; }
		var frame = null;
		btn.addEventListener('click', function (e) {
			e.preventDefault();
			if (!frame) {
				frame = wp.media({
					title: title,
					button: { text: button },
					library: { type: 'image' },
					multiple: multiple
				});
				frame.on('open', function () {
					var selection = frame.state().get('selection');
					selection.reset();
					field.value.split(',').forEach(function (id) {
						id = parseInt(id, 10);
						if (id) {
							var att = wp.media.attachment(id);
							att.fetch();
							selection.add(att);
						}
					});
				});
				frame.on('select', function () {
					var chosen = frame.state().get('selection').toJSON();
					var preview = byId(previewId);
					field.value = chosen.map(function (a) { return a.id; }).join(',');
					if (preview) {
						preview.innerHTML = '';
						preview.classList.toggle('is-empty', !chosen.length);
						chosen.forEach(function (att) { preview.appendChild(miniThumb(att)); });
					}
					if (onPick) { onPick(chosen); }
				});
			}
			frame.open();
		});
	}

	picker('qpifi-pick-single', 'qpifi-image', 'qpifi-image-preview', false, t.singleTitle, t.singleButton, function () {
		checkTask(['set', 'replace', 'remove'], 'set');
	});
	picker('qpifi-pick-multi', 'qpifi-images', 'qpifi-images-preview', true, t.multiTitle, t.multiButton, function () {
		checkTask(['random'], 'random');
	});
	picker('qpifi-pick-old', 'qpifi-old', 'qpifi-old-preview', true, t.oldTitle, t.oldButton);

	/* Batch runner on the Done step. */
	var run = byId('qpifi-run');
	if (!run) { return; }

	var total = parseInt(run.getAttribute('data-total'), 10) || 0;
	var done = parseInt(run.getAttribute('data-done'), 10) || 0;
	var bar = byId('qpifi-progress-bar');
	var label = byId('qpifi-progress-text');
	var errorBox = byId('qpifi-run-error');
	var retry = byId('qpifi-retry');
	var running = false;
	var fmt;
	try {
		fmt = new Intl.NumberFormat(document.documentElement.lang || undefined);
	} catch (err) {
		fmt = new Intl.NumberFormat();
	}

	function paint() {
		var pct = total ? Math.min(100, Math.round(done / total * 100)) : 100;
		bar.style.width = pct + '%';
		bar.parentNode.setAttribute('aria-valuenow', String(pct));
		label.textContent = (t.progress || '%1$s of %2$s posts').replace('%1$s', fmt.format(done)).replace('%2$s', fmt.format(total));
	}

	function fail(message, canRetry) {
		running = false;
		errorBox.hidden = false;
		errorBox.querySelector('p').textContent = message;
		retry.hidden = !canRetry;
	}

	function finish(html) {
		running = false;
		run.innerHTML = html;
		document.querySelectorAll('.qpifi-tracker .qpifi-track').forEach(function (step) {
			step.classList.remove('is-current');
			step.classList.add('is-done');
			step.removeAttribute('aria-current');
			step.querySelector('.qpifi-track-dot').innerHTML = t.checkIcon || '';
		});
		var tracker = document.querySelector('.qpifi-tracker');
		if (tracker) { tracker.classList.add('is-complete'); }
	}

	function next() {
		running = true;
		errorBox.hidden = true;
		$.ajax({
			url: data.ajax,
			method: 'POST',
			dataType: 'json',
			data: { action: 'qpifi_bulk_batch', nonce: data.nonce }
		}).done(function (res) {
			if (!res || !res.success) {
				fail(res && res.data && res.data.message ? res.data.message : t.failed, false);
				return;
			}
			done = res.data.done;
			total = res.data.total;
			paint();
			if (res.data.finished) {
				finish(res.data.html || '');
			} else {
				next();
			}
		}).fail(function (xhr) {
			var res = xhr && xhr.responseJSON;
			if (res && res.data && res.data.message) {
				fail(res.data.message, false);
			} else {
				fail(t.network, true);
			}
		});
	}

	retry.addEventListener('click', function (e) {
		e.preventDefault();
		next();
	});
	window.addEventListener('beforeunload', function (e) {
		if (running) {
			e.preventDefault();
			e.returnValue = t.leave || '';
		}
	});

	paint();
	next();
})(jQuery);
