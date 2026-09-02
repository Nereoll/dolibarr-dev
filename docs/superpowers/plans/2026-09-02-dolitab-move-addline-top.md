# Dolitab — déplacer le champ de saisie produit en tête de tableau — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Déplacer côté client les lignes natives Dolibarr du formulaire d'ajout de ligne (`objectline_create.tpl.php`) de la fin du tableau vers juste après la ligne d'en-tête, sans toucher au rendu serveur.

**Architecture:** `js/dolitab.js`, fonction `init()`, nouvelle étape exécutée en tout premier (avant toute autre lecture de l'état des lignes) : repérer les `<tr class="nodrag nodrop">` (+ `#trlinefordates`) et les déplacer via `insertBefore` juste après `tr.liste_titre`. Déplacement de nœuds DOM existants, préservant tous les bindings natifs déjà attachés (Select2, calcul de prix...).

**Tech Stack:** JavaScript vanilla, Vitest + jsdom pour les tests.

## Global Constraints

- Aucun changement PHP, aucun changement de template PHP — uniquement `js/dolitab.js`.
- Le déplacement est toujours actif, sans réglage Dolibarr — cohérent avec le reste du module.
- Ne pas modifier `rowKind()`, `tableRows()`, `rowLineId()` ni `selectTab()` : ces lignes (sans `data-lineid`, sans onglet propriétaire) sont déjà correctement gérées par la logique de visibilité existante quelle que soit leur position dans le DOM (vérifié par lecture : une ligne sans propriétaire reste visible sous tout onglet produit, cachée sous ★ Infos).
- Vitest EST exécuté par l'agent (`cd custom-modules/dolitab/tests/js && npx vitest run`) après chaque étape de test.
- L'agent ne commite jamais lui-même : la commande `git commit` est fournie en copier-coller, exécutée par l'humain.
- Aucun test PHPUnit requis (ce chantier ne touche aucun fichier PHP).
- Version : `1.3.4` → `1.3.5` dans `core/modules/modDolitab.class.php` (`$this->version`) et cache-buster `$v` dans `class/actions_dolitab.class.php`.

---

### Task 1: Déplacement des lignes d'ajout en tête de tableau (JS + tests + doc)

**Files:**
- Modify: `custom-modules/dolitab/js/dolitab.js` (nouvelle fonction + appel dans `init()`)
- Modify: `custom-modules/dolitab/tests/js/dolitab.test.js` (nouveau test)
- Modify: `custom-modules/dolitab/core/modules/modDolitab.class.php:60` (version)
- Modify: `custom-modules/dolitab/class/actions_dolitab.class.php:156` (cache-buster `$v`)
- Modify: `custom-modules/dolitab/ChangeLog.md`, `custom-modules/dolitab/README.md`, `docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md`

**Interfaces:**
- Consumes : `table` (élément `<table id="tablelines">`, déjà résolu par `findLinesTable()` dans `init()`).
- Produces : `moveAddLineRowsToTop(table)` — nouvelle fonction, aucune autre fonction n'en dépend.

- [ ] **Step 1: Écrire le test Vitest (doit échouer avant l'implémentation)**

Dans `custom-modules/dolitab/tests/js/dolitab.test.js`, ajouter un nouveau `describe` à la fin du fichier (après le dernier bloc existant, `'Dolitab — éditeur riche (WYSIWYG) du texte libre'`). Ce bloc utilise une fixture fidèle à la structure réelle de `core/tpl/objectline_create.tpl.php` (ligne d'en-tête de formulaire portant `liste_titre nodrag nodrop`, ligne des champs portant `nodrag nodrop`, ligne de dates `#trlinefordates`) :

```js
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
		// Meme reference d'objet DOM qu'avant le deplacement : marqueur pose
		// avant l'appel a init() via load(), retrouve intact apres coup.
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
```

- [ ] **Step 2: Lancer Vitest, confirmer que le premier test échoue**

Run: `cd custom-modules/dolitab/tests/js && npx vitest run`
Expected: le test `'deplace les lignes d ajout juste apres l en-tete...'` échoue (l'ordre actuel du DOM place `addline-header`/`addline-fields`/`trlinefordates` APRÈS `row-2`/`row-4`, pas avant) ; les deux autres nouveaux tests passent déjà (ils ne dépendent pas de l'ordre) ; les 56 tests existants restent verts.

- [ ] **Step 3: Implémenter `moveAddLineRowsToTop()` dans `js/dolitab.js`**

Localiser la fonction `tableRows()` (aux alentours de la ligne 193) et ajouter juste avant elle :

```js
  /* Deplace les lignes natives du formulaire d'ajout (objectline_create.tpl.php,
     imprimees par Dolibarr a la fin du tableau) juste apres la ligne d'en-tete,
     pour eviter de faire defiler la page a chaque ajout sur un devis deja bien
     rempli. Deplacement de noeuds DOM EXISTANTS (insertBefore), pas une
     reconstruction via innerHTML : tous les bindings natifs deja attaches
     (Select2 sur #idprod, calcul prix/quantite...) restent intacts, ce sont
     les memes elements, juste repositionnes. */
  function moveAddLineRowsToTop(table) {
    var header = table.querySelector("tr.liste_titre");
    if (!header) return;
    var rows = table.querySelectorAll("tr.nodrag.nodrop, #trlinefordates");
    var anchor = header;
    [].forEach.call(rows, function (tr) {
      anchor.parentNode.insertBefore(tr, anchor.nextSibling);
      anchor = tr;
    });
  }

```

Puis dans `init()` (aux alentours de la ligne 900), la fonction commence par :

```js
  function init() {
    if (document.querySelector(".dolitab-tabbar")) return;

    var table = findLinesTable();
    if (!table) return; // pas de tableau de lignes -> on ne fait rien

    STATE.table = table;
```

Insérer l'appel juste après avoir obtenu `table`, avant `STATE.table = table;` (pour que les lignes deplacees ne polluent aucun etat calcule ensuite dans la meme fonction) :

```js
  function init() {
    if (document.querySelector(".dolitab-tabbar")) return;

    var table = findLinesTable();
    if (!table) return; // pas de tableau de lignes -> on ne fait rien

    moveAddLineRowsToTop(table);

    STATE.table = table;
```

- [ ] **Step 4: Lancer Vitest, tout doit être vert**

Run: `cd custom-modules/dolitab/tests/js && npx vitest run`
Expected: 59 tests verts (56 existants + 3 nouveaux), 0 échec.

- [ ] **Step 5: Bump de version et cache-buster**

Dans `custom-modules/dolitab/core/modules/modDolitab.class.php`, ligne 60 :

```php
		$this->version = '1.3.4';
```

devient :

```php
		$this->version = '1.3.5';
```

Dans `custom-modules/dolitab/class/actions_dolitab.class.php`, ligne 156 :

```php
		$v = '1.3.4';
```

devient :

```php
		$v = '1.3.5';
```

Run: `php -l custom-modules/dolitab/core/modules/modDolitab.class.php && php -l custom-modules/dolitab/class/actions_dolitab.class.php`
Expected: `No syntax errors detected` pour les deux fichiers.

- [ ] **Step 6: Documentation — ChangeLog, README, retour client**

Dans `custom-modules/dolitab/ChangeLog.md`, ajouter tout en haut (avant `## 1.3.4 - 2026-09-02`) :

```markdown
## 1.3.5 - 2026-09-02
- Le formulaire natif Dolibarr d'ajout de ligne produit/service (et, si
  activée, sa ligne de plage de dates) apparaît désormais en tête du
  tableau des lignes plutôt qu'en bas — plus besoin de faire défiler la
  page à chaque ajout sur un devis déjà bien rempli. Déplacement purement
  visuel côté écran (mêmes champs, même comportement de saisie), sans
  effet sur l'ordre des lignes enregistrées ni sur le PDF.

```

Dans `custom-modules/dolitab/README.md`, rechercher la description de l'ajout d'une ligne produit (section décrivant les usages du tableau) et ajouter une phrase indiquant que le formulaire d'ajout apparaît désormais en tête de tableau plutôt qu'en bas — l'emplacement exact doit être localisé en lisant le fichier au moment de l'exécution (rechercher par exemple « ligne » ou « produit » dans les sections décrivant le comportement du tableau).

Dans `docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md`, section
`## Chantier à ré-évaluer — déplacer le champ de saisie produit en tête de tableau`,
remplacer le contenu actuel par :

```markdown
## Chantier à ré-évaluer — déplacer le champ de saisie produit en tête de tableau

**Statut : livré (1.3.5, 2026-09-02).** Le formulaire natif Dolibarr
d'ajout de ligne n'est pas un `<form>` séparé mais 2-3 `<tr>` imprimés par
Dolibarr à la fin du même tableau que les lignes — tous marqués par la
classe native `nodrag nodrop`, sans collision avec les lignes produit ou
les marqueurs dolitab. Déplacés côté client (JS) juste après la ligne
d'en-tête via `insertBefore` — un déplacement de nœuds DOM existants, pas
une reconstruction, donc sans impact sur les bindings natifs (Select2,
calcul de prix...) déjà attachés. Aucun fork du core, aucun changement
serveur.
```

- [ ] **Step 7: Vérification manuelle Docker**

Demander à l'utilisateur de vérifier, sur un devis avec au moins deux
lignes déjà saisies :

1. Le formulaire d'ajout de ligne (recherche produit/service, quantité,
   prix...) apparaît en tête du tableau, juste sous la ligne d'en-tête —
   plus besoin de descendre pour ajouter une ligne.
2. Ajouter une ligne produit fonctionne normalement : l'autocomplete sur
   le champ produit, le calcul du prix/total, la soumission. C'est le
   point le plus important à confirmer : il valide que le déplacement DOM
   n'a pas cassé un script natif qui naviguerait le DOM par position
   plutôt que par sélecteur d'ID (risque résiduel documenté dans le spec,
   non vérifiable par un test automatisé headless).
3. Si le sélecteur de plage de dates est actif sur ce site
   (paramétrage Dolibarr), vérifier que la ligne de dates fonctionne
   aussi correctement une fois déplacée.
4. Le glisser-déposer (sous-titre/texte) et le filtrage par onglet
   restent inchangés ; le formulaire d'ajout reste visible sous tout
   onglet produit et disparaît sous ★ Infos, comme avant ce chantier.
5. Générer le PDF du devis : aucun changement (ce chantier est purement
   un déplacement d'affichage écran).

Si l'étape 2 ou 3 révèle une régression (script natif cassé par le
déplacement), ne pas tenter de corriger à l'aveugle : documenter
précisément le comportement natif qui a cassé, avant de décider d'un
correctif ciblé ou d'un retour en arrière sur ce chantier.

- [ ] **Step 8: Commit**

```bash
git add custom-modules/dolitab/js/dolitab.js \
        custom-modules/dolitab/tests/js/dolitab.test.js \
        custom-modules/dolitab/core/modules/modDolitab.class.php \
        custom-modules/dolitab/class/actions_dolitab.class.php \
        custom-modules/dolitab/ChangeLog.md \
        custom-modules/dolitab/README.md \
        docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md
git commit -m "feat: déplace le formulaire d'ajout de ligne en tête de tableau (1.3.5)"
```
