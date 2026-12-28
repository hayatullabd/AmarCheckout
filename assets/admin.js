jQuery(function ($) {
	'use strict';
	var $form = $('.ac-editor[data-id]'), $toast = $('.ac-toast'), toastTimer, n = Date.now();

	function toast(text, bad) {
		clearTimeout(toastTimer);
		$toast.text(text).toggleClass('bad', !!bad).addClass('show');
		toastTimer = setTimeout(function () { $toast.removeClass('show'); }, bad ? 6000 : 2200);
	}

	var menuAt = 0;
	window.addEventListener('scroll', function () { if (Date.now() - menuAt > 250) { $('.ac-menu[open]').prop('open', false); } }, true);

	/* dialogs, menus, live switch in the list */
	$(document).on('click', '[data-open]', function () {
		// Not modal: the product search list lives in <body> and would end up behind a modal dialog.
		var d = document.getElementById(this.dataset.open);
		d.show();
		$(d).find('input[type=text]').first().trigger('focus');
	}).on('click', '[data-close]', function () {
		$(this).closest('dialog')[0].close();
	}).on('click', function (e) {
		$('.ac-menu[open]').each(function () { if (!this.contains(e.target)) { this.open = false; } });
	}).on('click', '.ac-menu summary', function () {
		// Fixed position: a short table must not cut the menu off.
		menuAt = Date.now();
		var r = this.getBoundingClientRect(), box = this.nextElementSibling, up = r.bottom + 150 > window.innerHeight;
		$(box).css({ position: 'fixed', right: Math.max(8, document.documentElement.clientWidth - r.right), top: up ? 'auto' : r.bottom + 4, bottom: up ? window.innerHeight - r.top + 4 : 'auto' });
	}).on('click', '.ac-copy', function () {
		this.select();
		if (navigator.clipboard) { navigator.clipboard.writeText(this.value).then(function () { toast('Copied'); }, function () {}); }
	}).on('change', '.ac-live', function () {
		var box = this, on = box.checked;
		$.post(ajaxurl, { action: 'amarco_status', nonce: amarcoAdmin.nonce, id: box.dataset.id, live: on ? 1 : '' }).done(function (r) {
			if (r && r.success) { toast(on ? 'Flow is live' : 'Flow is off. The form is hidden on your page.'); } else { fail(); }
		}).fail(fail);
		function fail() { box.checked = !on; toast('Could not change it. Reload the page and try again.', true); }
	});
	$(document).on('keydown', function (e) { if (e.key === 'Escape' && !$('.select2-container--open').length) { $('.ac-dialog[open]').each(function () { this.close(); }); } });

	/* flow list */
	function filter() {
		var q = $('.ac-search input').val().toLowerCase().trim(), st = $('.ac-filter').val(), n = 0;
		$('.ac-flows tbody tr').each(function () {
			var ok = (!st || this.dataset.status === st) && this.dataset.name.indexOf(q) > -1;
			this.hidden = !ok;
			if (!ok) { $(this).find('.ac-one').prop('checked', false); } // Never export a row that is not on screen.
			n += ok ? 1 : 0;
		});
		$('.ac-flows').next('.ac-noval').prop('hidden', n > 0);
		picked();
	}
	// A file above the server's limit would only come back as an error or an empty page: say it at once.
	$(document).on('change', '#ac-file', function () {
		var max = +$(this).data('max'), all = +$(this).data('all'), sum = 0, big = '';
		$.each(this.files, function () { sum += this.size; if (max && this.size > max) { big = this.name; } });
		this.setCustomValidity(big ? big + ' is too large for this server. Export fewer flows at a time.' : all && sum > all * 0.95 ? 'These files are too large together. Choose fewer at a time.' : '');
		this.reportValidity();
	});
	// Ticked flows go into one file. Nothing ticked: all of them.
	function picked() {
		var ids = $('.ac-one:checked').map(function () { return this.value; }).get(), $a = $('.ac-export'), rows = $('.ac-flows tbody tr:not([hidden])').length;
		if (!$a.length) { return; }
		$a.attr('href', $a.attr('href').replace(/([?&]id=)[^&]*/, '$1' + (ids.length ? ids.join(',') : 'all'))).find('span').text(ids.length ? 'Export selected (' + ids.length + ')' : 'Export all');
		$('.ac-all').prop({ checked: ids.length > 0 && ids.length === rows, indeterminate: ids.length > 0 && ids.length < rows });
	}
	$(document).on('change', '.ac-one', picked).on('change', '.ac-all', function () { $('.ac-flows tbody tr:not([hidden]) .ac-one').prop('checked', this.checked); picked(); });
	picked();
	$(document).on('input', '.ac-search input', filter).on('change', '.ac-filter', filter).on('change', '.ac-jump', function () { location.href = this.value; });

	/* chart: one metric at a time, one axis */
	$('.ac-chartbox').each(function () {
		var $box = $(this), data = $box.data('series'), sym = $box.data('money'), plot = $box.find('.ac-chart')[0], metric = 'revenue', NS = 'http://www.w3.org/2000/svg';
		function show(v) { var t = Math.round(v).toLocaleString('en-US'); return metric === 'revenue' ? $.trim(sym) + ' ' + t : t; }
		function el(tag, at, parent, text) {
			var e = document.createElementNS(NS, tag);
			for (var k in at) { e.setAttribute(k, at[k]); }
			if (text !== undefined) { e.textContent = text; }
			parent.appendChild(e);
			return e;
		}
		function nice(m) {
			var step = Math.pow(10, Math.floor(Math.log10(m / 4))), r = m / 4 / step;
			return Math.max(1, step * (r > 5 ? 10 : r > 2 ? 5 : r > 1 ? 2 : 1));
		}
		function draw() {
			plot.textContent = '';
			var vals = data.map(function (d) { return d[metric]; }), max = Math.max.apply(null, vals), name = $box.find('[data-metric=' + metric + '] span').text();
			if (data.length < 2 || !max) {
				$('<p class="ac-noval">').text(max ? 'Choose 7 days or more to see a chart.' : 'No data for this period yet.').appendTo(plot);
				return;
			}
			var W = plot.clientWidth, H = 260, st = nice(max), top = Math.ceil(max / st) * st, L = 14 + show(top).length * 7.500, R = 14, T = 14, B = 30;
			var svg = el('svg', { width: W, height: H }, plot), x = function (i) { return L + i * (W - L - R) / (data.length - 1); }, y = function (v) { return T + (1 - v / top) * (H - T - B); };
			for (var g = 0; g <= top + 0.001; g += st) {
				el('line', { x1: L, x2: W - R, y1: y(g), y2: y(g), 'class': 'g' }, svg);
				el('text', { x: L - 8, y: y(g) + 4, 'text-anchor': 'end' }, svg, show(g));
			}
			var every = Math.ceil(data.length / Math.max(2, Math.floor((W - L) / 80)));
			data.forEach(function (d, i) {
				if (i % every === 0) { el('text', { x: x(i), y: H - 8, 'text-anchor': i ? (i === data.length - 1 ? 'end' : 'middle') : 'start' }, svg, d.d); }
			});
			var line = vals.map(function (v, i) { return (i ? 'L' : 'M') + x(i).toFixed(1) + ' ' + y(v).toFixed(1); }).join('');
			el('path', { d: line + 'L' + x(data.length - 1) + ' ' + y(0) + 'L' + x(0) + ' ' + y(0) + 'Z', 'class': 'a' }, svg);
			el('path', { d: line, 'class': 'l' }, svg);
			var cross = el('line', { y1: T, y2: H - B, 'class': 'c', visibility: 'hidden' }, svg), dot = el('circle', { r: 5, 'class': 'd', visibility: 'hidden' }, svg), $tip = $('<div class="ac-tip" hidden>').appendTo(plot);
			svg.addEventListener('pointermove', function (e) {
				var px = e.clientX - svg.getBoundingClientRect().left, i = Math.max(0, Math.min(data.length - 1, Math.round((px - L) / (W - L - R) * (data.length - 1))));
				cross.setAttribute('x1', x(i));
				cross.setAttribute('x2', x(i));
				dot.setAttribute('cx', x(i));
				dot.setAttribute('cy', y(vals[i]));
				cross.setAttribute('visibility', 'visible');
				dot.setAttribute('visibility', 'visible');
				$tip.empty().append($('<b>').text(show(vals[i])), $('<span>').text(name + ', ' + data[i].d)).prop('hidden', false).css({ left: Math.min(W - 150, Math.max(0, x(i) + (x(i) > W / 2 ? -152 : 12))), top: Math.max(0, y(vals[i]) - 50) });
			});
			svg.addEventListener('pointerleave', function () {
				cross.setAttribute('visibility', 'hidden');
				dot.setAttribute('visibility', 'hidden');
				$tip.prop('hidden', true);
			});
		}
		$box.on('click', '[data-metric]', function () {
			metric = this.dataset.metric;
			$box.find('[data-metric]').attr('aria-pressed', 'false');
			this.setAttribute('aria-pressed', 'true');
			draw();
		});
		new ResizeObserver(function () { draw(); }).observe($box[0]);
	});

	/* Google key check, from this browser, the same way a customer's browser uses it */
	$('.ac-maptest').on('click', function () {
		var $out = $('.ac-mapresult'), key = $('#ac-gmap').val().trim(), $b = $(this), over = false;
		function say(t, good) { over = true; $b.prop('disabled', false); $out.text(t).css('color', good ? '#086239' : '#b3261e'); }
		if (!key) { say('Paste a key first.'); return; }
		if (key !== this.dataset.key) { say('Save the settings first, then test.'); return; }
		$b.prop('disabled', true);
		$out.text('Checking...').css('color', '');
		window.gm_authFailure = function () { say('Google refused this key. Check billing, that Maps JavaScript API is enabled, and the website limit of the key.'); };
		window.amarcoMapTest = function () {
			window.google.maps.importLibrary('places').then(function (p) {
				return p.AutocompleteSuggestion.fetchAutocompleteSuggestions({ input: 'Dhanmondi', sessionToken: new p.AutocompleteSessionToken() });
			}).then(function (r) { if (!over) { say('The key works. Google returned ' + r.suggestions.length + ' suggestions.', true); } }).catch(function (e) { if (!over) { say('Google answered: ' + String(e && e.message || e).slice(0, 200) + ' Check that Places API (New) is enabled.'); } });
		};
		if (window.google && window.google.maps) { window.amarcoMapTest(); return; }
		var s = document.createElement('script');
		s.async = true;
		s.onerror = function () { say('Google could not be reached.'); };
		s.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(key) + '&v=weekly&loading=async&libraries=places&callback=amarcoMapTest';
		document.head.append(s);
	});

	/* Meta test event */
	$('.ac-pixeltest').on('click', function () {
		var $b = $(this).prop('disabled', true), $out = $('.ac-pixelresult').text('Sending...').css('color', '');
		$.post(ajaxurl, { action: 'amarco_pixel_test', nonce: amarcoAdmin.nonce }).always(function (r) {
			var ok = r && r.success, m = r && r.data && r.data.message;
			$b.prop('disabled', false);
			$out.text(m || 'No answer. Try again.').css('color', ok ? '#086239' : '#b3261e');
		});
	});

	if (!$form.length) { return; }

	/* tabs */
	var tab = '', dirty = false, saving = null, tabbed = false;
	function open(name, past) {
		if (tab === name) { return; }
		tab = name;
		$('.ac-panel').each(function () { this.hidden = this.dataset.panel !== name; });
		$('.ac-nav button').each(function () { if (this.dataset.tab === name) { this.setAttribute('aria-current', 'page'); } else { this.removeAttribute('aria-current'); } });
		$form.toggleClass('home', name === 'steps');
		$('.ac-navset').each(function () {
			var mine = !!this.querySelector('[data-tab="' + name + '"]');
			this.hidden = !mine;
			if (mine) { $('.ac-cnow').text(this.dataset.title); }
		});
		var u = new URL(location.href);
		u.searchParams.set('tab', name);
		u.searchParams.delete('imported');
		if (!past) { history[tabbed ? 'pushState' : 'replaceState']({ tab: name }, '', u); }
		tabbed = true;
		window.scrollTo(0, 0);
		// On small screens the menu is one sliding row: bring the open item into view.
		var nav = $('.ac-nav')[0], cur = $(nav).find('[aria-current]')[0];
		if (cur) { nav.scrollLeft += cur.getBoundingClientRect().left - nav.getBoundingClientRect().left - 40; }
	}
	$form.on('click', 'button[data-tab]', function () { open(this.dataset.tab); });
	window.addEventListener('popstate', function (e) { if (e.state && e.state.tab) { open(e.state.tab, true); } });

	/* unsaved state */
	function mark() {
		dirty = true;
		$('.ac-state').text('Unsaved changes').addClass('dirty');
		$form.addClass('unsaved');
	}
	$form.on('input change', function (e) { if (e.target.name) { mark(); } });
	window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

	/* Step names are saved on their own when the box is left. Enter saves, Escape takes it back. */
	var names = {};
	$form.on('keydown', '.ac-sname input', function (e) {
		if (e.key === 'Enter') { e.preventDefault(); this.blur(); }
		if (e.key === 'Escape') { this.value = this.defaultValue; this.blur(); }
	}).on('change blur', '.ac-sname input', function () {
		var box = this, kind = box.dataset.step, old = box.defaultValue, name = $.trim(box.value);
		if (!name) { box.value = old; return; }
		if (name === old) { return; }
		box.defaultValue = names[kind] = name;
		$.post(ajaxurl, { action: 'amarco_name', nonce: amarcoAdmin.nonce, id: $form.data('id'), kind: kind, name: name }).then(function (r) {
			if (!r || !r.success) { return $.Deferred().reject(r && r.data && r.data.message); }
			toast('Name saved');
		}).fail(function (m) {
			if (names[kind] !== name) { return; } // A newer name is on its way.
			delete names[kind];
			$('.ac-sname input[data-step=' + kind + ']').val(old).prop('defaultValue', old);
			toast(typeof m === 'string' ? m : 'Could not save the name. Check your internet, then try again.', true);
		});
	});

	function save() {
		if (saving) { return saving; }
		var $b = $('.ac-save').prop('disabled', true), data = $form.serializeArray();
		data.unshift({ name: 'action', value: 'amarco_save' }, { name: 'nonce', value: amarcoAdmin.nonce }, { name: 'id', value: $form.data('id') });
		data.push({ name: 'end', value: 1 });
		dirty = false;
		$('.ac-state').text('Saving...').removeClass('dirty');
		saving = $.post(ajaxurl, $.param(data)).then(function (r) {
			if (!r || !r.success) { return $.Deferred().reject(r && r.data && r.data.message); }
			$('[data-panel=steps]').html(r.data.steps);
			$.each(names, function (k, v) { $('.ac-sname input[data-step=' + k + ']').val(v).prop('defaultValue', v); });
			if (!dirty) { $('.ac-state').text('Saved'); $form.removeClass('unsaved'); }
			if (!dirty) { $.each(r.data.slugs, function (k, html) { $('.ac-slugbox[data-kind=' + k + ']').replaceWith(html); }); }
			$('.ac-cname').text($('.ac-title').val());
			toast('Saved');
		}).fail(function (m) {
			dirty = true;
			$('.ac-state').text('Not saved').addClass('dirty');
			toast(typeof m === 'string' ? m : 'Could not save. Check your internet, then try again.', true);
		}).always(function () { $b.prop('disabled', false); saving = null; });
		return saving;
	}
	$form.on('submit', function (e) { e.preventDefault(); save(); });
	$(document).on('keydown', function (e) {
		if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); save(); }
	});
	// Opening the page editor must never lose what was just typed.
	$form.on('click', '.ac-savefirst', function (e) {
		if (!dirty) { return; }
		e.preventDefault();
		var href = this.href;
		save().then(function () { location.href = href; });
	});

	// Draft or Published takes effect at once, like a switch.
	$form.on('change', '.ac-pub input', function () { save(); });
	function fit() { if (window.CSS && CSS.supports('field-sizing', 'content')) { return; } var t = $('.ac-title')[0]; t.style.width = Math.min(34, Math.max(6, t.value.length + 2)) + 'ch'; }
	$form.on('input', '.ac-title', fit);
	fit();

	/* what the customer pays after the discount, while typing */
	function pays($r) {
		var num = function (s) { return parseFloat($r.find(s).val()) || 0; }, type = $r.find('.ac-disc select').val(), v = num('.ac-disc input'),
			base = $r.find('.ac-rp').val() !== '' ? num('.ac-rp') : (parseFloat($r.attr('data-unit')) || 0) * (num('[name$="[qty]"]') || 1),
			end = type === 'percent' ? base - base * Math.min(100, v) / 100 : type === 'fixed' ? base - v : base;
		$r.find('.ac-disc input').prop('hidden', type === 'none');
		$r.find('.ac-pays').text(type !== 'none' && v > 0 && base > 0 ? 'Customer pays ' + $.trim($r.find('.ac-money b').first().text()) + ' ' + (Math.round(Math.max(0, end) * 100) / 100).toLocaleString('en-US') : '');
	}
	function dval(radio) {
		var p = radio.name.replace(/^amarco\[(.+)_dtype\]$/, '$1');
		$('#ac-' + p + '_dval').closest('.ac-f').prop('hidden', $form.find('[name="amarco[' + p + '_dtype]"]:checked').val() === 'none');
	}
	$('.ac-orow').each(function () { pays($(this)); });
	$form.find('[name$="_dtype]"]:checked').each(function () { dval(this); });

	/* rows */
	$('.ac-rows').sortable({ handle: '.ac-grip', axis: 'y', tolerance: 'pointer', forcePlaceholderSize: true, update: mark });
	function oneArea() {
		var $a = $form.find('.ac-rows .ac-area');
		if (!$a.filter(':checked').length) { $a.first().prop('checked', true); }
	}
	$form.on('click', '.ac-add', function () {
		var $box = $(this).parent(), key = 'c_';
		while (key.length < 10) { key += Math.random().toString(36).slice(2, 10 - key.length + 2); }
		var $row = $($.parseHTML($.trim($box.children('.ac-tpl').html().replace(/__i__/g, n++).replace(/__k__/g, key))));
		$box.children('.ac-rows').children('details').prop('open', false);
		$box.children('.ac-rows').append($row);
		$(document.body).trigger('wc-enhanced-select-init');
		$row.filter('details,div').find('input[type=text]').first().trigger('focus');
		oneArea();
		mark();
	}).on('change', '[name="amarco[own_ship]"]', function () {
		$form.find('.ac-own').prop('hidden', !this.checked);
		$form.find('.ac-woo').prop('hidden', this.checked);
	}).on('change', '.ac-area', function () {
		// Exactly one area stays selected, so switching one off is not possible.
		$form.find('.ac-area').not(this).prop('checked', false);
		this.checked = true;
	}).on('click', '.ac-del', function () {
		$(this).closest('.ac-row').remove();
		oneArea();
		mark();
	}).on('click', '.ac-grip', function (e) {
		e.preventDefault();
	}).on('input', '.ac-rn', function () {
		var $r = $(this).closest('.ac-row'), p = $r.find('.wc-product-search option:selected').text().replace(/\s*\([^)]*\)\s*$/, '');
		$r.find('.ac-rname b').text(this.value || p || 'New');
	}).on('change', '.ac-row .wc-product-search', function () {
		var $r = $(this).closest('.ac-row');
		$r.find('.ac-rname small:not(.ac-pays)').text(this.value ? 'Save to see its price' : 'Select a product');
		$r.find('.ac-rn').trigger('input');
		$r.attr('data-unit', 0);
		pays($r);
	}).on('input change', '.ac-orow input[type=number], .ac-disc select', function () {
		pays($(this).closest('.ac-row'));
	}).on('change', '[name$="_dtype]"]', function () {
		dval(this);
	}).on('change', '.ac-default', function () {
		// One package at a time means one default.
		if (this.checked && $form.find('[name="amarco[mode]"]:checked').val() === 'single') { $form.find('.ac-default').not(this).prop('checked', false); }
	}).on('change', '.ac-on', function () {
		$(this).closest('.ac-row').toggleClass('ac-off', !this.checked);
	}).on('change', '.ac-type', function () {
		var type = this.value, $r = $(this).closest('.ac-row');
		$r.find('[data-for]').each(function () { this.hidden = this.dataset.for.split(' ').indexOf(type) < 0; });
		$r.find('.ac-rmeta').text($(this).find('option:selected').text());
	}).on('change', '.ac-dtype', function () {
		$(this).next().toggleClass('ac-noval', this.value === 'ship');
	}).on('change', '.ac-frow .ac-rn', function () {
		// A new field gets its ID from the first label. Later labels leave the ID alone, or old orders would lose the link.
		var $id = $(this).closest('.ac-row').find('.ac-fid[data-auto]'), id = this.value.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 36), all, i = 2, base = id;
		if (!$id.length || !id) { return; }
		all = $('.ac-fid').not($id).map(function () { return this.value; }).get();
		while (all.indexOf(id) > -1) { id = base + '_' + i++; }
		$id.val(id).removeAttr('data-auto').trigger('input');
	}).on('input', '.ac-fid', function () {
		var v = this.value.toLowerCase().replace(/[\s-]+/g, '_').replace(/[^a-z0-9_]/g, '');
		if (v !== this.value) { this.value = v; }
		$(this).removeAttr('data-auto').closest('.ac-f').find('code span').text(v);
	});

	/* paired inputs */
	$form.on('input', '.ac-color input[type=color]', function () {
		$(this).next().val(this.value).trigger('change');
	}).on('input', '.ac-color input[type=text]', function () {
		if (/^#[0-9a-f]{6}$/i.test(this.value)) { $(this).prev().val(this.value); }
	}).on('input', '.ac-range input', function () {
		$(this).siblings('input').val(this.value);
		if (this.type === 'range') { mark(); }
	}).on('click', '.ac-copylink', function () {
		var link = this.dataset.link;
		if (dirty) { toast('Save first, then copy the link.', true); return; }
		if (navigator.clipboard) { navigator.clipboard.writeText(link).then(function () { toast('Link copied'); }, function () { window.prompt('Copy this link', link); }); } else { window.prompt('Copy this link', link); }
	});

	open($form.data('tab'));
});

