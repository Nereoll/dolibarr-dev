# Module `dolitab` — v2b : TVA, sous-totaux à deux niveaux, masquage écran

Date : 2026-08-31
Statut : design validé (chat), en attente de relecture avant plan d'implémentation
Prédécesseur : `2026-08-29-dolitab-pdf-design.md` (v2a, mergée dans `main`)

---

## 1. Contexte et objectif

Le client (CENTRIS) a fourni un devis exemple (`DEVIS 20240222001253`, généré par
l'ancien plugin `soustotal`) montrant la mise en page cible : bandeaux de section,
sous-totaux par section, colonnes `Qté | Désignation | P.U. HT | Total HT` sans TVA.
Demande verbatim (handoff v2a §2) :

1. Option pour afficher ou non le taux de TVA dans le PDF.
2. Option pour changer l'ordre des colonnes du PDF.
3. Sous-titre : option pour afficher ou non son sous-total dans le PDF.
4. Désactiver les champs qté/TVA/PU HT à l'écran pour les lignes titre et sous-titre.

Contrainte produit supplémentaire (cette session) : le client ne tient pas au
mécanisme utilisé (fork du modèle PDF ou non) ni à une fidélité pixel-perfect,
seulement à la ressemblance générale. En revanche, l'objectif de l'auteur du module
est de **garder dolitab générique et réutilisable** en vue d'une commercialisation
future — éviter tout ce qui le lierait durablement à un module tiers payant
(`infraspackplus`) ou à un troisième module (`soustotal`).

### Constat technique (spike de cette session, code source de `pdf_InfraSPlus_D` et de
`infraspackplus.pdf.lib.php` inspectés directement)

| Constat | Conséquence |
|---|---|
| L'ordre des colonnes (réf/qté/unité/PU/TVA/remise/total HT/total TTC) est codé en dur dans la boucle de rendu, aucun hook n'intervient dessus. | #2 est **impossible sans forker** le modèle. |
| `hide_vat_col`, `hide_qty`, `hide_up` sont des propriétés PHP fixées une fois au `__construct()` depuis des constantes globales, **avant** l'appel à `beforePDFCreation`, et ne sont **pas** relues depuis `$hookmanager->resArray` après le hook (contrairement à `hidecols`, `hidedisc`, `showtotdisc`…). | #1 ne peut être piloté **que site-wide** (constante Dolibarr globale), jamais par devis, sans fork. |
| `pdf_InfraSPlus_getlinetotalexcltax()` formate `$line->total_ht` **sans jamais regarder `product_type`**. | Une ligne `product_type = 9` (déjà utilisée en v2a pour les bandeaux) peut porter un `total_ht` non nul et l'afficher normalement dans la colonne Total HT, alors que Qté/PU HT restent blanches par la convention "ligne titre" — **sans fork**. |
| `pdf_InfraSPlus_writelinedesc()` a un chemin natif "ligne de sous-titre ou de sous-total" piloté par `qty` (codes 1-9 / >90) et gardé par `$conf->global->MAIN_MODULE_SUBTOTAL` (= le module `soustotal`). | **Écarté volontairement** : dépendre de ce mécanisme couplerait dolitab à un troisième module tiers, contraire à l'objectif de généricité. |
| Le pied de page (Total HT/TVA/TTC) lit `$object->total_ht` / `$object->multicurrency_total_ht` — jamais recalculé depuis `$object->lines`. Le récapitulatif TVA accumule `$line->total_tva` par ligne. | Insérer des lignes synthétiques (non persistées) dans `$object->lines` pendant le rendu PDF est sans risque sur les totaux globaux, tant que ces lignes ont `total_tva = 0`. |

**Conclusion** : on reste en **100 % hook**, comme en v2a (option "A" validée par le
client contre un fork ou un nouveau modèle PDF dédié). #1 devient un réglage
site-wide optionnel. #2 est explicitement **hors périmètre**, documenté comme
limite connue. #3 et #4 sont pleinement réalisables, #4 s'avère déjà livré.

---

## 2. Périmètre

### Dans la v2b

