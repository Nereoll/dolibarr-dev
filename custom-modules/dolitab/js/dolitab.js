/* dolitab.js — barre d'onglets filtrantes pour la fiche devis Dolibarr.
 *
 * Aucune dependance. Les fonctions pures sont exposees sur window.Dolitab
 * pour les tests unitaires (Vitest + jsdom).
 *
 * Principe de securite : la classe body.dolitab-active n'est posee qu'apres
 * une initialisation reussie. Tout le CSS de masquage est conditionne a cette
 * classe -> en cas d'erreur JS, l'ecran reste l'ecran Dolibarr standard.
 */
(function () {
	'use strict';

	var CFG = (typeof window !== 'undefined' && window.DOLITAB_CONFIG) || {
		propalId: 0, filo: 0, palette: [], defaultColor: '#4F81BD', i18n: {}
	};

	var INFOS = 'infos';
	var CANON = null; // ordre canonique des lignes (pour un FILO idempotent)

	function t(key, dflt) {
		return (CFG.i18n && CFG.i18n[key]) || dflt || key;
	}

	/* ------------------------------------------------------------------ *
	 * Fonctions pures (testables)                                         *
	 * ------------------------------------------------------------------ */

	function activeTabStorageKey(propalId) {
		return 'dolitab:propal:' + propalId;
	}

	function isValidHexColor(c) {
		return typeof c === 'string' && /^#[0-9a-fA-F]{6}$/.test(c);
	}

	function rowKind(tr) {
		if (!tr || !tr.getAttribute) return 'other';
		var ty = tr.getAttribute('data-dolitab-type');
		if (ty === 'tab') return 'tab';
		if (ty === 'subtitle') return 'subtitle';
		if (tr.classList && tr.classList.contains('liste_titre')) return 'header';
		return 'line';
	}

	function markerLabel(tr) {
		var titleEl = tr.querySelector ? tr.querySelector('.dolitab-marker-title') : null;
		var txt = titleEl ? titleEl.textContent : (tr.textContent || '');
		return txt.replace(/\s+/g, ' ').trim();
	}

	function tabsFromRows(rows) {
		var out = [];
		for (var i = 0; i < rows.length; i++) {
			if (rowKind(rows[i]) === 'tab') {
				out.push({
					lineid: parseInt(rows[i].getAttribute('data-lineid'), 10),
					label: markerLabel(rows[i]),
					color: rows[i].getAttribute('data-color') || '',
					el: rows[i]
				});
			}
		}
		return out;
	}

	/* Retourne [{el, kind, tabId}] : tabId = lineid du marqueur d'onglet courant
	   (null tant qu'aucun onglet n'a ete rencontre). */
	function classifyRows(rows) {
		var current = null, res = [];
		for (var i = 0; i < rows.length; i++) {
			var k = rowKind(rows[i]);
			if (k === 'tab') current = parseInt(rows[i].getAttribute('data-lineid'), 10);
			res.push({ el: rows[i], kind: k, tabId: current });
		}
		return res;
	}

	function reverseWithin(container, rowEls) {
		for (var i = rowEls.length - 1; i >= 0; i--) {
			container.appendChild(rowEls[i]);
		}
	}

	/* ------------------------------------------------------------------ *
	 * DOM helpers                                                         *
	 * ------------------------------------------------------------------ */

	function findLinesTable() {
		var marker = document.querySelector('tr.dolitab-marker');
		if (marker && marker.closest) {
			var tbl = marker.closest('table');
			if (tbl) return tbl;
		}
		return document.getElementById('tablelines');
	}

	function tableRows(table) {
		var tbody = table.tBodies && table.tBodies[0] ? table.tBodies[0] : table;
		return [].filter.call(tbody.children || [], function (el) {
			return el.tagName === 'TR';
		});
	}

	function headerBlockEl() {
		if (headerBlockEl._cached !== undefined) return headerBlockEl._cached;
		headerBlockEl._cached =
			document.querySelector('.fichecenter .fichehalfleft') ||
			document.querySelector('.fichecenter') ||
			null;
		return headerBlockEl._cached;
	}

	function safeGet(k) { try { return window.localStorage.getItem(k); } catch (e) { return null; } }
	function safeSet(k, v) { try { window.localStorage.setItem(k, v); } catch (e) { /* noop */ } }

	/* ------------------------------------------------------------------ *
	 * Rendu de la barre d'onglets                                         *
	 * ------------------------------------------------------------------ */

	function pill(label, value, color) {
		var b = document.createElement('button');
		b.type = 'button';
		b.className = 'dolitab-pill';
		b.setAttribute('data-tab', value);
		b.textContent = label;
		if (isValidHexColor(color)) {
			b.style.setProperty('--dolitab-color', color);
		}
		return b;
	}

	function buildTabBar(tabs) {
		var bar = document.createElement('div');
		bar.className = 'dolitab-tabbar';

		bar.appendChild(pill('★ ' + t('infos', 'Infos'), INFOS, ''));
		tabs.forEach(function (tab) {
			bar.appendChild(pill(tab.label || t('newtab', 'Onglet'), String(tab.lineid), tab.color));
		});

		var add = pill('+', 'add', '');
		add.classList.add('dolitab-pill-add');
		bar.appendChild(add);

		var filo = document.createElement('button');
		filo.type = 'button';
		filo.className = 'dolitab-filo' + (CFG.filo ? ' on' : '');
		filo.textContent = t('filo', 'Affichage inverse');
		bar.appendChild(filo);

		return bar;
	}

	/* ------------------------------------------------------------------ *
	 * Selection / filtrage                                                *
	 * ------------------------------------------------------------------ */

	var STATE = { table: null, rows: [], tabs: [] };

	function selectTab(tabId) {
		var isInfos = (tabId === INFOS);
		var wanted = String(tabId);

		var cls = classifyRows(STATE.rows);
		cls.forEach(function (r) {
			if (r.kind === 'header') { r.el.style.display = ''; return; }
			var show = !isInfos && String(r.tabId) === wanted;
			r.el.style.display = show ? '' : 'none';
		});

		toggleHeaderBlock(isInfos);
		if (STATE.table) STATE.table.style.display = isInfos ? 'none' : '';

		[].forEach.call(document.querySelectorAll('.dolitab-pill'), function (p) {
			p.classList.toggle('active', p.getAttribute('data-tab') === wanted);
		});

		if (!isInfos) {
			safeSet(activeTabStorageKey(CFG.propalId), wanted);
			setTargetTabField(tabId);
			if (CFG.filo) applyFilo(tabId);
		}
	}

	function applyFilo(tabId) {
		if (!STATE.table) return;
		var tbody = STATE.table.tBodies && STATE.table.tBodies[0] ? STATE.table.tBodies[0] : STATE.table;
		// repartir de l'ordre canonique pour rester idempotent
		var canon = CANON || STATE.rows;
		var cls = classifyRows(canon);
		var group = cls.filter(function (r) {
			return r.kind === 'line' && String(r.tabId) === String(tabId);
		}).map(function (r) { return r.el; });
		// remet d'abord le groupe dans l'ordre canonique, puis l'inverse
		group.forEach(function (el) { tbody.appendChild(el); });
		reverseWithin(tbody, group);
		// les marqueurs et lignes hors groupe restent a leur place naturelle :
		// on re-applique l'ordre canonique global apres coup n'est pas necessaire
		// car selectTab ne montre que ce groupe.
	}

	/* ------------------------------------------------------------------ *
	 * Stubs completes dans les taches suivantes                           *
	 * ------------------------------------------------------------------ */

	function toggleHeaderBlock(show) {
		var el = headerBlockEl();
		if (el) el.style.display = show ? '' : 'none';
	}

	function setTargetTabField(tabId) {
		[].forEach.call(document.querySelectorAll('.dolitab-target-tab'), function (i) {
			i.value = tabId;
		});
	}

	function addTab() { /* Tache 7 */ }
	function toggleFilo() { /* Tache 9 */ }
	function openColorPopover() { /* Tache 8 */ }
	function renameMarker() { /* Tache 7 */ }

	function wireActions() {
		var bar = document.querySelector('.dolitab-tabbar');
		if (bar) {
			bar.addEventListener('click', function (e) {
				var p = e.target.closest && e.target.closest('.dolitab-pill');
				if (p) {
					e.preventDefault();
					var v = p.getAttribute('data-tab');
					if (v === 'add') return addTab();
					return selectTab(v === INFOS ? INFOS : parseInt(v, 10));
				}
				if (e.target.closest && e.target.closest('.dolitab-filo')) {
					e.preventDefault();
					return toggleFilo();
				}
			});
		}
	}

	/* ------------------------------------------------------------------ *
	 * Init                                                                *
	 * ------------------------------------------------------------------ */

	function init() {
		if (document.querySelector('.dolitab-tabbar')) return; // deja initialise

		var table = findLinesTable();
		if (!table) return;

		var rows = tableRows(table);
		var tabs = tabsFromRows(rows);
		if (!tabs.length) return; // pas d'onglet -> ecran standard

		STATE.table = table;
		STATE.rows = rows;
		STATE.tabs = tabs;
		CANON = rows.slice();

		var bar = buildTabBar(tabs);
		table.parentNode.insertBefore(bar, table);
		document.body.classList.add('dolitab-active');

		wireActions();

		var stored = safeGet(activeTabStorageKey(CFG.propalId));
		var initial = (stored && tabs.some(function (x) { return String(x.lineid) === stored; }))
			? parseInt(stored, 10)
			: tabs[0].lineid;
		selectTab(initial);
	}

	/* ------------------------------------------------------------------ */

	if (typeof window !== 'undefined') {
		window.Dolitab = {
			activeTabStorageKey: activeTabStorageKey,
			isValidHexColor: isValidHexColor,
			rowKind: rowKind,
			tabsFromRows: tabsFromRows,
			classifyRows: classifyRows,
			reverseWithin: reverseWithin,
			_init: init,
			_selectTab: selectTab
		};
		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', init);
		} else {
			init();
		}
	}
})();
