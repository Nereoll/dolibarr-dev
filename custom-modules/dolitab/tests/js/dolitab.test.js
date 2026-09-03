import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const SRC = readFileSync(new URL('../../js/dolitab.js', import.meta.url), 'utf8');

// Bande dans le tableau : libelle seul pour un onglet ; actions en ligne pour sous-titre / texte.
const marker = (type, id, color, label) => {
	const acts = type === 'subtitle'
		? `<a class="dolitab-act" data-act="rename" data-lineid="${id}">✎</a>` +
		  `<a class="dolitab-act" data-act="color" data-lineid="${id}">🎨</a>` +
		  `<a class="dolitab-act" data-act="delmarker" data-lineid="${id}">🗑</a>`
		: type === 'text'
			? `<a class="dolitab-act" data-act="edittext" data-lineid="${id}">✎</a>` +
			  `<a class="dolitab-act" data-act="delmarker" data-lineid="${id}">🗑</a>`
			: '';
	const body = type === 'text'
		? `<span class="dolitab-text-content" data-raw="${label}">${label}</span>`
		: `<span class="dolitab-marker-title">${label}</span>`;
	return `<tr class="dolitab-marker dolitab-${type}" data-dolitab-type="${type}" data-lineid="${id}"${color ? ` data-color="${color}"` : ''}>` +
		`<td colspan="99" class="dolitab-marker-cell"><div class="dolitab-marker-inner">${body}` +
		(acts ? `<span class="dolitab-marker-actions">${acts}</span>` : '') +
		`</div></td></tr>`;
};

/** Bouton d'outil d'un onglet dans la barre (visible seulement si l'onglet est actif). */
const tabTool = (w, tabId, act) =>
	w.document.querySelector(`.dolitab-tab[data-tab="${tabId}"] .dolitab-tabtools .dolitab-act[data-act="${act}"]`);

/*
 lignes (id -> onglet) :
   10 = onglet "Prépa"
   2, 4 -> onglet 10
   12 = sous-titre (onglet 10)
   20 = onglet "Pose"
   6 -> onglet 20
*/
const TABLE = `
<div class="fichecenter"><div class="fichehalfleft" id="hdr">remise / dates</div><div class="fichehalfright" id="amounts">montants</div></div>
<form name="addproduct"><input type="hidden" name="token" value="tok"></form>
<table id="tablelines"><tbody>
  <tr class="liste_titre"><td>en-tete</td></tr>
  ${marker('tab', 10, '#C0504D', 'Prépa')}
  <tr id="row-2"><td>A</td><td class="linecolht">100,00</td></tr>
  ${marker('subtitle', 12, '', 'Lot 1')}
  <tr id="row-4"><td>B</td><td class="linecolht">50,00</td></tr>
  ${marker('tab', 20, '#9BBB59', 'Pose')}
  <tr id="row-6"><td>C</td><td class="linecolht">30,00</td></tr>
</tbody></table>`;

const CFG = {
	propalId: 7,
	filo: 0,
	palette: ['#111111', '#222222'],
	defaultColor: '#4F81BD',
	tabs: [
		{ lineid: 10, label: 'Prépa', color: '#C0504D', pageBreak: true },
		{ lineid: 20, label: 'Pose', color: '#9BBB59', pageBreak: true }
	],
	membership: { 10: 10, 2: 10, 12: 10, 4: 10, 20: 20, 6: 20 },
	i18n: {}
};

function load(bodyHTML = TABLE, cfgOverride = {}) {
	const dom = new JSDOM(`<!doctype html><html><body>${bodyHTML}</body></html>`, {
		runScripts: 'dangerously',
		url: 'http://localhost/'
	});
	dom.window.DOLITAB_CONFIG = Object.assign({}, CFG, cfgOverride);
	const s = dom.window.document.createElement('script');
	s.textContent = SRC;
	dom.window.document.body.appendChild(s);
	if (dom.window.Dolitab) dom.window.Dolitab._init();
	return dom.window;
}

describe('Dolitab — fonctions pures', () => {
	it('activeTabStorageKey', () => {
		expect(load().Dolitab.activeTabStorageKey(7)).toBe('dolitab:propal:7');
	});

	it('filoStorageKey', () => {
		expect(load().Dolitab.filoStorageKey(7)).toBe('dolitab:filo:propal:7');
	});

	it('activeTabStorageKey/filoStorageKey distinguent propal et commande pour le meme id', () => {
		const wPropal = load(TABLE, { element: 'propal' });
		const wCommande = load(TABLE, { element: 'commande' });
		expect(wPropal.Dolitab.activeTabStorageKey(7)).not.toBe(wCommande.Dolitab.activeTabStorageKey(7));
		expect(wPropal.Dolitab.filoStorageKey(7)).not.toBe(wCommande.Dolitab.filoStorageKey(7));
	});

	it('isValidHexColor', () => {
		const D = load().Dolitab;
		expect(D.isValidHexColor('#4F81BD')).toBe(true);
		expect(D.isValidHexColor('#fff')).toBe(false);
		expect(D.isValidHexColor('red')).toBe(false);
		expect(D.isValidHexColor(null)).toBe(false);
	});

	it('readableTextColor choisit le contraste le plus favorable', () => {
		const D = load().Dolitab;
		expect(D.readableTextColor('#F5E1A4')).toBe('#000000'); // pastel clair -> texte noir
		expect(D.readableTextColor('#1A1A1A')).toBe('#FFFFFF'); // tres sombre -> texte blanc
		expect(D.readableTextColor('rouge')).toBe('#FFFFFF');   // couleur invalide -> repli blanc
	});

	it('rowLineId lit row-N et data-lineid', () => {
		const w = load();
		expect(w.Dolitab.rowLineId(w.document.getElementById('row-2'))).toBe(2);
		expect(w.Dolitab.rowLineId(w.document.querySelector('tr.dolitab-marker[data-lineid="10"]'))).toBe(10);
	});

	it('tabOf resout via la map membership', () => {
		const D = load().Dolitab;
		expect(D.tabOf(4, CFG.membership)).toBe(10);
		expect(D.tabOf(6, CFG.membership)).toBe(20);
		expect(D.tabOf(999, CFG.membership)).toBe(0);
	});
});