- Un nouvel extrafield `dolitab_pdf_subtotal` (booléen, défaut `1`) sur `propaldet`,
  applicable aux marqueurs `tab` **et** `subtitle` (contre uniquement `subtitle`
  dans la demande verbatim — l'exemple client montre les deux niveaux).
- Rendu PDF des marqueurs revu (style "sobre", validé par mockup) :
  - titre d'onglet : texte simple gras/italique/souligné, couleur du marqueur
    appliquée au texte (plus de bandeau plein) ;
  - sous-titre : bandeau plein coloré inchangé, **sans** le montant inline ;
  - **nouveau** : lignes de sous-total synthétiques (non persistées), une par
    sous-titre et une par onglet, chacune avec son propre toggle.
- Nouvelle case setup "masquer la colonne TVA" (site-wide, pilote
  `INFRASPLUS_PDF_WITHOUT_VAT_COLUMN`), isolée dans une section "Intégration
  InfraSPack (optionnelle)".
- Nouvelle icône "sous-total" sur la pastille de sous-titre et sur celle d'onglet
  (écran), action `dolitab_setsubtotal`.
- Checklist de test manuel confirmant que #4 (masquage écran qté/TVA/PU HT pour
  titres/sous-titres) est déjà couvert par l'architecture existante — aucun code.

### Hors périmètre v2b

