# Module `dolitab` — v2a : cohérence du PDF avec l'affichage

Date : 2026-08-29
Statut : design validé (chat), en attente de relecture avant plan d'implémentation
Prédécesseur : `2026-08-28-dolitab-design.md` (v1, mergée dans `main`)

---

## 1. Contexte et objectif

La v1 organise le devis à l'écran en onglets, sous-titres et lignes de texte. Le **PDF
généré n'en tient pas compte** : les marqueurs apparaissent comme des lignes de texte
libre quelconques, sans mise en forme, sans saut de page, dans l'ordre `rang` brut.

Objectif de la v2a : rendre le PDF **structuré comme le devis** — onglets rendus en
bandeaux de section colorés (hiérarchie de titres), sous-titres en sous-sections avec
sous-total, sauts de page respectés, lignes physiquement regroupées sous leur onglet —
**sans modifier le modèle PDF tiers du client**.

L'inversion FILO **n'affecte pas le PDF** : c'est un confort de saisie et de lecture à
l'écran uniquement. Le PDF rend toujours les lignes dans l'ordre `rang`, regroupées
par onglet.

### Contrainte majeure (issue du spike)

Le client utilise le modèle **`pdf_InfraSPlus_D`** (module InfraSPack Plus, ~1700
lignes, tierce partie). Constats du spike sur ce modèle :