describe('Dolitab — comportement', () => {
	it('construit la barre et filtre le 1er onglet', () => {
		const w = load();
		expect(w.document.body.classList.contains('dolitab-active')).toBe(true);
		expect(w.document.querySelectorAll('.dolitab-pill:not(.dolitab-pill-add)').length).toBe(3); // Infos + 2
		expect(w.document.getElementById('row-2').style.display).not.toBe('none');
		expect(w.document.getElementById('row-4').style.display).not.toBe('none'); // meme onglet
		expect(w.document.getElementById('row-6').style.display).toBe('none');     // autre onglet
		// .fichecenter porte desormais le masquage : infos client (#hdr) ET
		// montants (#amounts) sont masques ensemble via leur parent commun --
		// seul le style inline de .fichecenter est modifie par le code, celui
		// de ses enfants ne l'est jamais directement (d'ou l'assertion sur le
		// parent, pas sur #hdr/#amounts individuellement).
		expect(w.document.querySelector('.fichecenter').style.display).toBe('none');
	});

	it('surligne et ajoute un toggle sur les lignes membres d un sous-total actif', () => {
		const w = load(TABLE, {
			subtotalMembers: { 2: { included: true, color: '#B0C6E1' }, 4: { included: false, color: '#B0C6E1' } }
		});
		const row2 = w.document.getElementById('row-2');
		const row4 = w.document.getElementById('row-4');
		expect(row2.classList.contains('dolitab-subtotal-member')).toBe(true);
		expect(row2.classList.contains('included')).toBe(true);
		expect(row2.style.getPropertyValue('--dolitab-subtotal-bg')).toBe('#B0C6E1');
		expect(row2.querySelector('.dolitab-subtotal-line-toggle')).not.toBeNull();
		expect(row4.classList.contains('included')).toBe(false);
	});

	it('le toggle de ligne poste dolitab_setlineexclude avec la valeur attendue', () => {
		const w = load(TABLE, { subtotalMembers: { 2: { included: true, color: '#B0C6E1' } } });
		let submitted = null;
		w.HTMLFormElement.prototype.submit = function () { submitted = this; };
		w.document.getElementById('row-2').querySelector('.dolitab-subtotal-line-toggle').click();
		const data = Object.fromEntries([...submitted.querySelectorAll('input')].map(i => [i.name, i.value]));
		expect(data.action).toBe('dolitab_setlineexclude');
		expect(data.lineid).toBe('2');
		expect(data.value).toBe('1'); // etait inclus -> on l'exclut
	});

	it('avec plusieurs cellules .linecolht sur la ligne (ex: Reduc. + Total HT), le toggle va dans la derniere', () => {
		// Reproduit le DOM reel observe en Docker : .linecolht n'est pas exclusif
		// a la colonne Total HT (ex: colonne Reduc. la partage aussi).
		const withReduc = TABLE.replace(
			'<tr id="row-2"><td>A</td><td class="linecolht">100,00</td></tr>',
			'<tr id="row-2"><td>A</td><td class="linecolht">reduc</td><td class="linecolht">100,00</td></tr>'
		);
		const w = load(withReduc, { subtotalMembers: { 2: { included: true, color: '#B0C6E1' } } });
		const cells = w.document.getElementById('row-2').querySelectorAll('.linecolht');
		expect(cells[0].querySelector('.dolitab-subtotal-line-toggle')).toBeNull();
		expect(cells[1].querySelector('.dolitab-subtotal-line-toggle')).not.toBeNull();
	});

	it('lignes hors sous-total actif : ni classe ni toggle', () => {
		const w = load(TABLE, { subtotalMembers: {} });
		expect(w.document.getElementById('row-2').classList.contains('dolitab-subtotal-member')).toBe(false);
		expect(w.document.getElementById('row-2').querySelector('.dolitab-subtotal-line-toggle')).toBeNull();
	});

	it('--dolitab-text est posee a cote de --dolitab-color sur la pastille active', () => {
		const w = load(); // onglet 10, couleur #C0504D -> contraste favorable au blanc
		const wrap = w.document.querySelector('.dolitab-tab[data-tab="10"]');
		expect(wrap.style.getPropertyValue('--dolitab-text')).toBe(w.Dolitab.readableTextColor('#C0504D'));
	});

	it('changer d onglet applique la map', () => {
		const w = load();
		[...w.document.querySelectorAll('.dolitab-pill')].find(p => p.getAttribute('data-tab') === '20').click();
		expect(w.document.getElementById('row-6').style.display).not.toBe('none');
		expect(w.document.getElementById('row-2').style.display).toBe('none');
	});

	it('les lignes sans id (formulaire d ajout) restent visibles sur un onglet', () => {
		const w = load(TABLE.replace('</tbody>', '<tr id="addlineform"><td>CKEditor + AJOUTER</td></tr></tbody>'));
		// row #addlineform n a pas le format row-N -> rowLineId=0 -> visible
		expect(w.document.getElementById('addlineform').style.display).not.toBe('none');
	});

	it('la bande de l onglet actif remonte apres la ligne d en-tete', () => {
		const w = load();
		const tbody = w.document.querySelector('#tablelines tbody');
		const trs = [...tbody.children].filter(el => el.tagName === 'TR');
		const idxHeader = trs.findIndex(r => r.classList.contains('liste_titre'));
		const idxMarker = trs.findIndex(r => r.getAttribute('data-lineid') === '10');
		expect(idxMarker).toBe(idxHeader + 1);
	});

	it('onglet Infos : en-tete visible (infos ET montants), tableau masque', () => {
		const w = load();
		w.document.querySelector('.dolitab-pill[data-tab="infos"]').click();
		expect(w.document.querySelector('.fichecenter').style.display).not.toBe('none');
		expect(w.document.getElementById('tablelines').style.display).toBe('none');
	});

	it('sans onglet : barre reduite avec + Onglet, aucun masquage', () => {
		const w = load(`<table id="tablelines"><tbody><tr id="row-1"><td>x</td></tr></tbody></table>`, { tabs: [], membership: {} });
		expect(w.document.querySelector('.dolitab-tabbar')).not.toBeNull();
		expect(w.document.querySelector('.dolitab-pill[data-tab="addtab"]')).not.toBeNull();
		expect(w.document.querySelector('.dolitab-pill[data-tab="infos"]')).toBeNull();
		expect(w.document.body.classList.contains('dolitab-active')).toBe(false);
		expect(w.document.getElementById('row-1').style.display).not.toBe('none');
	});

	it('sans onglet : + Onglet poste quand meme dolitab_addtab', () => {
		const w = load(`<table id="tablelines"><tbody><tr id="row-1"><td>x</td></tr></tbody></table>`, { tabs: [], membership: {} });
		let submitted = null;
		w.HTMLFormElement.prototype.submit = function () { submitted = this; };
		w.prompt = () => 'Premier onglet';
		w.document.querySelector('.dolitab-pill[data-tab="addtab"]').click();
		const data = Object.fromEntries([...submitted.querySelectorAll('input')].map(i => [i.name, i.value]));
		expect(data.action).toBe('dolitab_addtab');
		expect(data.dolitab_label).toBe('Premier onglet');
	});

	it('onglet actif restaure depuis localStorage', () => {
		const dom = new JSDOM(`<!doctype html><html><body>${TABLE}</body></html>`, { runScripts: 'dangerously', url: 'http://localhost/' });
		dom.window.DOLITAB_CONFIG = Object.assign({}, CFG);
		dom.window.localStorage.setItem('dolitab:propal:7', '20');
		const s = dom.window.document.createElement('script');
		s.textContent = SRC;
		dom.window.document.body.appendChild(s);
		dom.window.Dolitab._init();
		expect(dom.window.document.getElementById('row-6').style.display).not.toBe('none');
		expect(dom.window.document.getElementById('row-2').style.display).toBe('none');
	});

	it('selection d onglet renseigne options_dolitab_fk_tab dans le form d ajout', () => {
		const w = load();
		const inp = w.document.querySelector('form[name="addproduct"] input[name="options_dolitab_fk_tab"]');
		expect(inp).not.toBeNull();
		expect(inp.value).toBe('10');
	});

	it('le + Onglet demande un nom et poste dolitab_addtab', () => {
		const w = load();
		let submitted = null;
		w.HTMLFormElement.prototype.submit = function () { submitted = this; };
		w.prompt = () => 'Chantier B';
		w.document.querySelector('.dolitab-pill[data-tab="addtab"]').click();
		const data = Object.fromEntries([...submitted.querySelectorAll('input')].map(i => [i.name, i.value]));
		expect(data.action).toBe('dolitab_addtab');
		expect(data.dolitab_label).toBe('Chantier B');
	});

	it('le + Sous-titre poste dolitab_addsubtitle avec l onglet actif', () => {
		const w = load();
		let submitted = null;
		w.HTMLFormElement.prototype.submit = function () { submitted = this; };
		w.prompt = () => 'Lot 2';
		w.document.querySelector('.dolitab-pill[data-tab="addsub"]').click();
		const data = Object.fromEntries([...submitted.querySelectorAll('input')].map(i => [i.name, i.value]));
		expect(data.action).toBe('dolitab_addsubtitle');
		expect(data.dolitab_label).toBe('Lot 2');
		expect(data.dolitab_target_tab).toBe('10');
	});

	it('le + Texte poste dolitab_addtext avec l onglet actif', () => {
		const w = load();
		let submitted = null;
		w.HTMLFormElement.prototype.submit = function () { submitted = this; };
		w.document.querySelector('.dolitab-pill[data-tab="addtext"]').click();
		const data = Object.fromEntries([...submitted.querySelectorAll('input')].map(i => [i.name, i.value]));
		expect(data.action).toBe('dolitab_addtext');
		expect(data.dolitab_target_tab).toBe('10');
	});

	const TABLE_TEXT = `
<form name="addproduct"><input type="hidden" name="token" value="t"></form>
<table id="tablelines"><tbody>
  <tr class="liste_titre"><td>h</td></tr>
  ${marker('tab', 10, '#C0504D', 'Prépa')}
  <tr id="row-2"><td>A</td></tr>
  ${marker('text', 30, '', 'Note libre')}
  ${marker('tab', 20, '#9BBB59', 'Pose')}
  <tr id="row-6"><td>C</td></tr>
</tbody></table>`;
	const MEMB_TEXT = { 10: 10, 2: 10, 30: 10, 20: 20, 6: 20 };

	it('une ligne texte est filtree comme une ligne de contenu', () => {
		const w = load(TABLE_TEXT, { tabs: CFG.tabs, membership: MEMB_TEXT });
		expect(w.Dolitab.rowKind(w.document.querySelector('tr[data-lineid="30"]'))).toBe('line');
		expect(w.document.querySelector('tr[data-lineid="30"]').style.display).not.toBe('none'); // onglet 10 actif
		[...w.document.querySelectorAll('.dolitab-pill')].find(p => p.getAttribute('data-tab') === '20').click();
		expect(w.document.querySelector('tr[data-lineid="30"]').style.display).toBe('none');
	});

	it('editer une ligne texte : textarea puis POST dolitab_edittext', () => {
		const w = load(TABLE_TEXT, { tabs: CFG.tabs, membership: MEMB_TEXT });
		let submitted = null;
		w.HTMLFormElement.prototype.submit = function () { submitted = this; };
		w.document.querySelector('tr[data-lineid="30"] .dolitab-act[data-act="edittext"]').click();
		const ta = w.document.querySelector('tr[data-lineid="30"] .dolitab-text-editor textarea');
		expect(ta).not.toBeNull();
		expect(ta.value).toBe('Note libre');
		ta.value = 'Ligne 1\nLigne 2';
		w.document.querySelector('tr[data-lineid="30"] .dolitab-text-editor button').click();
		const data = Object.fromEntries([...submitted.querySelectorAll('input')].map(i => [i.name, i.value]));
		expect(data.action).toBe('dolitab_edittext');
		expect(data.lineid).toBe('30');
		expect(data.dolitab_html).toBe('Ligne 1<br>Ligne 2');
	});

	it('supprimer une ligne texte poste dolitab_delmarker', () => {
		const w = load(TABLE_TEXT, { tabs: CFG.tabs, membership: MEMB_TEXT });
		let submitted = null;
		w.HTMLFormElement.prototype.submit = function () { submitted = this; };
		w.document.querySelector('tr[data-lineid="30"] .dolitab-act[data-act="delmarker"]').click();
		const data = Object.fromEntries([...submitted.querySelectorAll('input')].map(i => [i.name, i.value]));
		expect(data.action).toBe('dolitab_delmarker');
		expect(data.lineid).toBe('30');
	});

	it('les outils sont dans la pastille de l onglet actif, pas dans le tableau', () => {
		const w = load();
		expect(w.document.querySelector('#tablelines .dolitab-marker.dolitab-tab .dolitab-act')).toBeNull();
		expect(tabTool(w, 10, 'rename')).not.toBeNull();
		expect(tabTool(w, 20, 'rename')).not.toBeNull();
	});

	it('renommer un onglet depuis sa pastille poste dolitab_renamemarker', () => {
		const w = load();
		let submitted = null;
		w.HTMLFormElement.prototype.submit = function () { submitted = this; };
		w.prompt = () => 'Préparation';
		tabTool(w, 10, 'rename').click();
		const data = Object.fromEntries([...submitted.querySelectorAll('input')].map(i => [i.name, i.value]));
		expect(data.action).toBe('dolitab_renamemarker');
		expect(data.lineid).toBe('10');
		expect(data.dolitab_label).toBe('Préparation');
	});

	it('les fleches d onglet postent dolitab_movetab avec la direction', () => {
		const w = load();
		let submitted = null;
		w.HTMLFormElement.prototype.submit = function () { submitted = this; };
		tabTool(w, 10, 'right').click();
		const data = Object.fromEntries([...submitted.querySelectorAll('input')].map(i => [i.name, i.value]));
		expect(data.action).toBe('dolitab_movetab');
		expect(data.lineid).toBe('10');
		expect(data.direction).toBe('1');
	});

	it('la corbeille d onglet poste dolitab_ask_delete', () => {
		const w = load();
		let submitted = null;
		w.HTMLFormElement.prototype.submit = function () { submitted = this; };
		tabTool(w, 10, 'delete').click();
		const data = Object.fromEntries([...submitted.querySelectorAll('input')].map(i => [i.name, i.value]));
		expect(data.action).toBe('dolitab_ask_delete');
		expect(data.lineid).toBe('10');
	});

	it('le saut de page bascule via la pastille', () => {
		const w = load();
		let submitted = null;
		w.HTMLFormElement.prototype.submit = function () { submitted = this; };
		tabTool(w, 10, 'pagebreak').click(); // pageBreak:true dans le CFG -> on demande 0
		const data = Object.fromEntries([...submitted.querySelectorAll('input')].map(i => [i.name, i.value]));
		expect(data.action).toBe('dolitab_setpagebreak');
		expect(data.value).toBe('0');
	});

	it('supprimer un sous-titre depuis sa bande poste dolitab_delmarker', () => {
		const w = load();
		let submitted = null;
		w.HTMLFormElement.prototype.submit = function () { submitted = this; };
		w.document.querySelector('tr.dolitab-marker[data-lineid="12"] .dolitab-act[data-act="delmarker"]').click();
		const data = Object.fromEntries([...submitted.querySelectorAll('input')].map(i => [i.name, i.value]));
		expect(data.action).toBe('dolitab_delmarker');
		expect(data.lineid).toBe('12');
	});

	it('le popover couleur : pastilles palette + input color, POST dolitab_setcolor', () => {
		const w = load();
		let submitted = null;
		w.HTMLFormElement.prototype.submit = function () { submitted = this; };
		tabTool(w, 10, 'color').click();
		const pop = w.document.querySelector('.dolitab-colorpop');
		expect(pop).not.toBeNull();
		expect(pop.querySelectorAll('.dolitab-swatch').length).toBe(2); // palette du CFG
		expect(pop.querySelector('input[type="color"]')).not.toBeNull();
		pop.querySelector('.dolitab-swatch').click();
		const data = Object.fromEntries([...submitted.querySelectorAll('input')].map(i => [i.name, i.value]));
		expect(data.action).toBe('dolitab_setcolor');
		expect(data.lineid).toBe('10');
		expect(data.dolitab_color).toBe('#111111');
	});

	it('FILO on : lignes du bloc actif inversees, sous la bande', () => {
		const w = load(TABLE, { filo: 1 });
		const tb = w.document.querySelector('#tablelines tbody');
		const ids = [...tb.querySelectorAll('tr')].map(r => r.id || r.getAttribute('data-lineid')).filter(Boolean);
		expect(ids.indexOf('row-4')).toBeLessThan(ids.indexOf('row-2'));
		// la bande de l'onglet reste avant ses lignes
		expect(ids.indexOf('10')).toBeLessThan(ids.indexOf('row-4'));
	});

	it('FILO off : ordre canonique', () => {
		const w = load(TABLE, { filo: 0 });
		const tb = w.document.querySelector('#tablelines tbody');
		const ids = [...tb.querySelectorAll('tr')].map(r => r.id).filter(Boolean);
		expect(ids.indexOf('row-2')).toBeLessThan(ids.indexOf('row-4'));
	});

	it('le bouton FILO bascule en local (localStorage), sans requete serveur', () => {
		const w = load(TABLE, { filo: 0 });
		let submitted = null;
		w.HTMLFormElement.prototype.submit = function () { submitted = this; };

		const btn = w.document.querySelector('.dolitab-filo');
		expect(btn.classList.contains('on')).toBe(false);
		btn.click();

		expect(submitted).toBeNull(); // aucun aller-retour serveur : reglage d'affichage pur
		expect(btn.classList.contains('on')).toBe(true);
		expect(w.localStorage.getItem(w.Dolitab.filoStorageKey(7))).toBe('1');

		// l'ordre des lignes de l'onglet actif est immediatement inverse, sans reload
		const tb = w.document.querySelector('#tablelines tbody');
		const ids = [...tb.querySelectorAll('tr')].map(r => r.id).filter(Boolean);
		expect(ids.indexOf('row-4')).toBeLessThan(ids.indexOf('row-2'));
	});

	it('un choix FILO deja fait en localStorage prime sur le defaut serveur au chargement', () => {
		const dom = new JSDOM(`<!doctype html><html><body>${TABLE}</body></html>`, {
			runScripts: 'dangerously',
			url: 'http://localhost/'
		});
		dom.window.localStorage.setItem('dolitab:filo:propal:7', '1');
		dom.window.DOLITAB_CONFIG = Object.assign({}, CFG, { filo: 0 });
		const s = dom.window.document.createElement('script');
		s.textContent = SRC;
		dom.window.document.body.appendChild(s);
		dom.window.Dolitab._init();

		expect(dom.window.document.querySelector('.dolitab-filo').classList.contains('on')).toBe(true);
		const tb = dom.window.document.querySelector('#tablelines tbody');
		const ids = [...tb.querySelectorAll('tr')].map(r => r.id).filter(Boolean);
		expect(ids.indexOf('row-4')).toBeLessThan(ids.indexOf('row-2'));
	});
});

