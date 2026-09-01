# Dolitab — masquer aussi le bloc montants hors de l'onglet Infos Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Quand un onglet produit (pas Infos) est actif, masquer aussi le bloc Montant HT/TVA/TTC (`.fichehalfright`) en plus du bloc infos client (`.fichehalfleft`), pour que le tableau de lignes remonte.

**Architecture:** Élargir la cible du mécanisme de masquage/affichage déjà existant (`headerBlockEl()`/`toggleHeaderBlock()` dans `js/dolitab.js`) de `.fichecenter .fichehalfleft` à `.fichecenter` tout entier — aucun nouveau mécanisme, aucun déplacement DOM.

**Tech Stack:** JavaScript vanilla (`js/dolitab.js`), CSS, Vitest + jsdom.

## Global Constraints

- Aucun déplacement physique du bloc montants dans le DOM — simple masquage/affichage synchronisé, confirmé suffisant par l'utilisateur.
- PHPUnit n'est jamais relancé par l'agent — non pertinent ici (aucun fichier testé par PHPUnit n'est touché). `php -l` EST exécuté par l'agent après modification de `actions_dolitab.class.php` (cache-buster).
- Vitest EST exécutable localement par l'agent (`cd custom-modules/dolitab/tests/js && npx vitest run`) — déjà vert 42/42 avant ce chantier.
- Convention de commit : l'agent ne commite jamais lui-même, fournit toujours la commande `git commit` en copier-coller.
- Chantier assez petit pour tenir en une seule tâche.

---

### Task 1: Élargir le masquage à tout `.fichecenter`, tests, doc, version

**Files:**
- Modify: `custom-modules/dolitab/js/dolitab.js` (`headerBlockEl()`)
- Modify: `custom-modules/dolitab/tests/js/dolitab.test.js` (fixtures + 2 tests)
- Modify: `custom-modules/dolitab/css/dolitab.css` (commentaire)
- Modify: `custom-modules/dolitab/README.md` (description de l'onglet Infos, checklist)
- Modify: `custom-modules/dolitab/core/modules/modDolitab.class.php` (`$this->version`)
- Modify: `custom-modules/dolitab/class/actions_dolitab.class.php` (cache-buster `$v`)
- Modify: `custom-modules/dolitab/ChangeLog.md`
- Modify: `docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md` (statut du Chantier 4)

**Interfaces:** aucune — un seul comportement DOM/CSS modifié, pas de nouvelle fonction ni de nouveau paramètre.

- [ ] **Step 1: Rendre les fixtures de test réalistes (les deux moitiés de `.fichecenter`)**

Dans `custom-modules/dolitab/tests/js/dolitab.test.js`, remplacer :

```js
const TABLE = `
<div class="fichecenter"><div class="fichehalfleft" id="hdr">remise / dates</div></div>
```

par :

```js
const TABLE = `
<div class="fichecenter"><div class="fichehalfleft" id="hdr">remise / dates</div><div class="fichehalfright" id="amounts">montants</div></div>
```

Puis, un peu plus loin dans le même fichier, remplacer :

```js
	<div class="fichecenter"><div class="fichehalfleft" id="hdr">remise / dates</div></div>
	<form name="addproduct"><input type="hidden" name="token" value="tok"></form>
	<table id="tablelines"><tbody>
	  <tr class="liste_titre"><td>en-tete</td></tr>
	  ${marker('tab', 10, '#C0504D', 'Prépa')}
	  ${marker('text', 30, '', 'Nouveau texte')}
```

par :

```js
	<div class="fichecenter"><div class="fichehalfleft" id="hdr">remise / dates</div><div class="fichehalfright" id="amounts">montants</div></div>
	<form name="addproduct"><input type="hidden" name="token" value="tok"></form>
	<table id="tablelines"><tbody>
	  <tr class="liste_titre"><td>en-tete</td></tr>
	  ${marker('tab', 10, '#C0504D', 'Prépa')}
	  ${marker('text', 30, '', 'Nouveau texte')}
```

- [ ] **Step 2: Corriger les deux tests existants pour attendre le nouveau comportement (ils doivent d'abord échouer)**

Remplacer :

```js
		expect(w.document.getElementById('row-6').style.display).toBe('none');     // autre onglet
		expect(w.document.getElementById('hdr').style.display).toBe('none');
	});
```

par :

```js
		expect(w.document.getElementById('row-6').style.display).toBe('none');     // autre onglet
		// .fichecenter porte desormais le masquage : infos client (#hdr) ET
		// montants (#amounts) sont masques ensemble via leur parent commun --
		// seul le style inline de .fichecenter est modifie par le code, celui
		// de ses enfants ne l'est jamais directement (d'ou l'assertion sur le
		// parent, pas sur #hdr/#amounts individuellement).
		expect(w.document.querySelector('.fichecenter').style.display).toBe('none');
	});
```

Remplacer :

```js
	it('onglet Infos : en-tete visible, tableau masque', () => {
		const w = load();
		w.document.querySelector('.dolitab-pill[data-tab="infos"]').click();
		expect(w.document.getElementById('hdr').style.display).not.toBe('none');
		expect(w.document.getElementById('tablelines').style.display).toBe('none');
	});
```

par :

```js
	it('onglet Infos : en-tete visible (infos ET montants), tableau masque', () => {
		const w = load();
		w.document.querySelector('.dolitab-pill[data-tab="infos"]').click();
		expect(w.document.querySelector('.fichecenter').style.display).not.toBe('none');
		expect(w.document.getElementById('tablelines').style.display).toBe('none');
	});
```

- [ ] **Step 3: Lancer les tests, vérifier qu'ils échouent**

Run: `cd custom-modules/dolitab/tests/js && npx vitest run`
Expected: ces 2 tests échouent (`.fichecenter` n'a pas encore `style.display` modifié, seul `#hdr` l'a avec le code actuel) ; le reste des 40 tests existants passe toujours.

- [ ] **Step 4: Élargir la cible dans `headerBlockEl()`**

Dans `custom-modules/dolitab/js/dolitab.js`, remplacer :

```js
	function headerBlockEl() {
		if (headerBlockEl._c !== undefined) return headerBlockEl._c;
		headerBlockEl._c = document.querySelector('.fichecenter .fichehalfleft')
			|| document.querySelector('.fichecenter') || null;
		return headerBlockEl._c;
	}
```

par :

```js
	function headerBlockEl() {
		if (headerBlockEl._c !== undefined) return headerBlockEl._c;
		headerBlockEl._c = document.querySelector('.fichecenter') || null;
		return headerBlockEl._c;
	}
```

- [ ] **Step 5: Lancer les tests, vérifier qu'ils passent**

Run: `cd custom-modules/dolitab/tests/js && npx vitest run`
Expected: tous les tests passent (42/42 existants + comportement corrigé).

- [ ] **Step 6: Corriger le commentaire CSS obsolète**

Dans `custom-modules/dolitab/css/dolitab.css`, remplacer :

```css
/* La colonne des montants (fichehalfright) reste toujours visible :
   l'onglet Infos ne masque que .fichehalfleft. */
```

par :

```css
/* Les deux moities de .fichecenter (infos client a gauche, montants HT/
   TVA/TTC a droite) sont masquees/affichees ensemble par l'onglet Infos --
   voir headerBlockEl()/toggleHeaderBlock() dans dolitab.js. */
```

- [ ] **Step 7: Corriger la description de l'onglet Infos dans le README**

Dans `custom-modules/dolitab/README.md`, remplacer :

```
- **★ Infos** : affiche le bloc d'en-tête natif (remise, dates, conditions…) et masque
  le tableau des lignes. Les crayons d'édition Dolibarr fonctionnent normalement.
```

par :

```
- **★ Infos** : affiche le bloc d'en-tête natif (remise, dates, conditions…, et le
  bloc Montant HT/TVA/TTC) et masque le tableau des lignes — les deux masqués
  ensemble sous un onglet produit, pour laisser le tableau remonter. Les crayons
  d'édition Dolibarr fonctionnent normalement.
```

- [ ] **Step 8: Bump de version**

Dans `custom-modules/dolitab/core/modules/modDolitab.class.php`, remplacer :

```php
		$this->version = '1.3.1';
```

par :

```php
		$this->version = '1.3.2';
```

Dans `custom-modules/dolitab/class/actions_dolitab.class.php`, remplacer :

```php
		$v = '1.3.1';
```

par :

```php
		$v = '1.3.2';
```

Run: `php -l custom-modules/dolitab/core/modules/modDolitab.class.php` et `php -l custom-modules/dolitab/class/actions_dolitab.class.php`
Expected: `No syntax errors detected` pour les deux.

- [ ] **Step 9: ChangeLog**

Dans `custom-modules/dolitab/ChangeLog.md`, ajouter en tête (juste après le titre `# ChangeLog — dolitab`) :

```markdown
## 1.3.2 - 2026-09-01
- L'onglet ★ Infos masque désormais aussi le bloc Montant HT/TVA/TTC en plus
  du bloc infos client (remise, dates, conditions) — les deux étaient
  auparavant masqués séparément, le bloc montants restant toujours visible
  et laissant un grand espace vide au-dessus du tableau sous un onglet
  produit.

```

- [ ] **Step 10: Mettre à jour le statut dans le document de retour client**

Dans `docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md`, remplacer :

```
## Chantier 4 — Espace perdu en haut de la page de saisie

**Statut : bloqué, en attente d'un visuel.** L'image jointe au message
client n'est jamais arrivée côté agent. À relancer avec l'utilisateur pour
obtenir la capture avant de scoper quoi que ce soit.
```

par :

```
## Chantier 4 — Espace perdu en haut de la page de saisie

**Statut : livré (1.3.2, 2026-09-01).** La capture d'écran, reçue lors
d'une relance ultérieure, montrait le bloc Montant HT/TVA/TTC
(`.fichehalfright`) toujours visible sous un onglet produit, laissant un
grand espace vide à côté et empêchant le tableau de remonter. Corrigé en
élargissant le masquage de l'onglet Infos (déjà appliqué à
`.fichehalfleft`) à `.fichecenter` tout entier.
```

- [ ] **Step 11: Vérification manuelle Docker**

Checklist à remplir par l'utilisateur :

- [ ] Sur un devis avec au moins un onglet, sélectionner un onglet produit : le bloc Montant HT/TVA/TTC a disparu (plus d'espace vide à côté), le tableau de lignes a remonté.
- [ ] Sélectionner l'onglet ★ Infos : le bloc Montant HT/TVA/TTC réapparaît à côté du bloc infos client, comme avant ce chantier.
- [ ] Les crayons d'édition natifs (remise, date de validité) dans l'onglet Infos fonctionnent toujours normalement.

- [ ] **Step 12: Commit**

```bash
git add custom-modules/dolitab/js/dolitab.js \
        custom-modules/dolitab/tests/js/dolitab.test.js \
        custom-modules/dolitab/css/dolitab.css \
        custom-modules/dolitab/README.md \
        custom-modules/dolitab/core/modules/modDolitab.class.php \
        custom-modules/dolitab/class/actions_dolitab.class.php \
        custom-modules/dolitab/ChangeLog.md \
        docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md
git commit -m "feat: masque aussi le bloc montants HT/TVA/TTC hors de l'onglet Infos"
```
