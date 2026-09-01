# Dolitab — restauration scroll/focus après ajout sous-titre/texte Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Après l'ajout d'un sous-titre ou d'une ligne de texte libre dolitab, la page rechargée doit scroller jusqu'à la nouvelle ligne et ouvrir directement l'interaction attendue (éditeur de texte focus, ou champ de recherche produit ouvert) — au lieu de revenir en haut de page.

**Architecture:** `ActionsDolitab::doActions()` mémorise sur l'instance quelle ligne vient d'être créée (type + id) ; `ActionsDolitab::addHtmlHeader()`, exécuté plus tard sur la même instance durant la même requête, relaie cette info au JS via `CFG.justCreated` ; `dolitab.js::init()` l'utilise pour scroller et déclencher l'action adéquate.

**Tech Stack:** PHP (Dolibarr hooks), JavaScript vanilla (`js/dolitab.js`), Vitest + jsdom.

## Global Constraints

- Aucune modification de `class/dolitab.class.php` (logique pure) : ce chantier ne touche que `class/actions_dolitab.class.php` (I/O) et `js/dolitab.js`.
- Pas de passage en AJAX : `postAction()` garde son `f.submit()` classique tel quel.
- Périmètre strictement `dolitab_addsubtitle` et `dolitab_addtext` — pas `dolitab_addtab`.
- Le point client "le curseur ne revient pas dans le champ produit après un ajout de ligne normal (sans dolitab)" est hors périmètre : confirmé comme comportement Dolibarr natif indépendant du module.
- PHPUnit n'est jamais relancé par l'agent (préférence utilisateur) — non pertinent ici de toute façon, `ActionsDolitab` n'a pas de tests PHPUnit existants (classe I/O, pas la logique pure testée). `php -l` EST exécuté par l'agent après chaque édition PHP.
- Vitest EST exécutable localement par l'agent (`cd custom-modules/dolitab/tests/js && npx vitest run`).
- Le scroll réel et l'ouverture effective du widget Select2 dans un vrai navigateur ne sont pas automatisables (jsdom ne rend pas de mise en page) — vérification manuelle en Docker requise en plus des tests Vitest.
- Convention de commit : l'agent ne commite jamais lui-même, fournit toujours la commande `git commit` en copier-coller.

---

### Task 1: Mémoriser la ligne créée côté PHP, la relayer au JS, agir dessus à l'écran

