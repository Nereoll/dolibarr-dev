# Dolitab — éditeur riche (WYSIWYG) pour le texte libre — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Remplacer le `<textarea>` en texte brut de l'éditeur de texte libre dolitab par le CKEditor natif de Dolibarr quand il est disponible, avec repli automatique et sans régression si absent.

**Architecture:** `ActionsDolitab::addHtmlHeader()` calcule deux réglages serveur (`enable`, `toolbar`) exactement comme le fait Dolibarr pour ses lignes produit natives, et les transmet au JS via `window.DOLITAB_CONFIG.wysiwyg`. `editText()` dans `js/dolitab.js` bascule sur `CKEDITOR.replace()` si ces conditions sont réunies, sinon garde le `<textarea>` actuel à l'identique. Sauvegarde, rendu écran et rendu PDF ne changent pas (déjà compatibles avec du HTML riche).

**Tech Stack:** PHP (Dolibarr 23.0.2/24.0.0), JavaScript vanilla (pas de framework), CKEditor 4 (natif Dolibarr, chargé conditionnellement par `main.inc.php` selon le module `fckeditor`), Vitest + jsdom pour les tests JS.

## Global Constraints

- Aucun changement dans `class/dolitab.class.php` (logique pure), `core/tpl/dolitab_marker.tpl.php` (rendu écran), la sauvegarde serveur (`dolitab_edittext`, filtre `restricthtml` déjà en place), ni le hook PDF InfraSPack (`writeHTMLCell`, déjà compatible HTML).
- Repli sur le `<textarea>` actuel obligatoire et sans régression si `CFG.wysiwyg.enable` est faux ou si `window.CKEDITOR` n'existe pas — tous les tests Vitest existants sur l'édition en texte brut doivent rester verts sans être modifiés.
- PHPUnit n'est jamais lancé par l'agent — seulement `php -l` après toute édition PHP. Aucun nouveau test PHPUnit n'est requis (le seul changement PHP est de la config I/O, pas de la logique pure).
- Vitest EST exécuté par l'agent (`cd custom-modules/dolitab/tests/js && npx vitest run`) après chaque étape de test.
- L'agent ne commite jamais lui-même : chaque étape de commit fournit la commande `git commit` en copier-coller, exécutée par l'humain.
- Version : `1.3.3` → `1.3.4` dans `core/modules/modDolitab.class.php` (`$this->version`) et cache-buster `$v` dans `class/actions_dolitab.class.php`.

---

### Task 1: Éditeur riche pour le texte libre (config serveur + JS + tests + doc)

**Files:**
- Modify: `custom-modules/dolitab/class/actions_dolitab.class.php:117-153` (ajout clé `wysiwyg` dans `$cfg`), `:156` (cache-buster `$v`)
- Modify: `custom-modules/dolitab/js/dolitab.js:628-676` (fonction `editText()`)
- Modify: `custom-modules/dolitab/tests/js/dolitab.test.js` (nouveaux tests)
- Modify: `custom-modules/dolitab/core/modules/modDolitab.class.php:60` (version)
- Modify: `custom-modules/dolitab/ChangeLog.md` (nouvelle entrée)
- Modify: `custom-modules/dolitab/README.md` (mention dépendance CKEditor)
- Modify: `docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md` (statut du point WYSIWYG)

**Interfaces:**
- Consumes: `CFG` (alias de `window.DOLITAB_CONFIG`, défini `js/dolitab.js:12`), `editText(lineid)` existante (`js/dolitab.js:628`), les fixtures de test `TABLE_TEXT`/`MEMB_TEXT`/`load()` déjà présentes dans `tests/js/dolitab.test.js`.
- Produces: `CFG.wysiwyg = { enable: <0|1>, toolbar: <string> }` — nouvelle clé de config lue uniquement par `editText()`. Aucune autre fonction du module n'en dépend.

- [ ] **Step 1: Ajouter la config `wysiwyg` côté serveur**

