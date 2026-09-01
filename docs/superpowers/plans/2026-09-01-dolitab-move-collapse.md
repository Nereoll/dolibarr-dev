# Dolitab — glisser-déposer sous-titre/texte + repli accordéon Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Rendre les lignes-marqueurs sous-titre et texte libre glissables (comme une ligne produit normale), et permettre de replier/déplier les lignes d'un sous-titre en un clic, état persisté en base.

**Architecture:** Partie A — ajouter au template `dolitab_marker.tpl.php` les mêmes classes/cellule que les lignes produit natives pour activer le glisser-déposer déjà présent sur la page (aucune nouvelle logique serveur). Partie B — calcul de l'appartenance ligne→sous-titre et masquage entièrement côté JS (comme le filtrage par onglet existant), bascule instantanée à l'écran, sauvegarde en base en tâche de fond (`fetch(..., {keepalive: true})`, première exception au principe "tout recharge" du module) via l'extrafield déjà réservé `dolitab_collapsed`.

**Tech Stack:** PHP (Dolibarr hooks/template), JavaScript vanilla (`js/dolitab.js`), CSS, Vitest + jsdom, PHPUnit.

## Global Constraints

- Onglets (`tab`) non concernés par le glisser-déposer — mécanisme de déplacement gauche/droite déjà existant, sans rapport avec ce chantier.
- Le repli accordéon ne touche jamais le rendu PDF — toujours complet et déroulé, quel que soit l'état de repli à l'écran.
- Le repli/dépli est **instantané côté écran** (pas de rechargement de page), avec sauvegarde en base en tâche de fond — seule exception à ce jour au principe "toute action dolitab recharge la page".
- Aucune logique de "déplacement de bloc" à construire pour le glisser-déposer : le rattachement à un sous-titre étant positionnel, déplacer le marqueur seul suffit.
- PHPUnit n'est jamais relancé par l'agent (préférence utilisateur) — sauf ici pour `Dolitab::isCollapsed()` (logique pure, nouvelle), qui reçoit un test PHPUnit comme le reste de la classe `Dolitab`, mais son exécution reste déléguée à l'utilisateur en Docker.
- Vitest EST exécutable localement par l'agent (`cd custom-modules/dolitab/tests/js && npx vitest run`) — déjà vert 42/42 avant ce chantier.
- `php -l` EST exécuté par l'agent après chaque édition PHP.
- Convention de commit : l'agent ne commite jamais lui-même, fournit toujours la commande `git commit` en copier-coller.
- Le glisser-déposer (Partie A) n'a aucune couverture de test automatisée possible (template PHP, mécanisme natif du navigateur) — vérification manuelle Docker uniquement.

---

### Task 1: Glisser-déposer pour sous-titre et texte libre

**Files:**
- Modify: `custom-modules/dolitab/core/tpl/dolitab_marker.tpl.php`

**Interfaces:** aucune — changement de template pur, aucune nouvelle donnée en entrée/sortie.

- [ ] **Step 1: Ajouter les classes et la cellule poignée natives pour sous-titre et texte**

Dans `custom-modules/dolitab/core/tpl/dolitab_marker.tpl.php`, remplacer :

```php
<tr id="row-<?php echo $dtId; ?>"
	class="dolitab-marker dolitab-<?php echo dol_escape_htmltag($dolitabType); ?>"
	data-lineid="<?php echo $dtId; ?>"
	data-dolitab-type="<?php echo dol_escape_htmltag($dolitabType); ?>"
	data-color="<?php echo dol_escape_htmltag($dolitabColor); ?>"
	data-pagebreak="<?php echo $dolitabPageBreak ? '1' : '0'; ?>"<?php echo $dtStyle; ?>>
	<td colspan="99" class="dolitab-marker-cell">
```

par :