| Constat | Conséquence |
|---|---|
| Aucun hook PDF par ligne (fonction interne `pdf_InfraSPlus_writelinedesc`, n'appelle pas le helper cœur) | On ne peut pas styler une ligne via hook |
| Le hook **`beforePDFCreation`** est déclenché, reçoit `&$object`, s'exécute **avant** la boucle de rendu des lignes | On peut muter `$object->lines` (ordre, description, propriétés runtime) |
| Support natif du saut de page : `if ($object->lines[$i+1]->pagebreak) $pdf->AddPage()` | Poser `$line->pagebreak = 1` suffit |
| `product_type == 9` : ligne rendue en description pleine largeur, sans colonnes prix | Les marqueurs peuvent passer en type 9 pour un rendu pleine largeur |
| Le modèle lit les totaux déjà calculés sur l'objet Propal, ne re-somme pas l'ordre d'affichage | Réordonner `$object->lines` pour le rendu ne fausse pas les totaux (à confirmer) |

Le seul point d'accroche exploitable est donc **`beforePDFCreation`**, en mutant
`$object` juste avant le rendu. Cette approche fonctionne aussi avec les modèles cœur
Dolibarr (`pdf_azur`, `pdf_eratosthene`) qui déclenchent le même hook.

---

## 2. Périmètre

### Dans la v2a

- Hook `beforePDFCreation` qui, sur une propale possédant au moins un onglet dolitab :
  - **regroupe** les lignes physiquement sous leur onglet (ordre `rang` conservé
    à l'intérieur d'un onglet ; jamais inversé) ;
  - pose `pagebreak` sur les marqueurs d'onglet `dolitab_page_break` (sauf le premier) ;
  - réécrit la description des marqueurs (onglet / sous-titre) en **bandeau HTML coloré**
    et passe `product_type = 9` pour un rendu pleine largeur ;
  - calcule et affiche le sous-total HT d'un sous-titre.
- Helpers purs pour le regroupement et le calcul du sous-total (testables sans Dolibarr).
- Constantes de configuration : activation du traitement PDF, repli en texte brut.
- Tests PHPUnit des helpers + checklist manuelle de génération PDF.

### Hors périmètre v2a

- Inversion FILO du PDF (le bouton FILO reste purement écran).
- Bande couleur edge-to-edge pixel-perfect, colonne « sous-total » dédiée dans le
  tableau PDF, fond de page par onglet → nécessiteraient un **fork de `pdf_InfraSPlus_D`**
  (v2b, décidé après retour du client sur ses préférences de rendu).
- Modification du modèle ODT.
- Onglet « Infos » dans le PDF (les champs d'en-tête sont déjà gérés par InfraSPack).

---

## 3. Architecture

### Vue d'ensemble

```
Génération PDF (bouton "Générer" / cron / API)
        │
        ▼
pdf_InfraSPlus_D::write_file()
        │  ligne 324
        ├──► executeHooks('beforePDFCreation', {..}, $object)
        │         │
        │         ▼
        │    ActionsDolitab::beforePDFCreation()
        │         1. garde : propal + a des onglets + DOLITAB_PDF_ENABLED
        │         2. $ordered = Dolitab::pdfLineOrder($object->lines)
        │         3. pour chaque marqueur : pagebreak, description, product_type=9
        │         4. $object->lines = $ordered ; return 0
        │
        ▼
   boucle de rendu des lignes (utilise $object->lines mutées)
```

### Unités

| Unité | Rôle | Dépend de |
|---|---|---|
| `ActionsDolitab::beforePDFCreation()` | Glue Dolibarr : lit la config et l'objet, applique les décisions des helpers, mute `$object`. Ne touche pas `$hookmanager->resArray`. | `Dolitab`, contexte `pdfgeneration` |
| `Dolitab::pdfLineOrder(array $lines): array` | Pur. Regroupe les lignes par onglet (via `resolveMembership`), onglets dans l'ordre de leurs marqueurs, ordre `rang` conservé à l'intérieur de chaque onglet. Ne renverse jamais. | — |
| `Dolitab::pdfSubtotalForSubtitle(array $lines, int $pos): float` | Pur. Somme des `total_ht` des lignes non-marqueur situées après le sous-titre à `$pos`, jusqu'au prochain marqueur. | — |
| `Dolitab::pdfMarkerHtml(string $type, string $label, float $subtotal, string $color, string $amountFmt, bool $plain): string` | Pur. Construit la description formatée d'un marqueur : bandeau HTML coloré (niveau onglet / sous-titre), ou texte brut si `$plain`. `$amountFmt` = montant déjà formaté par l'appelant. | — |

Les helpers opèrent sur des `stdClass` façon `PropalLine` — mêmes fixtures que les
tests v1.

---

## 4. Détail du hook `beforePDFCreation`

```
public function beforePDFCreation($parameters, &$object, &$action, $hookmanager)
```

1. **Gardes** (return 0 si l'une échoue) :
   - `$object->element === 'propal'`
   - `getDolGlobalInt('DOLITAB_PDF_ENABLED')` (défaut 1)
   - `$object->lines` non vide et contient ≥ 1 marqueur `tab`
     (`Dolitab::tabList($object->lines)` non vide)

2. **Regroupement** : `$ordered = Dolitab::pdfLineOrder($object->lines)`

3. **Pour chaque ligne de `$ordered`** (l'inversion FILO n'est jamais appliquée) :
   - marqueur `tab` :
     - si `dolitab_page_break` **et** ce n'est pas la première ligne de `$ordered`
       → `$line->pagebreak = 1`
     - `$line->product_type = 9`
     - `$line->description = Dolitab::pdfMarkerHtml('tab', $label, 0, $color, '', $plain)`
   - marqueur `subtitle` :
     - `$line->product_type = 9`
     - `$sub = Dolitab::pdfSubtotalForSubtitle($ordered, $indexDeLaLigne)`
     - `$amount = price($sub, 0, $outputlangs, 1, -1, -1, $conf->currency)`
     - `$line->description = Dolitab::pdfMarkerHtml('subtitle', $label, $sub, $color, $amount, $plain)`
   - marqueur `text` : `$line->product_type = 9` (rendu pleine largeur), description
     inchangée
   - ligne normale : aucune modification

   `$label = trim($line->description)` **avant** réécriture ; `$color = dolitab_color`
   du marqueur sinon `DOLITAB_DEFAULT_COLOR` ; `$plain = getDolGlobalInt('DOLITAB_PDF_PLAIN')`.

4. `$object->lines = $ordered;`

5. `return 0;` (hook « output/replace » : 0 = on n'empêche pas le traitement standard)

**Ne jamais toucher** `$hookmanager->resArray` ni `$hookmanager->resprints` :
`pdf_InfraSPlus_D` lit `resArray['logo']`, `['adr']`, `['cgv']`… alimentés par le
propre hook `beforePDFCreation` d'InfraSPack. Notre hook et le sien coexistent
(contexte `pdfgeneration`), l'ordre d'exécution n'a pas d'importance puisqu'on ne
partage pas `resArray`.

### Format des marqueurs — `Dolitab::pdfMarkerHtml`

Rendu **HTML coloré par défaut** (hiérarchie de sections dans le PDF). `$plain = 1`
(constante `DOLITAB_PDF_PLAIN`) force un repli en texte brut, utile si le modèle du
client échappe le HTML de la description.

**HTML (défaut)** — TCPDF (`writeHTMLCell`) supporte un sous-ensemble CSS inline :

- onglet (niveau 1) :
  ```html
  <div style="background-color:#RRGGBB;color:#FFFFFF;font-weight:bold;font-size:11px;padding:2px 4px;">LABEL EN MAJUSCULES</div>
  ```
- sous-titre (niveau 2) :
  ```html
  <div style="color:#RRGGBB;font-weight:bold;font-style:italic;border-bottom:0.5px solid #RRGGBB;">Label &nbsp;—&nbsp; Sous-total : 1 234,56 €</div>
  ```
- la couleur `#RRGGBB` = `dolitab_color` du marqueur, sinon `DOLITAB_DEFAULT_COLOR`.
- le libellé est passé dans `dol_escape_htmltag()` avant insertion (le style, lui,
  est fixe).

**Texte brut (`$plain = 1`)** :
- onglet → `=====  LABEL EN MAJUSCULES  =====`
- sous-titre → `> Label     —     Sous-total : 1 234,56 €`

Le montant est formaté par l'appelant via `price()` avec les `$outputlangs` fournis
dans `$parameters` (sinon `$langs` global), puis passé au helper (`$amountFmt`).

---

## 5. Regroupement — `Dolitab::pdfLineOrder`

Entrée : `$lines` (ordre `rang`). Sortie : nouveau tableau de lignes.

Le but est uniquement de **rendre contigües** les lignes d'un même onglet : avec
l'appartenance explicite (`dolitab_fk_tab`), une ligne ajoutée à l'onglet 1 alors que
l'onglet 2 existe déjà reçoit le `rang` maximal et se retrouve physiquement après
l'onglet 2. Le PDF doit la remettre sous l'onglet 1.

Algorithme :
1. `$membership = self::resolveMembership($lines)` (réutilisé de la v1).
2. `$tabIds = array_column(self::tabList($lines), 'lineid')` — ordre des onglets, par
   `rang` de leur marqueur.
3. Pour chaque `tabId` dans l'ordre :
   - `$block` = toutes les lignes dont `membership == tabId`, **dans l'ordre `rang`
     d'origine** (aucune inversion).
   - si le marqueur d'onglet n'est pas déjà en tête du bloc, le déplacer en tête.
4. Concaténer les blocs. Les lignes sans onglet connu (`membership == 0`, cas
   improbable après v1) sont ajoutées en fin, ordre d'origine.

Aucune notion de FILO ici. L'ordre `rang` intra-onglet est fidèle à ce que l'auteur du
devis a arrangé ; le bouton FILO de l'écran n'y touche pas (spec v1 §12 inchangée).

---

## 6. Configuration

Nouvelles constantes (déclarées dans le descripteur, éditables dans `admin/setup.php`) :

| Constante             | Défaut | Rôle |
|-----------------------|--------|------|
| `DOLITAB_PDF_ENABLED` | `1`    | Active le traitement `beforePDFCreation` |
| `DOLITAB_PDF_PLAIN`   | `0`    | Force les marqueurs en texte brut au lieu des bandeaux HTML colorés (repli si le modèle du client échappe le HTML de la description) |

`module_parts['hooks']` du descripteur passe de `array('propalcard')` à
`array('propalcard', 'pdfgeneration')`. **Réactivation du module nécessaire** pour
enregistrer le nouveau contexte de hook.

---

## 7. Gestion d'erreur et robustesse

- Tout échec de garde → `return 0`, PDF généré normalement (comportement v1).
- `pdfLineOrder` défensif : si `$lines` vide ou sans onglet, retourne `$lines` tel quel.
- Le hook n'écrit rien en base : il ne mute que l'objet en mémoire, le temps de la
  génération. Les `rang`, `description`, `product_type` réels des lignes ne changent
  pas — l'écran et l'export CSV restent identiques.
- Si un autre module (soustotal) hooke aussi `beforePDFCreation` et réordonne déjà,
  le dernier hook exécuté gagne. Documenté comme limite (coexistence non optimisée,
  déjà notée en v1).
- Le passage `product_type = 9` en mémoire ne concerne que le rendu PDF de cette
  génération ; aucun impact persistant.

---

## 8. Tests

### PHPUnit (helpers purs, sans base)

Ajouts à `tests/php/DolitabTest.php` :

- `pdfLineOrder` — blocs dans l'ordre des onglets, marqueur d'onglet en tête de chaque
  bloc, lignes de contenu dans l'ordre `rang` (jamais inversé).
- `pdfLineOrder` — ligne rattachée à l'onglet 1 mais de `rang` élevé (après l'onglet 2)
  → ramenée dans le bloc de l'onglet 1.
- `pdfLineOrder` — sans onglet : retourne l'entrée inchangée.
- `pdfSubtotalForSubtitle` — somme correcte jusqu'au prochain marqueur ; 0 si le
  sous-titre est suivi d'un marqueur.
- `pdfMarkerHtml` — HTML : `<div>` avec la bonne couleur, libellé en majuscules pour un
  onglet, montant présent pour un sous-titre, libellé échappé.
- `pdfMarkerHtml` — `$plain = true` : préfixes texte attendus, pas de balise.

### Manuel (checklist README)

Sur `PR2608-0001` (≥ 2 onglets, un sous-titre, une ligne texte, `dolitab_page_break`
actif sur le 2ᵉ onglet) :

- [ ] générer le PDF → chaque onglet commence par un bandeau coloré (niveau 1)
- [ ] le sous-titre apparaît en sous-section colorée (niveau 2) avec son sous-total,
      cohérent avec l'écran
- [ ] le 2ᵉ onglet démarre sur une nouvelle page ; le 1ᵉʳ non
- [ ] la ligne texte s'affiche en pleine largeur, sans colonnes vides
- [ ] une ligne ajoutée tardivement à l'onglet 1 apparaît bien sous l'onglet 1 (pas
      après l'onglet 2)
- [ ] FILO on/off sur le devis → **aucun** changement dans le PDF
- [ ] `DOLITAB_PDF_PLAIN = 1` → marqueurs en texte brut (repli)
- [ ] `DOLITAB_PDF_ENABLED = 0` → PDF identique à l'avant-v2a
- [ ] si le HTML ressort échappé (balises visibles) → passer `DOLITAB_PDF_PLAIN = 1`
      et le noter comme limite du modèle
- [ ] désactiver dolitab → génération PDF sans erreur

---

## 9. Fichiers touchés

```
custom-modules/dolitab/
├── core/modules/modDolitab.class.php   # hooks += 'pdfgeneration' ; 2 constantes
├── class/actions_dolitab.class.php     # + beforePDFCreation()
├── class/dolitab.class.php             # + pdfLineOrder, pdfSubtotalForSubtitle, pdfMarkerHtml
├── admin/setup.php                     # + 2 cases à cocher
├── tests/php/DolitabTest.php           # + tests des helpers PDF
├── README.md                           # section PDF + checklist
└── ChangeLog.md                        # entrée 1.1.0
```

Aucun modèle PDF ajouté, aucun fichier cœur ou InfraSPack modifié.

---

## 10. Limites connues (v2a)

- Rendu limité à ce que la description de ligne permet dans `pdf_InfraSPlus_D` : bandeau
  dans la largeur de la colonne description (pas edge-to-edge), pas de fond de page par
  onglet, sous-total en texte et non en colonne. → v2b (fork) si le client l'exige.
- Le rendu HTML des bandeaux dépend de la façon dont le modèle actif rend la
  description ; repli `DOLITAB_PDF_PLAIN` prévu si le HTML est échappé.
- Coexistence avec un autre module qui réordonne dans `beforePDFCreation` : le dernier
  hook gagne.
- FILO reste sans effet sur le PDF (choix produit).
- Modèle ODT non traité.

---

## 11. Hypothèses à vérifier en implémentation

- `pdf_InfraSPlus_writelinedesc` rend-il la description en HTML (`writeHTMLCell` sans
  échappement) ou l'échappe-t-il (`dol_htmlentitiesbr`) ? → détermine si les bandeaux
  HTML fonctionnent ou s'il faut `DOLITAB_PDF_PLAIN = 1`.
- `product_type = 9` donne-t-il bien un rendu pleine largeur sans colonnes dans
  `pdf_InfraSPlus_D` ?
- Réordonner `$object->lines` dans `beforePDFCreation` ne déclenche-t-il pas un
  recalcul de totaux erroné dans ce modèle ?
- `$parameters` de `beforePDFCreation` contient-il `outputlangs` (pour `price()`) ?
- Nom exact du contexte : `pdfgeneration` (vu dans `pdf_InfraSPlus_D` ligne 321).