describe('Dolitab — glisser-depose : correction du colspan des lignes-marqueurs', () => {
	// En-tete a 6 colonnes reelles (compte tenu d'un colspan="2" sur l'une
	// d'elles) -- represente une config Dolibarr donnee (varie selon les
	// options actives : unites, marges, multi-devise...).
	const DRAG_TABLE = `
<div class="fichecenter"><div class="fichehalfleft" id="hdr">remise / dates</div><div class="fichehalfright" id="amounts">montants</div></div>
<form name="addproduct"><input type="hidden" name="token" value="tok"></form>
<table id="tablelines"><tbody>
  <tr class="liste_titre"><td>Designation</td><td colspan="2">TVA/PU</td><td>Qte</td><td>Total</td><td>Move</td></tr>
  ${marker('tab', 10, '#C0504D', 'Prépa')}
  <tr class="dolitab-marker dolitab-subtitle drag drop" data-dolitab-type="subtitle" data-lineid="12">
    <td colspan="98" class="dolitab-marker-cell"><div class="dolitab-marker-inner"><span class="dolitab-marker-title">Lot 1</span></div></td>
    <td class="linecolmove tdlineupdown center"></td>
  </tr>
  <tr id="row-2"><td>A</td><td class="linecolht">100,00</td></tr>
</tbody></table>`;

	it('recalcule le colspan de la cellule de contenu sur le nombre reel de colonnes moins 1', () => {
		const w = load(DRAG_TABLE, { tabs: [{ lineid: 10, label: 'Prépa', color: '#C0504D', pageBreak: true }], membership: { 10: 10, 12: 10, 2: 10 } });
		const cell = w.document.querySelector('tr[data-lineid="12"] .dolitab-marker-cell');
		expect(cell.getAttribute('colspan')).toBe('5'); // 6 colonnes reelles - 1 pour la poignee
	});

	it('ne touche pas les lignes non glissables (onglet)', () => {
		const w = load(DRAG_TABLE, { tabs: [{ lineid: 10, label: 'Prépa', color: '#C0504D', pageBreak: true }], membership: { 10: 10, 12: 10, 2: 10 } });
		const tabCell = w.document.querySelector('tr[data-lineid="10"] .dolitab-marker-cell');
		expect(tabCell.getAttribute('colspan')).toBe('99');
	});
});

