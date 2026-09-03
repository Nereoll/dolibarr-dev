# Dolitab — refactor en traits PHP Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Découper `class/actions_dolitab.class.php` (1020 lignes) et `class/dolitab.class.php` (921 lignes) en une classe fine + plusieurs traits PHP par fichier, sans changer une seule signature, un seul nom de méthode ni un octet de comportement.

**Architecture:** Chaque trait vit dans son propre fichier sous `class/traits/`, composé dans la classe finale via `use Trait1, Trait2, ...;`. Aucun site d'appel (`Dolitab::méthode()`, hooks Dolibarr, tests PHPUnit) ne change.

**Tech Stack:** PHP (Dolibarr 23.0.2/24.0.0), traits PHP natifs, aucune nouvelle dépendance.

## Global Constraints

- **Refactor pur** : aucun changement de comportement, aucune signature modifiée, aucun test à réécrire. La vérification est de la non-régression, pas de nouvelles fonctionnalités.
- **Ne PAS retyper le code existant** : chaque plage de lignes déplacée doit être lue (Read) puis écrite (Write) telle quelle dans sa nouvelle destination — la source de vérité est le fichier existant, pas ce plan. Ce plan documente la cartographie (quelle méthode va dans quel trait), pas le contenu ligne par ligne.
- `php -l` EST exécuté par l'agent après chaque fichier créé ou modifié.
- PHPUnit n'est **jamais** lancé par l'agent (mémoire `dont-self-run-phpunit`) — demandé à l'utilisateur en Docker à la toute fin.
- Aucun changement JS, aucun changement Vitest, aucun changement de cache-buster (`$v` reste `'1.3.5'` jusqu'au bump de version en Task 3, qui ne change que le numéro de version — pas de fichier JS/CSS modifié donc pas de cache à invalider).
- L'agent ne commite jamais lui-même : chaque tâche se termine par une commande `git commit` en copier-coller.
- Version : `1.3.5` → `1.3.6` (Task 3 uniquement).

---

### Task 1: Découpage de `ActionsDolitab` en 5 traits

**Files:**
- Create: `custom-modules/dolitab/class/traits/actions_dolitab_assets.trait.php`
- Create: `custom-modules/dolitab/class/traits/actions_dolitab_pdf.trait.php`
- Create: `custom-modules/dolitab/class/traits/actions_dolitab_render.trait.php`
- Create: `custom-modules/dolitab/class/traits/actions_dolitab_actions.trait.php`
- Create: `custom-modules/dolitab/class/traits/actions_dolitab_lineops.trait.php`
- Modify: `custom-modules/dolitab/class/actions_dolitab.class.php`

**Interfaces:**
- Consumes: rien de nouveau — ce fichier est déjà autonome.
- Produces: la classe `ActionsDolitab` continue d'exposer exactement les mêmes méthodes publiques/privées qu'avant (`addHtmlHeader`, `beforePDFCreation`, `afterPDFCreation`, `pdf_writelinedesc`, `pdf_getlineqty`, `pdf_getlinevatrate`, `pdf_getlineupexcltax`, `pdf_getlineupwithtax`, `pdf_getlinetotalexcltax`, `pdf_getlinetotalwithtax`, `printObjectLine`, `doActions`, `formConfirm`), désormais réparties sur 5 traits composés dans la classe. Tâche 2 (Dolitab) est indépendante et ne consomme rien d'ici.

**Cartographie exacte** (lignes du fichier `actions_dolitab.class.php` **avant** toute modification de cette tâche — vérifiée par lecture directe cette session, les plages sont contiguës dans ce fichier) :

| Plage de lignes | Contenu | Destination |
|---|---|---|
| 28-62 | docblock classe, propriétés `$db`/`$resprints`/`$results`/`$error`/`$errors`/`$justCreatedMarker`, `__construct` | reste dans `ActionsDolitab` |
| 45-46 (sous-partie de la plage ci-dessus) | `private static $dolitabSavedLinesByPropal = array();` | migre dans le trait Pdf (voir Step 3) |
| 64-175 | `addHtmlHeader` (docblock inclus) | `ActionsDolitabAssets` |
| 177-464 | `beforePDFCreation`, `subtotalAmountsBySubtitle`, `afterPDFCreation`, `pdf_writelinedesc`, `pdf_getlineqty`, `pdf_getlinevatrate`, `pdf_getlineupexcltax`, `pdf_getlineupwithtax`, `pdf_getlinetotalexcltax`, `pdf_getlinetotalwithtax`, `blankDolitabColumn` | `ActionsDolitabPdf` |
| 465-529 | `printObjectLine` | `ActionsDolitabRender` |
| 531-845 | `doActions`, `formConfirm` | `ActionsDolitabActions` |
| 847-1019 | commentaire de section "Helpers internes", `createMarker`, `reloadLines`, `findLine`, `assignOrphanLinesToTab`, `lineRang`, `deleteLine`, `setExtraField` | `ActionsDolitabLineOps` |
| 1020 | accolade fermante de classe | reste (déplacée en fin de fichier après Step 6) |

- [ ] **Step 1: Créer `class/traits/` et le trait `ActionsDolitabAssets`**

Lire les lignes 64 à 175 du fichier `custom-modules/dolitab/class/actions_dolitab.class.php` (Read tool, `offset: 64, limit: 112`). Créer `custom-modules/dolitab/class/traits/actions_dolitab_assets.trait.php` avec :
- L'en-tête de licence standard (identique aux 16 premières lignes de `actions_dolitab.class.php`, `/* Copyright (C) 2026 ... */`).
- Un docblock de fichier : `\file custom/dolitab/class/traits/actions_dolitab_assets.trait.php`, `\ingroup dolitab`, `\brief Trait ActionsDolitab : injection CSS/JS (hook addHtmlHeader).`
- `trait ActionsDolitabAssets` suivi d'une accolade ouvrante, puis le contenu lu (la méthode `addHtmlHeader` complète, réindentée d'un niveau si besoin pour rester cohérente avec le style du fichier), puis l'accolade fermante du trait.