```php
<?php $dtDraggable = ($dolitabType === 'subtitle' || $dolitabType === 'text'); ?>
<tr id="row-<?php echo $dtId; ?>"
	class="dolitab-marker dolitab-<?php echo dol_escape_htmltag($dolitabType); ?><?php echo $dtDraggable ? ' drag drop' : ''; ?>"
	data-lineid="<?php echo $dtId; ?>"
	data-dolitab-type="<?php echo dol_escape_htmltag($dolitabType); ?>"
	data-color="<?php echo dol_escape_htmltag($dolitabColor); ?>"
	data-pagebreak="<?php echo $dolitabPageBreak ? '1' : '0'; ?>"<?php echo $dtStyle; ?>>
	<?php if ($dtDraggable) { ?>
		<td class="linecolmove tdlineupdown center"></td>
	<?php } ?>
	<td colspan="<?php echo $dtDraggable ? '98' : '99'; ?>" class="dolitab-marker-cell">
```

Cette même cellule (`linecolmove tdlineupdown`) est celle que Dolibarr utilise déjà sur les lignes produit natives pour afficher la poignée de glisser-déposer (fond `grip.png` posé par le CSS du thème) — aucun CSS à écrire côté dolitab.

- [ ] **Step 2: Vérifier la syntaxe PHP**

Run: `php -l custom-modules/dolitab/core/tpl/dolitab_marker.tpl.php`
Expected: `No syntax errors detected`

- [ ] **Step 3: Vérification manuelle Docker**

Aucun test automatisé possible ici (template PHP + mécanisme de glisser-déposer natif du navigateur). Checklist à remplir par l'utilisateur :

- [ ] Sur un devis avec un onglet contenant plusieurs lignes produit suivies d'un sous-titre : la ligne du sous-titre affiche désormais une poignée de glisser-déposer (fond grip) identique aux lignes produit.
- [ ] Glisser cette ligne sous-titre au-dessus des lignes produit existantes : après dépôt, l'ordre est conservé au rechargement de la page.
- [ ] Les lignes produit qui se trouvent maintenant après ce sous-titre lui sont bien rattachées (bandeau du sous-titre, fond de sous-total si actif, PDF généré) — confirmant que le rattachement positionnel suit correctement le déplacement.
- [ ] Même test avec une ligne de texte libre à la place du sous-titre.
- [ ] Un onglet (type `tab`) n'a toujours pas de poignée de glisser-déposer (comportement inchangé, son propre mécanisme gauche/droite reste seul disponible).

**Si le glisser-déposer ne fonctionne pas du tout ou sauvegarde mal la position** (point d'incertitude documenté dans le spec — le mécanisme exact de sauvegarde côté serveur n'a pas pu être localisé dans le code source) : le signaler avec le comportement observé précisément avant de continuer, pour investiguer en session interactive plutôt que de deviner un correctif.

- [ ] **Step 4: Commit**

```bash
git add custom-modules/dolitab/core/tpl/dolitab_marker.tpl.php
git commit -m "feat: glisser-depose natif pour les lignes sous-titre et texte libre"
```

---

### Task 2: Repli accordéon d'un sous-titre

**Files:**
- Modify: `custom-modules/dolitab/class/dolitab.class.php` (`isCollapsed()`)
- Modify: `custom-modules/dolitab/tests/php/DolitabTest.php`
- Modify: `custom-modules/dolitab/class/actions_dolitab.class.php` (`printObjectLine()`, `doActions()`)
- Modify: `custom-modules/dolitab/core/tpl/dolitab_marker.tpl.php` (attribut `data-collapsed`)
- Modify: `custom-modules/dolitab/css/dolitab.css`
- Modify: `custom-modules/dolitab/js/dolitab.js`
- Test: `custom-modules/dolitab/tests/js/dolitab.test.js`