describe('Dolitab — restauration scroll/focus apres ajout (CFG.justCreated)', () => {
	const TEXT_FIXTURE = `
	<div class="fichecenter"><div class="fichehalfleft" id="hdr">remise / dates</div><div class="fichehalfright" id="amounts">montants</div></div>
	<form name="addproduct"><input type="hidden" name="token" value="tok"></form>
	<table id="tablelines"><tbody>
	  <tr class="liste_titre"><td>en-tete</td></tr>
	  ${marker('tab', 10, '#C0504D', 'Prépa')}
	  ${marker('text', 30, '', 'Nouveau texte')}
	</tbody></table>`;

	it('type=text : ouvre l\'editeur et focus la textarea de la ligne creee', () => {
		const w = load(TEXT_FIXTURE, {
			tabs: [{ lineid: 10, label: 'Prépa', color: '#C0504D', pageBreak: true }],
			membership: { 10: 10, 30: 10 },
			justCreated: { type: 'text', lineid: 30 }
		});
		const ta = w.document.querySelector('tr[data-lineid="30"] .dolitab-text-editor textarea');
		expect(ta).not.toBeNull();
		expect(w.document.activeElement).toBe(ta);
	});

	/** Mock jQuery minimal : select2Ready pilote hasClass('select2-hidden-accessible'). */
	function fakeJQuery(dom, calls, select2Ready) {
		return function (sel) {
			return {
				length: dom.window.document.querySelectorAll(sel).length,
				hasClass: function (cls) { return cls === 'select2-hidden-accessible' && select2Ready; },
				select2: function (action) { calls.push({ sel: sel, action: action }); }
			};
		};
	}

	it('type=subtitle, Select2 deja initialise : ouvre #idprod via select2("open")', async () => {
		const dom = new JSDOM(`<!doctype html><html><body>${TABLE}<select id="idprod"></select></body></html>`, {
			runScripts: 'dangerously',
			url: 'http://localhost/'
		});
		const calls = [];
		dom.window.jQuery = fakeJQuery(dom, calls, true);
		dom.window.DOLITAB_CONFIG = Object.assign({}, CFG, { justCreated: { type: 'subtitle', lineid: 12 } });
		const s = dom.window.document.createElement('script');
		s.textContent = SRC;
		dom.window.document.body.appendChild(s);
		dom.window.Dolitab._init();

		// L'ouverture est sondee toutes les 100ms (setInterval) : Select2 etant
		// deja pret des le depart ici, le premier tick suffit.
		await new Promise((resolve) => dom.window.setTimeout(resolve, 150));

		expect(calls).toEqual([{ sel: '#idprod', action: 'open' }]);
	});

	it('type=subtitle, Select2 pas encore initialise : n\'appelle jamais select2("open")', async () => {
		// Reproduit le bug reel : #idprod existe dans le DOM mais Select2 ne l'a
		// pas encore transforme (pas la classe select2-hidden-accessible) --
		// appeler select2('open') dessus provoque "called on an element that is
		// not using Select2" puis un TypeError cote Dolibarr. Le garde doit
		// empecher l'appel plutot que de laisser planter le script.
		const dom = new JSDOM(`<!doctype html><html><body>${TABLE}<select id="idprod"></select></body></html>`, {
			runScripts: 'dangerously',
			url: 'http://localhost/'
		});
		const calls = [];
		dom.window.jQuery = fakeJQuery(dom, calls, false);
		dom.window.DOLITAB_CONFIG = Object.assign({}, CFG, { justCreated: { type: 'subtitle', lineid: 12 } });
		const s = dom.window.document.createElement('script');
		s.textContent = SRC;
		dom.window.document.body.appendChild(s);
		dom.window.Dolitab._init();

		// Plusieurs ticks de sondage (300ms = 3 tentatives sur 30) : Select2
		// n'est jamais pret dans ce test, aucun appel ne doit jamais partir.
		await new Promise((resolve) => dom.window.setTimeout(resolve, 300));

		expect(calls).toEqual([]);
	});

	it('sans justCreated (chargement normal) : aucun effet', () => {
		const dom = new JSDOM(`<!doctype html><html><body>${TABLE}<select id="idprod"></select></body></html>`, {
			runScripts: 'dangerously',
			url: 'http://localhost/'
		});
		const calls = [];
		dom.window.jQuery = function (sel) {
			return {
				length: dom.window.document.querySelectorAll(sel).length,
				select2: function (action) { calls.push({ sel: sel, action: action }); }
			};
		};
		dom.window.DOLITAB_CONFIG = Object.assign({}, CFG);
		const s = dom.window.document.createElement('script');
		s.textContent = SRC;
		dom.window.document.body.appendChild(s);
		dom.window.Dolitab._init();

		expect(calls).toEqual([]);
		expect(dom.window.document.querySelector('.dolitab-text-editor')).toBeNull();
	});

	it('justCreated pointe vers une ligne introuvable : aucune erreur, aucun effet', () => {
		const dom = new JSDOM(`<!doctype html><html><body>${TABLE}<select id="idprod"></select></body></html>`, {
			runScripts: 'dangerously',
			url: 'http://localhost/'
		});
		const calls = [];
		dom.window.jQuery = function (sel) {
			return {
				length: dom.window.document.querySelectorAll(sel).length,
				select2: function (action) { calls.push({ sel: sel, action: action }); }
			};
		};
		dom.window.DOLITAB_CONFIG = Object.assign({}, CFG, { justCreated: { type: 'subtitle', lineid: 999 } });
		const s = dom.window.document.createElement('script');
		expect(() => {
			s.textContent = SRC;
			dom.window.document.body.appendChild(s);
			dom.window.Dolitab._init();
		}).not.toThrow();
		expect(calls).toEqual([]);
	});
});