- Réordonnancement des colonnes du PDF (#2) — nécessite un fork ; documenté comme
  limite connue, à revisiter seulement si le client insiste après avoir vu le
  rendu v2b.
- L'idée bonus "accolade reliant les lignes d'un même sous-titre" — dessin TCPDF
  bien plus lourd (primitives graphiques), hors périmètre, reportée.
- Un modèle PDF dédié dolitab (option "C" du brainstorming) — gardé en réserve
  si le rendu 100% hook déçoit visuellement.
- Dépendance à `soustotal`/`MAIN_MODULE_SUBTOTAL` — écartée par choix (généricité).
- Modèle ODT (toujours hors périmètre, comme en v2a).

---

## 3. Modèle de données

Nouvel extrafield sur `propaldet` (créé par `modDolitab::init()`, comme les
extrafields existants) :

| Extrafield | Type | Défaut | Rôle |
|---|---|---|---|
| `dolitab_pdf_subtotal` | boolean | `1` | Affiche (1) ou masque (0) la ligne de sous-total PDF de ce marqueur. Posé sur les marqueurs `tab` et `subtitle`. |

**Interprétation du défaut** : une valeur absente/`null` (marqueurs créés avant
v2b) est traitée comme **activée** (`!== '0' && !== 0`), pas comme désactivée —
cohérent avec "affiché par défaut" validé avec le client. Conséquence assumée :
après mise à jour du module, tous les onglets/sous-titres existants se mettent à
afficher leur sous-total dans le PDF sans action de l'utilisateur ; à mentionner
dans le ChangeLog/README comme changement de comportement visible.

`createMarker()` pose explicitement `dolitab_pdf_subtotal = 1` à la création d'un
`tab`/`subtitle` (même pattern que `dolitab_page_break`), par clarté en base même
si l'absence serait de toute façon interprétée comme activée.

---

## 4. Rendu PDF — algorithme détaillé

### 4.1 `Dolitab::pdfMarkerHtml()` — révisé

- `type = 'tab'` : texte gras/italique/souligné, couleur du marqueur en couleur de
  texte (`color: #RRGGBB`), **plus de `background-color`**. Le montant n'est plus
  géré par cette méthode pour aucun type (le paramètre `$subtotal`/`$amountFmt`
  est retiré de son rôle "sous-titre" — voir 4.2 pour le rendu du sous-total).
- `type = 'subtitle'` : bandeau plein coloré inchangé (fond = couleur du
  marqueur), mais seulement le libellé — plus de suffixe montant.
- Mode `$plain` (texte brut) : `tab` → `=====  LABEL  =====` (inchangé) ;
  `subtitle` → `> Label` (suffixe montant retiré).

### 4.2 Nouvelle méthode `Dolitab::pdfSubtotalRowHtml($level, $label, $amountFmt, $color, $plain)`

Construit la description d'une ligne de sous-total synthétique.

- `$level = 'subtitle'` : bandeau plein, teinte du marqueur, texte
  `"Sous-total ".$label` en gras italique, aligné comme le sous-titre parent.
- `$level = 'tab'` : bandeau plein, teinte plus soutenue (même couleur, opacité
  supérieure ou variante assombrie côté CSS) pour distinguer visuellement le
  total d'onglet du total de sous-titre, texte `"Sous-total ".$label`.
- Le montant lui-même n'est **pas** dans la description : il est porté par le
  champ `total_ht` de la ligne synthétique (colonne Total HT native, cf. 4.4).
  `$amountFmt` n'est utilisé qu'en mode `$plain` (texte brut) où il n'y a pas de
  colonne : `"> Sous-total ".$label." : ".$amountFmt`.

### 4.3 Nouvelle méthode pure `Dolitab::pdfInsertSubtotalRows(array $orderedLines)`

Entrée : le résultat de `pdfLineOrder()` (déjà regroupé par onglet, ordre `rang`
conservé). Sortie : nouveau tableau avec des **lignes synthétiques** insérées
(jamais les lignes d'origine mutées ; ne modifie pas `pdfLineOrder()` existant).

Algorithme, pour chaque onglet (dans l'ordre de `tabPositions()`) :

1. `[tabStart, tabEnd) = blockRange($lines, $tabPos)`.
2. Repérer chaque marqueur `subtitle` à une position `$k` dans `[tabStart+1, tabEnd)`
   et calculer la fin de son contenu `$contentEnd` = première position `> $k` qui
   est un marqueur (`isMarker`), ou `$tabEnd` si aucune.
3. Parcourir `[tabStart, tabEnd)` en recopiant chaque ligne dans la sortie ; dès
   qu'une position recopiée est un `$contentEnd` calculé à l'étape 2 pour un
   sous-titre dont `dolitab_pdf_subtotal` est actif, insérer immédiatement après
   une ligne synthétique de niveau `subtitle` avec
   `total_ht = subtotalHT($lines, $k+1, $contentEnd)`.
   (Un sous-titre sans contenu — `$contentEnd == $k+1` — produit un sous-total à
   `0`, inséré juste après son propre marqueur : comportement assumé, pas un cas
   d'erreur.)
4. Une fois tout `[tabStart, tabEnd)` recopié (sous-totaux de sous-titres inclus),
   si le marqueur d'onglet a `dolitab_pdf_subtotal` actif, ajouter une ligne
   synthétique de niveau `tab` avec
   `total_ht = subtotalHT($lines, $tabStart+1, $tabEnd)` (agrège tout le contenu
   de l'onglet, sous-titres compris — `subtotalHT` ignore déjà les marqueurs).
5. Concaténer les blocs onglet par onglet, dans l'ordre de `tabPositions()`.

Chaque ligne synthétique est un **clone** du marqueur qu'elle synthétise (pour
hériter proprement des champs attendus par le modèle PDF : `fk_product`,
`remise_percent`, `multicurrency_total_tva`, etc.), avec au minimum :

```
product_type = 9
qty          = 1        // valeur déjà utilisée sans souci par les marqueurs v2a
subprice     = 0
tva_tx       = 0
total_tva    = 0
total_ht     = <montant calculé>
desc/description = Dolitab::pdfSubtotalRowHtml(...)
```

Testable en isolation (stdClass façon `PropalLine`, mêmes fixtures que les tests
v2a) sans toucher la base ni Dolibarr.

### 4.4 `ActionsDolitab::beforePDFCreation()` — orchestration révisée

```
$ordered = Dolitab::pdfLineOrder($object->lines);
// clonage des lignes existantes (inchangé)
foreach ($ordered as $k => $l) { $ordered[$k] = clone $l; }
// ... boucle existante : pagebreak, product_type=9, pdfMarkerHtml() pour tab/subtitle ...
$ordered = Dolitab::pdfInsertSubtotalRows($ordered);   // <-- nouvelle étape, après la boucle de mise en forme
$object->lines = $ordered;
```

`pdfInsertSubtotalRows` s'exécute **après** que les marqueurs existants ont reçu
leur description finale (bandeau/texte simple), pour cloner un marqueur déjà
"fini" comme base de la ligne synthétique. Aucun impact sur `afterPDFCreation` :
la restauration remplace tout `$object->lines`, les lignes synthétiques
disparaissent avec le reste.

**Sécurité des totaux globaux** (vérifiée sur le code source du modèle, cf. §1) :
pied de page = `$object->total_ht` (jamais recalculé) ; récap TVA = somme de
`$line->total_tva` par ligne, `0` sur les synthétiques → aucune contamination.

---

## 5. Écran (édition du devis)

### 5.1 Toggle sous-total

- Sous-titre : nouvelle icône dans `dolitab_marker.tpl.php` (`dolitab-marker-actions`,
  aux côtés de renommer/couleur/suppr), `data-act="subtotal"`.
- Onglet : nouvel outil sur la pastille dans la barre JS (`js/dolitab.js`), aux
  côtés de renommer/couleur/saut de page/déplacer/suppr.
- Nouvelle action `doActions` : `dolitab_setsubtotal` (calque exact de
  `dolitab_setpagebreak`, appliqué aux marqueurs `tab` **et** `subtitle` — contre
  `setpagebreak` qui ne s'applique qu'aux `tab`).

### 5.2 Masquage qté/TVA/PU HT pour titres/sous-titres (#4)

**Déjà livré** depuis la v1 : `dolitab_marker.tpl.php` rend systématiquement le
marqueur dans un unique `<td colspan="99">`, qui remplace entièrement le rendu
natif Dolibarr (colonnes qté/TVA/PU HT/total incluses), que la ligne soit affichée
ou en cours d'édition (seule exception : le texte libre en mode édition, qui
laisse l'éditeur natif Dolibarr s'afficher — non concerné par #4). **Aucun code
à écrire** ; ajouté à la checklist de test manuel (§7) pour confirmation.

---

## 6. Configuration (`admin/setup.php`, `modDolitab::$const`)

Nouvelle constante :

| Constante | Défaut | Rôle |
|---|---|---|
| `DOLITAB_PDF_HIDE_VAT_COLUMN` | `0` | Si actif, force `INFRASPLUS_PDF_WITHOUT_VAT_COLUMN = 1`. Site-wide, pas par devis (limite documentée). |

Affichée dans une section dédiée du setup, clairement étiquetée **"Intégration
InfraSPack (optionnelle)"**, avec une note explicite : *"Ce réglage n'a d'effet
que si le module InfraSPack Plus est installé et actif ; il ne s'applique pas
par devis mais à l'ensemble du site."* Sur un Dolibarr sans InfraSPack, la case
reste sans effet (`getDolGlobalInt` sur une constante qu'aucun modèle ne lit).

Pas de nouvel extrafield sur `propal` (contrairement à `dolitab_filo` en v1) —
ce réglage est global, pas par devis.

---

## 7. Tests

### PHPUnit (helpers purs, sans base)

Ajouts à `tests/php/DolitabTest.php` :

- `pdfMarkerHtml('tab', ...)` : texte gras/italique/souligné, pas de `<div
  style="background-color">`, couleur appliquée au texte.
- `pdfMarkerHtml('subtitle', ...)` : bandeau plein sans suffixe montant (même
  avec un `$subtotal` non nul passé par erreur — le paramètre n'est plus utilisé
  pour l'affichage du montant).
- `pdfSubtotalRowHtml('subtitle', ...)` et `('tab', ...)` : libellé "Sous-total
  X", teintes distinctes entre les deux niveaux, mode `$plain`.
- `pdfInsertSubtotalRows` :
  - un onglet, un sous-titre, sous-total activé sur les deux → 2 lignes
    synthétiques dans le bon ordre (sous-titre puis onglet) avec les bons
    montants ;
  - sous-total désactivé sur le sous-titre mais actif sur l'onglet → seule la
    ligne d'onglet apparaît, et son montant agrège quand même tout le contenu du
    sous-titre ;
  - sous-titre sans contenu → ligne de sous-total à 0 insérée juste après ;
  - marqueur avec `dolitab_pdf_subtotal` absent (valeur `null`) → traité comme
    actif (comportement "défaut affiché") ;
  - plusieurs sous-titres dans un même onglet → chaque sous-total de sous-titre à
    sa place, le sous-total d'onglet arrive en tout dernier et agrège tout ;
  - aucun onglet → retourne l'entrée inchangée (comme `pdfLineOrder`).

### Manuel (checklist README, complète celle de v2a)

Sur un devis avec ≥ 2 onglets, ≥ 1 sous-titre par onglet :

- [ ] chaque sous-titre affiche sa ligne "Sous-total <label>" avec le bon montant
      dans la colonne Total HT, Qté/PU HT vides
- [ ] chaque onglet affiche sa ligne "Sous-total <label onglet>" en fin de bloc,
      agrégeant tous ses sous-titres
- [ ] désactiver le sous-total d'un sous-titre → sa ligne disparaît, celle de
      l'onglet parent reste correcte (agrège quand même son contenu)
- [ ] le titre d'onglet s'affiche en texte simple souligné, sans fond coloré
- [ ] Total HT / Total TVA / Total TTC du pied de page **inchangés** par rapport
      à avant l'ajout des lignes de sous-total
- [ ] cocher "masquer la colonne TVA" dans le setup dolitab → colonne TVA absente
      du PDF ; décocher → colonne TVA revient
- [ ] sur l'écran d'édition : les titres et sous-titres n'affichent aucun champ
      qté/TVA/PU HT, ni en lecture ni en édition (#4, régression v1)
- [ ] `DOLITAB_PDF_PLAIN = 1` → sous-totaux en texte brut, pas de balises
- [ ] `DOLITAB_PDF_ENABLED = 0` → PDF identique à avant v2b (aucune ligne de
      sous-total, marqueurs en texte brut simple)
- [ ] mise à jour du module sur un devis existant (pré-v2b) → ses onglets/
      sous-titres affichent désormais un sous-total par défaut (changement de
      comportement assumé, à vérifier que rien ne casse visuellement)

---

## 8. Fichiers touchés

```
custom-modules/dolitab/
├── core/modules/modDolitab.class.php   # + extrafield dolitab_pdf_subtotal, + constante DOLITAB_PDF_HIDE_VAT_COLUMN
├── class/dolitab.class.php             # pdfMarkerHtml() révisé, + pdfSubtotalRowHtml(), + pdfInsertSubtotalRows()
├── class/actions_dolitab.class.php     # beforePDFCreation() appelle pdfInsertSubtotalRows() ; + action dolitab_setsubtotal
├── core/tpl/dolitab_marker.tpl.php     # + icône toggle sous-total (sous-titre)
├── js/dolitab.js                       # + outil toggle sous-total sur la pastille d'onglet
├── admin/setup.php                     # + case "masquer la colonne TVA" (section InfraSPack)
├── langs/fr_FR/dolitab.lang            # + libellés (toggle sous-total, section InfraSPack) + langs/en_US/
├── tests/php/DolitabTest.php           # + tests des helpers ci-dessus
├── README.md                           # section v2b + checklist mise à jour
└── ChangeLog.md                        # entrée 1.2.0 (ou suivante), note sur le changement de comportement par défaut
```

Aucun fichier `infraspackplus` ni `soustotal` modifié. Aucun fichier cœur
Dolibarr modifié. Aucun nouveau modèle PDF.

---

## 9. Gestion d'erreur et robustesse

- Tout échec de garde existant (`DOLITAB_PDF_ENABLED`, pas d'onglet, etc.) →
  comportement v2a inchangé, `pdfInsertSubtotalRows` n'est simplement pas
  appelée.
- `pdfInsertSubtotalRows` défensive : tableau vide ou sans onglet → retourne
  l'entrée inchangée (même contrat que `pdfLineOrder`).
- La case TVA (§6) est un réglage global : si un jour deux devis du même site
  veulent des réglages différents, ce n'est pas couvert (limite documentée,
  cohérente avec l'analyse §1).
- Comme en v2a, si un autre module hooke aussi `beforePDFCreation`, le dernier
  hook exécuté gagne (limite déjà documentée).

---

## 10. Limites connues (v2b)

- Ordre des colonnes du PDF non configurable (#2) — nécessite un fork, hors
  périmètre (voir §1, §2).
- Toggle TVA site-wide, pas par devis — limite technique du modèle tiers, pas un
  choix produit.
- Pas d'"accolade" reliant visuellement les lignes d'un sous-titre — idée bonus
  reportée, demanderait des primitives de dessin TCPDF.
- Le style "sobre" retenu (titre sans fond, sous-total en ligne séparée)
  remplace le rendu par défaut de v2a (bandeau plein partout, montant inline) —
  changement visuel assumé sur tous les devis existants après mise à jour.
- Modèle ODT toujours non traité.
- FILO toujours sans effet sur le PDF (inchangé depuis v1).

---

## 11. Hypothèses à vérifier en implémentation

- Le rendu exact de Qté/PU HT pour une ligne `product_type = 9` avec `total_ht`
  non nul (blanc, "0,00" ou "-") dépend de fonctions du cœur Dolibarr non
  disponibles dans ce dépôt de dev (`htdocs/` non présent) — à confirmer
  visuellement lors du test manuel (peu importe le glyphe exact tant que Qté/PU
  HT ne montrent pas de valeur trompeuse).
- `soustotal` n'est vraisemblablement pas activé sur l'instance du client
  (dolitab a été conçu pour le remplacer) — à confirmer avant la mise en prod, au
  cas où `MAIN_MODULE_SUBTOTAL` interférerait avec `qty = 1` sur nos lignes
  synthétiques (risque jugé faible : les marqueurs v2a utilisent déjà `qty = 1`
  sans problème observé).
