import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const SRC = readFileSync(new URL('../../js/dolitab.js', import.meta.url), 'utf8');

/**
 * Charge dolitab.js dans un DOM jsdom.
 * @param {string} bodyHTML
 * @param {object} cfgOverride
 * @returns {Window}
 */
function load(bodyHTML, cfgOverride = {}) {
	const dom = new JSDOM(`<!doctype html><html><body>${bodyHTML}</body></html>`, {
		runScripts: 'dangerously',
		url: 'http://localhost/'
	});
	dom.window.DOLITAB_CONFIG = Object.assign(
		{ propalId: 7, filo: 0, palette: ['#111111', '#222222'], defaultColor: '#4F81BD', i18n: {} },
		cfgOverride
	);
	const s = dom.window.document.createElement('script');
	s.textContent = SRC;
	dom.window.document.body.appendChild(s);
	// jsdom laisse readyState='loading' apres construction : on force l'init
	// (idempotent grace au guard sur .dolitab-tabbar).
	if (dom.window.Dolitab) dom.window.Dolitab._init();
	return dom.window;
}

const marker = (type, id, color, label) =>
	`<tr class="dolitab-marker dolitab-${type}" data-dolitab-type="${type}" data-lineid="${id}"${color ? ` data-color="${color}"` : ''}>` +
	`<td colspan="99" class="dolitab-marker-cell"><div class="dolitab-marker-inner">` +
	`<span class="dolitab-marker-title">${label}</span>` +
	`<span class="dolitab-marker-actions"><a class="dolitab-act" data-act="rename" data-lineid="${id}">✎</a>` +
	(type === 'tab' ? `<a class="dolitab-act" data-act="color" data-lineid="${id}">🎨</a><a class="dolitab-act" data-act="left" data-lineid="${id}">◀</a><a class="dolitab-act" data-act="right" data-lineid="${id}">▶</a>` : '') +
	`</span></div></td></tr>`;

const TABLE = `
<div class="fichecenter"><div class="fichehalfleft" id="hdr">remise / dates</div></div>
<table id="tablelines"><tbody>
  <tr class="liste_titre"><td>en-tete</td></tr>
  ${marker('tab', 1, '#C0504D', 'Prépa')}
  <tr id="row-2"><td>ligne A</td></tr>
  ${marker('subtitle', 3, '', 'Lot 1')}
  <tr id="row-4"><td>ligne B</td></tr>
  ${marker('tab', 5, '#9BBB59', 'Pose')}
  <tr id="row-6"><td>ligne C</td></tr>
</tbody></table>`;

function rows(w) {
	return [...w.document.querySelectorAll('#tablelines tbody tr')];
}

describe('Dolitab — fonctions pures', () => {
	it('activeTabStorageKey depend du devis', () => {
		const w = load(TABLE);
		expect(w.Dolitab.activeTabStorageKey(7)).toBe('dolitab:propal:7');
	});

	it('isValidHexColor', () => {
		const w = load(TABLE);
		expect(w.Dolitab.isValidHexColor('#4F81BD')).toBe(true);
		expect(w.Dolitab.isValidHexColor('#fff')).toBe(false);
		expect(w.Dolitab.isValidHexColor('red')).toBe(false);
		expect(w.Dolitab.isValidHexColor(null)).toBe(false);
	});

	it('tabsFromRows extrait les onglets', () => {
		const w = load(TABLE);
		const tabs = w.Dolitab.tabsFromRows(rows(w));
		expect(tabs.map(x => x.lineid)).toEqual([1, 5]);
		expect(tabs[0].label).toBe('Prépa');
		expect(tabs[0].color).toBe('#C0504D');
	});

	it('classifyRows associe chaque ligne a son onglet', () => {
		const w = load(TABLE);
		const c = w.Dolitab.classifyRows(rows(w));
		const byId = Object.fromEntries(c.filter(x => x.el.id).map(x => [x.el.id, x.tabId]));
		expect(byId['row-2']).toBe(1);
		expect(byId['row-4']).toBe(1);
		expect(byId['row-6']).toBe(5);
	});

	it('reverseWithin inverse l ordre DOM des lignes fournies', () => {
		const w = load(TABLE);
		const tb = w.document.querySelector('#tablelines tbody');
		const a = w.document.getElementById('row-2');
		const b = w.document.getElementById('row-4');
		w.Dolitab.reverseWithin(tb, [a, b]);
		const order = [...tb.children].map(x => x.id).filter(Boolean);
		expect(order.indexOf('row-4')).toBeLessThan(order.indexOf('row-2'));
	});
});