/* Incomplete order: edit on the phone, then confirm. Prices always come from the server. */
jQuery(function ($) {
	'use strict';
	var $f = $('.ac-lead'), turn = 0, timer, shown = 0, busy = false;
	if (!$f.length) { return; }
	var $areas = $f.find('.ac-larea'), $list = $areas.find('ul'), $sum = $f.find('.ac-lsum'), $err = $f.find('.ac-lerr'), $note = $f.find('.ac-lnote'), first = $areas.data('on');

	function ask(what) {
		var x = new FormData($f[0]);
		if (first !== '' && !x.has('shipping')) { x.set('shipping', first); }
		x.set('action', 'amarco_confirm');
		x.set('_ajax_nonce', $f.data('nonce'));
		x.set('do', what);
		x.set('shown', shown);
		return $.ajax({ url: ajaxurl, method: 'POST', data: x, processData: false, contentType: false, dataType: 'json' });
	}
	function line(a, b, c) { return $('<li>').addClass(c || '').append($('<span>').text(a), $('<b>').text(b)); }
	function price() {
		var my = ++turn;
		ask('price').done(function (r) {
			if (my !== turn) { return; }
			if (!r || !r.success) { fail(r && r.data); return; }
			shown = r.data.shown;
			first = '';
			$list.empty();
			$.each(r.data.areas, function (i, s) {
				$list.append($('<li>').append($('<label>').append($('<input type="radio" name="shipping">').val(s.id).prop('checked', s.on), $('<span>').text(s.label)), $('<b>').text(s.cost)));
			});
			$areas.prop('hidden', !r.data.areas.length);
			$note.text(r.data.note).prop('hidden', !r.data.note);
			$sum.empty().append($.map(r.data.rows, function (l) { return line(l[0], l[1]); }), line('Total', r.data.total, 'ac-ltotal'));
		}).fail(function () { fail(); });
	}
	function fail(d) {
		$err.text(d && d.message || 'No answer. Reload the page and try again.').prop('hidden', false);
		if (d && d.field) { $f.find('[name="' + d.field + '"]').first().trigger('focus'); }
	}
	function miss() {
		$f.find('[data-req]').each(function () { $(this).closest('.ac-f').find('.ac-miss').prop('hidden', $.trim(this.value) !== ''); });
	}
	$f.on('input change', function (e) {
		$err.prop('hidden', true);
		miss();
		if (/^(offer|qty|bump|coupon|shipping|district)/.test(e.target.name)) {
			clearTimeout(timer);
			timer = setTimeout(price, e.type === 'input' ? 350 : 0);
		}
	}).on('submit', function (e) { e.preventDefault(); }).on('click', '[data-do]', function () {
		var what = this.dataset.do, $b = $(this), text = $b.text();
		if (busy) { return; }
		busy = true;
		$err.prop('hidden', true);
		$f.find('[data-do]').prop('disabled', true);
		$b.text(what === 'order' ? 'Making the order...' : 'Saving...');
		ask(what).done(function (r) {
			if (r && r.success && r.data.go) { location.href = r.data.go; return; }
			done();
			if (!r || !r.success) { fail(r && r.data); if (what === 'order') { price(); } return; }
			$('.ac-toast').text(r.data.message).removeClass('bad').addClass('show');
			setTimeout(function () { $('.ac-toast').removeClass('show'); }, 2200);
		}).fail(function () { done(); fail(); });
		function done() { busy = false; $f.find('[data-do]').prop('disabled', false); $b.text(text); }
	});
	price();
});