describe('Dolitab — repli accordeon d un sous-titre', () => {
	const COLLAPSE_TABLE = `
<div class="fichecenter"><div class="fichehalfleft" id="hdr">remise / dates</div><div class="fichehalfright" id="amounts">montants</div></div>
<form name="addproduct"><input type="hidden" name="token" value="tok"></form>
<table id="tablelines"><tbody>
  <tr class="liste_titre"><td>en-tete</td></tr>
  ${marker('tab', 10, '#C0504D', 'Prépa')}
  <tr id="row-2"><td>A</td><td class="linecolht">100,00</td></tr>
  ${marker('subtitle', 12, '', 'Lot 1')}
  <tr id="row-4"><td>B</td><td class="linecolht">50,00</td></tr>
  <tr id="row-5"><td>C</td><td class="linecolht">20,00</td></tr>
  ${marker('subtitle', 14, '', 'Lot 2')}
  <tr id="row-7"><td>D</td><td class="linecolht">10,00</td></tr>
</tbody></table>`;

	function loadWithFetch(bodyHTML, cfgOverride) {
		const dom = new JSDOM(`<!doctype html><html><body>${bodyHTML}</body></html>`, {
			runScripts: 'dangerously',
			url: 'http://localhost/'
		});
		const fetchCalls = [];
		dom.window.fetch = function (url, opts) {
			fetchCalls.push({ url: url, opts: opts });
			return Promise.resolve({ ok: true });
		};
		dom.window.DOLITAB_CONFIG = Object.assign({}, CFG, {
			tabs: [{ lineid: 10, label: 'Prépa', color: '#C0504D', pageBreak: true }],
			membership: { 10: 10, 2: 10, 12: 10, 4: 10, 5: 10, 14: 10, 7: 10 }
		}, cfgOverride);
		const s = dom.window.document.createElement('script');
		s.textContent = SRC;
		dom.window.document.body.appendChild(s);
		dom.window.Dolitab._init();
		return { window: dom.window, fetchCalls: fetchCalls };
	}

	it('clic sur le bandeau : masque les lignes jusqu au sous-titre suivant, pas au-dela', () => {
		const { window: w } = loadWithFetch(COLLAPSE_TABLE);
		w.document.querySelector('tr[data-lineid="12"] .dolitab-marker-inner').click();

		expect(w.document.getElementById('row-4').style.display).toBe('none');
		expect(w.document.getElementById('row-5').style.display).toBe('none');
		expect(w.document.querySelector('tr[data-lineid="14"]').style.display).not.toBe('none');
		expect(w.document.getElementById('row-7').style.display).not.toBe('none');
		expect(w.document.querySelector('tr[data-lineid="12"]').classList.contains('dolitab-collapsed')).toBe(true);
	});

	it('un second clic redeplie', () => {
		const { window: w } = loadWithFetch(COLLAPSE_TABLE);
		const inner = w.document.querySelector('tr[data-lineid="12"] .dolitab-marker-inner');
		inner.click();
		inner.click();

		expect(w.document.getElementById('row-4').style.display).not.toBe('none');
		expect(w.document.getElementById('row-5').style.display).not.toBe('none');
		expect(w.document.querySelector('tr[data-lineid="12"]').classList.contains('dolitab-collapsed')).toBe(false);
	});

	it('etat initial data-collapsed=1 : lignes deja masquees au chargement', () => {
		const collapsedTable = COLLAPSE_TABLE.replace(
			marker('subtitle', 12, '', 'Lot 1'),
			marker('subtitle', 12, '', 'Lot 1').replace('data-lineid="12"', 'data-lineid="12" data-collapsed="1"')
		);
		const { window: w } = loadWithFetch(collapsedTable);

		expect(w.document.getElementById('row-4').style.display).toBe('none');
		expect(w.document.getElementById('row-5').style.display).toBe('none');
	});

	it('clic sur la poignee de glissement ne declenche pas le repli', () => {
		const { window: w } = loadWithFetch(COLLAPSE_TABLE);
		const handle = w.document.createElement('td');
		handle.className = 'linecolmove tdlineupdown';
		w.document.querySelector('tr[data-lineid="12"]').appendChild(handle);
		handle.click();

		expect(w.document.getElementById('row-4').style.display).not.toBe('none');
	});

	it('clic sur une icone d action (renommer) ne declenche pas le repli', () => {
		const { window: w } = loadWithFetch(COLLAPSE_TABLE);
		w.document.querySelector('tr[data-lineid="12"] .dolitab-act[data-act="rename"]').click();

		expect(w.document.getElementById('row-4').style.display).not.toBe('none');
	});

	it('change d onglet et y revient : le repli est conserve', () => {
		const { window: w } = loadWithFetch(COLLAPSE_TABLE, {
			tabs: [
				{ lineid: 10, label: 'Prépa', color: '#C0504D', pageBreak: true },
				{ lineid: 20, label: 'Pose', color: '#9BBB59', pageBreak: true }
			]
		});
		w.document.querySelector('tr[data-lineid="12"] .dolitab-marker-inner').click();
		w.Dolitab._selectTab(20);
		w.Dolitab._selectTab(10);

		expect(w.document.getElementById('row-4').style.display).toBe('none');
	});

	it('sauvegarde en tache de fond via fetch keepalive, sans recharger la page', () => {
		const { window: w, fetchCalls } = loadWithFetch(COLLAPSE_TABLE);
		w.document.querySelector('tr[data-lineid="12"] .dolitab-marker-inner').click();

		expect(fetchCalls.length).toBe(1);
		expect(fetchCalls[0].opts.method).toBe('POST');
		expect(fetchCalls[0].opts.keepalive).toBe(true);
		const body = fetchCalls[0].opts.body;
		expect(body.get('action')).toBe('dolitab_setcollapsed');
		expect(body.get('lineid')).toBe('12');
		expect(body.get('value')).toBe('1');
	});
});

