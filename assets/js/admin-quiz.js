/* Quiz editor: keeps one object in memory and posts it as JSON with the form. */
(function () {
	'use strict';
	var root = document.getElementById('cfbq-editor');
	var out = document.getElementById('cfb_quiz_json');
	if (!root || !out) return;
	var quiz = JSON.parse(JSON.stringify((window.cfbQuizAdmin || {}).quiz || {}));
	quiz.questions = quiz.questions || [];
	quiz.outcomes = quiz.outcomes || [];
	var yes = function (v) { return v === true || v === 1 || v === '1'; };

	var EXAMPLES = {
		score: {
			mode: 'score', intro_title: 'Waar lek jij klanten?', intro_text: 'Beantwoord een paar vragen en zie meteen waar je het meeste laat liggen.', start_label: 'Start de test',
			questions: [
				{ text: 'Kun je je aanbod in een zin uitleggen?', type: 'single', answers: [
					{ label: 'Nee', points: 0, feedback: 'Wat niet helder is, wordt niet gekocht.' },
					{ label: 'Ongeveer', points: 1, feedback: 'Elke zin uitleg is een moment waarop iemand afhaakt.' },
					{ label: 'Ja, zonder nadenken', points: 2, feedback: 'Kraakhelder.' } ] }
			],
			outcomes: [
				{ key: 'laag', title: 'Er lekt veel weg', min: 0, text: 'Begin bij je aanbod.' },
				{ key: 'midden', title: 'De basis staat', min: 40, text: 'Er is nog winst te halen.' },
				{ key: 'hoog', title: 'Sterk bezig', min: 75, text: 'Nu kun je gaan opschalen.' } ]
		},
		profile: {
			mode: 'profile', intro_title: 'Welk type ben jij?', intro_text: 'Beantwoord een paar vragen en ontdek je stijl.', start_label: 'Start de quiz',
			questions: [
				{ text: 'Er gaat iets mis. Wat doe je eerst?', type: 'single', answers: [
					{ label: 'Ik zoek de oorzaak', outcome: 'denker' },
					{ label: 'Ik ga direct aan de slag', outcome: 'doener' } ] }
			],
			outcomes: [
				{ key: 'denker', title: 'De denker', text: 'Jij kijkt eerst goed.' },
				{ key: 'doener', title: 'De doener', text: 'Jij komt in beweging.' } ]
		}
	};

	function sync() { out.value = JSON.stringify(quiz); }

	function el(tag, attrs, kids) {
		var n = document.createElement(tag);
		Object.keys(attrs || {}).forEach(function (k) {
			if (k.indexOf('on') === 0) n.addEventListener(k.slice(2), attrs[k]);
			else if (k === 'text') n.textContent = attrs[k];
			else n.setAttribute(k, attrs[k]);
		});
		(kids || []).forEach(function (c) { if (c) n.appendChild(c); });
		return n;
	}
	function input(obj, key, attrs, tag) {
		var n = el(tag || 'input', Object.assign(tag ? { rows: 2 } : { type: 'text' }, attrs || {}));
		n.value = obj[key] == null ? '' : obj[key];
		n.addEventListener('input', function () { obj[key] = n.value; sync(); });
		return n;
	}
	function select(obj, key, options, redraw) {
		var n = el('select', {}, options.map(function (o) { return el('option', { value: o[0], text: o[1] }); }));
		n.value = obj[key] || options[0][0];
		obj[key] = n.value;
		n.addEventListener('change', function () { obj[key] = n.value; sync(); if (redraw) draw(); });
		return n;
	}
	function check(key, label) {
		var n = el('input', { type: 'checkbox' });
		n.checked = yes(quiz[key]);
		n.addEventListener('change', function () { quiz[key] = n.checked; sync(); });
		return el('label', { class: 'cfbq-check' }, [n, document.createTextNode(' ' + label)]);
	}
	function field(label, node) { return el('div', {}, [el('label', { text: label }), node]); }
	function button(text, fn, cls) {
		return el('button', { type: 'button', class: 'button ' + (cls || ''), text: text, onclick: function () { fn(); sync(); draw(); } });
	}
	function mover(list, i) {
		return [
			button('↑', function () { if (i > 0) list.splice(i - 1, 0, list.splice(i, 1)[0]); }),
			button('↓', function () { if (i < list.length - 1) list.splice(i + 1, 0, list.splice(i, 1)[0]); }),
			button('Verwijder', function () { list.splice(i, 1); }, 'button-link-delete')
		];
	}

	function draw() {
		var profile = quiz.mode === 'profile';
		root.textContent = '';
		root.appendChild(check('enabled', 'Dit formulier is een quiz (de formuliervelden hierboven zijn de gegevens die je vraagt voor de uitslag)'));
		root.appendChild(field('Soort quiz', select(quiz, 'mode', [['score', 'Score: punten tellen op (zoals een lekkentest)'], ['profile', 'Type: het meest gekozen profiel wint']], true)));
		if (!quiz.questions.length) {
			root.appendChild(el('p', {}, [button('Vul met voorbeeld: scoretest', function () { Object.assign(quiz, JSON.parse(JSON.stringify(EXAMPLES.score)), { enabled: true }); }),
				document.createTextNode(' '), button('Vul met voorbeeld: typetest', function () { Object.assign(quiz, JSON.parse(JSON.stringify(EXAMPLES.profile)), { enabled: true }); })]));
		}

		root.appendChild(el('h4', { text: 'Startscherm' }));
		root.appendChild(field('Kopje boven de titel', input(quiz, 'intro_kicker')));
		root.appendChild(field('Titel', input(quiz, 'intro_title')));
		root.appendChild(field('Tekst', input(quiz, 'intro_text', {}, 'textarea')));
		root.appendChild(field('Tekst op de startknop', input(quiz, 'start_label')));

		root.appendChild(el('h4', { text: profile ? 'Profielen' : 'Uitslagen (op score in procenten)' }));
		quiz.outcomes.forEach(function (o, i) {
			var head = [field('Titel', input(o, 'title'))];
			head.push(el('div', { class: 'small' }, [el('label', { text: 'Sleutel' }), input(o, 'key')]));
			if (!profile) head.push(el('div', { class: 'small' }, [el('label', { text: 'Vanaf (%)' }), input(o, 'min', { type: 'number', min: 0, max: 100 })]));
			root.appendChild(el('div', { class: 'cfbq-item' }, [
				el('div', { class: 'cfbq-row' }, head),
				field('Uitleg', input(o, 'text', {}, 'textarea')),
				el('div', { class: 'cfbq-row' }, [field('Knoptekst', input(o, 'cta_label')), field('Knoplink', input(o, 'cta_url', { type: 'url' }))]),
				el('div', {}, mover(quiz.outcomes, i))
			]));
		});
		root.appendChild(button(profile ? 'Profiel toevoegen' : 'Uitslag toevoegen', function () { quiz.outcomes.push({ key: 'r' + (quiz.outcomes.length + 1), title: '', min: 0, text: '' }); }));

		root.appendChild(el('h4', { text: 'Vragen' }));
		quiz.questions.forEach(function (q, i) {
			q.answers = q.answers || [];
			var answers = q.answers.map(function (a, n) {
				var cells = [input(a, 'label', { placeholder: 'Antwoord' })];
				if (profile) {
					var opts = [['', 'Kies profiel']].concat(quiz.outcomes.map(function (o) { return [o.key, o.title || o.key]; }));
					cells.push(el('div', { class: 'small' }, [select(a, 'outcome', opts)]));
				} else {
					cells.push(el('div', { class: 'small' }, [input(a, 'points', { type: 'number', step: 'any', placeholder: 'Punten' })]));
				}
				cells.push(input(a, 'feedback', { placeholder: 'Terugkoppeling bij dit antwoord (optioneel)' }));
				cells.push(button('×', function () { q.answers.splice(n, 1); }));
				return el('div', { class: 'cfbq-row' }, cells);
			});
			root.appendChild(el('div', { class: 'cfbq-item' }, [
				el('div', { class: 'cfbq-row' }, [field('Vraag ' + (i + 1), input(q, 'text')), el('div', { class: 'small' }, [el('label', { text: 'Keuze' }), select(q, 'type', [['single', 'Een antwoord'], ['multi', 'Meerdere']])])]),
				field('Toelichting (optioneel)', input(q, 'hint'))
			].concat(answers, [el('div', {}, [button('Antwoord toevoegen', function () { q.answers.push({ label: '' }); })].concat(mover(quiz.questions, i)))])));
		});
		root.appendChild(button('Vraag toevoegen', function () { quiz.questions.push({ text: '', type: 'single', answers: [{ label: '' }, { label: '' }] }); }, 'button-primary'));

		root.appendChild(el('h4', { text: 'Gegevens vragen en uitslag' }));
		root.appendChild(field('Titel boven het formulier', input(quiz, 'gate_title')));
		root.appendChild(field('Tekst boven het formulier', input(quiz, 'gate_text', {}, 'textarea')));
		root.appendChild(field('Tekst op de knop', input(quiz, 'gate_button')));
		root.appendChild(field('Kopje boven de uitslag', input(quiz, 'result_kicker')));
		root.appendChild(check('show_breakdown', 'Toon de terugkoppeling per antwoord bij de uitslag'));
		root.appendChild(check('mail_result', 'Mail de uitslag naar de invuller'));
		root.appendChild(field('Onderwerp van de mail ({result} = titel van de uitslag)', input(quiz, 'mail_subject')));
		root.appendChild(field('Inleiding van de mail', input(quiz, 'mail_intro', {}, 'textarea')));
		sync();
	}
	draw();
})();
