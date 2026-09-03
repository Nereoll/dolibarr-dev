# Dolitab — refactor en traits PHP avant le support des commandes

**Statut :** design validé, 2026-09-03.

## Contexte

Premier des trois chantiers décidés par l'utilisateur pour étendre dolitab
de `propal` (devis) à `commande` :

0. **Ce chantier** — refactoriser les fichiers PHP volumineux en unités plus
   petites et ciblées, avant de toucher au code qui gérera propal ET
   commande.
1. Généraliser `ActionsDolitab`/`modDolitab` pour fonctionner sur `commande`
   (gardes, SQL, dispatch `addline()`/`deleteLine()`, extrafields sur
   `commandedet`, hook `ordercard`) — chantier séparé, pas encore
   brainstormé.
2. Vérifier/sécuriser la conversion native devis→commande — chantier
   séparé, pas encore brainstormé.

Raison d'être de ce chantier 0 : `class/actions_dolitab.class.php` (1020
lignes) et `class/dolitab.class.php` (921 lignes) sont déjà volumineux et
mélangent plusieurs responsabilités (rendu PDF, rendu écran, aiguillage
d'actions, logique de structure d'onglets...). Le chantier 1 va ajouter des
branches propal/commande dans plusieurs de ces responsabilités — les
séparer d'abord rend cette relecture et cette modification futures plus
sûres et plus rapides à naviguer.

`js/dolitab.js` (1037 lignes) est explicitement **hors périmètre** de ce
chantier : c'est une seule IIFE avec ~40 fonctions privées qui s'appellent
librement entre elles ; la découper en plusieurs fichiers `<script>` sans
étape de build casserait ce partage d'état et demanderait un remaniement
mécanique disproportionné par rapport au gain, pour un chantier qui ne
touche de toute façon presque pas le JS (le support des commandes est
essentiellement un chantier PHP). Le fichier garde déjà des commentaires de
section (`/* ---------------- barre d'onglets ---------------- */` etc.)
qui aident à la navigation en attendant.

## Approche retenue : traits PHP

`ActionsDolitab` doit rester une seule classe (Dolibarr instancie une seule
classe `Actions<Module>` par contexte de hook) et `Dolitab` est appelé
partout via `Dolitab::méthode()` (code de production + 702 lignes de
`tests/php/DolitabTest.php`). Découper le contenu en traits PHP, chacun
dans son propre fichier, composés dans la classe finale via `use`,
préserve ces deux contraintes à l'identique : **aucune signature, aucun nom
de méthode, aucun site d'appel ne change** — seul l'emplacement physique du
code bouge.

Alternative écartée : une refonte en classes séparées indépendantes,
composées par délégation plutôt que par trait. Rejetée par l'utilisateur
lors du brainstorming — impose de réécrire tous les sites d'appel (code de
production et tests PHPUnit), pour un gain de séparation marginal par
rapport aux traits dans le cas présent (aucune de ces méthodes n'a besoin
d'être appelée depuis l'extérieur du module sous un autre nom de classe).

## Découpage détaillé

### `ActionsDolitab` — classe fine + 5 traits (`class/traits/`)

| Trait (fichier) | Méthodes | Contenu |
|---|---|---|
| `ActionsDolitabAssets` (`actions_dolitab_assets.trait.php`) | `addHtmlHeader` | Injection CSS/JS, construction de `$cfg` transmis au JS |
| `ActionsDolitabPdf` (`actions_dolitab_pdf.trait.php`) | `beforePDFCreation`, `afterPDFCreation`, `subtotalAmountsBySubtitle` (privée), tous les `pdf_*`, `blankDolitabColumn` (privée) | Tous les hooks de génération PDF — le plus gros trait (~280 lignes) |
| `ActionsDolitabRender` (`actions_dolitab_render.trait.php`) | `printObjectLine` | Rendu écran d'une ligne (dispatch vers le template marqueur) |
| `ActionsDolitabActions` (`actions_dolitab_actions.trait.php`) | `doActions`, `formConfirm` | Le grand aiguilleur d'actions POST + confirmations |
| `ActionsDolitabLineOps` (`actions_dolitab_lineops.trait.php`) | `createMarker`, `reloadLines`, `findLine`, `assignOrphanLinesToTab`, `lineRang`, `deleteLine`, `setExtraField` | Helpers bas niveau partagés, appelés depuis `doActions` |