describe('Dolitab — éditeur riche (WYSIWYG) du texte libre', () => {
	const TABLE_TEXT = `
<form name="addproduct"><input type="hidden" name="token" value="t"></form>
<table id="tablelines"><tbody>
  <tr class="liste_titre"><td>h</td></tr>
  ${marker('tab', 10, '#C0504D', 'Prépa')}
  <tr id="row-2"><td>A</td></tr>
  ${marker('text', 30, '', 'Note libre')}
  ${marker('tab', 20, '#9BBB59', 'Pose')}
  <tr id="row-6"><td>C</td></tr>
</tbody></table>`;
	const MEMB_TEXT = { 10: 10, 2: 10, 30: 10, 20: 20, 6: 20 };

	function fakeCkeditor() {
		return {
			instances: {},
			replace: function (id, opts) {
				var inst = {
					_data: '',
					_opts: opts,
					getData: function () { return this._data; },
					destroy: function () { delete this._owner.instances[id]; }
				};
				inst._owner = this;
				this.instances[id] = inst;
				return inst;
			}
		};
	}

	it('CKEditor actif : remplace le textarea par CKEDITOR.replace() avec le bon id et la bonne barre', () => {
		const w = load(TABLE_TEXT, { tabs: CFG.tabs, membership: MEMB_TEXT, wysiwyg: { enable: 1, toolbar: 'dolibarr_details' } });
		w.CKEDITOR = fakeCkeditor();
		w.document.querySelector('tr[data-lineid="30"] .dolitab-act[data-act="edittext"]').click();
		const ta = w.document.querySelector('tr[data-lineid="30"] .dolitab-text-editor textarea');
		expect(ta).not.toBeNull();
		expect(ta.id).toBe('dolitab-text-ta-30');
		expect(w.CKEDITOR.instances['dolitab-text-ta-30']).toBeDefined();
		expect(w.CKEDITOR.instances['dolitab-text-ta-30']._opts.toolbar).toBe('dolibarr_details');
	});

	it('Enregistrer avec CKEditor actif : poste getData(), pas ta.value, et detruit l\'instance', () => {
		const w = load(TABLE_TEXT, { tabs: CFG.tabs, membership: MEMB_TEXT, wysiwyg: { enable: 1, toolbar: 'dolibarr_details' } });
		w.CKEDITOR = fakeCkeditor();
		let submitted = null;
		w.HTMLFormElement.prototype.submit = function () { submitted = this; };
		w.document.querySelector('tr[data-lineid="30"] .dolitab-act[data-act="edittext"]').click();
		const inst = w.CKEDITOR.instances['dolitab-text-ta-30'];
		inst._data = 'contenu <b>riche</b>';
		w.document.querySelector('tr[data-lineid="30"] .dolitab-text-editor button').click();
		const data = Object.fromEntries([...submitted.querySelectorAll('input')].map(i => [i.name, i.value]));
		expect(data.action).toBe('dolitab_edittext');
		expect(data.dolitab_html).toBe('contenu <b>riche</b>');
		expect(w.CKEDITOR.instances['dolitab-text-ta-30']).toBeUndefined();
	});

	it('Annuler avec CKEditor actif : detruit l\'instance et restaure la vue d\'origine', () => {
		const w = load(TABLE_TEXT, { tabs: CFG.tabs, membership: MEMB_TEXT, wysiwyg: { enable: 1, toolbar: 'dolibarr_details' } });
		w.CKEDITOR = fakeCkeditor();
		w.document.querySelector('tr[data-lineid="30"] .dolitab-act[data-act="edittext"]').click();
		expect(w.CKEDITOR.instances['dolitab-text-ta-30']).toBeDefined();
		const buttons = w.document.querySelectorAll('tr[data-lineid="30"] .dolitab-text-editor button');
		buttons[1].click(); // 2e bouton = Annuler (cree/ajoute apres Enregistrer dans editText())
		expect(w.CKEDITOR.instances['dolitab-text-ta-30']).toBeUndefined();
		expect(w.document.querySelector('tr[data-lineid="30"] .dolitab-text-editor')).toBeNull();
		expect(w.document.querySelector('tr[data-lineid="30"] .dolitab-text-content').style.display).toBe('');
	});

	it('CFG.wysiwyg.enable = 0 : repli sur le textarea brut, aucun appel a CKEDITOR.replace', () => {
		const w = load(TABLE_TEXT, { tabs: CFG.tabs, membership: MEMB_TEXT, wysiwyg: { enable: 0, toolbar: 'dolibarr_details' } });
		w.CKEDITOR = fakeCkeditor();
		w.document.querySelector('tr[data-lineid="30"] .dolitab-act[data-act="edittext"]').click();
		expect(Object.keys(w.CKEDITOR.instances).length).toBe(0);
		const ta = w.document.querySelector('tr[data-lineid="30"] .dolitab-text-editor textarea');
		expect(ta).not.toBeNull();
		expect(ta.id).toBe('');
	});

	it('window.CKEDITOR absent : repli sur le textarea brut sans erreur, meme avec wysiwyg.enable=1', () => {
		const w = load(TABLE_TEXT, { tabs: CFG.tabs, membership: MEMB_TEXT, wysiwyg: { enable: 1, toolbar: 'dolibarr_details' } });
		// w.CKEDITOR volontairement non defini.
		expect(() => {
			w.document.querySelector('tr[data-lineid="30"] .dolitab-act[data-act="edittext"]').click();
		}).not.toThrow();
		const ta = w.document.querySelector('tr[data-lineid="30"] .dolitab-text-editor textarea');
		expect(ta).not.toBeNull();
	});
});