Run: `php -l custom-modules/dolitab/class/traits/actions_dolitab_assets.trait.php`
Expected: `No syntax errors detected`

- [ ] **Step 2: Créer le trait `ActionsDolitabRender`**

Lire les lignes 465 à 529 (Read tool, `offset: 465, limit: 65`). Créer `custom-modules/dolitab/class/traits/actions_dolitab_render.trait.php` avec le même schéma d'en-tête que Step 1 (`\brief Trait ActionsDolitab : rendu ecran d'une ligne (hook printObjectLine).`), `trait ActionsDolitabRender { ... }` contenant `printObjectLine` telle que lue.

Run: `php -l custom-modules/dolitab/class/traits/actions_dolitab_render.trait.php`
Expected: `No syntax errors detected`

- [ ] **Step 3: Créer le trait `ActionsDolitabPdf`**

Lire les lignes 177 à 464 (Read tool, `offset: 177, limit: 288`). Créer `custom-modules/dolitab/class/traits/actions_dolitab_pdf.trait.php` avec le même schéma d'en-tête (`\brief Trait ActionsDolitab : hooks de generation PDF.`), `trait ActionsDolitabPdf { ... }` contenant :
1. D'abord la déclaration de propriété, **déplacée** depuis la classe principale (elle n'existe qu'ici désormais) :
   ```php
   /** @var array<int,array> lignes d'origine par rowid de propale, restaurees apres generation PDF */
   private static $dolitabSavedLinesByPropal = array();
   ```
2. Puis le contenu lu aux lignes 177-464 (toutes les méthodes PDF), tel quel.

Run: `php -l custom-modules/dolitab/class/traits/actions_dolitab_pdf.trait.php`
Expected: `No syntax errors detected`

- [ ] **Step 4: Créer le trait `ActionsDolitabActions`**

Lire les lignes 531 à 845 (Read tool, `offset: 531, limit: 315`). Créer `custom-modules/dolitab/class/traits/actions_dolitab_actions.trait.php` avec le même schéma d'en-tête (`\brief Trait ActionsDolitab : aiguillage des actions POST (hook doActions) et confirmations.`), `trait ActionsDolitabActions { ... }` contenant `doActions` et `formConfirm` telles que lues.

Run: `php -l custom-modules/dolitab/class/traits/actions_dolitab_actions.trait.php`
Expected: `No syntax errors detected`

- [ ] **Step 5: Créer le trait `ActionsDolitabLineOps`**

Lire les lignes 847 à 1019 (Read tool, `offset: 847, limit: 173`). Créer `custom-modules/dolitab/class/traits/actions_dolitab_lineops.trait.php` avec le même schéma d'en-tête (`\brief Trait ActionsDolitab : helpers bas niveau de creation/suppression/lecture de ligne.`), `trait ActionsDolitabLineOps { ... }` contenant le commentaire de section "Helpers internes" et les 7 méthodes (`createMarker`, `reloadLines`, `findLine`, `assignOrphanLinesToTab`, `lineRang`, `deleteLine`, `setExtraField`) telles que lues.

Run: `php -l custom-modules/dolitab/class/traits/actions_dolitab_lineops.trait.php`
Expected: `No syntax errors detected`

- [ ] **Step 6: Réduire `actions_dolitab.class.php` à sa classe fine**

Réécrire `custom-modules/dolitab/class/actions_dolitab.class.php` pour qu'il ne contienne plus que :
1. L'en-tête de licence (lignes 1-16, inchangées).
2. Le docblock de fichier (lignes 18-22, inchangé).
3. `dol_include_once('/dolitab/class/dolitab.class.php');` (ligne 23, inchangée), suivi immédiatement des 5 nouvelles lignes de chargement des traits :
   ```php
   dol_include_once('/dolitab/class/traits/actions_dolitab_assets.trait.php');
   dol_include_once('/dolitab/class/traits/actions_dolitab_pdf.trait.php');
   dol_include_once('/dolitab/class/traits/actions_dolitab_render.trait.php');
   dol_include_once('/dolitab/class/traits/actions_dolitab_actions.trait.php');
   dol_include_once('/dolitab/class/traits/actions_dolitab_lineops.trait.php');
   ```
4. Le docblock de classe (lignes 25-27, inchangé).
5. `class ActionsDolitab` puis, dès la première ligne du corps :
   ```php
   use ActionsDolitabAssets, ActionsDolitabPdf, ActionsDolitabRender, ActionsDolitabActions, ActionsDolitabLineOps;

   ```
6. Les propriétés restantes, **sans** `$dolitabSavedLinesByPropal` (déplacée en Step 3) : `$db`, `$resprints`, `$results`, `$error`, `$errors`, `$justCreatedMarker` — contenu identique aux lignes 30-54 actuelles moins les lignes 45-46.
7. `__construct` (lignes 56-62 actuelles, inchangé).
8. Accolade fermante de classe.

Vérifier qu'aucune des méthodes déplacées (Steps 1-5) ne subsiste dans ce fichier après réécriture.

Run: `php -l custom-modules/dolitab/class/actions_dolitab.class.php`
Expected: `No syntax errors detected`

- [ ] **Step 7: Vérifier qu'aucune méthode n'est dupliquée ni perdue**

Run (depuis `custom-modules/dolitab/`) :
```bash
for m in addHtmlHeader beforePDFCreation subtotalAmountsBySubtitle afterPDFCreation pdf_writelinedesc pdf_getlineqty pdf_getlinevatrate pdf_getlineupexcltax pdf_getlineupwithtax pdf_getlinetotalexcltax pdf_getlinetotalwithtax blankDolitabColumn printObjectLine doActions formConfirm createMarker reloadLines findLine assignOrphanLinesToTab lineRang deleteLine setExtraField; do
  n=$(grep -rc "function $m(" class/actions_dolitab.class.php class/traits/actions_dolitab_*.trait.php | awk -F: '{s+=$2} END {print s}')
  echo "$m: $n"