Dans `custom-modules/dolitab/class/actions_dolitab.class.php`, méthode `addHtmlHeader()`, le tableau `$cfg` actuel est :

```php
		$cfg = array(
			'propalId' => $propalId,
			'filo' => $filo,
			'palette' => $palette,
			'defaultColor' => getDolGlobalString('DOLITAB_DEFAULT_COLOR', '#A9C9E3'),
			'tabs' => $tabs,
			'membership' => (object) $membership, // objet JSON {lineId: tabId}
			'subtotalMembers' => (object) $subtotalMembers, // objet JSON {lineId: {included, color}}
			'justCreated' => $this->justCreatedMarker, // {type, lineid} si un sous-titre/texte vient d'etre cree, sinon null
			'i18n' => array(
```

Remplacer par (ajout de la clé `'wysiwyg'` juste après `'justCreated'`) :

```php
		$cfg = array(
			'propalId' => $propalId,
			'filo' => $filo,
			'palette' => $palette,
			'defaultColor' => getDolGlobalString('DOLITAB_DEFAULT_COLOR', '#A9C9E3'),
			'tabs' => $tabs,
			'membership' => (object) $membership, // objet JSON {lineId: tabId}
			'subtotalMembers' => (object) $subtotalMembers, // objet JSON {lineId: {included, color}}
			'justCreated' => $this->justCreatedMarker, // {type, lineid} si un sous-titre/texte vient d'etre cree, sinon null
			// Meme logique que Dolibarr pour ses propres lignes produit
			// (core/tpl/objectline_edit.tpl.php) : la barre reduite pour les
			// descriptions courtes, la barre complete si ce reglage global est
			// active. CKEDITOR (script + config des barres nommees) est deja
			// charge sur la page des que le module fckeditor est actif, quel
			// que soit ce reglage -- js/dolitab.js verifie donc aussi
			// `typeof CKEDITOR !== 'undefined'` avant de l'utiliser.
			'wysiwyg' => array(
				'enable' => getDolGlobalInt('FCKEDITOR_ENABLE_DETAILS'),
				'toolbar' => getDolGlobalString('FCKEDITOR_ENABLE_DETAILS_FULL') ? 'dolibarr_notes' : 'dolibarr_details',
			),
			'i18n' => array(
```

- [ ] **Step 2: Vérifier la syntaxe PHP**

Run: `php -l custom-modules/dolitab/class/actions_dolitab.class.php`
Expected: `No syntax errors detected`