**Files:**
- Modify: `custom-modules/dolitab/class/actions_dolitab.class.php` (propriété d'instance, `doActions()`, `addHtmlHeader()`)
- Modify: `custom-modules/dolitab/js/dolitab.js` (`init()`)
- Test: `custom-modules/dolitab/tests/js/dolitab.test.js`

**Interfaces:**
- Consumes : `Dolitab::TYPE_SUBTITLE`/`TYPE_TEXT` (déjà utilisés dans `doActions()`), fonction JS déjà existante `editText(lineid)`.
- Produces : `ActionsDolitab::$justCreatedMarker` (propriété d'instance, `null` ou `array('type' => 'subtitle'|'text', 'lineid' => int)`) ; `CFG.justCreated` côté JS (même forme, ou `null`).

- [ ] **Step 1: Déclarer la propriété d'instance**

Dans `custom-modules/dolitab/class/actions_dolitab.class.php`, remplacer :

```php
	/** @var array<int,array> lignes d'origine par rowid de propale, restaurees apres generation PDF */
	private static $dolitabSavedLinesByPropal = array();
```

par :

```php
	/** @var array<int,array> lignes d'origine par rowid de propale, restaurees apres generation PDF */
	private static $dolitabSavedLinesByPropal = array();

	/**
	 * @var array{type:string,lineid:int}|null Sous-titre/texte cree par doActions()
	 * durant CETTE requete, relaye a addHtmlHeader() (meme instance, meme requete,
	 * contexte hook 'propalcard') pour que le JS restaure scroll/focus dessus.
	 * Reste null sur toute requete qui ne vient pas de creer un tel marqueur.
	 */
	private $justCreatedMarker = null;
```

- [ ] **Step 2: Mémoriser l'id créé dans `doActions()` — cas sous-titre**

Remplacer :

```php
			$newid = $this->createMarker($object, $isTab ? Dolitab::TYPE_TAB : Dolitab::TYPE_SUBTITLE, $label, $fkTab);
			if ($newid <= 0) {
				setEventMessages($this->error ?: $langs->trans('Error'), $this->errors, 'errors');
				$action = '';
				return 0;
			}

			// Le 1er onglet absorbe toutes les lignes existantes sans rattachement.
			if ($isFirstTab) {
				$this->assignOrphanLinesToTab($object, $newid);
			}

			setEventMessages($langs->trans('RecordSaved'), null);
			$action = '';
			return 1;
		}

		if ($action === 'dolitab_addtext') {
			$fkTab = GETPOSTINT('dolitab_target_tab');
			$newid = $this->createMarker($object, Dolitab::TYPE_TEXT, $langs->trans('DolitabNewTextLine'), $fkTab);
			if ($newid <= 0) {
				setEventMessages($this->error ?: $langs->trans('Error'), $this->errors, 'errors');
				$action = '';
				return 0;
			}
			setEventMessages($langs->trans('RecordSaved'), null);
			$action = '';
			return 1;
		}
```

par :

```php
			$newid = $this->createMarker($object, $isTab ? Dolitab::TYPE_TAB : Dolitab::TYPE_SUBTITLE, $label, $fkTab);
			if ($newid <= 0) {
				setEventMessages($this->error ?: $langs->trans('Error'), $this->errors, 'errors');
				$action = '';
				return 0;
			}

			// Le 1er onglet absorbe toutes les lignes existantes sans rattachement.
			if ($isFirstTab) {
				$this->assignOrphanLinesToTab($object, $newid);
			}

			// Restauration scroll/focus cote JS (uniquement sous-titre, pas onglet :
			// la barre d'onglets est deja visible sans scroll en haut de page).
			if (!$isTab) {
				$this->justCreatedMarker = array('type' => 'subtitle', 'lineid' => $newid);
			}

			setEventMessages($langs->trans('RecordSaved'), null);
			$action = '';
			return 1;
		}

		if ($action === 'dolitab_addtext') {
			$fkTab = GETPOSTINT('dolitab_target_tab');
			$newid = $this->createMarker($object, Dolitab::TYPE_TEXT, $langs->trans('DolitabNewTextLine'), $fkTab);
			if ($newid <= 0) {
				setEventMessages($this->error ?: $langs->trans('Error'), $this->errors, 'errors');
				$action = '';
				return 0;
			}
			$this->justCreatedMarker = array('type' => 'text', 'lineid' => $newid);
			setEventMessages($langs->trans('RecordSaved'), null);
			$action = '';
			return 1;
		}
```

- [ ] **Step 3: Relayer au JS via `addHtmlHeader()`**

Remplacer :

```php
			'subtotalMembers' => (object) $subtotalMembers, // objet JSON {lineId: {included, color}}
```

par :

```php
			'subtotalMembers' => (object) $subtotalMembers, // objet JSON {lineId: {included, color}}
			'justCreated' => $this->justCreatedMarker, // {type, lineid} si un sous-titre/texte vient d'etre cree, sinon null
```

- [ ] **Step 4: Vérifier la syntaxe PHP**

Run: `php -l custom-modules/dolitab/class/actions_dolitab.class.php`
Expected: `No syntax errors detected`

- [ ] **Step 5: Écrire les tests Vitest (avant l'implémentation JS)**

Dans `custom-modules/dolitab/tests/js/dolitab.test.js`, ajouter ce bloc `describe` (à la suite des `describe` existants, avant la fermeture du fichier) :

```js
describe('Dolitab — restauration scroll/focus apres ajout (CFG.justCreated)', () => {
	const TEXT_FIXTURE = `
	<div class="fichecenter"><div class="fichehalfleft" id="hdr">remise / dates</div></div>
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

	it('type=subtitle : ouvre #idprod via jQuery.select2("open")', () => {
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
		dom.window.DOLITAB_CONFIG = Object.assign({}, CFG, { justCreated: { type: 'subtitle', lineid: 12 } });
		const s = dom.window.document.createElement('script');
		s.textContent = SRC;
		dom.window.document.body.appendChild(s);
		dom.window.Dolitab._init();

		expect(calls).toEqual([{ sel: '#idprod', action: 'open' }]);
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
```

- [ ] **Step 6: Lancer les tests, vérifier qu'ils échouent**

Run: `cd custom-modules/dolitab/tests/js && npx vitest run`
Expected: les 4 nouveaux tests échouent (`CFG.justCreated` n'est pas encore lu par `init()`), le reste (tests existants) passe toujours.

- [ ] **Step 7: Implémenter la lecture de `CFG.justCreated` dans `init()`**

Dans `custom-modules/dolitab/js/dolitab.js`, remplacer :

```js
		document.body.classList.add('dolitab-active');
		var stored = safeGet(activeTabStorageKey(CFG.propalId));
		var ids = CFG.tabs.map(function (x) { return String(x.lineid); });
		var initial = (stored && ids.indexOf(stored) !== -1) ? parseInt(stored, 10) : CFG.tabs[0].lineid;
		selectTab(initial);
	}
```

par :

```js
		document.body.classList.add('dolitab-active');
		var stored = safeGet(activeTabStorageKey(CFG.propalId));
		var ids = CFG.tabs.map(function (x) { return String(x.lineid); });
		var initial = (stored && ids.indexOf(stored) !== -1) ? parseInt(stored, 10) : CFG.tabs[0].lineid;
		selectTab(initial);

		/* Ligne fraichement creee par la requete precedente (dolitab_addsubtitle /
		   dolitab_addtext) : le tab actif est deja restaure ci-dessus, donc la ligne
		   n'est jamais masquee par le filtre d'onglet a ce stade. */
		if (CFG.justCreated && CFG.justCreated.lineid) {
			var newRow = document.querySelector('tr.dolitab-marker[data-lineid="' + CFG.justCreated.lineid + '"]');
			if (newRow) {
				if (typeof newRow.scrollIntoView === 'function') {
					newRow.scrollIntoView({ block: 'center' });
				}
				if (CFG.justCreated.type === 'text') {
					editText(CFG.justCreated.lineid);
				} else if (CFG.justCreated.type === 'subtitle') {
					if (window.jQuery && jQuery('#idprod').length) {
						jQuery('#idprod').select2('open');
					}
				}
			}
		}
	}
```

- [ ] **Step 8: Lancer les tests, vérifier qu'ils passent**

Run: `cd custom-modules/dolitab/tests/js && npx vitest run`
Expected: tous les tests passent (nouveaux + existants).

- [ ] **Step 9: Vérification manuelle Docker**

Checklist à remplir par l'utilisateur :

- [ ] Sur un devis avec au moins un onglet actif, ajouter un **sous-titre** : la page se recharge, défile jusqu'au nouveau sous-titre, et le champ de recherche produit/service (Select2) s'ouvre automatiquement, prêt à taper.
- [ ] Sur le même devis, ajouter une ligne de **texte libre** : la page se recharge, défile jusqu'à la nouvelle ligne, et son éditeur (textarea) est déjà ouvert avec le focus dedans, prêt à taper.
- [ ] Ajouter un **onglet** : comportement inchangé (pas de scroll/focus automatique — hors périmètre, la barre d'onglets est déjà visible en haut de page).
- [ ] Recharger normalement la page (F5) après une de ces actions : aucun scroll/focus automatique parasite ne se reproduit (comportement normal restauré).

**Point de vigilance si le scroll/focus ne se déclenche jamais malgré une création réussie** : ouvrir la console du navigateur et inspecter `window.DOLITAB_CONFIG.justCreated` juste après l'ajout. S'il vaut `null` alors que le sous-titre/texte a bien été créé en base, l'hypothèse de conception (l'instance `ActionsDolitab` de `doActions()` est la même que celle de `addHtmlHeader()` durant la même requête) ne tient pas dans cet environnement. Dans ce cas, remplacer `private $justCreatedMarker = null;` par une propriété **statique** (`private static $justCreatedMarker = null;`, accès via `self::` au lieu de `$this->`), sur le modèle de `$dolitabSavedLinesByPropal` déjà présent dans la classe pour un problème de survie d'état similaire (voir son commentaire dans `beforePDFCreation()`).

- [ ] **Step 10: Commit**

```bash
git add custom-modules/dolitab/class/actions_dolitab.class.php custom-modules/dolitab/js/dolitab.js custom-modules/dolitab/tests/js/dolitab.test.js
git commit -m "feat: restaure scroll/focus apres ajout d'un sous-titre ou d'un texte"
```

---

### Task 2: Version, documentation

**Files:**
- Modify: `custom-modules/dolitab/core/modules/modDolitab.class.php` (`$this->version`)
- Modify: `custom-modules/dolitab/class/actions_dolitab.class.php` (cache-buster `$v`)
- Modify: `custom-modules/dolitab/README.md`
- Modify: `custom-modules/dolitab/ChangeLog.md`
- Modify: `docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md` (statut du Chantier 1)

**Interfaces:** aucune — tâche de documentation, ne modifie aucun comportement.

- [ ] **Step 1: Bump de version**

Dans `custom-modules/dolitab/core/modules/modDolitab.class.php`, remplacer :

```php
		$this->version = '1.3.0';
```

par :

```php
		$this->version = '1.3.1';
```

Dans `custom-modules/dolitab/class/actions_dolitab.class.php`, remplacer :

```php
		$v = '1.3.0';
```

par :

```php
		$v = '1.3.1';
```

Run: `php -l custom-modules/dolitab/core/modules/modDolitab.class.php` et `php -l custom-modules/dolitab/class/actions_dolitab.class.php`
Expected: `No syntax errors detected` pour les deux.

- [ ] **Step 2: README**

Dans `custom-modules/dolitab/README.md`, ajouter une nouvelle sous-section juste avant `## Tests (poste de développement uniquement)` :

```markdown
### 1.3.1 — scroll/focus après ajout d'un sous-titre ou d'un texte

Ajouter un sous-titre ou une ligne de texte libre recharge la page (comme
toute action dolitab), mais la page rechargée défile désormais jusqu'à la
ligne créée et ouvre directement l'interaction attendue :

- **sous-titre** : le champ de recherche produit/service s'ouvre, prêt à
  taper le premier article de la section.
- **texte** : son éditeur s'ouvre avec le focus dans le champ, prêt à
  écrire.

Comportement inchangé pour l'ajout d'un onglet (la barre d'onglets est
déjà visible sans scroll en haut de page).
```

Dans la section `## Checklist d'intégration manuelle`, ajouter à la fin :

```
- [ ] ajouter un sous-titre → page rechargée scrollée dessus, champ produit
      ouvert ; ajouter un texte → page rechargée scrollée dessus, éditeur
      ouvert et focus
```

- [ ] **Step 3: ChangeLog**

Dans `custom-modules/dolitab/ChangeLog.md`, ajouter en tête (juste après le titre `# ChangeLog — dolitab`) :

```markdown
## 1.3.1 - 2026-09-01
- Après l'ajout d'un sous-titre ou d'une ligne de texte libre, la page
  rechargée défile désormais jusqu'à la ligne créée et ouvre directement
  l'interaction attendue (champ de recherche produit pour un sous-titre,
  éditeur de texte focus pour un texte) au lieu de revenir en haut de page.

```

- [ ] **Step 4: Mettre à jour le statut dans le document de retour client**

Dans `docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md`, remplacer :

```
## Chantier 1 — Rechargement de page après une action dolitab

**Statut : en cours de brainstorming (2026-09-01).**
```

par :

```
## Chantier 1 — Rechargement de page après une action dolitab

**Statut : livré (1.3.1, 2026-09-01).** Le point "CLIC (focus produit)" a
été explicitement écarté de ce chantier après clarification avec
l'utilisateur : confirmé comme un comportement Dolibarr natif,
indépendant de dolitab (se reproduit aussi sans action dolitab dans le
trajet).
```

- [ ] **Step 5: Commit**

```bash
git add custom-modules/dolitab/core/modules/modDolitab.class.php \
        custom-modules/dolitab/class/actions_dolitab.class.php \
        custom-modules/dolitab/README.md \
        custom-modules/dolitab/ChangeLog.md \
        docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md
git commit -m "docs: version 1.3.1, scroll/focus apres ajout sous-titre/texte"
```
