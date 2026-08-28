# Module `dolitab` — Onglets de devis pour Dolibarr

Date : 2026-08-28
Statut : design validé, en attente de relecture client avant plan d'implémentation

---

## 1. Contexte et objectif

Le client organise ses devis (propales) avec le module tiers `soustotal`, qui insère
des lignes-titres et sous-titres dans le tableau des lignes. Il juge ce fonctionnement
peu pratique.

Objectif : un nouveau module **autonome** qui clarifie la lecture et la rédaction d'un
devis dans l'écran d'édition Dolibarr, via une **métaphore d'onglets** de type classeur
Excel multi-feuilles.

Trois besoins :

1. **Onglets** à la place des titres. Un seul onglet visible à la fois dans le tableau
   des lignes (filtrage). Le **premier onglet « Infos »** regroupe les champs d'en-tête
   du devis (remise, dates, conditions de règlement…).
2. **Couleur d'onglet** choisie via une palette prédéfinie (codes couleur standard) ou
   une roue de sélection pour des couleurs personnalisées.
3. **Ordre inversé** activable par devis : la dernière ligne saisie s'affiche en haut
   (« first in, last out »), à l'affichage seulement.

---

## 2. Périmètre

### Dans la v1

- Écran d'édition de la **propale uniquement** (`comm/propal/card.php`).
- Barre d'onglets + filtrage des lignes.
- Onglet « Infos » = bascule d'affichage du bloc d'en-tête natif Dolibarr.
- Sous-titres à l'intérieur d'un onglet, avec sous-total par groupe.
- Sélecteur de couleur (palette + roue native).
- Inversion FILO à l'affichage, activable par devis.
- Indicateur « saut de page PDF » par onglet (booléen, `true` par défaut) — **stocké**
  en v1, non consommé (préparé pour le PDF v2).
- Configuration du module (palette, couleur par défaut, FILO par défaut).
- Tests automatisés (environnement de dev uniquement).

### Hors périmètre v1

- Génération PDF (modèles PDF dédiés) → v2.
- Commandes, factures, commandes/factures fournisseurs.
- Migration ou reprise des données `soustotal` (repart de zéro).
- Propagation des onglets lors de la transformation propale → commande/facture.

---

## 3. Choix d'architecture

**Approche retenue : lignes-marqueurs + filtrage JS** (même principe éprouvé que
`soustotal`, sans aucun code partagé avec lui).

- Un onglet ou un sous-titre est une **ligne de texte libre** de `llx_propaldet`,
  identifiée par des extrafields `dolitab_*`. Le libellé est stocké dans la description
  de la ligne.
- L'appartenance d'une ligne produit à un onglet est **déduite par sa position** entre
  deux marqueurs de type `tab`.
- Un script JS chargé uniquement sur l'écran propale reconstruit la barre d'onglets,
  masque les lignes hors de l'onglet actif, et gère couleur / FILO / onglet Infos.
- **Dégradation gracieuse** : sans JS, toutes les lignes restent visibles ; aucune
  donnée n'est jamais masquée de façon irréversible.

Rejeté :
- *Table dédiée + `fk_tab` par ligne* : appartenance explicite plus robuste mais
  beaucoup de code de synchronisation (ajout, déplacement, duplication, suppression en
  cascade) pour un gain limité au vu du périmètre.
- *Rendu serveur conditionnel avec rechargement par onglet* : UX dégradée, conflit avec
  l'édition AJAX native des lignes.

### Coexistence avec `soustotal`

Autorisée. `dolitab` ne déclare **pas** de conflit. Il ignore les marqueurs `soustotal`
(reconnaissance par ses propres extrafields uniquement) et n'appelle aucune de ses
fonctions. Si les deux modules sont actifs, l'écran peut devenir confus — c'est un choix
assumé du client, pas un cas à optimiser.

---

## 4. Modèle de données

Extrafields créés par `modDolitab::init()` (via `ExtraFields::addExtraField`), supprimés
par `remove()`.