**Interfaces:**
- Consumes : `Dolitab::opt($line, $key)` (déjà existant), `Dolitab::isMarker()`, `Dolitab::dolitabType()`, `Dolitab::TYPE_SUBTITLE` (déjà existants).
- Produces : `Dolitab::isCollapsed($line)` (nouvelle méthode statique pure, `bool`) ; attribut `data-collapsed="0"|"1"` sur `<tr class="dolitab-marker dolitab-subtitle">` ; nouvelle action serveur `dolitab_setcollapsed` (POST `lineid` + `value`) ; côté JS, `STATE.subtitleOf` (map `{lineId: subtitleLineId}`) et `STATE.collapsedSubtitles` (map `{subtitleLineId: true}`), consommées par `selectTab()`.

- [ ] **Step 1: Écrire les tests PHPUnit pour `Dolitab::isCollapsed()` (avant l'implémentation)**

Dans `custom-modules/dolitab/tests/php/DolitabTest.php`, ajouter à la suite des tests `testSubtotalExcluded*` existants :

```php
	public function testIsCollapsedDefaultsFalseWhenUnset()
	{
		$line = L(array('total_ht' => 10.0));
		$this->assertFalse(Dolitab::isCollapsed($line));
	}

	public function testIsCollapsedTrueWhenExplicitlyOne()
	{
		$line = L(array('array_options' => opt(array('dolitab_collapsed' => 1))));
		$this->assertTrue(Dolitab::isCollapsed($line));
	}

	public function testIsCollapsedFalseWhenExplicitlyZero()
	{
		$line = L(array('array_options' => opt(array('dolitab_collapsed' => 0))));
		$this->assertFalse(Dolitab::isCollapsed($line));
	}
```

- [ ] **Step 2: Implémenter `Dolitab::isCollapsed()`**

Dans `custom-modules/dolitab/class/dolitab.class.php`, juste après la méthode `subtotalExcluded()`, ajouter :

```php
	/** @param object $line @return bool Sous-titre replie a l'ecran (etat partage, persiste en base). */
	public static function isCollapsed($line)
	{
		$v = self::opt($line, 'dolitab_collapsed');
		return $v !== null && $v !== '' && (int) $v !== 0;
	}
```

- [ ] **Step 3: Vérifier la syntaxe PHP**

Run: `php -l custom-modules/dolitab/class/dolitab.class.php`
Expected: `No syntax errors detected`

Demander à l'utilisateur de lancer PHPUnit en Docker et confirmer que les 3 nouveaux tests passent (l'agent ne relance jamais PHPUnit lui-même).

- [ ] **Step 4: Calculer et transmettre l'état au template**

Dans `custom-modules/dolitab/class/actions_dolitab.class.php`, méthode `printObjectLine()`, remplacer :

```php
		$dolitabColor = Dolitab::lineColor($line);
		$dolitabPageBreak = (bool) Dolitab::opt($line, 'dolitab_page_break');
		$dolitabSubtotal = Dolitab::subtotalEnabled($line);
		$dolitabEditable = (isset($object->statut) && $object->statut == 0) && $user->hasRight('propal', 'creer');
```

par :

```php
		$dolitabColor = Dolitab::lineColor($line);
		$dolitabPageBreak = (bool) Dolitab::opt($line, 'dolitab_page_break');
		$dolitabSubtotal = Dolitab::subtotalEnabled($line);
		$dolitabCollapsed = Dolitab::isCollapsed($line);
		$dolitabEditable = (isset($object->statut) && $object->statut == 0) && $user->hasRight('propal', 'creer');
```

- [ ] **Step 5: Exposer l'état sur la ligne rendue**

Dans `custom-modules/dolitab/core/tpl/dolitab_marker.tpl.php`, remplacer (bloc déjà modifié par la Tâche 1) :

```php
<tr id="row-<?php echo $dtId; ?>"
	class="dolitab-marker dolitab-<?php echo dol_escape_htmltag($dolitabType); ?><?php echo $dtDraggable ? ' drag drop' : ''; ?>"
	data-lineid="<?php echo $dtId; ?>"
	data-dolitab-type="<?php echo dol_escape_htmltag($dolitabType); ?>"
	data-color="<?php echo dol_escape_htmltag($dolitabColor); ?>"
	data-pagebreak="<?php echo $dolitabPageBreak ? '1' : '0'; ?>"<?php echo $dtStyle; ?>>
```