- [ ] **Step 3: Écrire les tests Vitest (ils doivent échouer avant l'implémentation JS)**

Dans `custom-modules/dolitab/tests/js/dolitab.test.js`, ajouter un nouveau `describe` à la fin du fichier (après le dernier `describe` existant — `'Dolitab — repli accordeon d un sous-titre'`, qui se termine ligne ~608 par la fermeture de son `});` — l'ajouter au même niveau que les autres blocs `describe(...)` du fichier, donc au niveau module). **Attention** : `TABLE_TEXT`/`MEMB_TEXT` (définies ligne ~281) sont déclarées à l'intérieur du callback de `describe('Dolitab — comportement', ...)` — portée locale à ce bloc, pas accessible ici. Ce nouveau bloc définit donc sa propre fixture locale, comme le font déjà les blocs `'Dolitab — glisser-depose...'` et `'Dolitab — repli accordeon...'` plus haut dans le fichier (chacun a son propre fixture local plutôt que de réutiliser celui d'un autre bloc) :

```js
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
```

- [ ] **Step 4: Lancer Vitest pour confirmer que les 5 nouveaux tests échouent**

Run: `cd custom-modules/dolitab/tests/js && npx vitest run`
Expected: 5 échecs sur les nouveaux tests (`editText()` ne connaît pas encore `CFG.wysiwyg`/`CKEDITOR`), le reste (51 tests) toujours vert.

- [ ] **Step 5: Implémenter la bascule CKEditor dans `editText()`**

Dans `custom-modules/dolitab/js/dolitab.js`, la fonction actuelle est :

```js
  function editText(lineid) {
    var row = document.querySelector(
      'tr.dolitab-marker.dolitab-text[data-lineid="' + lineid + '"]',
    );
    if (!row) return;
    var content = row.querySelector(".dolitab-text-content");
    if (!content || row.querySelector(".dolitab-text-editor")) return;

    var box = document.createElement("div");
    var buttonbox = document.createElement("div");
    box.className = "dolitab-text-editor";
    buttonbox.className = "dolitab-text-editor-buttons";
    var ta = document.createElement("textarea");
    ta.value = (
      content.getAttribute("data-raw") ||
      content.textContent ||
      ""
    ).replace(/<br\s*\/?>/gi, "\n");
    ta.rows = 3;
    var save = document.createElement("button");
    save.type = "button";
    save.className = "button smallpaddingimp";
    save.textContent = t("save", "Enregistrer");
    var cancel = document.createElement("button");
    cancel.type = "button";
    cancel.className = "button button-cancel smallpaddingimp";
    cancel.textContent = t("cancel", "Annuler");

    box.appendChild(ta);
    box.appendChild(document.createElement("br"));
    buttonbox.appendChild(save);
    buttonbox.appendChild(cancel);
    box.appendChild(buttonbox);
    content.style.display = "none";
    content.parentNode.insertBefore(box, content.nextSibling);
    ta.focus();

    cancel.addEventListener("click", function () {
      box.parentNode.removeChild(box);
      content.style.display = "";
    });
    save.addEventListener("click", function () {
      postAction({
        action: "dolitab_edittext",
        lineid: lineid,
        dolitab_html: ta.value.replace(/\n/g, "<br>"),
      });
    });
  }
```

Remplacer par :

```js
  function editText(lineid) {
    var row = document.querySelector(
      'tr.dolitab-marker.dolitab-text[data-lineid="' + lineid + '"]',
    );
    if (!row) return;
    var content = row.querySelector(".dolitab-text-content");
    if (!content || row.querySelector(".dolitab-text-editor")) return;

    var box = document.createElement("div");
    var buttonbox = document.createElement("div");
    box.className = "dolitab-text-editor";
    buttonbox.className = "dolitab-text-editor-buttons";
    var ta = document.createElement("textarea");
    ta.value = (
      content.getAttribute("data-raw") ||
      content.textContent ||
      ""
    ).replace(/<br\s*\/?>/gi, "\n");
    ta.rows = 3;

    // Editeur riche natif Dolibarr si disponible (CFG.wysiwyg calcule
    // cote serveur dans ActionsDolitab::addHtmlHeader() + script CKEditor
    // deja charge par main.inc.php quand le module fckeditor est actif).
    // Repli sur le textarea brut ci-dessus sinon -- aucune regression.
    var editorInstance = null;
    if (
      CFG.wysiwyg &&
      CFG.wysiwyg.enable &&
      typeof window.CKEDITOR !== "undefined"
    ) {
      ta.id = "dolitab-text-ta-" + lineid;
      editorInstance = window.CKEDITOR.replace(ta.id, {
        customConfig:
          typeof window.ckeditorConfig !== "undefined"
            ? window.ckeditorConfig
            : "",
        toolbar: CFG.wysiwyg.toolbar,
        toolbarStartupExpanded: true,
        height: 150,
      });
    }

    var save = document.createElement("button");
    save.type = "button";
    save.className = "button smallpaddingimp";
    save.textContent = t("save", "Enregistrer");
    var cancel = document.createElement("button");
    cancel.type = "button";
    cancel.className = "button button-cancel smallpaddingimp";
    cancel.textContent = t("cancel", "Annuler");

    box.appendChild(ta);
    box.appendChild(document.createElement("br"));
    buttonbox.appendChild(save);
    buttonbox.appendChild(cancel);
    box.appendChild(buttonbox);
    content.style.display = "none";
    content.parentNode.insertBefore(box, content.nextSibling);
    if (!editorInstance) ta.focus();

    cancel.addEventListener("click", function () {
      if (editorInstance) {
        editorInstance.destroy();
        editorInstance = null;
      }
      box.parentNode.removeChild(box);
      content.style.display = "";
    });
    save.addEventListener("click", function () {
      var html = editorInstance
        ? editorInstance.getData()
        : ta.value.replace(/\n/g, "<br>");
      if (editorInstance) {
        editorInstance.destroy();
        editorInstance = null;
      }
      postAction({
        action: "dolitab_edittext",
        lineid: lineid,
        dolitab_html: html,
      });
    });
  }
```

Notes sur ce changement :
- Le bloc CKEditor s'insère **avant** `box.appendChild(ta)` — `ta` reçoit son `id` et `CKEDITOR.replace()` est appelé alors que l'élément n'est pas encore attaché au DOM. C'est le même ordre que le code existant utilisait déjà pour construire `box` avant de l'insérer dans la page ; CKEditor 4 accepte un élément détaché tant qu'il a un `id`, mais **ce point précis doit être confirmé manuellement en Docker** (Step 9) — aucun test headless ne peut le garantir puisque le vrai CKEditor n'est pas chargé dans les tests Vitest (stub uniquement).
- `ta.focus()` est sauté quand un éditeur CKEditor a été créé (il gère lui-même le focus initial ; appeler `.focus()` sur le `<textarea>` d'origine, maintenant caché par CKEditor, n'aurait plus d'effet utile).

- [ ] **Step 6: Lancer Vitest, tout doit être vert**

Run: `cd custom-modules/dolitab/tests/js && npx vitest run`
Expected: 56 tests verts (51 existants + 5 nouveaux), 0 échec.

- [ ] **Step 7: Bump de version et cache-buster**

Dans `custom-modules/dolitab/core/modules/modDolitab.class.php`, ligne 60 :

```php
		$this->version = '1.3.3';
```

devient :

```php
		$this->version = '1.3.4';
```

Dans `custom-modules/dolitab/class/actions_dolitab.class.php`, ligne 156 :

```php
		$v = '1.3.3';
```

devient :

```php
		$v = '1.3.4';
```

Run: `php -l custom-modules/dolitab/core/modules/modDolitab.class.php && php -l custom-modules/dolitab/class/actions_dolitab.class.php`
Expected: `No syntax errors detected` pour les deux fichiers.

- [ ] **Step 8: Documentation — ChangeLog, README, retour client**

Dans `custom-modules/dolitab/ChangeLog.md`, ajouter tout en haut (avant `## 1.3.3 - 2026-09-01`) :

```markdown
## 1.3.4 - 2026-09-02
- Le texte libre s'édite désormais avec l'éditeur riche natif de Dolibarr
  (CKEditor, le même que sur les descriptions de ligne produit) quand le
  réglage `FCKEDITOR_ENABLE_DETAILS` est actif — gras, italique, couleur,
  police... Repli automatique sur le simple champ texte si ce réglage ou le
  module `fckeditor` est désactivé, sans aucune perte de fonctionnalité.

```

Dans `custom-modules/dolitab/README.md`, localiser la description de l'édition du texte libre (rechercher le passage mentionnant l'édition en place / le crayon / le textarea du texte libre) et ajouter, à la suite du paragraphe existant, une phrase indiquant : l'éditeur devient l'éditeur riche natif de Dolibarr (CKEditor) quand `FCKEDITOR_ENABLE_DETAILS` est actif sur le site, avec repli automatique sur le champ texte brut sinon — aucune configuration supplémentaire côté dolitab. L'emplacement exact du paragraphe à compléter doit être localisé en lisant le fichier au moment de l'exécution (rechercher `textarea` ou `crayon` dans `README.md`).

Dans `docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md`, section `## Point d'interrogation non classé — WYSIWYG`, remplacer le contenu actuel :

```markdown
## Point d'interrogation non classé — WYSIWYG

**Statut : pas encore brainstormé, portée incertaine.** Le texte libre
dolitab n'est éditable qu'en texte brut (`<textarea>` dans
`js/dolitab.js::editText()`, converti en `<br>` à la sauvegarde) — pas de
gras/couleur/police. Passer à un éditeur riche est un chantier
significativement plus gros que les autres (choix d'éditeur, stockage HTML,
sécurité du contenu affiché) — à traiter séparément si le besoin est
confirmé prioritaire, pas en même temps que les correctifs UX ci-dessus.
```

par :

```markdown
## Point d'interrogation non classé — WYSIWYG

**Statut : livré (1.3.4, 2026-09-02).** Confirmé avec l'utilisateur : le
client a déjà l'éditeur riche natif de Dolibarr (CKEditor) actif sur son
installation pour les lignes produit standard — la demande portait
uniquement sur le texte libre dolitab qui y échappait. Chantier finalement
petit : la sauvegarde (`restricthtml`) et le rendu (écran et PDF) étaient
déjà compatibles avec du HTML riche, seul l'éditeur en lui-même
(`<textarea>` brut) manquait. `editText()` bascule désormais sur
`CKEDITOR.replace()` — le même éditeur, la même barre d'outils que sur les
lignes produit natives — quand `FCKEDITOR_ENABLE_DETAILS` est actif, avec
repli automatique et sans régression sinon. Aucun éditeur maison, aucune
duplication de la configuration CKEditor de Dolibarr.
```

- [ ] **Step 9: Vérification manuelle Docker**

Demander à l'utilisateur de vérifier, avec le module `fckeditor` et le
réglage `FCKEDITOR_ENABLE_DETAILS` actifs sur son installation Docker :

1. Ouvrir un devis avec dolitab actif, ajouter ou éditer une ligne de texte
   libre → une vraie barre d'outils CKEditor apparaît (pas un `<textarea>`
   nu). C'est le point le plus important à confirmer : il valide que
   `CKEDITOR.replace()` fonctionne correctement sur un élément inséré dans
   `box` avant que `box` lui-même soit attaché au DOM (cf. note du Step 5).
2. Mettre du texte en gras et/ou en couleur, cliquer Enregistrer → après
   rechargement de page, le bandeau affiche bien la mise en forme
   (gras/couleur visibles à l'écran, pas de balises HTML littérales
   affichées).
3. Générer le PDF du devis → la mise en forme apparaît aussi dans le PDF.
4. Rouvrir l'éditeur sur la même ligne, cliquer Annuler, puis rouvrir
   l'éditeur une seconde fois sur cette même ligne (sans recharger la
   page) → pas d'erreur dans la console navigateur, l'éditeur riche
   s'ouvre normalement la seconde fois aussi.
5. Désactiver `FCKEDITOR_ENABLE_DETAILS` (ou le module `fckeditor`),
   recharger la page, éditer une ligne de texte libre → repli sur le
   `<textarea>` brut d'origine, comportement inchangé, pas d'erreur.

Si l'étape 1 échoue (CKEditor ne s'initialise pas sur l'élément détaché du
DOM), la correction consiste à déplacer le bloc `CKEDITOR.replace(...)`
juste après `content.parentNode.insertBefore(box, content.nextSibling);`
(donc une fois `ta` réellement attaché au DOM) plutôt qu'avant — signaler
ce point à l'utilisateur si un ajustement est nécessaire ici, ce n'est pas
à deviner sans confirmation Docker.

- [ ] **Step 10: Commit**

```bash
git add custom-modules/dolitab/class/actions_dolitab.class.php \
        custom-modules/dolitab/js/dolitab.js \
        custom-modules/dolitab/tests/js/dolitab.test.js \
        custom-modules/dolitab/core/modules/modDolitab.class.php \
        custom-modules/dolitab/ChangeLog.md \
        custom-modules/dolitab/README.md \
        docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md
git commit -m "feat: éditeur riche (CKEditor natif) pour le texte libre, repli automatique sinon (1.3.4)"
```
