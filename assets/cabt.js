/* Coyote A/B Testing for Divi: picks each visitor's version and counts views and goals.
   Printed inline in the <head> so it runs before the page is drawn. */
(function (w, d) {
	var C = w.cabtConfig;
	if (!C || !C.t || !C.t.length) {
		return;
	}
	var html = d.documentElement;
	var nav = w.navigator || {};
	// Add-ons can set window.cabtHooks before this script runs:
	// ready(counting) once per page, eligible(test) before a visitor joins a
	// test and on every page until they have seen it (false = they see the
	// original and aren't counted), and
	// beacon(test, event) for extra one-letter fields sent with each count.
	var H = w.cabtHooks || {};
	function hook(name, a, b) {
		if (typeof H[name] !== 'function') {
			return undefined;
		}
		try {
			return H[name](a, b);
		} catch (e) {
			return undefined;
		}
	}

	function readCookie() {
		var m = d.cookie.match(/(?:^|;\s*)cabt=([^;]*)/);
		var out = {};
		if (m) {
			decodeURIComponent(m[1]).split('|').forEach(function (part) {
				var bits = part.split(':');
				if (bits.length === 3) {
					out[bits[0]] = { v: bits[1], f: parseInt(bits[2], 10) || 0 };
				}
			});
		}
		return out;
	}

	function writeCookie(store) {
		var parts = [];
		for (var id in store) {
			if (Object.prototype.hasOwnProperty.call(store, id)) {
				parts.push(id + ':' + store[id].v + ':' + store[id].f);
			}
		}
		var expires = new Date(Date.now() + C.d * 864e5).toUTCString();
		d.cookie = 'cabt=' + encodeURIComponent(parts.join('|')) + '; expires=' + expires + '; path=/; SameSite=Lax' + (w.location.protocol === 'https:' ? '; Secure' : '');
	}

	function consented() {
		if (C.c !== 'api') {
			return true;
		}
		if (typeof w.wp_has_consent === 'function') {
			return !!w.wp_has_consent('statistics');
		}
		return /(?:^|;\s*)wp_consent_statistics=allow/.test(d.cookie);
	}

	function pick(test) {
		var total = 0, i, roll;
		for (i = 0; i < test.w.length; i++) {
			total += test.w[i];
		}
		roll = Math.random() * total;
		for (i = 0; i < test.v.length; i++) {
			roll -= test.w[i];
			if (roll < 0) {
				return test.v[i];
			}
		}
		return test.v[0];
	}

	var shown = [];
	function show(test, letter) {
		if (letter !== test.d) {
			shown.push('abt-show-' + test.id + '-' + letter);
			html.classList.add(shown[shown.length - 1]);
		}
	}

	// A preview link such as ?abt=hero:b shows that version without counting anything.
	var preview = {};
	var q = w.location.search.match(/[?&]abt=([^&#]*)/);
	if (q) {
		decodeURIComponent(q[1]).split(',').forEach(function (pair) {
			var bits = pair.split(':');
			preview[bits[0]] = bits[1];
		});
	}

	function path(p) {
		return (p || '/').replace(/\/+$/, '') || '/';
	}

	// Whole-page tests: which version's page this is, if any.
	function pageLetter(test) {
		var here = path(w.location.pathname);
		for (var i = 0; i < test.v.length; i++) {
			if (test.p[test.v[i]] && path(test.p[test.v[i]]) === here) {
				return test.v[i];
			}
		}
		return '';
	}

	// After a redirect, ?abtr=hero.b carries the visitor's version, because a
	// cookie written just before leaving a page isn't always saved in time.
	var carried = {};
	var r = w.location.search.match(/[?&]abtr=([^&#]*)/);
	if (r) {
		decodeURIComponent(r[1]).split(',').forEach(function (pair) {
			var bits = pair.split('.');
			carried[bits[0]] = bits[1];
		});
		if (w.history && w.history.replaceState) {
			var clean = w.location.search.replace(/([?&])abtr=[^&#]*&?/, '$1').replace(/[?&]$/, '');
			w.history.replaceState(w.history.state, '', w.location.pathname + clean + w.location.hash);
		}
	}

	var leaving = false;
	function go(test, letter) {
		var search = w.location.search.replace(/([?&])abtr=[^&#]*&?/, '$1').replace(/[?&]$/, '');
		search += (search ? '&' : '?') + 'abtr=' + encodeURIComponent(test.id + '.' + letter);
		leaving = true;
		html.style.visibility = 'hidden';
		w.location.replace(test.p[letter] + search + w.location.hash);
	}

	var bot = nav.webdriver || /bot|crawl|spider|slurp|headless|lighthouse|pagespeed|preview/i.test(nav.userAgent || '');
	var counting = !q && !C.e && !bot && consented();
	hook('ready', counting);
	var store = readCookie();
	var known = {};
	var live = [];
	var changed = false;

	function assign(test) {
		var mine = store[test.id];
		if (carried[test.id] && test.v.indexOf(carried[test.id]) > -1 && (!mine || mine.v !== carried[test.id])) {
			mine = store[test.id] = { v: carried[test.id], f: mine ? mine.f : 0 };
			changed = true;
		} else if (mine && !(mine.f & 1) && !carried[test.id] && hook('eligible', test) === false) {
			// Placed in the test on an earlier page but hasn't seen it yet, and
			// no longer fits who the test is for: take them out again.
			delete store[test.id];
			changed = true;
			return null;
		}
		if (!mine || test.v.indexOf(mine.v) < 0) {
			if (hook('eligible', test) === false) {
				return null; // Not in this test: they see the original and aren't counted.
			}
			mine = store[test.id] = { v: pick(test), f: 0 };
			changed = true;
		}
		return mine;
	}

	// A whole-page test: send the visitor to their version's page if they are
	// on another version's page. Search engines and editors are never sent
	// anywhere; the version pages carry a canonical link to the original.
	function pageTest(test) {
		var here = pageLetter(test);
		var previewing = Object.prototype.hasOwnProperty.call(preview, test.id) && test.v.indexOf(preview[test.id]) > -1;
		if (!here) {
			if (test.r && counting && store[test.id]) {
				live.push(test); // Not a test page, but its goal may be here.
			}
			return;
		}
		var want = here;
		if (previewing) {
			want = preview[test.id];
		} else if (bot || C.e) {
			want = here;
		} else if (test.r && counting && assign(test)) {
			want = store[test.id].v;
			live.push(test);
		} else {
			want = test.d;
		}
		if (want !== here && !carried[test.id]) {
			if (changed && counting) {
				writeCookie(store);
			}
			go(test, want);
		}
	}

	C.t.forEach(function (test) {
		known[test.id] = true;
		if (leaving) {
			return;
		}
		if (test.p) {
			pageTest(test);
			return;
		}
		if (Object.prototype.hasOwnProperty.call(preview, test.id) && test.v.indexOf(preview[test.id]) > -1) {
			show(test, preview[test.id]);
			return;
		}
		if (!test.r || !counting || !assign(test)) {
			return;
		}
		show(test, store[test.id].v);
		live.push(test);
	});

	if (leaving) {
		return;
	}

	// Some themes and plugins reset the page's class list with a line such as
	// document.documentElement.className = 'js'. If one runs after this script,
	// put the chosen versions back straight away, until the page has loaded.
	if (shown.length && w.MutationObserver) {
		var guard = new w.MutationObserver(function () {
			for (var i = 0; i < shown.length; i++) {
				if (!html.classList.contains(shown[i])) {
					html.classList.add(shown[i]);
				}
			}
		});
		guard.observe(html, { attributes: true, attributeFilter: ['class'] });
		w.addEventListener('load', function () {
			guard.disconnect();
		});
	}

	if (!counting) {
		return;
	}

	// Forget tests that no longer exist.
	for (var id in store) {
		if (Object.prototype.hasOwnProperty.call(store, id) && !known[id]) {
			delete store[id];
			changed = true;
		}
	}
	if (changed) {
		writeCookie(store);
	}
	if (!live.length) {
		return;
	}

	function send(test, letter, event, value) {
		var body = new FormData();
		body.append('t', test.id);
		body.append('v', letter);
		body.append('e', event);
		if (value) {
			body.append('r', value);
		}
		var extra = hook('beacon', test, event) || {};
		for (var k in extra) {
			if (Object.prototype.hasOwnProperty.call(extra, k) && /^[a-z]$/.test(k) && 'tver'.indexOf(k) < 0) {
				body.append(k, String(extra[k]).slice(0, 20));
			}
		}
		if (nav.sendBeacon && nav.sendBeacon(C.r, body)) {
			return;
		}
		if (w.fetch) {
			w.fetch(C.r, { method: 'POST', body: body, keepalive: true, credentials: 'same-origin' });
		}
	}

	// Flags: 1 = view counted, 2 = goal counted. Each is counted once per visitor.
	function mark(test, flag, event, value) {
		var mine = store[test.id];
		if (!mine || (mine.f & flag)) {
			return;
		}
		if (flag === 2 && !(mine.f & 1)) {
			return; // A goal only counts after the visitor has seen the test.
		}
		mine.f |= flag;
		writeCookie(store);
		send(test, mine.v, event, value);
		// Lets analytics tools record which version a visitor saw.
		try {
			d.dispatchEvent(new w.CustomEvent('cabt:' + event, { detail: { test: test.id, version: mine.v, value: value || 0 } }));
		} catch (e) {
			// Very old browsers: nothing to tell.
		}
	}

	function closest(el, selector) {
		try {
			return el && el.closest ? el.closest(selector) : null;
		} catch (e) {
			return null; // A selector the browser can't read.
		}
	}

	// Divi's contact form sends without reloading the page and replaces the
	// form with its thank-you message. Count the goal only when that happens.
	function watchForm(test, form) {
		var box = closest(form, '.et_pb_contact_form_container');
		if (!box || !w.MutationObserver) {
			mark(test, 2, 'goal');
			return;
		}
		var observer = new w.MutationObserver(function () {
			var message = box.querySelector('.et-pb-contact-message');
			if (!box.querySelector('form') && message && message.textContent.replace(/\s/g, '') !== '') {
				observer.disconnect();
				mark(test, 2, 'goal');
			}
		});
		observer.observe(box, { childList: true, subtree: true });
		w.setTimeout(function () {
			observer.disconnect();
		}, 20000);
	}

	function start() {
		live.forEach(function (test) {
			var mine = store[test.id];
			var seen = test.p ? pageLetter(test) === mine.v : !!d.querySelector('.abt-' + test.id + '-' + mine.v);
			if (seen) {
				mark(test, 1, 'view');
			}
			if (test.g[0] === 'url' && path(w.location.pathname) === path(test.g[1])) {
				mark(test, 2, 'goal');
			}
			// Goals this page reports itself, such as a completed order.
			(C.g || []).forEach(function (goal) {
				if (test.g[0] === 'page' && test.g[1] === goal.t) {
					mark(test, 2, 'goal', goal.v);
				}
			});
		});
	}

	d.addEventListener('click', function (e) {
		live.forEach(function (test) {
			if (test.g[0] === 'click' && closest(e.target, test.g[1])) {
				mark(test, 2, 'goal');
			}
		});
	}, true);

	d.addEventListener('submit', function (e) {
		live.forEach(function (test) {
			if (test.g[0] === 'form' && closest(e.target, test.g[1])) {
				watchForm(test, e.target);
			}
		});
	}, true);

	if (d.readyState === 'loading') {
		d.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})(window, document);