describe('Dolitab — deplacement du formulaire d ajout en tete de tableau', () => {
	const TABLE_ADDLINE = `
<form name="addproduct"><input type="hidden" name="token" value="t"></form>
<table id="tablelines"><tbody>
  <tr class="liste_titre"><td>en-tete</td></tr>
  <tr id="row-2"><td>A</td></tr>
  <tr id="row-4"><td>B</td></tr>
  <tr class="liste_titre nodrag nodrop" id="addline-header"><td>ajout</td></tr>
  <tr class="pair nodrag nodrop nohoverpair" id="addline-fields"><td><input id="idprod"></td></tr>
  <tr id="trlinefordates" class="oddeven"><td>dates</td></tr>
</tbody></table>`;

	it('deplace les lignes d ajout juste apres l en-tete, dans leur ordre d origine', () => {
		const w = load(TABLE_ADDLINE, {});
		const tbody = w.document.querySelector('#tablelines tbody');
		const idsInOrder = [...tbody.children].map(function (tr) { return tr.id || null; });
		expect(idsInOrder).toEqual([
			null,               // tr.liste_titre (en-tete natif, sans id)
			'addline-header',
			'addline-fields',
			'trlinefordates',
			'row-2',
			'row-4'
		]);
	});

	it('preserve les bindings existants (meme noeud DOM, pas une reconstruction)', () => {
		const w = load(TABLE_ADDLINE, {});
		const input = w.document.getElementById('idprod');
		expect(input).not.toBeNull();
		expect(input.tagName).toBe('INPUT');
		expect(w.document.getElementById('addline-fields').contains(input)).toBe(true);
	});

	it('table sans ligne liste_titre : aucune erreur, aucun deplacement', () => {
		const NO_HEADER = `
<form name="addproduct"><input type="hidden" name="token" value="t"></form>
<table id="tablelines"><tbody>
  <tr id="row-2"><td>A</td></tr>
  <tr class="nodrag nodrop" id="addline-fields"><td>ajout</td></tr>
</tbody></table>`;
		expect(() => load(NO_HEADER, {})).not.toThrow();
	});
});
