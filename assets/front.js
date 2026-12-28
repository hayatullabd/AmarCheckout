(function () {
	'use strict';
	var UTM = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'];

	function store(k, v) {
		try {
			if (v === undefined) { return sessionStorage.getItem(k); }
			sessionStorage.setItem(k, v);
		} catch (e) { return null; }
	}
	function el(tag, cls, text) {
		var n = document.createElement(tag);
		if (cls) { n.className = cls; }
		if (text !== undefined) { n.textContent = text; }
		return n;
	}
	function rid() {
		var s = '';
		while (s.length < 24) { s += Math.random().toString(36).slice(2); }
		return s.slice(0, 24);
	}
	// Keep the campaign of the first landing page while the visitor browses.
	(function () {
		var q = new URLSearchParams(location.search), o = {};
		UTM.forEach(function (k) { if (q.get(k)) { o[k] = q.get(k); } });
		if (o.utm_source) { store('amarco_utm', JSON.stringify(o)); }
	})();

	/* Google address suggestions. Loaded only when the customer reaches the address box; without Google the box works as usual. */
	var places;
	function loadPlaces(key) {
		if (places) { return places; }
		places = new Promise(function (ok, no) {
			function ready() { window.google.maps.importLibrary('places').then(ok, no); }
			if (window.google && window.google.maps && window.google.maps.importLibrary) { ready(); return; }
			var s = document.createElement('script');
			window.amarcoMaps = ready;
			if (!window.gm_authFailure) { window.gm_authFailure = no; }
			s.async = true;
			s.onerror = no;
			s.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(key) + '&v=weekly&loading=async&libraries=places&callback=amarcoMaps';
			document.head.append(s);
		});
		return places;
	}
	function suggest(form, conf) {
		var box = form.elements.address, field = box && box.closest('.of-field'), lib = null, dead = false, token = null, turn = 0, timer, items = [], active = -1;
		if (!box) { return; }
		var list = el('div', 'of-sug'), lid = box.id + '-list';
		list.id = lid;
		list.hidden = true;
		list.setAttribute('role', 'listbox');
		field.append(list);
		box.setAttribute('role', 'combobox');
		box.setAttribute('aria-autocomplete', 'list');
		box.setAttribute('aria-controls', lid);
		box.setAttribute('aria-expanded', 'false');
		box.autocomplete = 'off';

		function stop() { dead = true; close(); }
		function close() {
			turn++;
			clearTimeout(timer);
			list.hidden = true;
			items = [];
			active = -1;
			box.setAttribute('aria-expanded', 'false');
			box.removeAttribute('aria-activedescendant');
		}
		// House and road stay as typed: only the part after the last comma or line is looked up and replaced.
		function split() {
			var v = box.value, m = v.match(/^([\s\S]*[,\n،]\s*)?([^,\n،]*)$/);
			return m ? [m[1] || '', m[2]] : ['', v];
		}
		function mark(i) {
			var o = list.querySelectorAll('[role=option]');
			if (active > -1 && o[active]) { o[active].setAttribute('aria-selected', 'false'); }
			active = i;
			if (o[i]) {
				o[i].setAttribute('aria-selected', 'true');
				o[i].scrollIntoView({ block: 'nearest' });
				box.setAttribute('aria-activedescendant', o[i].id);
			}
		}
		function key(s) { return s.toLowerCase().replace(/district|zila|জেলা/g, '').replace(/[\s'’.-]/g, ''); }
		function setDistrict(parts) {
			var sel = form.elements.district, name = '';
			(parts || []).forEach(function (c) { if (c.types.indexOf('administrative_area_level_2') > -1) { name = key(c.longText || ''); } });
			if (!sel || !name) { return; }
			Object.keys(conf.districts).forEach(function (code) {
				if (conf.districts[code].some(function (n) { return key(n) === name; })) {
					sel.value = code;
					sel.dispatchEvent(new Event('change', { bubbles: true }));
				}
			});
		}
		function choose(i) {
			var p = items[i], head = split()[0];
			if (!p) { return; }
			box.value = head + p.text.toString();
			close();
			box.focus();
			box.dispatchEvent(new Event('change', { bubbles: true }));
			// Reading the place also ends Google's billing session, so the letters typed before are not charged one by one.
			var place = p.toPlace();
			token = null;
			place.fetchFields({ fields: ['addressComponents'] }).then(function (r) { setDistrict((r && r.place || place).addressComponents); }).catch(function () {});
		}
		function show(found) {
			list.textContent = '';
			items = found.map(function (s) { return s.placePrediction; }).filter(Boolean).slice(0, 5);
			if (!items.length) { close(); return; }
			items.forEach(function (p, i) {
				var o = el('div', 'of-opt', p.text.toString());
				o.id = lid + '-' + i;
				o.setAttribute('role', 'option');
				o.setAttribute('aria-selected', 'false');
				// Before blur, so the list is still there when the click lands.
				o.addEventListener('pointerdown', function (e) { e.preventDefault(); });
				o.addEventListener('click', function () { choose(i); });
				list.append(o);
			});
			var by = el('div', 'of-by', 'Google Maps');
			by.setAttribute('translate', 'no');
			list.append(by);
			active = -1;
			list.hidden = false;
			box.setAttribute('aria-expanded', 'true');
		}
		function ask() {
			var text = split()[1].trim(), my = ++turn;
			if (dead || !lib || text.length < 3) { if (!list.hidden) { close(); } return; }
			token = token || new lib.AutocompleteSessionToken();
			lib.AutocompleteSuggestion.fetchAutocompleteSuggestions({ input: text, includedRegionCodes: [conf.country], sessionToken: token }).then(function (r) {
				if (my === turn && document.activeElement === box) { show(r.suggestions || []); }
			}).catch(stop);
		}
		box.addEventListener('focus', function () {
			if (!lib && !dead) { loadPlaces(conf.key).then(function (l) { lib = l; ask(); }).catch(stop); }
		});
		box.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(ask, 350); });
		box.addEventListener('blur', close);
		box.addEventListener('keydown', function (e) {
			if (list.hidden) { return; }
			if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
				e.preventDefault();
				mark((active + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length);
			} else if (e.key === 'Enter' && active > -1) {
				e.preventDefault();
				choose(active);
			} else if (e.key === 'Escape') {
				close();
			}
		});
	}

	function init(root) {
		if (root.dataset.ready) { return; }
		root.dataset.ready = '1';
		var d = JSON.parse(root.dataset.amarco), form = root.querySelector('form'),
			btn = form.querySelector('.of-btn'), err = form.querySelector('.of-error'), sum = form.querySelector('.of-summary'),
			sticky = root.querySelector('.of-sticky'), nonce = '', id = rid(), total = 0, gross = 0, busy = false, timer, coupon = null, wait = Promise.resolve(), asked = 0, started = false, ordered = false, touched = false, saved = '';

		function money(n) {
			var dec = Math.abs(n - Math.round(n)) < 0.001 ? 0 : d.money.dec, p = n.toFixed(dec).split('.');
			p[0] = p[0].replace(/\B(?=(\d{3})+(?!\d))/g, d.money.sep);
			return d.money.format.replace('%1$s', d.money.symbol).replace('%2$s', p.join(d.money.point));
		}
		function send(action, data, again) {
			data.set('action', 'amarco_' + action);
			data.set('flow', d.id);
			data.set('nonce', nonce);
			return fetch(d.ajax, { method: 'POST', body: data, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
				if (r && !r.success && r.data && r.data.code === 'nonce' && !again) {
					nonce = r.data.nonce;
					return send(action, data, true);
				}
				return r;
			});
		}
		// The same rules as AmarCheckout_Flow::deal(). The server has the last word.
		function deal(count, base, cut) {
			var best = 0, ship = false, p = Math.pow(10, d.money.dec);
			(coupon && !d.dealMix ? [] : d.deals || []).forEach(function (r) {
				if ((r.by === 'sum' ? base : count) < r.min) { return; }
				if (r.type === 'ship') { ship = true; return; }
				best = Math.max(best, r.type === 'percent' ? base * r.val / 100 : r.type === 'each' ? r.val * count : r.val * times(r, count));
			});
			best = Math.floor(best * p + 0.5 + 1e-6) / p;
			return { off: Math.max(0, Math.min(best, base - cut)), ship: ship };
		}
		// "For every 2" counts again at 4, 6 and 8.
		function times(r, count) { return r.by === 'every' && r.type === 'fixed' ? Math.floor(count / r.min) : 1; }
		function say(text, words) { return text.replace(/\{(\w+)\}/g, function (all, k) { return k in words ? words[k] : all; }); }
		// The card the customer touched last, or the first chosen one.
		// Tells tracking scripts what is chosen now.
		var told = false;
		function tell(name) {
			var items = Array.from(form.querySelectorAll('[name="offer[]"]:checked')).map(function (i) {
				var o = d.offers[i.value], q = form.elements['qty[' + i.value + ']'];
				return Object.assign({}, o.item, { q: o.item.q * (q ? parseInt(q.value, 10) || 1 : 1) });
			});
			document.dispatchEvent(new CustomEvent(name, { detail: { value: total, items: items } }));
		}
		// Choosing a package or a quantity is this form's "Add to cart". Once is enough.
		function picked() { if (!told) { told = true; tell('amarco:pick'); } }
		var lastPick = null, noted = '', summed = '';
		function activeCard() {
			var on = Array.from(form.querySelectorAll('[name="offer[]"]:checked')), at = on.indexOf(lastPick);
			return on.length ? on[at < 0 ? 0 : at] : null;
		}
		// What the customer has, and the nearest step that gives more. It sits in the card, next to the quantity.
		function dealNote(count, base, has, free) {
			var box = form.querySelector('.of-deal'), next = null, got = [], pick = activeCard();
			if (!box) { return; }
			if (has.off) { got.push(say(d.msg.deal_off, { amount: money(has.off) })); }
			if (has.ship) { got.push(d.msg.deal_ship); }
			(d.dealTip && base && !(coupon && !d.dealMix) ? d.deals : []).forEach(function (r) {
				var qty = r.by !== 'sum', again = r.by === 'every' && r.type === 'fixed', gap = again ? r.min - count % r.min : r.min - (qty ? count : base), one = base / count;
				if (gap <= 0) { return; }
				// How much it would be worth there, to leave out steps that give nothing new.
				var then = qty ? base + gap * one : r.min, worth = r.type === 'percent' ? then * r.val / 100 : r.type === 'each' ? r.val * (qty ? r.min : count) : r.val * times(r, count + gap);
				if (r.type === 'ship' ? free : worth <= has.off) { return; }
				var far = qty ? gap * one : gap;
				if (next && next.far <= far) { return; }
				// Packages may hold several pieces, so fewer of them can be enough.
				var add = qty ? Math.ceil(gap / (pick && d.offers[pick.value].n || 1)) : 0;
				next = { far: far, add: add, text: say(qty ? d.msg.deal_qty : d.msg.deal_sum, { n: qty ? add : money(gap), gift: r.type === 'ship' ? d.msg.deal_ship : say(d.msg.deal_off, { amount: r.type === 'percent' ? r.val + '%' : money(worth) }) }) };
			});
			// Redrawing for nothing can make the page jump while a finger is on the order button.
			var now = JSON.stringify([got, next, pick && pick.value]);
			if (now === noted) { return; }
			noted = now;
			var focus = box.contains(document.activeElement);
			box.textContent = '';
			if (got.length) { box.append(el('b', '', say(d.msg.deal_got, { gift: got.join(' + ') }))); }
			if (next) {
				var row = el('span', '', next.text), q = pick && form.elements['qty[' + pick.value + ']'];
				box.append(row);
				if (next.add && q) {
					var b = el('button', '', say(d.msg.deal_add, { n: next.add }));
					if (parseInt(q.value, 10) + next.add <= 50) {
						b.type = 'button';
						b.dataset.add = next.add;
						box.append(b);
					}
				}
			}
			box.hidden = !box.childNodes.length;
			if (pick && box.parentNode !== pick.closest('.of-offer')) { pick.closest('.of-offer').append(box); }
			if (focus && box.querySelector('button')) { box.querySelector('button').focus({ preventScroll: true }); }
		}
		function draw() {
			var sub = 0, free = false, lines = [], count = 0, base;
			form.querySelectorAll('[name="offer[]"]:checked').forEach(function (i) {
				var o = d.offers[i.value], q = form.elements['qty[' + i.value + ']'];
				q = q ? parseInt(q.value, 10) || 1 : 1;
				sub += o.amount * q;
				count += q * (o.n || 1);
				free = free || o.free;
				lines.push([o.name + (q > 1 ? ' × ' + q : ''), money(o.amount * q)]);
			});
			base = sub;
			if (d.bump && form.elements.bump && form.elements.bump.checked) {
				sub += d.bump.amount;
				lines.push([d.bump.name, money(d.bump.amount)]);
			}
			free = free || (d.freeMin !== null && sub >= d.freeMin);
			var off = coupon ? coupon.amount : 0;
			var extra = deal(count, base, off);
			free = free || !!(coupon && coupon.free) || extra.ship;
			dealNote(count, base, extra, free);
			var areas = form.querySelector('.of-areas');
			var z = form.querySelector('[name=shipping]:checked'), ship = z && !free ? parseFloat(z.dataset.cost) || 0 : 0;
			if (areas) {
				// Free delivery: one line instead of the list of areas.
				var line = free && !d.freeList && !!areas.querySelector('.of-row');
				areas.hidden = !areas.querySelector('.of-row,.of-wait');
				areas.querySelector('.of-free').hidden = !line;
				areas.querySelectorAll('.of-row').forEach(function (r) {
					var c = parseFloat(r.querySelector('input').dataset.cost) || 0;
					r.hidden = line;
					r.querySelector('b').textContent = free || !c ? d.msg.free : money(c);
				});
			}
			if (areas && areas.querySelector('.of-row,.of-wait')) { lines.push([d.msg.charge, free || (z && !ship) ? d.msg.free : z ? money(ship) : '—']); }
			if (extra.off) { lines.push([d.msg.deal, '- ' + money(extra.off), 1]); }
			if (off) { lines.push([d.msg.discount + ' (' + coupon.code.toUpperCase() + ')', '- ' + money(off), 1]); }
			total = Math.round((sub - off - extra.off + ship) * 100) / 100;
			gross = sub + ship; // A discount that arrives late is no reason to ask again. A new delivery charge is.
			lines.push([d.msg.total, money(total)]);
			if (summed !== JSON.stringify(lines)) {
				summed = JSON.stringify(lines);
				sum.textContent = '';
				lines.forEach(function (l, i, all) {
					var row = el('div', 'of-line' + (i === all.length - 1 ? ' of-total' : l[2] ? ' of-off' : ''));
					row.append(el('span', '', l[0]), el('span', '', l[1]));
					sum.append(row);
				});
			}
			if (!busy) { btn.textContent = d.button + (d.btnTotal ? ' - ' + money(total) : ''); }
			var pm = form.querySelector('[name=payment_method]:checked');
			form.querySelectorAll('.of-gwf').forEach(function (g) { g.hidden = !pm || g.dataset.gw !== pm.value; });
		}
		// Asks the server what the coupon is worth for the current choice.
		function useCoupon(code) {
			var note = form.querySelector('.of-coupon small'), x = new FormData(form);
			x.set('coupon', code);
			wait = wait.then(function () { return send('coupon', x); }).then(function (r) {
				coupon = r && r.success ? r.data : null;
				if (note) { note.textContent = coupon ? '✓ ' + coupon.code.toUpperCase() : code === d.auto ? '' : r && r.data && r.data.message || d.msg.coupon_bad; }
				draw();
				rates();
			}).catch(function () {});
		}
		// Asks WooCommerce for the delivery charges of the current basket and district. Only the newest question counts.
		function rates() {
			var my = ++asked, areas = form.querySelector('.of-areas');
			if (!d.woo || !areas) { return; }
			wait = wait.then(function () {
				if (my !== asked) { return null; }
				var x = new FormData(form);
				if (coupon) { x.set('coupon', coupon.code); }
				return send('rates', x);
			}).then(function (r) {
				if (my !== asked || !r || !r.success) { return; }
				var old = form.querySelector('[name=shipping]:checked'), keep = old && r.data.rows.some(function (s) { return s.id === old.value; }) ? old.value : '';
				areas.querySelectorAll('.of-row,.of-wait').forEach(function (n) { n.remove(); });
				r.data.rows.forEach(function (s, i) {
					var row = el('label', 'of-row'), input = el('input');
					input.type = 'radio';
					input.name = 'shipping';
					input.value = s.id;
					input.dataset.cost = s.cost;
					input.checked = keep ? s.id === keep : !i;
					row.append(input, el('span', '', s.label), el('b'));
					areas.append(row);
				});
				if (r.data.note) { areas.append(el('p', 'of-wait', r.data.note)); }
				draw();
			}).catch(function () {});
		}
		// Until nothing new was asked while waiting.
		function settled() { var w = wait; return w.then(function () { return w === wait ? null : settled(); }); }
		function recheck() { if (coupon || d.auto) { useCoupon(coupon ? coupon.code : d.auto); } else { rates(); } }
		function phoneOk() {
			var v = form.elements.phone.value.replace(/[০-৯]/g, function (c) { return c.charCodeAt(0) - 0x09E6; }).replace(/\D/g, '');
			return d.bdPhone ? /^(00)?(88)?01[3-9]\d{8}$/.test(v) : v.length >= 7 && v.length <= 15;
		}
		function boxOf(name) { var f = name && form.querySelector('[name="' + name + '"]'); return f ? f.closest('.of-field,.of-set') : null; }
		// The reason stands right under the field, where the customer looks.
		function mark(name, msg) {
			var box = boxOf(name), old = box && box.querySelector('.of-why');
			if (!box) { return; }
			box.classList.toggle('of-bad', !!msg);
			box.querySelectorAll('[name="' + name + '"]').forEach(function (e) {
				if (msg) { e.setAttribute('aria-invalid', 'true'); e.setAttribute('aria-describedby', root.id + '-why-' + name); } else { e.removeAttribute('aria-invalid'); e.removeAttribute('aria-describedby'); }
			});
			if (!msg) { if (old) { old.remove(); } return; }
			if (!old) {
				old = el('span', 'of-why');
				old.id = root.id + '-why-' + name;
				old.setAttribute('role', 'alert');
				box.append(old);
			}
			if (old.textContent !== msg) { old.textContent = msg; }
		}
		function clear() {
			err.hidden = true;
			form.querySelectorAll('.of-bad [name]').forEach(function (n) { mark(n.name, ''); });
		}
		function fail(msg, field) {
			mark(field, msg);
			var box = boxOf(field), f = box && box.querySelector('[name="' + field + '"]');
			err.textContent = msg;
			err.hidden = !!box;
			if (box) {
				if (box.closest('.of-fold')) { box.closest('.of-fold').open = true; }
				f.focus({ preventScroll: true });
			}
			(box || err).scrollIntoView({ block: 'center', behavior: 'smooth' });
		}
		// A lone radio button has a value even when it is not chosen, so ask for the chosen one.
		function answer(x) {
			var e = form.elements[x.n];
			if (x.type === 'radio') { e = form.querySelector('[name="' + x.n + '"]:checked'); return e ? e.value : ''; }
			return x.type === 'checkbox' ? (e.checked ? '1' : '') : e.value;
		}
		// "today" and "+3" are counted here, so that a cached page never shows yesterday.
		function limit(x, which) {
			var v = x[which] || '', day;
			if (v !== 'today' && v[0] !== '+') { return v; }
			day = new Date();
			day.setDate(day.getDate() + (parseInt(v, 10) || 0));
			return day.getFullYear() + '-' + ('0' + (day.getMonth() + 1)).slice(-2) + '-' + ('0' + day.getDate()).slice(-2);
		}
		function outside(x, v) {
			var min = limit(x, 'min'), max = limit(x, 'max'), n = x.type === 'number', of = function (s) { return n ? parseFloat(s) : s; };
			if (x.type === 'datetime') { v = v.slice(0, 10); }
			if (!v || !((min && of(v) < of(min)) || (max && of(v) > of(max)))) { return ''; }
			var both = min && max ? '(' + min + ' - ' + max + ')' : min ? '(≥ ' + min + ')' : '(≤ ' + max + ')';
			return d.msg.range.replace('{field}', x.label).replace('{limits}', both);
		}
		d.fields.forEach(function (x) {
			var e = form.elements[x.n], more = x.type === 'datetime', min = limit(x, 'min'), max = limit(x, 'max');
			if (min) { e.min = min + (more ? 'T00:00' : ''); }
			if (max) { e.max = max + (more ? 'T23:59' : ''); }
		});
		// What is wrong with one answer. An empty one only counts when the customer wants to order.
		function wrong(f, ordering) {
			var v = answer(f).trim();
			if (!v) { return f.req && ordering ? d.msg.required.replace('{field}', f.label) : ''; }
			if (f.n === 'phone' && !phoneOk()) { return d.msg.phone; }
			if (f.type === 'email' && !/^\S+@\S+\.\S+$/.test(v)) { return d.msg.email; }
			return outside(f, v);
		}
		// Shows every mistake at once and returns the first.
		function check() {
			if (!form.querySelector('[name="offer[]"]:checked')) { return [d.msg.offer]; }
			var first = null;
			d.fields.forEach(function (f) {
				var why = wrong(f, true);
				mark(f.n, why);
				if (why && !first) { first = [why, f.n]; }
			});
			if (first) { return first; }
			var none = form.querySelector('.of-areas .of-wait');
			if (none) { return [none.textContent, form.elements.district ? 'district' : '']; }
			if (form.querySelector('[name=shipping]') && !form.querySelector('[name=shipping]:checked')) { return [d.msg.shipping, 'shipping']; }
			return null;
		}
		function setBusy(b) {
			busy = b;
			btn.disabled = b;
			if (b) { btn.textContent = d.msg.sending; } else { draw(); }
		}
		function upsell(u, next) {
			var m = el('div', 'of-modal'), box = el('div', 'amarco'), yes = el('button', 'of-btn', u.yes), no = el('button', 'of-no', u.no), p = el('p', 'of-up-price');
			box.style.cssText = root.style.cssText;
			box.style.setProperty('--of-accent', getComputedStyle(root).getPropertyValue('--of-accent'));
			m.setAttribute('role', 'dialog');
			m.setAttribute('aria-modal', 'true');
			m.setAttribute('aria-label', u.title);
			yes.type = no.type = 'button';
			box.append(el('h3', '', u.title));
			if (u.image) { var i = el('img'); i.src = u.image; i.alt = ''; box.append(i); }
			box.append(el('p', '', u.name));
			if (u.text) { box.append(el('p', '', u.text)); }
			if (u.was) { p.append(el('del', '', u.was)); }
			p.append(u.price);
			box.append(p, yes, no);
			m.append(box);
			document.body.append(m);
			yes.focus();
			no.onclick = next;
			yes.onclick = function () {
				yes.disabled = no.disabled = true;
				var x = new FormData();
				x.set('order', u.order);
				x.set('key', u.key);
				// The main order already exists, so the customer continues whatever happens here.
				send('upsell', x).then(next, next);
			};
		}

		form.addEventListener('click', function (e) {
			var b = e.target.closest('[data-step],[data-add]'), card = e.target.closest('.of-offer');
			// The whole card selects the package, not only its name.
			if (card && !e.target.closest('label,.of-qty,.of-deal')) {
				var pick = card.querySelector('[name="offer[]"]');
				if (!pick.disabled) { pick.click(); }
			}
			if (!b) { return; }
			var i = card.querySelector('.of-qty input');
			lastPick = card.querySelector('[name="offer[]"]');
			touched = true;
			i.value = Math.min(50, Math.max(1, (parseInt(i.value, 10) || 1) + parseInt(b.dataset.step || b.dataset.add, 10)));
			draw();
			picked();
			keep();
			recheck();
		});
		form.addEventListener('change', function (e) {
			if (e.target.name === 'offer[]' && e.target.checked) { lastPick = e.target; }
			draw();
			if (e.target.name === 'offer[]') { picked(); }
			keep();
			if (/^(offer|bump)/.test(e.target.name)) { recheck(); } else if (e.target.name === 'district') { rates(); }
		});
		if (d.maps) { suggest(form, d.maps); }
		var cb = form.querySelector('.of-coupon');
		if (cb) {
			cb.querySelector('button').onclick = function () { var c = cb.querySelector('input').value.trim(); if (c) { useCoupon(c); } };
			cb.querySelector('input').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); cb.querySelector('button').click(); } });
		}
		if (d.tabText) {
			var title = document.title;
			document.addEventListener('visibilitychange', function () { document.title = document.hidden ? d.tabText : title; });
		}
		// A mistake shows when the customer leaves the field, and goes away as soon as it is right.
		var pressing = false, waiting = null;
		function look() {
			if (!waiting || pressing) { return; }
			var f = waiting;
			waiting = null;
			if (!busy && !ordered) { mark(f.n, wrong(f, false)); }
		}
		function fieldOf(e) { return d.fields.filter(function (f) { return f.n === e.target.name; })[0]; }
		// The message moves what is below it. Never while a finger is on the order button, or the tap would miss.
		document.addEventListener('pointerdown', function () { pressing = true; }, true);
		['pointerup', 'pointercancel'].forEach(function (t) { document.addEventListener(t, function () { pressing = false; setTimeout(look, 250); }, true); });
		form.addEventListener('focusout', function (e) {
			var f = fieldOf(e);
			if (f && f.type !== 'radio' && f.type !== 'checkbox') { waiting = f; setTimeout(look, 250); }
		});
		function better(e) {
			var f = fieldOf(e), box = f ? boxOf(f.n) : e.target.name === 'shipping' ? boxOf('shipping') : null;
			if (box && box.classList.contains('of-bad') && !(f && wrong(f, true))) { mark(e.target.name, ''); }
		}
		form.addEventListener('change', better);
		form.addEventListener('input', function (e) {
			better(e);
			err.hidden = true;
			if (!started) { started = true; tell('amarco:start'); }
			touched = true;
			clearTimeout(timer);
			timer = setTimeout(function () { keep(); lead(); }, 1000);
		});
		/* What is typed stays after a refresh (this tab), and the customer's own details for the next visit (this browser). */
		var ME = ['name', 'phone', 'address', 'district', 'email'], tabKey = 'amarco_f_' + d.id;
		function keep() {
			if (!touched || ordered) { return; }
			var f = {}, me = {}, q = {};
			d.fields.forEach(function (x) {
				if (!form.elements[x.n]) { return; }
				f[x.n] = answer(x);
				if (ME.indexOf(x.n) > -1) { me[x.n] = f[x.n]; }
			});
			form.querySelectorAll('[name^="qty["]').forEach(function (e) { q[e.name] = e.value; });
			store(tabKey, JSON.stringify({ f: f, q: q, on: Array.from(form.querySelectorAll('[name="offer[]"]:checked,[name=shipping]:checked,[name=bump]:checked,[name=payment_method]:checked')).map(function (e) { return [e.name, e.value]; }) }));
			try {
				if (d.remember) { localStorage.setItem('amarco_me', JSON.stringify({ t: Date.now(), f: Object.assign(recall(), me) })); } else { localStorage.removeItem('amarco_me'); }
			} catch (e) {}
		}
		function recall() {
			try {
				var m = JSON.parse(localStorage.getItem('amarco_me'));
				return m && m.f && Date.now() - m.t < 7776e6 ? m.f : {};
			} catch (e) { return {}; }
		}
		function fill(vals) {
			d.fields.forEach(function (x) {
				var e = form.elements[x.n], v = vals[x.n], def = x.def || '';
				// Never over something the browser or the customer already filled in. A default value may be replaced.
				if (!e || typeof v !== 'string' || v === def || answer(x) !== def) { return; }
				if (x.type === 'radio') {
					form.querySelectorAll('[name="' + x.n + '"]').forEach(function (r) { r.checked = r.value === v; });
				} else if (x.type === 'checkbox') { e.checked = !!v; } else { e.value = v; if (e.tagName === 'SELECT' && e.selectedIndex < 0) { e.value = def; } }
				var fold = form.querySelector('[name="' + x.n + '"]').closest('.of-fold');
				if (fold && v) { fold.open = true; }
			});
		}
		function restore() {
			var s = null;
			try { s = JSON.parse(store(tabKey)); } catch (e) {}
			if (s && s.f && Array.isArray(s.on)) {
				fill(s.f);
				var picks = s.on.filter(function (p) { return p[0] === 'offer[]'; }).map(function (p) { return p[1]; });
				var boxes = Array.from(form.querySelectorAll('[name="offer[]"]'));
				if (boxes.some(function (e) { return !e.disabled && picks.indexOf(e.value) > -1; })) { boxes.forEach(function (e) { e.checked = !e.disabled && picks.indexOf(e.value) > -1; }); }
				form.querySelectorAll('[name=shipping],[name=bump],[name=payment_method]').forEach(function (e) {
					if (s.on.some(function (p) { return p[0] === e.name && p[1] === e.value; })) { e.checked = true; }
				});
				form.querySelectorAll('[name^="qty["]').forEach(function (e) { var n = parseInt(s.q && s.q[e.name], 10); if (n > 0 && n <= 50) { e.value = n; } });
			}
			if (d.remember) { fill(recall()); }
		}
		// Saves what is typed so far. Leaving the page or switching to another app counts too.
		function lead(leaving) {
			if (!d.capture || !touched || busy || ordered || !phoneOk()) { return; } // Details filled in from last time are no new lead.
			var x = new FormData(form), utm = {};
			if (coupon) { x.set('coupon', coupon.code); }
			try { utm = JSON.parse(store('amarco_utm') || '{}'); } catch (e) {}
			UTM.forEach(function (k) { if (utm[k]) { x.set(k, utm[k]); } });
			var now = JSON.stringify(Array.from(x.entries()).filter(function (v) { return typeof v[1] === 'string'; }));
			if (now === saved) { return; }
			saved = now;
			if (leaving && nonce && navigator.sendBeacon) {
				x.set('action', 'amarco_lead');
				x.set('flow', d.id);
				x.set('nonce', nonce);
				if (navigator.sendBeacon(d.ajax, x)) { return; }
			}
			send('lead', x).then(function (r) { if (!r || !r.success) { saved = ''; } }).catch(function () { saved = ''; });
		}
		form.addEventListener('change', function (e) { if (d.fields.some(function (f) { return f.n === e.target.name; })) { lead(); } });
		window.addEventListener('pagehide', function () { keep(); lead(true); });
		document.addEventListener('visibilitychange', function () { if (document.hidden) { keep(); lead(true); } });
		form.addEventListener('submit', function (e) {
			e.preventDefault();
			if (busy) { return; }
			// No real orders from inside the Elementor editor.
			if (window.elementorFrontend && window.elementorFrontend.isEditMode && window.elementorFrontend.isEditMode()) { return; }
			waiting = null;
			err.hidden = true;
			var bad = check();
			if (bad) { fail(bad[0], bad[1]); return; }
			clear();
			clearTimeout(timer);
			var data = new FormData(form), utm = {}, seen = gross;
			try { utm = JSON.parse(store('amarco_utm') || '{}'); } catch (x) {}
			UTM.forEach(function (k) { if (utm[k]) { data.set(k, utm[k]); } });
			data.set('rid', id);
			setBusy(true);
			// The first answers, a coupon or delivery charges may still be on their way: send the total that is on screen after them.
			settled().then(function () {
				if (d.woo && gross !== seen) { return { success: false, data: { message: d.msg.ship_new } }; }
				var z = form.querySelector('[name=shipping]:checked');
				if (z) { data.set('shipping', z.value); }
				data.set('shown', total);
				if (coupon) { data.set('coupon', coupon.code); }
				return send('order', data);
			}).then(function (r) {
				if (!r || !r.success) {
					setBusy(false);
					fail(r && r.data && r.data.message || d.msg.failed, r && r.data && r.data.field);
					return;
				}
				id = rid();
				keep();
				ordered = true;
				store(tabKey, ''); // The next order starts clean; name and address stay remembered.
				var next = function () { location.href = r.data.redirect; };
				if (r.data.upsell) { upsell(r.data.upsell, next); } else { next(); }
			}).catch(function () {
				setBusy(false);
				fail(d.msg.network);
			});
		});
		// Returning with the browser's back button must not leave the button locked.
		window.addEventListener('pageshow', function (e) { if (e.persisted) { ordered = false; setBusy(false); } });

		if (sticky) {
			sticky.firstElementChild.addEventListener('click', function () { form.scrollIntoView({ behavior: 'smooth' }); });
			if ('IntersectionObserver' in window) {
				new IntersectionObserver(function (x) { sticky.hidden = x[x.length - 1].isIntersecting; }).observe(form);
			}
		}
		var p = new FormData(), seen = 'amarco_v_' + d.id;
		if (!store(seen)) { p.set('view', 1); store(seen, '1'); }
		restore();
		wait = send('ping', p).then(function (r) { if (r && r.success) { nonce = r.data.nonce; } }).catch(function () {}).then(recheck);
		draw();
	}

	function all() { document.querySelectorAll('.amarco[data-amarco]').forEach(init); }
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', all); } else { all(); }

	function show(f) { (document.getElementById('order') || f).scrollIntoView({ behavior: 'smooth' }); }
	// The order button of the landing page: chooses its package, then goes to the form if that is on this page.
	document.addEventListener('click', function (e) {
		var a = e.target.closest && e.target.closest('.of-go a'), f = document.querySelector('.amarco[data-amarco]');
		if (!a || !f) { return; }
		e.preventDefault();
		var pick = a.dataset.pick && f.querySelector('[name="offer[]"][value="' + a.dataset.pick + '"]');
		if (pick && !pick.disabled && !pick.checked) { pick.click(); }
		show(f);
	});
	// Coming from the button on another page.
	function arrive() {
		var f = document.querySelector('.amarco[data-amarco]');
		if (location.hash === '#order' && f && !document.getElementById('order')) { show(f); }
		document.querySelectorAll('.of-go.of-fixed').forEach(function (b) {
			// One fixed bar is enough: the form's own wins.
			if (document.querySelector('.amarco .of-sticky')) { b.classList.remove('of-fixed'); return; }
			if (f && 'IntersectionObserver' in window) { new IntersectionObserver(function (x) { b.classList.toggle('of-away', x[x.length - 1].isIntersecting); }).observe(f); }
		});
	}
	if (document.readyState === 'complete') { arrive(); } else { window.addEventListener('load', arrive); }

	// Any "#order" link or button on the landing page scrolls to the form.
	document.addEventListener('click', function (e) {
		var a = e.target.closest && e.target.closest('a[href$="#order"]'), f = document.querySelector('.amarco[data-amarco]');
		if (a && f && !document.getElementById('order')) { e.preventDefault(); f.scrollIntoView({ behavior: 'smooth' }); }
	});
	window.addEventListener('elementor/frontend/init', function () {
		window.elementorFrontend.hooks.addAction('frontend/element_ready/amarco_checkout.default', all);
	});
})();
