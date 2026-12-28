/* Browser part of the tracking. Settings and the event of this page come from class-amarcheckout-pixels.php. */
(function () {
	'use strict';
	var c = window.amarcoTrack, w = window, d = document;
	if (!c || c.on) { return; }
	c.on = true;

	function load(src) {
		var s = d.createElement('script');
		s.async = true;
		s.src = src;
		d.head.append(s);
	}
	function cookie(n) {
		var m = d.cookie.match('(?:^|; )' + n + '=([^;]*)');
		return m ? m[1] : '';
	}
	function keep(n, v, days) { d.cookie = n + '=' + v + '; path=/; max-age=' + days * 86400 + '; samesite=lax' + (location.protocol === 'https:' ? '; secure' : ''); }
	function uid() { return 'e-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12) + '0'; }

	/* ---------- the tags themselves ---------- */
	w.dataLayer = w.dataLayer || [];
	function gtag() { w.dataLayer.push(arguments); }
	if (c.fb) {
		// Meta's own cookies, also when its script is blocked: the server needs them to match an ad click.
		var click = new URLSearchParams(location.search).get('fbclid');
		if (click && /^[\w.-]{1,500}$/.test(click) && cookie('_fbc').split('.').slice(3).join('.') !== click) { keep('_fbc', 'fb.1.' + Date.now() + '.' + click, 90); }
		if (!cookie('_fbp')) { keep('_fbp', 'fb.1.' + Date.now() + '.' + Math.floor(1e9 + Math.random() * 9e9), 90); }
		if (!w.fbq) {
			var f = w.fbq = function () { if (f.callMethod) { f.callMethod.apply(f, arguments); } else { f.queue.push(arguments); } };
			w._fbq = w._fbq || f;
			f.push = f;
			f.loaded = true;
			f.version = '2.0';
			f.queue = [];
			load('https://connect.facebook.net/en_US/fbevents.js');
		}
		w.fbq('init', c.fb);
		w.fbq('track', 'PageView');
	}
	if (c.gtm) {
		w.dataLayer.push({ 'gtm.start': Date.now(), event: 'gtm.js' });
		load('https://www.googletagmanager.com/gtm.js?id=' + c.gtm);
	}
	if (c.ga) {
		w.gtag = w.gtag || gtag;
		gtag('js', new Date());
		gtag('config', c.ga);
		load('https://www.googletagmanager.com/gtag/js?id=' + c.ga);
	}
	if (c.tt && !w.ttq) {
		w.TiktokAnalyticsObject = 'ttq';
		var t = w.ttq = [];
		t.methods = ['page', 'track', 'identify', 'instances', 'debug', 'on', 'off', 'once', 'ready', 'alias', 'group', 'enableCookie', 'disableCookie'];
		t.setAndDefer = function (o, m) { o[m] = function () { o.push([m].concat([].slice.call(arguments))); }; };
		t.methods.forEach(function (m) { t.setAndDefer(t, m); });
		t.instance = function (id) { var i = t._i[id] || []; t.methods.forEach(function (m) { t.setAndDefer(i, m); }); return i; };
		var from = 'https://analytics.tiktok.com/i18n/pixel/events.js';
		t._i = {};
		t._i[c.tt] = [];
		t._i[c.tt]._u = from;
		t._t = {};
		t._t[c.tt] = Date.now();
		t._o = {};
		t._o[c.tt] = {};
		load(from + '?sdkid=' + c.tt + '&lib=ttq');
		t.page();
	}

	/* ---------- one event for all of them ---------- */
	var META = { view_item: 'ViewContent', add_to_cart: 'AddToCart', begin_checkout: 'InitiateCheckout', purchase: 'Purchase' },
		TIKTOK = { view_item: 'ViewContent', add_to_cart: 'AddToCart', begin_checkout: 'InitiateCheckout', purchase: 'CompletePayment' };
	function send(e) {
		var id = e.id || uid(), items = e.items || [];
		if (c.fb && META[e.n]) {
			w.fbq('track', META[e.n], {
				value: e.v, currency: c.cur, content_type: 'product', num_items: items.reduce(function (s, i) { return s + i.q; }, 0),
				content_ids: items.map(function (i) { return i.id; }),
				contents: items.map(function (i) { return { id: i.id, quantity: i.q, item_price: i.p }; })
			}, { eventID: id });
		}
		if (c.tt && TIKTOK[e.n]) {
			w.ttq.track(TIKTOK[e.n], {
				value: e.v, currency: c.cur, content_type: 'product',
				contents: items.map(function (i) { return { content_id: i.id, content_name: i.name, quantity: i.q, price: i.p }; })
			}, { event_id: id });
		}
		if (c.ga || c.gtm) {
			var g = { currency: c.cur, value: e.v, items: items.map(function (i) { return { item_id: i.id, item_name: i.name, quantity: i.q, price: i.p }; }) };
			if (e.t) {
				g.transaction_id = e.t;
				g.tax = e.tax;
				g.shipping = e.ship;
				if (e.code) { g.coupon = e.code; }
			}
			if (c.gtm) {
				w.dataLayer.push({ ecommerce: null });
				w.dataLayer.push({ event: e.n, event_id: id, ecommerce: g });
			}
			if (c.ga) { gtag('event', e.n, Object.assign({ send_to: c.ga }, g)); }
		}
		// The server tells Meta the same. It sends purchases by itself, from the order.
		if (c.api && META[e.n] && e.n !== 'purchase') {
			var x = new FormData();
			x.set('action', 'amarco_event');
			x.set('n', e.n);
			x.set('id', id);
			x.set('url', location.href.split('#')[0]);
			x.set('items', JSON.stringify(items));
			if (!navigator.sendBeacon || !navigator.sendBeacon(c.api, x)) { fetch(c.api, { method: 'POST', body: x, keepalive: true }).catch(function () {}); }
		}
	}
	(c.ev || []).forEach(send);

	/* ---------- the order form ---------- */
	d.addEventListener('amarco:pick', function (e) { send({ n: 'add_to_cart', v: e.detail.value, items: e.detail.items }); });
	d.addEventListener('amarco:start', function (e) { send({ n: 'begin_checkout', v: e.detail.value, items: e.detail.items }); });

	/* ---------- "Add to cart" in the shop ---------- */
	function added() {
		var v = cookie('amarco_ev'), list;
		if (!v) { return; }
		keep('amarco_ev', '', 0);
		try { list = JSON.parse(decodeURIComponent(decodeURIComponent(v))); } catch (x) { return; }
		if (Array.isArray(list)) { list.forEach(send); }
	}
	added();
	d.addEventListener('wc-blocks_added_to_cart', added);
	d.addEventListener('DOMContentLoaded', function () { if (w.jQuery) { w.jQuery(d.body).on('added_to_cart', added); } });
	if (d.readyState === 'complete' && w.jQuery) { w.jQuery(d.body).on('added_to_cart', added); }
})();