done
```
Expected: chaque ligne affiche `NomMethode: 1` (exactement une occurrence, nulle part ailleurs).

- [ ] **Step 8: Commit**

```bash
git add custom-modules/dolitab/class/actions_dolitab.class.php custom-modules/dolitab/class/traits/actions_dolitab_*.trait.php
git commit -m "refactor: decoupe ActionsDolitab en 5 traits (assets/pdf/render/actions/lineops)"
```

---

### Task 2: Découpage de `Dolitab` en 4 traits

**Files:**
- Create: `custom-modules/dolitab/class/traits/dolitab_core.trait.php`
- Create: `custom-modules/dolitab/class/traits/dolitab_color.trait.php`
- Create: `custom-modules/dolitab/class/traits/dolitab_structure.trait.php`
- Create: `custom-modules/dolitab/class/traits/dolitab_pdf.trait.php`
- Modify: `custom-modules/dolitab/class/dolitab.class.php`

**Interfaces:**
- Consumes: rien de Task 1 (fichier totalement indépendant).
- Produces: `Dolitab` continue d'exposer exactement les mêmes 32 méthodes statiques publiques qu'avant, appelées de façon identique (`Dolitab::isTab($line)`, etc.) par le code de production ET par `tests/php/DolitabTest.php` (702 lignes, aucune modification requise dans ce fichier de tests).

**Cartographie exacte** — **contrairement à Task 1, les méthodes ne sont PAS regroupées en blocs contigus dans le fichier actuel** ; l'ordre physique entrelace les 4 catégories. Chaque trait doit donc être construit en extrayant plusieurs plages non contiguës, dans l'ordre où elles apparaissent dans le fichier source (aucun réordonnancement du contenu de chaque méthode, seulement leur regroupement par fichier de destination) :

| Ligne début (`public static function`) | Méthode | Trait cible |
|---|---|---|
| 43 | opt | DolitabCore |
| 57 | dolitabType | DolitabCore |
| 64 | markerType | DolitabCore |
| 70 | isMarker | DolitabCore |
| 77 | isText | DolitabCore |
| 83 | isTab | DolitabCore |
| 89 | isSubtitle | DolitabCore |
| 98 | isValidHexColor | DolitabColor |
| 107 | lineColor | DolitabCore |
| 119 | label | DolitabCore |
| 131 | tabPositions | DolitabStructure |
| 149 | tabIndexOfPosition | DolitabStructure |
| 171 | blockRange | DolitabStructure |
| 192 | subtotalHT | DolitabStructure |
| 210 | tabList | DolitabStructure |
| 238 | resolveMembership | DolitabStructure |
| 278 | pdfLineOrder | DolitabPdf |
| 340 | pdfSubtotalForSubtitle | DolitabPdf |
| 369 | pdfMarkerHtml | DolitabPdf |
| 408 | subtotalEnabled | DolitabCore |
| 425 | subtotalExcluded | DolitabCore |
| 432 | isCollapsed | DolitabCore |
| 448 | pdfTabSubtotalRowHtml | DolitabPdf |
| 543 | readableTextColor | DolitabColor |
| 562 | darkenForContrastOnWhite | DolitabColor |
| 596 | pdfInsertTabSubtotalRows | DolitabPdf |
| 677 | hexToRgb | DolitabColor |
| 701 | pdfRowFillMap | DolitabPdf |
| 734 | buildTree | DolitabStructure |
| 824 | screenSubtotalMembers | DolitabStructure |
| 858 | rangSequenceAfterInsert | DolitabStructure |
| 893-920 | rangSequenceAfterMoveTab (jusqu'à la ligne 920, juste avant l'accolade fermante de classe à 921) | DolitabStructure |

Chaque méthode inclut son docblock précédent (le fichier suit systématiquement le motif `/** ... */` puis `public static function`) — délimiter chaque extraction du début du docblock jusqu'à l'accolade fermante `}` de la méthode, sans inclure la ligne blanche qui suit (elle reste dans le fichier source comme séparateur, ou est recréée naturellement entre méthodes consécutives dans le trait de destination).

**Point important, à ne pas "corriger"** : toutes ces méthodes s'appellent déjà entre elles via `self::autreMethode()` (ex. `rangSequenceAfterMoveTab` appelle `self::tabPositions()` et `self::blockRange()`, qui vont finir dans le même trait `DolitabStructure` ici, mais ce ne serait pas un problème même si elles finissaient dans des traits différents : PHP résout `self::` contre la classe **composante** au moment de l'exécution, pas contre le trait où la méthode est physiquement écrite). Ne rien changer dans le corps des méthodes.

- [ ] **Step 1: Créer le trait `DolitabColor`**

Lire individuellement (Read tool) les 4 plages suivantes du fichier `custom-modules/dolitab/class/dolitab.class.php`, dans cet ordre :
- Lignes 98-106 (`isValidHexColor`)
- Lignes 543-561 (`readableTextColor`)
- Lignes 562-595 (`darkenForContrastOnWhite`)
- Lignes 677-700 (`hexToRgb`)

Créer `custom-modules/dolitab/class/traits/dolitab_color.trait.php` avec l'en-tête de licence standard, un docblock de fichier (`\brief Trait Dolitab : couleurs et contraste.`), et `trait DolitabColor { ... }` contenant les 4 méthodes lues, dans l'ordre ci-dessus, chacune avec son docblock d'origine.

Run: `php -l custom-modules/dolitab/class/traits/dolitab_color.trait.php`
Expected: `No syntax errors detected`

- [ ] **Step 2: Créer le trait `DolitabPdf`**

Lire individuellement les 6 plages suivantes, dans cet ordre :
- Lignes 278-339 (`pdfLineOrder`)
- Lignes 340-368 (`pdfSubtotalForSubtitle`)
- Lignes 369-407 (`pdfMarkerHtml`)
- Lignes 448-542 (`pdfTabSubtotalRowHtml`)
- Lignes 596-676 (`pdfInsertTabSubtotalRows`)
- Lignes 701-733 (`pdfRowFillMap`)

Créer `custom-modules/dolitab/class/traits/dolitab_pdf.trait.php` avec l'en-tête standard, un docblock de fichier (`\brief Trait Dolitab : construction du HTML/formatage utilise pour le PDF.`), et `trait DolitabPdf { ... }` contenant les 6 méthodes lues, dans l'ordre ci-dessus.

Run: `php -l custom-modules/dolitab/class/traits/dolitab_pdf.trait.php`
Expected: `No syntax errors detected`

- [ ] **Step 3: Créer le trait `DolitabStructure`**

Lire individuellement les 10 plages suivantes, dans cet ordre :
- Lignes 131-148 (`tabPositions`)
- Lignes 149-170 (`tabIndexOfPosition`)
- Lignes 171-191 (`blockRange`)
- Lignes 192-209 (`subtotalHT`)
- Lignes 210-237 (`tabList`)
- Lignes 238-277 (`resolveMembership`)
- Lignes 734-823 (`buildTree`)
- Lignes 824-857 (`screenSubtotalMembers`)
- Lignes 858-892 (`rangSequenceAfterInsert`)
- Lignes 893-920 (`rangSequenceAfterMoveTab`)

Créer `custom-modules/dolitab/class/traits/dolitab_structure.trait.php` avec l'en-tête standard, un docblock de fichier (`\brief Trait Dolitab : structure onglets/arbre/appartenance/reordonnancement.`), et `trait DolitabStructure { ... }` contenant les 10 méthodes lues, dans l'ordre ci-dessus.

Run: `php -l custom-modules/dolitab/class/traits/dolitab_structure.trait.php`
Expected: `No syntax errors detected`

- [ ] **Step 4: Créer le trait `DolitabCore`**

Lire individuellement les 11 plages suivantes, dans cet ordre :
- Lignes 43-56 (`opt`)
- Lignes 57-63 (`dolitabType`)
- Lignes 64-69 (`markerType`)
- Lignes 70-76 (`isMarker`)
- Lignes 77-82 (`isText`)
- Lignes 83-88 (`isTab`)
- Lignes 89-97 (`isSubtitle`)
- Lignes 107-118 (`lineColor`)
- Lignes 119-130 (`label`)
- Lignes 408-424 (`subtotalEnabled`)
- Lignes 425-431 (`subtotalExcluded`)
- Lignes 432-447 (`isCollapsed`)

Créer `custom-modules/dolitab/class/traits/dolitab_core.trait.php` avec l'en-tête standard, un docblock de fichier (`\brief Trait Dolitab : accesseurs de base sur une ligne/marqueur.`), et `trait DolitabCore { ... }` contenant les 12 méthodes lues, dans l'ordre ci-dessus.

Run: `php -l custom-modules/dolitab/class/traits/dolitab_core.trait.php`
Expected: `No syntax errors detected`

- [ ] **Step 5: Réduire `dolitab.class.php` à sa classe fine**

Réécrire `custom-modules/dolitab/class/dolitab.class.php` pour qu'il ne contienne plus que :
1. L'en-tête de licence (lignes 1-16, inchangées).
2. **4 nouvelles lignes** de chargement des traits, ajoutées juste après l'en-tête et avant le docblock de fichier (ce fichier est chargé directement par PHPUnit sans bootstrap Dolibarr — `require_once`, pas `dol_include_once`) :
   ```php
   require_once __DIR__.'/traits/dolitab_core.trait.php';
   require_once __DIR__.'/traits/dolitab_color.trait.php';
   require_once __DIR__.'/traits/dolitab_structure.trait.php';
   require_once __DIR__.'/traits/dolitab_pdf.trait.php';
   ```
3. Le docblock de fichier (lignes 18-26 actuelles, inchangé).
4. `class Dolitab` puis, dès la première ligne du corps :
   ```php
   use DolitabCore, DolitabColor, DolitabStructure, DolitabPdf;

   ```
5. Les 4 constantes (`TYPE_TAB`, `TYPE_SUBTITLE`, `TYPE_TEXT`, `DEFAULT_COLOR`, lignes 29-34 actuelles, inchangées — **restent sur la classe**, ne migrent dans aucun trait).
6. Accolade fermante de classe.

Vérifier qu'aucune des 32 méthodes déplacées (Steps 1-4) ne subsiste dans ce fichier après réécriture.

Run: `php -l custom-modules/dolitab/class/dolitab.class.php`
Expected: `No syntax errors detected`

- [ ] **Step 6: Vérifier qu'aucune méthode n'est dupliquée ni perdue**

Run (depuis `custom-modules/dolitab/`) :
```bash
for m in opt dolitabType markerType isMarker isText isTab isSubtitle isValidHexColor lineColor label tabPositions tabIndexOfPosition blockRange subtotalHT tabList resolveMembership pdfLineOrder pdfSubtotalForSubtitle pdfMarkerHtml subtotalEnabled subtotalExcluded isCollapsed pdfTabSubtotalRowHtml readableTextColor darkenForContrastOnWhite pdfInsertTabSubtotalRows hexToRgb pdfRowFillMap buildTree screenSubtotalMembers rangSequenceAfterInsert rangSequenceAfterMoveTab; do
  n=$(grep -rc "function $m(" class/dolitab.class.php class/traits/dolitab_*.trait.php | awk -F: '{s+=$2} END {print s}')
  echo "$m: $n"