| Table       | Champ                  | Type          | Rôle |
|-------------|------------------------|---------------|------|
| `propaldet` | `dolitab_type`         | varchar(10)   | `tab` ou `subtitle` ; vide/NULL = ligne normale |
| `propaldet` | `dolitab_color`        | varchar(7)    | `#RRGGBB`, NULL = couleur par défaut (onglets) |
| `propaldet` | `dolitab_collapsed`    | boolean       | sous-titre / onglet replié (état d'affichage) |
| `propaldet` | `dolitab_page_break`   | boolean       | onglet → saut de page PDF ; défaut `1` |
| `propal`    | `dolitab_filo`         | boolean       | inversion d'affichage active pour ce devis |

Remarques :
- `dolitab_page_break` n'a de sens que pour `dolitab_type = 'tab'`.
- Aucune table `llx_` propre au module en v1.
- Le préfixe `dolitab_` évite toute collision avec `soustotal_*`.

---

## 5. Composants (arborescence)

```
custom-modules/dolitab/
├── core/modules/modDolitab.class.php   # descripteur : hooks, chargement js/css, init()/remove()
├── class/
│   ├── actions_dolitab.class.php       # classe hook (doActions, printObjectLine, formAddObjectLine, addMoreActionsButtons, addHtmlHeader)
│   └── dolitab.class.php               # helpers PURS sans DB : parsing lignes, blocs, appartenance, calcul rang
├── js/dolitab.js                       # barre d'onglets, filtrage, color-picker, FILO, onglet Infos
├── css/dolitab.css
├── langs/
│   ├── fr_FR/dolitab.lang
│   └── en_US/dolitab.lang
├── admin/
│   ├── setup.php                       # configuration du module
│   └── about.php
├── sql/                                # réservé (aucune table llx_ en v1)
├── tests/                              # dev uniquement, non déployé en prod
│   ├── php/DolitabHelperTest.php       # PHPUnit, sans DB
│   └── js/dolitab.test.js              # vitest + jsdom
└── README.md                           # install, activation, checklist d'intégration manuelle
```

Pas d'étape de build : JS et CSS vanilla, servis tels quels.

### Descripteur `modDolitab`

- `numero` : à réserver sur le wiki Dolibarr (placeholder à fixer avant livraison).
- `rights_class = 'dolitab'`, `family = 'crm'`.
- `module_parts['hooks'] = array('propalcard')`.
- Chargement JS/CSS : **uniquement** en contexte `propalcard`, via le hook
  `addHtmlHeader` (pas de `module_parts['js']` global qui chargerait partout).
- `conflictwith = array()` (coexistence autorisée).
- Permissions : `dolitab->creer` (créer/modifier/supprimer onglets et sous-titres) —
  alignée sur `$user->rights->propal->creer` en pratique.

---

## 6. Rendu serveur et hooks (`actions_dolitab.class.php`)

Contexte : `propalcard`.

### `addHtmlHeader`
Injecte `<link>` CSS et `<script>` JS du module dans le `<head>` de l'écran propale,
plus un bloc `<script>` de configuration (palette, couleur par défaut, libellés i18n,
id de la propale, état FILO).

### `printObjectLine`
Si la ligne courante porte `dolitab_type` :
- `tab` : rend une **bande d'onglet** (ligne de tableau pleine largeur, fond teinté de
  `dolitab_color`, libellé, actions : renommer / couleur / supprimer / ← / → /
  bascule saut de page). `return 1` pour supprimer le rendu Dolibarr par défaut.
- `subtitle` : rend une **bande de sous-titre** avec le sous-total HT du groupe (somme
  des lignes entre ce sous-titre et le prochain sous-titre/onglet). `return 1`.
- Garde défensive : si les extrafields ne sont pas encore chargés (`isset`), ne rien
  faire et laisser le rendu par défaut.

