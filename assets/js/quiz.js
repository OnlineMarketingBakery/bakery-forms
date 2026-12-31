/* Bakery Forms quiz: one question per screen, lead gate, result from the server. */
(function () {
	'use strict';
	var cfg = window.cfbQuiz || {};

	function track(name, root, extra) {
		var data = Object.assign({ event: name, quiz_id: root.getAttribute('data-form-id') }, extra || {});
		(window.dataLayer = window.dataLayer || []).push(data);
		root.dispatchEvent(new CustomEvent(name, { bubbles: true, detail: data }));
	}

	function setup(root) {
		var form = root.querySelector('.cfbq-form');
		var intro = root.querySelector('.cfbq-intro');
		var questions = Array.prototype.slice.call(root.querySelectorAll('.cfbq-question'));
		var gate = root.querySelector('.cfbq-gate');
		var result = root.querySelector('.cfbq-result');
		var progress = root.querySelector('.cfbq-progress');
		var back = root.querySelector('.cfbq-back');
		var error = root.querySelector('.cfbq-error');
		var total = questions.length;
		var key = 'cfbq-' + root.getAttribute('data-form-id');
		var at = 0, started = false, timer = null;

		function save() {
			try {
				var picked = Array.prototype.map.call(form.querySelectorAll('.cfbq-question input:checked'), function (i) { return i.name + '=' + i.value; });
				sessionStorage.setItem(key, JSON.stringify({ at: at, picked: picked }));
			} catch (e) {}
		}

		function show(i, focus) {
			clearTimeout(timer);
			at = Math.max(0, Math.min(total, i));
			intro.classList.remove('is-active');
			questions.forEach(function (q, n) { q.classList.toggle('is-active', n === at); });
			gate.classList.toggle('is-active', at === total);
			progress.hidden = false;
			back.hidden = at === 0;
			error.hidden = true;
			progress.querySelector('.cfbq-bar span').style.width = (at / total * 100) + '%';
			progress.querySelector('.cfbq-bar').setAttribute('aria-valuenow', at);
			progress.querySelector('.cfbq-count').textContent = at < total
				? root.getAttribute('data-progress').replace('{current}', at + 1).replace('{total}', total)
				: '';
			save();
			if (focus) {
				var target = at < total ? questions[at].querySelector('legend') : gate.querySelector('.cfbq-title');
				target.focus({ preventScroll: true });
				if (root.getBoundingClientRect().top < 0) root.scrollIntoView({ behavior: 'smooth' });
			}
		}

		function next() {
			show(at + 1, true);
			if (at === total) track('quiz_gate', root);
		}

		function fail(message) {
			error.textContent = message;
			error.hidden = false;
		}

		root.querySelector('.cfbq-start').addEventListener('click', function () {
			started = true;
			track('quiz_start', root);
			show(0, true);
		});

		// Single choice: a click (not arrow keys) moves on by itself.
		questions.forEach(function (q) {
			if (q.getAttribute('data-type') !== 'single') {
				var button = q.querySelector('.cfbq-next');
				button.addEventListener('click', next);
				return;
			}
			q.addEventListener('click', function (e) {
				if (e.target.tagName !== 'INPUT') return;
				save();
				clearTimeout(timer);
				timer = setTimeout(next, 220);
			});
			q.addEventListener('keydown', function (e) {
				if (e.key === 'Enter' && e.target.checked) { e.preventDefault(); next(); }
			});
		});
		form.addEventListener('change', save);
		back.addEventListener('click', function () { show(at - 1, true); });

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			if (at !== total) return;
			var bad = null;
			Array.prototype.forEach.call(gate.querySelectorAll('input, select, textarea'), function (el) {
				if (!bad && !el.checkValidity()) bad = el;
			});
			if (!bad) {
				Array.prototype.forEach.call(gate.querySelectorAll('li[data-cfb-required]'), function (li) {
					var boxes = li.querySelectorAll('input[type="checkbox"]');
					if (!bad && boxes.length && !li.querySelector('input:checked')) bad = boxes[0];
				});
			}
			if (bad) { fail(cfg.missing); bad.focus(); return; }
			var data = new FormData(form);
			data.append('action', 'cfb_quiz_submit');
			data.append('nonce', cfg.nonce);
			if (window.bakeryFormsSource) window.bakeryFormsSource.addTo(data);
			data.append('form_id', root.getAttribute('data-form-id'));
			var button = gate.querySelector('.cfbq-submit');
			button.disabled = true;
			error.hidden = true;
			fetch(cfg.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' })
				.then(function (r) { return r.json(); })
				.then(function (res) {
					if (!res.success) { fail((res.data && res.data.message) || cfg.error); button.disabled = false; return; }
					try { sessionStorage.removeItem(key); } catch (e2) {}
					track('quiz_lead', root, { quiz_result: res.data.result, quiz_percent: res.data.percent });
					if (res.data.redirect) { window.location.href = res.data.redirect; return; }
					form.hidden = true;
					result.innerHTML = res.data.html;
					result.classList.add('is-active');
					result.focus({ preventScroll: true });
					root.scrollIntoView({ behavior: 'smooth' });
				})
				.catch(function () { fail(cfg.error); button.disabled = false; });
		});

		// Pick up where the visitor left off after a reload or app switch.
		try {
			var saved = JSON.parse(sessionStorage.getItem(key) || 'null');
			if (saved && saved.picked && saved.picked.length && !started) {
				saved.picked.forEach(function (p) {
					var cut = p.lastIndexOf('=');
					var input = form.querySelector('input[name="' + p.slice(0, cut) + '"][value="' + p.slice(cut + 1) + '"]');
					if (input) input.checked = true;
				});
				show(saved.at, false);
			}
		} catch (e) {}
	}

	Array.prototype.forEach.call(document.querySelectorAll('.cfbq'), setup);
})();