par :

```php
<tr id="row-<?php echo $dtId; ?>"
	class="dolitab-marker dolitab-<?php echo dol_escape_htmltag($dolitabType); ?><?php echo $dtDraggable ? ' drag drop' : ''; ?><?php echo ($dolitabType === 'subtitle' && $dolitabCollapsed) ? ' dolitab-collapsed' : ''; ?>"
	data-lineid="<?php echo $dtId; ?>"
	data-dolitab-type="<?php echo dol_escape_htmltag($dolitabType); ?>"
	data-color="<?php echo dol_escape_htmltag($dolitabColor); ?>"
	data-pagebreak="<?php echo $dolitabPageBreak ? '1' : '0'; ?>"
	data-collapsed="<?php echo ($dolitabType === 'subtitle' && $dolitabCollapsed) ? '1' : '0'; ?>"<?php echo $dtStyle; ?>>
```

- [ ] **Step 6: Ajouter l'action serveur de sauvegarde**

Dans `custom-modules/dolitab/class/actions_dolitab.class.php`, méthode `doActions()`, ajouter `'dolitab_setcollapsed'` au tableau `$handled` :

```php
		$handled = array('dolitab_addtab', 'dolitab_addsubtitle', 'dolitab_addtext', 'dolitab_renamemarker', 'dolitab_edittext', 'dolitab_setpagebreak', 'dolitab_setcolor', 'dolitab_setsubtotal', 'dolitab_setlineexclude', 'dolitab_setcollapsed', 'dolitab_movetab', 'dolitab_delete', 'dolitab_delmarker');
```

Puis, juste après le bloc `if ($action === 'dolitab_setpagebreak') { ... }`, ajouter :

```php
		if ($action === 'dolitab_setcollapsed') {
			$lineid = GETPOSTINT('lineid');
			$val = GETPOSTINT('value') ? 1 : 0;
			$line = $this->findLine($object, $lineid);
			if ($line && Dolitab::dolitabType($line) === Dolitab::TYPE_SUBTITLE) {
				$this->setExtraField($lineid, 'dolitab_collapsed', $val);
			}
			$action = '';
			return 1;
		}
```

Pas de `setEventMessages()` ni de `reloadLines()` ici : cette action est appelée en tâche de fond (`fetch` avec `keepalive`), sa réponse HTML complète est ignorée côté client — inutile de préparer un message ou de recharger les lignes pour un rendu qui ne sera jamais affiché.

- [ ] **Step 7: Vérifier la syntaxe PHP**

Run: `php -l custom-modules/dolitab/class/actions_dolitab.class.php`
Expected: `No syntax errors detected`

- [ ] **Step 8: Ajouter le curseur d'affordance en CSS**

Dans `custom-modules/dolitab/css/dolitab.css`, à la fin du fichier, ajouter :

```css
/* Repli accordeon (v3) : le bandeau du sous-titre se replie/deplie au clic. */
tr.dolitab-marker.dolitab-subtitle .dolitab-marker-inner { cursor: pointer; }
```