done
```
Expected: chaque ligne affiche `NomMethode: 1`.

- [ ] **Step 7: Vérification PHP autonome (hors Dolibarr)**

Ce fichier doit continuer à se charger seul, exactement comme le fait `tests/php/DolitabTest.php:6`. Run :
```bash
php -r "require 'class/dolitab.class.php'; echo Dolitab::TYPE_TAB, ' ', (Dolitab::isValidHexColor('#fff') ? 'true' : 'false'), \"\n\";"
```
Expected : affiche `tab false` sans erreur ni warning (confirme que les 4 `require_once` en tête de fichier suffisent à charger les traits sans bootstrap Dolibarr, et qu'une méthode de chaque trait — constante de `Dolitab` lui-même, `isValidHexColor` de `DolitabColor` — est bien accessible).

- [ ] **Step 8: Commit**

```bash
git add custom-modules/dolitab/class/dolitab.class.php custom-modules/dolitab/class/traits/dolitab_*.trait.php
git commit -m "refactor: decoupe Dolitab en 4 traits (core/color/structure/pdf)"
```

---

### Task 3: Version, documentation, vérification finale

**Files:**
- Modify: `custom-modules/dolitab/core/modules/modDolitab.class.php`
- Modify: `custom-modules/dolitab/ChangeLog.md`

**Interfaces:**
- Consumes: l'état final des Tasks 1 et 2 (tous les traits en place, les deux classes réduites).
- Produces: version `1.3.6` publiée.

- [ ] **Step 1: Bump de version**

Dans `custom-modules/dolitab/core/modules/modDolitab.class.php`, chercher `$this->version = '1.3.5';` et remplacer par `$this->version = '1.3.6';`.

**Ne pas** toucher au cache-buster `$v` dans `class/actions_dolitab.class.php` — aucun fichier JS ou CSS n'a changé dans ce chantier, donc rien à invalider côté cache navigateur.

Run: `php -l custom-modules/dolitab/core/modules/modDolitab.class.php`
Expected: `No syntax errors detected`

- [ ] **Step 2: ChangeLog**

Dans `custom-modules/dolitab/ChangeLog.md`, ajouter tout en haut (avant `## 1.3.5 - 2026-09-02`) :