describe('Dolitab — comportement', () => {
	it('construit une barre et filtre le premier onglet par defaut', () => {
		const w = load(TABLE);
		expect(w.document.body.classList.contains('dolitab-active')).toBe(true);
		expect(w.document.querySelectorAll('.dolitab-tabbar .dolitab-pill:not(.dolitab-pill-add)').length).toBe(3); // Infos + 2 onglets
		expect(w.document.getElementById('row-2').style.display).not.toBe('none');
		expect(w.document.getElementById('row-6').style.display).toBe('none');
		// l en-tete natif est masque hors onglet Infos
		expect(w.document.getElementById('hdr').style.display).toBe('none');
	});

	it('cliquer un autre onglet change le filtre', () => {
		const w = load(TABLE);
		const pillPose = [...w.document.querySelectorAll('.dolitab-pill')].find(p => p.getAttribute('data-tab') === '5');
		pillPose.click();
		expect(w.document.getElementById('row-6').style.display).not.toBe('none');
		expect(w.document.getElementById('row-2').style.display).toBe('none');
	});

	it('onglet Infos affiche l en-tete et masque le tableau', () => {
		const w = load(TABLE);
		const pillInfos = w.document.querySelector('.dolitab-pill[data-tab="infos"]');
		pillInfos.click();
		expect(w.document.getElementById('hdr').style.display).not.toBe('none');
		expect(w.document.getElementById('tablelines').style.display).toBe('none');
	});

	it('sans onglet : pas de barre, ecran standard', () => {
		const w = load(`<table id="tablelines"><tbody><tr id="row-1"><td>x</td></tr></tbody></table>`);
		expect(w.document.querySelector('.dolitab-tabbar')).toBeNull();
		expect(w.document.body.classList.contains('dolitab-active')).toBe(false);
	});

	it('onglet actif restaure depuis localStorage', () => {
		// DOM avec localStorage pre-alimente AVANT le chargement de dolitab.js
		const dom = new JSDOM(`<!doctype html><html><body>${TABLE}</body></html>`, {
			runScripts: 'dangerously',
			url: 'http://localhost/'
		});
		dom.window.DOLITAB_CONFIG = { propalId: 7, filo: 0, palette: [], defaultColor: '#4F81BD', i18n: {} };
		dom.window.localStorage.setItem('dolitab:propal:7', '5');
		const s = dom.window.document.createElement('script');
		s.textContent = SRC;
		dom.window.document.body.appendChild(s);
		dom.window.Dolitab._init();
		expect(dom.window.document.getElementById('row-6').style.display).not.toBe('none');
		expect(dom.window.document.getElementById('row-2').style.display).toBe('none');
	});

	it('FILO on : lignes produit du bloc actif inversees', () => {
		const w = load(`
<table id="tablelines"><tbody>
  <tr class="dolitab-marker" data-dolitab-type="tab" data-lineid="1"><td>T</td></tr>
  <tr id="row-2"><td>A</td></tr>
  <tr id="row-3"><td>B</td></tr>
  <tr id="row-4"><td>C</td></tr>
</tbody></table>`, { filo: 1 });
		const tb = w.document.querySelector('#tablelines tbody');
		const ids = [...tb.querySelectorAll('tr')].map(r => r.id).filter(Boolean);
		expect(ids.indexOf('row-4')).toBeLessThan(ids.indexOf('row-2'));
	});
});
