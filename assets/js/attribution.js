/**
 * Lead source: remembers where a visitor came from, for the current browser session only,
 * and only after marketing consent. Without consent nothing is stored or sent.
 *
 * Rules: a campaign, search engine, social network or other site replaces the stored source;
 * a direct visit never does.
 */
(function () {
	'use strict';

	var COOKIE = 'bakery_forms_source';
	var MAX = 100;
	var SEARCH = /^(?:www\.|m\.|search\.|[a-z]{2}\.)?(google|bing|duckduckgo|yahoo|ecosia|startpage|qwant|yandex|baidu)\.[a-z.]{2,6}$/;
	var SOCIAL = {
		facebook: /(^|\.)(facebook\.com|fb\.com|fb\.me)$/,
		instagram: /(^|\.)instagram\.com$/,
		linkedin: /(^|\.)(linkedin\.com|lnkd\.in)$/,
		pinterest: /(^|\.)(pinterest\.[a-z.]{2,6}|pin\.it)$/,
		tiktok: /(^|\.)tiktok\.com$/,
		youtube: /(^|\.)(youtube\.com|youtu\.be)$/,
		x: /(^|\.)(x\.com|twitter\.com|t\.co)$/
	};
	// Read before anything else on the page can change the address.
	var landing = detect(window.location, document.referrer);

	function clean(value) {
		return String(value || '').replace(/[\u0000-\u001f<>]/g, '').trim().slice(0, MAX);
	}

	function host(url) {
		try {
			return new URL(url).hostname.toLowerCase();
		} catch (e) {
			return '';
		}
	}

	function detect(location, referrer) {
		var query = new URLSearchParams(location.search);
		var from = host(referrer);
		var visit = { type: '', source: '', medium: '', campaign: '', term: '', content: '', referrer: '', entry: clean(location.pathname) };

		if (from && from.replace(/^www\./, '') === location.hostname.toLowerCase().replace(/^www\./, '')) {
			from = '';
			visit.internal = true;
		}
		visit.referrer = clean(from);

		var google = query.get('gclid') || query.get('gbraid') || query.get('wbraid');
		var bing = query.get('msclkid');
		if (query.get('utm_source') || google || bing) {
			visit.type = 'utm';
			visit.source = clean(query.get('utm_source') || (google ? 'google' : 'bing'));
			visit.medium = clean(query.get('utm_medium') || (google || bing ? 'cpc' : ''));
			visit.campaign = clean(query.get('utm_campaign'));
			visit.term = clean(query.get('utm_term'));
			visit.content = clean(query.get('utm_content'));
			return visit;
		}
		if (!from) {
			visit.type = visit.internal ? '' : 'direct';
			return visit;
		}
		if (from === 'com.google.android.googlequicksearchbox') {
			from = 'www.google.com';
		}
		var engine = from.match(SEARCH);
		if (engine) {
			visit.type = 'organic';
			visit.source = engine[1];
			return visit;
		}
		for (var name in SOCIAL) {
			if (SOCIAL[name].test(from)) {
				visit.type = 'social';
				visit.source = name;
				return visit;
			}
		}
		visit.type = 'referral';
		visit.source = clean(from.replace(/^www\./, ''));
		return visit;
	}

	/** Marketing consent from Cookiebot or the WP Consent API. No known consent tool: no consent. */
	function allowed() {
		if (window.Cookiebot) {
			return !!(window.Cookiebot.consent && window.Cookiebot.consent.marketing);
		}
		if (typeof window.wp_has_consent === 'function') {
			return !!window.wp_has_consent('marketing');
		}
		return false;
	}

	function read() {
		var match = document.cookie.match(new RegExp('(?:^|; )' + COOKIE + '=([^;]*)'));
		if (!match) return null;
		try {
			var data = JSON.parse(decodeURIComponent(match[1]));
			return data && typeof data === 'object' ? data : null;
		} catch (e) {
			return null;
		}
	}

	function write(value, extra) {
		document.cookie = COOKIE + '=' + value + '; path=/; SameSite=Lax' + (window.location.protocol === 'https:' ? '; Secure' : '') + (extra || '');
	}

	function update() {
		if (!allowed()) {
			if (read()) write('', '; max-age=0');
			return;
		}
		if (!landing.type || (landing.type === 'direct' && read())) return;
		var data = {};
		for (var key in landing) {
			if (key !== 'internal' && landing[key]) data[key] = landing[key];
		}
		write(encodeURIComponent(JSON.stringify(data)));
	}

	window.bakeryFormsSource = {
		/** Adds the stored source to a form submission; adds nothing without consent. */
		addTo: function (formData) {
			if (!allowed()) return;
			update();
			var data = read();
			for (var key in data || {}) {
				formData.append('cfb_source[' + key + ']', data[key]);
			}
		}
	};

	if (allowed()) update();
	['CookiebotOnConsentReady', 'CookiebotOnAccept', 'CookiebotOnDecline'].forEach(function (name) {
		window.addEventListener(name, update);
	});
	document.addEventListener('wp_listen_for_consent_change', function () {
		// The consent API stores the new choice around this event, so look right after it.
		window.setTimeout(update, 0);
	});
})();