```markdown
## 1.3.6 - 2026-09-03
- Refactor interne : `class/actions_dolitab.class.php` et
  `class/dolitab.class.php` sont désormais découpés en une classe fine
  chacune composée de plusieurs traits PHP (`class/traits/`), regroupés
  par responsabilité (rendu PDF, rendu écran, aiguillage d'actions,
  structure d'onglets, couleurs...). Aucun changement de comportement,
  aucune signature modifiée — travail préparatoire au support des
  commandes (`commande`), qui ajoutera du code dans plusieurs de ces
  responsabilités.

```

- [ ] **Step 3: PHPUnit (à faire lancer par l'utilisateur en Docker)**

Demander à l'utilisateur de lancer la suite PHPUnit complète
(`tests/php/DolitabTest.php`) en Docker et de confirmer qu'elle est
intégralement verte, à l'identique d'avant ce chantier — aucun test ne
devrait avoir besoin d'être modifié puisque `Dolitab::méthode()` continue
de fonctionner exactement comme avant.

- [ ] **Step 4: Vérification manuelle Docker**

Demander à l'utilisateur de vérifier, sur un devis avec dolitab actif,
que rien n'a changé à l'usage (ce chantier ne touche que l'organisation
interne des fichiers PHP) :
1. L'écran se charge normalement (onglets, sous-titres, texte libre).
2. Ajouter un sous-titre et un texte libre fonctionne comme avant.
3. Le glisser-déposer et le repli accordéon fonctionnent comme avant.
4. Générer le PDF du devis produit un résultat identique à avant ce
   chantier.

- [ ] **Step 5: Commit**

```bash
git add custom-modules/dolitab/core/modules/modDolitab.class.php custom-modules/dolitab/ChangeLog.md
git commit -m "docs: version 1.3.6, refactor traits PHP"
```
