(function () {
	'use strict';
	var calm = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

	function copy(b) {
		var label = b.querySelector('span'), was = b.dataset.was || (b.dataset.was = label.textContent), text = b.dataset.copy;
		function done() {
			label.textContent = b.dataset.done;
			b.classList.add('is-ok');
			clearTimeout(b.t);
			b.t = setTimeout(function () { label.textContent = was; b.classList.remove('is-ok'); }, 2000);
		}
		function old() { // Older phones and in-app browsers.
			var i = document.createElement('textarea');
			i.value = text;
			i.style.cssText = 'position:fixed;opacity:0';
			document.body.append(i);
			i.select();
			try { if (document.execCommand('copy')) { done(); } } catch (e) {}
			i.remove();
		}
		if (navigator.clipboard) { navigator.clipboard.writeText(text).then(done, old); } else { old(); }
	}

	/* A short burst from the tick, then the canvas is gone. */
	function confetti(root) {
		var tick = root.querySelector('.of-tick'), r = tick && tick.getBoundingClientRect(), c = document.createElement('canvas'), g = c.getContext('2d');
		if (!g || !r || !r.width) { return; }
		var css = getComputedStyle(root), dpr = Math.min(2, window.devicePixelRatio || 1), w = window.innerWidth, h = window.innerHeight, parts = [], start, last;
		var colors = [css.getPropertyValue('--of-accent').trim() || '#1a7f37', '#f2b636', '#e8654a', '#3f8fd9'];
		c.width = w * dpr;
		c.height = h * dpr;
		c.className = 'of-confetti';
		c.setAttribute('aria-hidden', 'true');
		g.scale(dpr, dpr);
		for (var i = 0; i < (w < 600 ? 60 : 100); i++) {
			var a = -Math.PI / 2 + (Math.random() - 0.5) * 2.4, v = 260 + Math.random() * 420;
			parts.push({ x: r.left + r.width / 2, y: r.top + r.height / 2, vx: Math.cos(a) * v, vy: Math.sin(a) * v, s: 5 + Math.random() * 5, a: Math.random() * 6, va: (Math.random() - 0.5) * 12, c: colors[i % colors.length], round: i % 4 === 0 });
		}
		document.body.append(c);
		function frame(t) {
			start = start || t;
			var dt = Math.min(0.04, (t - (last || t)) / 1000), age = (t - start) / 1000;
			last = t;
			g.clearRect(0, 0, w, h);
			g.globalAlpha = Math.max(0, Math.min(1, (2.4 - age) / 0.7));
			parts.forEach(function (p) {
				p.vx *= 1 - 1.6 * dt;
				p.vy = p.vy * (1 - 1.2 * dt) + 720 * dt;
				p.x += p.vx * dt;
				p.y += p.vy * dt;
				p.a += p.va * dt;
				g.save();
				g.translate(p.x, p.y);
				g.rotate(p.a);
				g.scale(1, Math.abs(Math.cos(p.a * 1.7)) * 0.8 + 0.2);
				g.fillStyle = p.c;
				if (p.round) { g.beginPath(); g.arc(0, 0, p.s / 2, 0, 7); g.fill(); } else { g.fillRect(-p.s / 2, -p.s / 3, p.s, p.s / 1.5); }
				g.restore();
			});
			if (age < 2.4) { requestAnimationFrame(frame); } else { c.remove(); }
		}
		requestAnimationFrame(frame);
	}

	function init(root) {
		root.addEventListener('click', function (e) {
			var b = e.target.closest('.of-copy');
			if (b) { copy(b); }
		});
		if (!root.classList.contains('of-anim') || calm || !root.dataset.order) { return; }
		var key = 'amarco_ty_' + root.dataset.order;
		try {
			if (sessionStorage.getItem(key)) { return; } // A refresh is no second party.
			sessionStorage.setItem(key, '1');
		} catch (e) {}
		setTimeout(function () { confetti(root); }, 550);
	}
	function all() { document.querySelectorAll('.amarco-ty').forEach(init); }
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', all); } else { all(); }
})();
