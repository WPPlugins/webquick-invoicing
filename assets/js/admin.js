/* WebQuick Invoicing: admin helpers (confirmations, copy buttons, media picker, quote and invoice line editor). */
(function ($) {
	'use strict';

	// Confirmation prompts (links and forms carry data-wqinv-confirm).
	$(document).on('click', 'a[data-wqinv-confirm]', function (e) {
		if (!window.confirm($(this).attr('data-wqinv-confirm'))) {
			e.preventDefault();
		}
	});
	$(document).on('submit', 'form[data-wqinv-confirm]', function (e) {
		if (!window.confirm($(this).attr('data-wqinv-confirm'))) {
			e.preventDefault();
		}
	});

	// Copy buttons.
	$(document).on('click', '[data-wqinv-copy]', function (e) {
		e.preventDefault();
		var btn = $(this);
		var text = btn.attr('data-wqinv-copy');
		function done() {
			var old = btn.text();
			btn.text(WQINV_ADMIN.copied);
			setTimeout(function () { btn.text(old); }, 1500);
		}
		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(text).then(done);
		} else {
			var area = $('<textarea>').val(text).css({ position: 'fixed', opacity: 0 }).appendTo('body');
			area[0].select();
			try { document.execCommand('copy'); done(); } catch (err) { /* nothing to do */ }
			area.remove();
		}
	});

	// Media picker (logo and expense receipts).
	$(document).on('click', '[data-wqinv-media-pick]', function (e) {
		e.preventDefault();
		var btn = $(this);
		var wrap = btn.closest('.wqinv-media');
		var imageOnly = btn.attr('data-wqinv-image') === '1';
		var opts = {
			title: WQINV_ADMIN.chooseImg,
			button: { text: WQINV_ADMIN.useImg },
			multiple: false
		};
		if (imageOnly) { opts.library = { type: 'image' }; }
		var frame = wp.media(opts);
		frame.on('select', function () {
			var a = frame.state().get('selection').first().toJSON();
			wrap.find('input[type=hidden]').val(a.id);
			wrap.find('.wqinv-media-name').text(a.title || a.filename || '');
			var prev = wrap.find('.wqinv-media-preview').empty();
			if (imageOnly && a.url) {
				var src = (a.sizes && a.sizes.medium) ? a.sizes.medium.url : a.url;
				prev.append($('<img>').attr('src', src));
			}
		});
		frame.open();
	});
	$(document).on('click', '[data-wqinv-media-clear]', function (e) {
		e.preventDefault();
		var wrap = $(this).closest('.wqinv-media');
		wrap.find('input[type=hidden]').val('0');
		wrap.find('.wqinv-media-name').text('');
		wrap.find('.wqinv-media-preview').empty();
	});

	// Quote and invoice line editor.
	var $lines = $('#wqinv-lines');
	if (!$lines.length) { return; }

	var M = WQINV_ADMIN.money;
	function num(v) {
		v = String(v).replace(/[\s\u00a0]/g, '');
		if (v.indexOf(',') > -1 && v.indexOf('.') === -1) { v = v.replace(',', '.'); } else { v = v.replace(/,/g, ''); }
		var n = parseFloat(v);
		return isNaN(n) ? 0 : n;
	}
	function money(n) {
		var neg = n < 0;
		var s = Math.abs(n).toFixed(M.decimals).split('.');
		s[0] = s[0].replace(/\B(?=(\d{3})+(?!\d))/g, M.thousand);
		var out = s.join(M.decimal);
		out = M.position === 'after' ? out + ' ' + M.symbol : M.symbol + ' ' + out;
		return (neg ? '-' : '') + out;
	}
	function r2(n) { return Math.round(n * 100) / 100; }

	function recalc() {
		var rows = [];
		var subtotal = 0;
		$lines.find('tbody tr.wqinv-line').each(function () {
			var $r = $(this);
			var net = r2(Math.max(0, num($r.find('.wqinv-qty').val())) * num($r.find('.wqinv-rate').val()));
			var rate = WQINV_ADMIN.taxes[$r.find('.wqinv-tax').val()] || 0;
			$r.find('.wqinv-line-total').text(money(net));
			rows.push({ net: net, rate: rate });
			subtotal += net;
		});
		subtotal = r2(subtotal);
		var dv = Math.max(0, num($('#wqinv-discount-value').val()));
		var discount = $('#wqinv-discount-type').val() === 'fixed' ? Math.min(r2(dv), subtotal) : r2(subtotal * Math.min(100, dv) / 100);
		var tax = 0;
		rows.forEach(function (row) {
			var share = subtotal > 0 ? row.net / subtotal * discount : 0;
			tax += r2((row.net - share) * row.rate / 100);
		});
		tax = r2(tax);
		$('#wqinv-sum-subtotal').text(money(subtotal));
		$('#wqinv-sum-discount').text(discount > 0 ? '-' + money(discount) : money(0));
		$('#wqinv-sum-tax').text(money(tax));
		$('#wqinv-sum-total').text(money(r2(subtotal - discount + tax)));
	}

	var next = $lines.find('tbody tr.wqinv-line').length;
	$('#wqinv-add-line').on('click', function () {
		var html = $('#wqinv-line-template').html().replace(/__i__/g, next++);
		$lines.find('tbody').append($(html).find('tr.wqinv-line'));
		recalc();
	});
	$lines.on('click', '.wqinv-remove', function () {
		if ($lines.find('tr.wqinv-line').length > 1) {
			$(this).closest('tr').remove();
		} else {
			$(this).closest('tr').find('input[type=text], textarea').val('');
		}
		recalc();
	});
	$lines.on('change', '.wqinv-pick', function () {
		var id = parseInt($(this).val(), 10);
		var $r = $(this).closest('tr');
		var item = WQINV_ADMIN.items.filter(function (i) { return i.id === id; })[0];
		if (item) {
			$r.find('textarea').val(item.description);
			$r.find('.wqinv-rate').val(item.rate.toFixed(2));
			$r.find('.wqinv-tax').val(String(item.tax_id));
		}
		recalc();
	});
	$lines.on('input change', 'input, select', recalc);
	$('#wqinv-discount-value, #wqinv-discount-type').on('input change', recalc);
	recalc();
})(jQuery);

// Import: carry on to the next batch automatically.
jQuery(function ($) {
	var next = $('[data-wqinv-next]');
	if (next.length) {
		setTimeout(function () { window.location.href = next.attr('data-wqinv-next'); }, 300);
	}
});