`class/actions_dolitab.class.php` ne garde que le docblock de classe,
`__construct`, la propriété `$justCreatedMarker` (partagée entre le trait
Assets qui la lit et le trait Actions qui l'écrit — reste donc sur la
classe principale plutôt que dans l'un des deux traits) et les
`use ActionsDolitabAssets, ActionsDolitabPdf, ...;`. La propriété statique
`$dolitabSavedLinesByPropal` (utilisée uniquement par le trait PDF) migre
dans `ActionsDolitabPdf` — les traits PHP peuvent déclarer leurs propres
propriétés, qui sont fusionnées dans la classe composante.

### `Dolitab` — classe fine + 4 traits (`class/traits/`)

| Trait (fichier) | Méthodes | Contenu |
|---|---|---|
| `DolitabCore` (`dolitab_core.trait.php`) | `opt`, `dolitabType`, `markerType`, `isMarker`, `isText`, `isTab`, `isSubtitle`, `lineColor`, `label`, `subtotalEnabled`, `subtotalExcluded`, `isCollapsed` | Accesseurs de base sur une ligne/marqueur |
| `DolitabColor` (`dolitab_color.trait.php`) | `isValidHexColor`, `readableTextColor`, `darkenForContrastOnWhite`, `hexToRgb` | Couleurs et contraste |
| `DolitabStructure` (`dolitab_structure.trait.php`) | `tabPositions`, `tabIndexOfPosition`, `blockRange`, `subtotalHT`, `tabList`, `resolveMembership`, `buildTree`, `screenSubtotalMembers`, `rangSequenceAfterInsert`, `rangSequenceAfterMoveTab` | Structure onglets/arbre/appartenance/réordonnancement — le plus gros trait (~320 lignes) |
| `DolitabPdf` (`dolitab_pdf.trait.php`) | `pdfLineOrder`, `pdfSubtotalForSubtitle`, `pdfMarkerHtml`, `pdfTabSubtotalRowHtml`, `pdfInsertTabSubtotalRows`, `pdfRowFillMap` | Construction du HTML/formatage utilisé pour le PDF |

`class/dolitab.class.php` ne garde que le docblock de classe et les
`use DolitabCore, DolitabColor, DolitabStructure, DolitabPdf;`. Cette
classe n'a pas de constructeur ni de propriété d'instance (toutes les
méthodes sont statiques et sans état).

### Points d'implémentation à vérifier

- Aucune collision de nom de méthode/propriété entre traits composés dans
  une même classe (PHP lève une erreur fatale à la déclaration sinon,
  détectable immédiatement par `php -l`/l'inclusion du fichier — pas un
  risque silencieux).
- Chaque nouveau fichier de trait garde l'en-tête de licence standard du
  module (identique à celui des fichiers `.class.php` existants).
- Les commentaires de section déjà présents dans les fichiers actuels
  (docblocs par méthode) sont conservés tels quels lors du déplacement de
  code, pas réécrits.

## Tests

Refactor pur, aucun changement de comportement attendu — la vérification
est donc une vérification de **non-régression**, pas de nouveaux tests :

- `php -l` sur chaque nouveau fichier de trait et sur les deux classes
  finales.
- PHPUnit complet (`tests/php/DolitabTest.php`, 702 lignes, exécuté par
  l'utilisateur en Docker comme toujours cette session) doit rester
  entièrement vert, sans qu'aucun test n'ait eu besoin d'être modifié.
- Aucun changement Vitest (JS non touché).
- Vérification manuelle Docker légère : ouvrir un devis avec dolitab actif,
  confirmer que l'écran, les actions (ajout de sous-titre/texte,
  glisser-déposer, accordéon) et la génération PDF fonctionnent
  identiquement à avant ce chantier.

## Version

Bump de version mineur (`1.3.5` → `1.3.6`), cache-buster JS inchangé
(aucun fichier JS modifié). `ChangeLog.md` : nouvelle entrée décrivant le
refactor comme travail interne (sans changement de comportement visible).
`README.md` (vérifié : ne documente pas la structure interne des fichiers
du module) et retour client : aucun changement, ce refactor est invisible
depuis l'écran.