- [ ] **Step 9: Écrire les tests Vitest (avant l'implémentation JS)**

Dans `custom-modules/dolitab/tests/js/dolitab.test.js`, ajouter ce bloc `describe` à la suite des `describe` existants :

```js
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
```

- [ ] **Step 10: Lancer les tests, vérifier qu'ils échouent**

Run: `cd custom-modules/dolitab/tests/js && npx vitest run`
Expected: les 7 nouveaux tests échouent (aucun comportement de repli n'existe encore côté JS) ; le reste des tests existants passe toujours.

- [ ] **Step 11: Implémenter la logique JS**

Dans `custom-modules/dolitab/js/dolitab.js`, juste après la définition de `STATE` :

```js
	var STATE = { table: null, rows: [], canon: [], subtitleOf: {}, collapsedSubtitles: {} };
```

Ajouter, juste après `reverseWithin()` :

```js
	/* Bornes d'un bloc sous-titre (v3) : tout ce qui suit jusqu'au prochain
	   onglet ou sous-titre -- meme regle positionnelle que le PDF/l'ecran. */
	function computeSubtitleOwnership(rows) {
		var map = {};
		var current = 0;
		rows.forEach(function (tr) {
			var kind = rowKind(tr);
			if (kind === 'tab') { current = 0; return; }
			if (kind === 'subtitle') { current = rowLineId(tr); return; }
			var lid = rowLineId(tr);
			if (lid && current) map[lid] = current;
		});
		return map;
	}

	function collapsedMemberRows(subtitleTr) {
		var rows = [];
		var el = subtitleTr.nextElementSibling;
		while (el) {
			var kind = rowKind(el);
			if (kind === 'tab' || kind === 'subtitle') break;
			rows.push(el);
			el = el.nextElementSibling;
		}
		return rows;
	}

	function applyCollapse(subtitleTr, collapsed) {
		subtitleTr.classList.toggle('dolitab-collapsed', collapsed);
		collapsedMemberRows(subtitleTr).forEach(function (tr) {
			tr.style.display = collapsed ? 'none' : '';
		});
	}

	function saveCollapsePreference(lineid, collapsed) {
		if (typeof window.fetch !== 'function') return;
		var f = new FormData();
		var tok = document.querySelector('input[name="token"]');
		if (tok) f.append('token', tok.value);
		f.append('action', 'dolitab_setcollapsed');
		f.append('lineid', String(lineid));
		f.append('value', collapsed ? '1' : '0');
		try {
			window.fetch(window.location.pathname + window.location.search, {
				method: 'POST', body: f, keepalive: true
			}).catch(function () {});
		} catch (e) {}
	}

	function toggleCollapse(lineid) {
		var tr = document.querySelector('tr.dolitab-marker[data-lineid="' + lineid + '"]');
		if (!tr) return;
		var collapsed = !tr.classList.contains('dolitab-collapsed');
		applyCollapse(tr, collapsed);
		STATE.collapsedSubtitles[lineid] = collapsed ? true : undefined;
		saveCollapsePreference(lineid, collapsed);
	}
```

Dans `selectTab()`, remplacer :

```js
			var owner = tabOf(lid, CFG.membership);
			// Ligne inconnue de la map : on ne la masque pas.
			if (!owner) { tr.style.display = isInfos ? 'none' : ''; return; }
			var show = !isInfos && owner === wanted;
			tr.style.display = show ? '' : 'none';
```

par :

```js
			var owner = tabOf(lid, CFG.membership);
			// Ligne inconnue de la map : on ne la masque pas.
			if (!owner) { tr.style.display = isInfos ? 'none' : ''; return; }
			var subtitleOwner = STATE.subtitleOf[lid] || STATE.subtitleOf[String(lid)];
			var hiddenByCollapse = !!(subtitleOwner && STATE.collapsedSubtitles[subtitleOwner]);
			var show = !isInfos && owner === wanted && !hiddenByCollapse;
			tr.style.display = show ? '' : 'none';
```

Dans `wireActions()`, remplacer :

```js
		// Bandes de sous-titres dans le tableau : rename / delete restent en ligne.
		if (STATE.table) {
			STATE.table.addEventListener('click', function (e) {
				var a = e.target.closest && e.target.closest('.dolitab-act');
				if (!a) return;
				e.preventDefault();
				handleAct(a.getAttribute('data-act'), a.getAttribute('data-lineid'), a);
			});
		}
```

par :

```js
		// Bandes de sous-titres dans le tableau : rename / delete restent en ligne.
		if (STATE.table) {
			STATE.table.addEventListener('click', function (e) {
				var a = e.target.closest && e.target.closest('.dolitab-act');
				if (a) {
					e.preventDefault();
					return handleAct(a.getAttribute('data-act'), a.getAttribute('data-lineid'), a);
				}
				// Poignee de glisser-depose (v3) : jamais un clic de repli.
				if (e.target.closest && e.target.closest('.linecolmove')) return;
				var subtitleRow = e.target.closest && e.target.closest('tr.dolitab-subtitle');
				if (subtitleRow) {
					return toggleCollapse(rowLineId(subtitleRow));
				}
			});
		}
```

Enfin, dans `init()`, remplacer :

```js
		STATE.table = table;
		STATE.rows = tableRows(table);
		STATE.canon = STATE.rows.slice();

		STATE.rows.forEach(function (tr) {
			if (rowKind(tr) !== 'line') return;
			var lid = rowLineId(tr);
			if (!lid) return;
			var member = CFG.subtotalMembers[lid] || CFG.subtotalMembers[String(lid)];
			if (member) decorateSubtotalMember(tr, lid, member);
		});
```

par :

```js
		STATE.table = table;
		STATE.rows = tableRows(table);
		STATE.canon = STATE.rows.slice();
		STATE.subtitleOf = computeSubtitleOwnership(STATE.rows);
		STATE.collapsedSubtitles = {};
		STATE.rows.forEach(function (tr) {
			if (rowKind(tr) === 'subtitle' && tr.getAttribute('data-collapsed') === '1') {
				STATE.collapsedSubtitles[rowLineId(tr)] = true;
			}
		});

		STATE.rows.forEach(function (tr) {
			if (rowKind(tr) !== 'line') return;
			var lid = rowLineId(tr);
			if (!lid) return;
			var member = CFG.subtotalMembers[lid] || CFG.subtotalMembers[String(lid)];
			if (member) decorateSubtotalMember(tr, lid, member);
		});
```

- [ ] **Step 12: Lancer les tests, vérifier qu'ils passent**

Run: `cd custom-modules/dolitab/tests/js && npx vitest run`
Expected: tous les tests passent (49 attendus : 42 existants + 7 nouveaux).

- [ ] **Step 13: Vérification manuelle Docker**

Checklist à remplir par l'utilisateur :

- [ ] Cliquer sur le bandeau d'un sous-titre : ses lignes se masquent instantanément, sans rechargement de page visible.
- [ ] Recliquer : les lignes réapparaissent.
- [ ] Recharger la page (F5) après un repli : l'état replié est conservé (persistance en base confirmée).
- [ ] Changer d'onglet puis revenir : un sous-titre replié le reste.
- [ ] Cliquer sur la poignée de glisser-déposer (Tâche 1) ou sur une icône d'action (renommer, couleur...) d'un sous-titre ne déclenche jamais le repli.
- [ ] Générer le PDF d'un devis avec un sous-titre replié à l'écran : le PDF montre bien toutes les lignes, dépliées.

- [ ] **Step 14: Commit**

```bash
git add custom-modules/dolitab/class/dolitab.class.php \
        custom-modules/dolitab/tests/php/DolitabTest.php \
        custom-modules/dolitab/class/actions_dolitab.class.php \
        custom-modules/dolitab/core/tpl/dolitab_marker.tpl.php \
        custom-modules/dolitab/css/dolitab.css \
        custom-modules/dolitab/js/dolitab.js \
        custom-modules/dolitab/tests/js/dolitab.test.js
git commit -m "feat: repli accordeon d'un sous-titre, persiste en base, instantane a l'ecran"
```

---

### Task 3: Version, documentation

**Files:**
- Modify: `custom-modules/dolitab/core/modules/modDolitab.class.php` (`$this->version`)
- Modify: `custom-modules/dolitab/class/actions_dolitab.class.php` (cache-buster `$v`)
- Modify: `custom-modules/dolitab/README.md`
- Modify: `custom-modules/dolitab/ChangeLog.md`
- Modify: `docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md` (statut du Chantier 2)

**Interfaces:** aucune — tâche de documentation.

- [ ] **Step 1: Bump de version**

Dans `custom-modules/dolitab/core/modules/modDolitab.class.php`, remplacer :

```php
		$this->version = '1.3.2';
```

par :

```php
		$this->version = '1.3.3';
```

Dans `custom-modules/dolitab/class/actions_dolitab.class.php`, remplacer :

```php
		$v = '1.3.2';
```

par :

```php
		$v = '1.3.3';
```

Run: `php -l custom-modules/dolitab/core/modules/modDolitab.class.php` et `php -l custom-modules/dolitab/class/actions_dolitab.class.php`
Expected: `No syntax errors detected` pour les deux.

- [ ] **Step 2: README — table des extrafields**

Dans `custom-modules/dolitab/README.md`, remplacer :

```
| `propaldet` | `dolitab_collapsed`  | réservé (repli des sous-titres, v2) |
```

par :

```
| `propaldet` | `dolitab_collapsed`  | sous-titre replié à l'écran (état partagé, n'affecte jamais le PDF) |
```

- [ ] **Step 3: README — nouvelle sous-section**

Ajouter, juste avant `## Tests (poste de développement uniquement)` :

```markdown
### 1.3.3 — glisser-déposer sous-titre/texte, repli accordéon

- Les lignes sous-titre et texte libre ont désormais la même poignée de
  glisser-déposer que les lignes produit — un sous-titre saisi après des
  articles existants peut remonter au-dessus d'eux sans avoir à déplacer
  chaque ligne une par une (le rattachement étant positionnel, ils se
  retrouvent automatiquement dessous).
- Cliquer sur le bandeau d'un sous-titre replie/déplie ses lignes,
  instantanément à l'écran (pas de rechargement de page — première
  exception à ce principe dans ce module). L'état est partagé entre tous
  les utilisateurs du devis et n'affecte jamais le PDF généré, toujours
  complet.
```

- [ ] **Step 4: README — checklist manuelle**

Ajouter, à la fin de `## Checklist d'intégration manuelle` :

```
- [ ] glisser un sous-titre au-dessus de lignes produit existantes → elles
      lui sont rattachées après rechargement
- [ ] replier/déplier un sous-titre → instantané, persiste au rechargement,
      PDF toujours complet
```

- [ ] **Step 5: ChangeLog**

Dans `custom-modules/dolitab/ChangeLog.md`, ajouter en tête (juste après le titre `# ChangeLog — dolitab`) :

```markdown
## 1.3.3 - 2026-09-01
- Les lignes sous-titre et texte libre sont désormais glissables (comme une
  ligne produit), pour pouvoir remonter un sous-titre au-dessus d'articles
  déjà saisis sans les déplacer un par un.
- Repli accordéon d'un sous-titre : clic sur son bandeau pour masquer ses
  lignes, instantané à l'écran, état persisté en base (extrafield
  `dolitab_collapsed`, réservé depuis la 1.0.0), sans effet sur le PDF.

```

- [ ] **Step 6: Mettre à jour le statut dans le document de retour client**

Dans `docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md`, remplacer :

```
## Chantier 2 — Déplacement de sous-titre + repli accordéon

**Statut : pas encore brainstormé.**
```

par :

```
## Chantier 2 — Déplacement de sous-titre + repli accordéon

**Statut : livré (1.3.3, 2026-09-01).** Le déplacement se fait par
glisser-déposer natif (comme une ligne produit), pas par échange de blocs
entiers : le rattachement à un sous-titre étant positionnel, déplacer le
marqueur seul suffit à changer ce qui se trouve dessous. Le repli
accordéon est la première action dolitab à ne pas recharger la page
(instantané, sauvegarde en base en tâche de fond).
```

- [ ] **Step 7: Commit**

```bash
git add custom-modules/dolitab/core/modules/modDolitab.class.php \
        custom-modules/dolitab/class/actions_dolitab.class.php \
        custom-modules/dolitab/README.md \
        custom-modules/dolitab/ChangeLog.md \
        docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md
git commit -m "docs: version 1.3.3, glisser-depose sous-titre/texte, repli accordeon"
```