### `formAddObjectLine`
Ajoute sous le formulaire d'ajout de ligne standard :
- bouton **« + Onglet »** et bouton **« + Sous-titre »** ;
- un champ caché `dolitab_target_tab` (rempli par le JS avec l'id du marqueur de
  l'onglet actif) pour que `doActions` sache où repositionner une nouvelle ligne
  produit.

### `doActions`
Actions gérées (postées sur `card.php?id=X`) :

| Action                    | Effet |
|---------------------------|-------|
| `dolitab_addtab`          | crée une ligne texte libre `dolitab_type=tab`, libellé saisi, en fin de tableau ; `dolitab_page_break=1` |
| `dolitab_addsubtitle`     | crée une ligne texte libre `dolitab_type=subtitle` en fin de bloc de l'onglet cible |
| `dolitab_renametab`       | met à jour la description du marqueur |
| `dolitab_setcolor`        | met à jour `dolitab_color` (valeur `#RRGGBB` validée, ou vide) |
| `dolitab_setpagebreak`    | bascule `dolitab_page_break` |
| `dolitab_deletetab`       | supprime le marqueur ; **sous-choix obligatoire** : `move` (rattache les lignes au bloc précédent) ou `delete` (supprime aussi les lignes du bloc). Confirmation `formconfirm` Dolibarr. |
| `dolitab_movetab`         | déplace tout le bloc de l'onglet (marqueur + ses lignes) avant/après le bloc voisin, en recalculant les `rang` |
| `dolitab_togglefilo`      | bascule `dolitab_filo` sur la propale |

Après un `addline` standard sur une propale qui possède au moins un onglet :
détecte la ligne nouvellement créée, lit `dolitab_target_tab` dans le POST, et
renumérote les `rang` pour placer la ligne en fin du bloc de cet onglet (via les
helpers Dolibarr : `line_order()` / `updateRangOfLine()` — signature à vérifier sur la
version cible).

### `addMoreActionsButtons` (optionnel)
Bascule FILO également accessible depuis la barre d'actions de la propale (le principal
reste le bouton dans la barre d'onglets côté JS).

### Helpers purs — `dolitab.class.php`
Fonctions sans accès DB, testables isolément :
- `parseLines(array $lines): array` → structure `[ {tab, color, pageBreak, lineid,
  groups:[ {subtitle?, lines:[...]} ]} ]`.
- `tabOfLine(array $lines, int $i): ?int` → id du marqueur d'onglet couvrant la ligne `i`.
- `blockLineIds(array $lines, int $tabMarkerId): int[]`.
- `rangSequenceForMove(...)` / `rangSequenceForInsert(...)` → nouvelle suite de `rang`.
- `isValidHexColor(string): bool`.

---

## 7. Comportement JS (`dolitab.js`)

Chargé uniquement sur l'écran propale. Point d'entrée sur `DOMContentLoaded`.

### Barre d'onglets
Construite au-dessus du tableau des lignes (`#tablelines`) :

```
[ ★ Infos ] [ Onglet 1 ] [ Onglet 2 ] … [ + ]
```

- Pastille « Infos » toujours en première position, non supprimable.
- Chaque pastille d'onglet : libellé + teinte `dolitab_color` (bord/fond) + menu
  (renommer, couleur, saut de page, supprimer, ← / →). Les actions postent les
  `dolitab_*` correspondantes.
- Bouton `+` → même effet que « + Onglet ».

### Filtrage
- Au clic sur un onglet de contenu : parcourt les `tr` du tableau, affiche les lignes
  du bloc de cet onglet (entre son marqueur et le marqueur d'onglet suivant), masque
  tout le reste (autres marqueurs d'onglet inclus).
- Les sous-titres du bloc restent visibles ; un sous-titre peut être replié
  (`dolitab_collapsed`) pour masquer ses lignes.
- Onglet actif mémorisé en `localStorage`, clé `dolitab:propal:<id>`. Restauré au
  chargement. Défaut : premier onglet de contenu (ou « Infos » si aucun onglet).

### Onglet « Infos »
- **Ne ré-injecte rien.** Au clic : masque le tableau des lignes et les boutons
  d'ajout, et **affiche le bloc d'en-tête natif Dolibarr** (colonne de gauche du
  `div.fichecenter` : remises, dates, conditions/mode de règlement, livraison,
  origine…).
- Au clic sur un onglet de contenu : masque ce bloc d'en-tête, ré-affiche le tableau.
- Les crayons d'édition natifs Dolibarr fonctionnent sans modification (rechargement
  de page standard ; au retour, le JS ré-sélectionne l'onglet « Infos » via
  `localStorage`).
- Le bloc des montants (HT / TVA / TTC, colonne de droite) reste visible en permanence.

### Sélecteur de couleur
- Popover déclenché depuis le menu d'un onglet.
- Rangée de pastilles prédéfinies (palette standard, configurable dans l'admin).
- Bouton « Personnalisé » → `<input type="color">` natif (roue / dégradé du navigateur).
- À la validation : POST `dolitab_setcolor` avec `#RRGGBB`, mise à jour immédiate de la
  pastille.

### Inversion FILO
- Bouton bascule dans la barre d'onglets.
- Quand actif : inverse l'ordre d'affichage des lignes **produit** du bloc courant en
  réordonnant les nœuds DOM (les `rang` en base ne changent pas ; PDF et exports non
  affectés).
- État persisté via `dolitab_togglefilo` (`dolitab_filo` sur la propale) → s'applique à
  tous les onglets du devis, à chaque ouverture.
- Les marqueurs (onglet, sous-titre) ne sont pas concernés par l'inversion.

### Sécurité d'affichage
- La classe `body.dolitab-active` n'est posée qu'après initialisation réussie du JS.
  Tout le CSS de masquage est conditionné à cette classe → en cas d'erreur JS, l'écran
  reste l'écran Dolibarr standard, complet.
- Drag & drop natif du `rang` désactivé sur les lignes-marqueurs (le réordonnancement
  d'onglet passe par les flèches ← / →).

---

## 8. Configuration du module (`admin/setup.php`)

Constantes `DOLITAB_*` :

| Constante                    | Défaut | Rôle |
|------------------------------|--------|------|
| `DOLITAB_PALETTE`            | liste de ~10 codes hex standard | pastilles proposées dans le color-picker |
| `DOLITAB_DEFAULT_COLOR`      | ex. `#4F81BD` | couleur d'un onglet sans `dolitab_color` |
| `DOLITAB_FILO_DEFAULT`       | `0` | valeur de `dolitab_filo` pour un nouveau devis |
| `DOLITAB_PAGEBREAK_DEFAULT`  | `1` | valeur de `dolitab_page_break` d'un nouvel onglet |

---

## 9. Dégradation et sécurité

- Aucun masquage de données sans JS actif et initialisé.
- Propale sans marqueur : barre = `[ ★ Infos ] [ + ]`, toutes les lignes visibles à
  plat, invite à créer le premier onglet.
- Suppression d'onglet : confirmation obligatoire avec choix explicite du sort des
  lignes.
- Toutes les actions `doActions` vérifient `$user->rights->propal->creer` et l'état
  modifiable de la propale (brouillon).
- Validation stricte de la couleur côté serveur (`#` + 6 hexa) avant écriture.
- `printObjectLine` défensif si extrafields absents.

---

## 10. Tests (environnement de dev uniquement)

Le dossier `tests/` n'est pas déployé en production.

### PHP unitaire — PHPUnit, sans base
`tests/php/DolitabHelperTest.php` couvre `dolitab.class.php` :
- `parseLines` : arbre correct pour un jeu de lignes onglets / sous-titres / lignes.
- `tabOfLine` / `blockLineIds` : appartenance correcte, y compris bords de bloc.
- calcul des `rang` après insertion d'une ligne dans un onglet donné.
- calcul des `rang` après déplacement / suppression d'un bloc.
- `isValidHexColor` : cas valides et invalides.

Exécution : `docker compose exec dolibarr php vendor/bin/phpunit custom/dolitab/tests/php`
(ou PHP local avec PHPUnit).

### JS unitaire — vitest + jsdom
`tests/js/dolitab.test.js` :
- construction de la barre d'onglets depuis une table fixture.
- filtrage : bonnes lignes affichées / masquées selon l'onglet actif.
- persistance `localStorage` de l'onglet actif.
- inversion FILO : ordre DOM des lignes produit inversé, marqueurs intacts.
- color-picker : valeur `#RRGGBB` émise pour palette et pour couleur personnalisée.

### Intégration manuelle
Checklist dans le README, à dérouler sur `http://localhost:8080` :
créer un devis → 2 onglets → lignes → bascule d'onglet → recoloration (palette +
personnalisée) → renommage → suppression (les 2 sous-choix) → FILO on/off →
rechargement (onglet actif conservé) → onglet Infos (édition d'un champ d'en-tête) →
désactivation du module (lignes toujours lisibles).

---

## 11. Suivi Git

### Initialisation
Dépôt à la racine `dolibarr-dev/` (conforme à `dolibarr-installation-dev.md` §6).

`.gitignore` = celui du §6.3 du guide d'installation (`.env`, `dolibarr-source/`,
`*.tar.gz`, `.vscode/`, `.idea/`, `node_modules/`, `vendor/`, fichiers OS…).

Commit initial : environnement existant (docker-compose, `.env.example`, guides,
modules déjà présents) séparé du travail `dolitab`.

### Convention de commit
`convention-git.md` : `type: résumé court`, mode impératif, ≤ 50 caractères, corps
optionnel après une ligne vide. Types : `feat`, `fix`, `docs`, `style`, `refactor`,
`perf`, `test`, `chore`, `ci`.

### Découpage prévisionnel en commits
1. `chore: init dépôt et environnement dev Dolibarr`
2. `chore: crée le squelette du module dolitab`
3. `feat: enregistre les extrafields dolitab et la config du module`
4. `feat: ajoute les helpers de parsing des onglets`  (+ `test:` associé)
5. `feat: rend les marqueurs onglet et sous-titre dans la propale`
6. `feat: gère la création et l'édition des onglets (doActions)`
7. `feat: ajoute la barre d'onglets et le filtrage des lignes en JS`  (+ `test:`)
8. `feat: bascule le bloc d'en-tête natif via l'onglet Infos`
9. `feat: ajoute le sélecteur de couleur palette et personnalisé`
10. `feat: ajoute l'inversion d'affichage FILO par devis`
11. `feat: repositionne les nouvelles lignes dans l'onglet actif`
12. `feat: gère le déplacement et la suppression d'onglet`
13. `docs: rédige le README et la checklist d'intégration`

Chaque commande de commit sera fournie en copier-coller ; aucun commit ne sera exécuté
automatiquement.

---

## 12. Limites connues v1

- Pas de rendu PDF : les marqueurs apparaissent comme des lignes de texte libre dans
  les modèles PDF standard. `dolitab_page_break` est stocké mais inexploité.
- Transformation propale → commande / facture : les extrafields `propaldet` ne sont pas
  recopiés → les onglets ne suivent pas.
- Appartenance des lignes par position : le déplacement d'un marqueur doit passer par
  les flèches du module (drag natif désactivé sur les marqueurs).
- Coexistence `soustotal` + `dolitab` non optimisée (choix client).

---

## 13. Hypothèses à vérifier en implémentation

- Signature de `Propal::addline()` et des helpers de `rang` sur la version tirée par
  `dolibarr/dolibarr:latest` (soustotal maintient des branches par version — à ne pas
  reproduire, cibler la version courante).
- Nom exact du hook d'injection `<head>` (`addHtmlHeader`) et disponibilité du contexte
  `propalcard` sur cette version.
- Structure DOM exacte du bloc d'en-tête (`div.fichecenter` / `fichehalfleft`) à
  masquer pour l'onglet « Infos ».
- `numero` de module libre à réserver.
