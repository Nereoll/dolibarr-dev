# Module `dolitab` — v2c : sous-total de sous-titre à la carte, inline, bandeaux pleine largeur

Date : 2026-08-31
Statut : design validé (chat), en attente de relecture avant plan d'implémentation
Prédécesseur : `2026-08-31-dolitab-pdf-v2b-design.md` (v2b, mergée dans `main`, version 1.2.1)

---

## 1. Contexte et objectif

Après livraison de la v2b (sous-totaux à deux niveaux, en ligne séparée), un
second appel client a fait remonter deux demandes verbatim qui remettent en
cause le mécanisme de sous-total de **sous-titre** (le niveau **onglet** n'est
pas concerné, voir §2) :

1. *"donner la possibilité de rentrer une balise de sous total là où le
   rédacteur du devis veut, plutôt que d'avoir le sous-total s'afficher soit
   avant un nouveau sous-titre soit à la fin d'un onglet [...] donner le
   contrôle de quels articles sont comptés [...] principalement pour donner la
   possibilité de laisser des lignes orphelines à la fin et non pas que au
   début [...] cette fonctionnalité pourrait fonctionner en parallèle de : sous
   total avant le prochain sous-titre"*
2. *"plutôt que d'avoir deux balises dans le devis, mettre un background de la
   même couleur que le background du sous-total aux éléments qui sont comptés
   dans le calcul, et mettre le montant du sous-total sur la même ligne que le
   sous-titre (si ce sous-titre est un sous-titre sous-total)"*

Un troisième point, sans lien direct avec les deux premiers, a été traité
séparément et n'est pas repris ici : indépendance du PDF vis-à-vis d'InfraSPack
— brainstorming propre, à faire plus tard.

Décisions prises en brainstorming (voir aussi §2) :

- Le sous-total d'**onglet** garde le rendu v2b (ligne synthétique séparée, tout
  agrégé) — seul le sous-total de **sous-titre** change de mécanisme.
- Le contrôle "quels articles comptent" se fait par un **toggle par ligne**
  (inclus par défaut / exclu), et non par un système de bornes ou de
  rattachement à un sous-total nommé — couvre le besoin exprimé (orphelines en
  fin de section, potentiellement ailleurs) avec un mécanisme simple qui
  **coexiste** avec le découpage implicite existant (avant le sous-titre
  suivant) au lieu de le remplacer.
- Une ligne exclue sort du sous-total de son sous-titre ; le total d'onglet
  continue d'agréger **toutes** les lignes, exclues ou non (cohérent avec le
  fait que l'onglet garde le mécanisme v2b inchangé).
- Surlignage + montant inline : **à l'écran et dans le PDF**, pas seulement au
  rendu final.

### Constat technique (spike de cette session, code source d'InfraSPack inspecté directement)

| Constat | Conséquence |
|---|---|
| `pdf_InfraSPlus_writelinedesc()` déclenche un hook `pdf_writelinedesc` **pour chaque ligne** (marqueur ou non), avant d'écrire la description, avec `$pdf` (canevas TCPDF), `$posx`/`$posy`/`$w`/`$h` de la cellule description. | On peut dessiner un rectangle de fond **avant** que la description (et, plus tard dans la boucle, réf/qté/PU/total) ne soient écrits — sans forker le modèle. |
| Réf/qté/unité/PU/TVA/remise/total HT/TTC sont dessinés par des `MultiCell()` **après** l'appel à `pdf_InfraSPlus_writelinedesc()`, au même `$curY`. | Un rectangle dessiné dans le hook `pdf_writelinedesc` se retrouve **derrière** tout le reste de la ligne (bon ordre de calque), sans avoir besoin d'intercepter les colonnes numériques. |
| La largeur/les marges de la page sont accessibles nativement sur l'objet TCPDF (`$pdf->getPageWidth()`, `$pdf->getMargins()`), indépendamment des propriétés internes du modèle InfraSPack. | On peut calculer une largeur de rectangle "pleine page utile" sans dépendre d'un attribut privé du modèle — le calcul reste correct même si InfraSPack change ses marges internes. |
| Qté/PU HT/TVA/Total HT sont rendus par `MultiCell()` (texte brut), pas par `writeHTMLCell()`. | Confirme (déjà su depuis la v2a) qu'on ne peut **pas** teinter ces colonnes via du HTML inline — seul un rectangle natif dessiné derrière fonctionne, d'où l'usage du hook `pdf_writelinedesc` plutôt qu'une simple modification de `desc`. |

**Conclusion** : on reste en 100 % hook (aucun fork), en ajoutant un nouveau
hook (`pdf_writelinedesc`) à la liste déjà utilisée par dolitab
(`pdf_getlineqty`, `pdf_getlinevatrate`, etc.). Le degré de couplage à
InfraSPack ne change pas de nature : c'est un hook du même module, au même
niveau d'intégration que ceux déjà exploités depuis la v2a.

---

## 2. Périmètre

### Dans la v2c

- Nouvel extrafield `dolitab_subtotal_exclude` (booléen, `propaldet`) : exclut
  une ligne du sous-total de son sous-titre.
- Sous-titre configuré "sous-total" (`dolitab_pdf_subtotal` actif, inchangé
  depuis la v2b) : **plus de ligne synthétique séparée** — le montant s'affiche
  directement sur le bandeau du sous-titre (écran et PDF), et chaque ligne
  comptée reçoit un fond de la même teinte que ce bandeau (écran et PDF). Une
  ligne exclue n'a pas ce fond et ne compte pas dans le montant affiché.
- Nouveau toggle par ligne à l'écran ("compter dans le sous-total"), injecté
  côté client sur les lignes produit/service appartenant à un sous-titre
  "sous-total" actif.
- **Bonus inclus** (décision explicite, hors demande client initiale) : les
  bandeaux onglet/sous-titre et la ligne de sous-total d'onglet passent en
  pleine largeur dans le PDF (fond natif dessiné derrière Qté/PU HT/Total HT),
  au lieu de s'arrêter à la colonne description comme en v2b. Le fond HTML
  existant est conservé en parallèle (dégradation propre si le hook ne se
  déclenche pas), donc aucune régression si InfraSPack n'est pas actif.

### Hors périmètre v2c

- Sous-total d'**onglet** : reste une ligne synthétique séparée, inchangé
  depuis la v2b (décision explicite du brainstorming).
- Rattachement d'une ligne à un sous-total *autre* que celui de son sous-titre
  parent (groupes non contigus/nommés) — YAGNI, le besoin exprimé (orphelines)
  est couvert par un simple inclus/exclu (décision explicite du brainstorming).
- Indépendance du PDF vis-à-vis d'InfraSPack (point 4 du même appel client) —
  brainstorming séparé, à faire plus tard ; cette v2c n'augmente pas la
  dépendance à InfraSPack au-delà de ce qui existe déjà depuis la v2a.
- L'idée bonus "accolade reliant les lignes d'un sous-titre" (déjà écartée en
  v2b) — toujours hors périmètre.
- Modèle ODT — toujours hors périmètre.

---

## 3. Modèle de données

Nouvel extrafield sur `propaldet` (créé par `modDolitab::init()`, comme les
extrafields existants) :

| Extrafield | Type | Défaut | Rôle |
|---|---|---|---|
| `dolitab_subtotal_exclude` | boolean | `0` | Exclut cette ligne du sous-total de son sous-titre parent (opt-out, actif par défaut = incluse). Posé uniquement sur des lignes produit/service, jamais sur un marqueur. |

**Interprétation du défaut** : valeur absente/vide → ligne incluse (miroir exact
de `subtotalEnabled()` côté marqueur, même contrat "absent = comportement
d'avant cette fonctionnalité").

Aucun extrafield supplémentaire n'est nécessaire pour le sous-total d'onglet
(inchangé) ni pour le rattachement ligne→sous-titre (déjà résolu par
`Dolitab::resolveMembership()` + position dans le tableau, mécanisme v2a/v2b
conservé tel quel).

---

## 4. Logique pure (`class/dolitab.class.php`)

### 4.1 `Dolitab::subtotalExcluded($line)` — nouvelle

```php
public static function subtotalExcluded($line)
{
    $v = self::opt($line, 'dolitab_subtotal_exclude');
    return $v !== null && $v !== '' && (int) $v !== 0;
}
```

### 4.2 `Dolitab::buildTree()` — étendue (fonction existante, actuellement sans appelant)

Chaque groupe (bloc de lignes sous un sous-titre, y compris le groupe "avant le
premier sous-titre") gagne trois champs :

```php
$g = array(
    'subtitleLineid'  => null,   // inchangé
    'label'           => null,   // inchangé
    'color'           => '',     // nouveau : couleur du marqueur sous-titre ('' si groupe "avant 1er sous-titre")
    'subtotalEnabled' => false,  // nouveau : Dolitab::subtotalEnabled($marker) ; false si pas de sous-titre
    'lines'           => array(),
    'includedLines'   => array(),// nouveau : lignes non exclues
    'excludedLines'   => array(),// nouveau : lignes explicitement exclues
    'subtotalHT'      => 0.0,    // désormais = somme des SEULES lignes incluses
);
```

Le groupe "avant le premier sous-titre" (`subtitleLineid === null`) n'a jamais
de sous-total ni de surlignage : `subtotalEnabled` y reste `false`, ce qui
suffit à ce que les fonctions dérivées (§4.3, §4.4) l'ignorent — pas de
condition spéciale nécessaire ailleurs.

### 4.3 `Dolitab::pdfRowFillMap(array $orderedLines)` — nouvelle

Calcule, pour chaque ligne d'un tableau déjà réordonné (sortie de
`pdfLineOrder()`), la couleur de fond PDF à dessiner derrière elle — ou rien.

```
Pour chaque onglet (buildTree()) :
  - sous-titre marqueur, si sa propre couleur est valide :
      fill[subtitleLineid] = couleur du marqueur (brute — même teinte que son bandeau)
  - pour chaque groupe où subtotalEnabled === true :
      pour chaque ligne de includedLines :
        fill[lineid] = lighten(couleur du groupe, 0.55)   // meme teinte que l'ancien fond de ligne de sous-total v2b
  - PAS de fill pour les marqueurs 'tab' (rendu "sobre" v2b conservé tel quel :
    texte souligné, sans bandeau — le bonus pleine largeur ne s'applique qu'à
    ce qui a DEJA un fond aujourd'hui)
  - PAS de fill pour excludedLines ni pour les groupes où subtotalEnabled est
    faux (absence de la ligne dans la map = rendu par defaut, aucun cas special
    a coder pour l'exclusion : elle se traduit simplement par une non-inclusion)
Retour : array<int lineid, string '#RRGGBB'>
```

**Point d'ordre important** : `pdfRowFillMap()` doit être appelée **avant**
`pdfInsertTabSubtotalRows()` (§4.6), jamais après. La ligne de sous-total
d'onglet que celle-ci insère est un **clone** du marqueur `tab` — elle porte
donc le **même `id`** que lui (comportement v2b déjà existant, inchangé). Si
`pdfRowFillMap()` tournait sur un tableau qui contient déjà cette ligne
synthétique, `buildTree()` la détecterait comme un second marqueur `tab` (même
type d'extrafield que l'original) et couperait le bloc de l'onglet en deux à
tort. Appelée avant l'insertion, cette ambiguïté n'existe pas : chaque `id`
n'apparaît qu'une fois. La ligne de sous-total d'onglet reçoit directement son
propre `dolitabPdfFillColor` (couleur brute du marqueur d'onglet, même teinte
que son bandeau `pdfTabSubtotalRowHtml()`) au moment de sa création, à
l'intérieur même de `pdfInsertTabSubtotalRows()` — jamais retrouvée après coup
par une recherche sur `id`, précisément à cause de ce partage d'`id`.

### 4.4 `Dolitab::screenSubtotalMembers(array $lines)` — nouvelle

Vue "écran" de la même information que §4.3, pour les lignes produit/service
uniquement (pas les marqueurs, déjà stylés par ailleurs à l'écran) :

```php
/**
 * @return array<int lineid, array{included: bool, color: string}>
 *   present seulement pour les lignes appartenant a un groupe subtotalEnabled.
 */
public static function screenSubtotalMembers(array $lines)
{
    $tree = self::buildTree($lines);
    $out = array();
    foreach ($tree['tabs'] as $tab) {
        foreach ($tab['groups'] as $g) {
            if (empty($g['subtotalEnabled'])) {
                continue;
            }
            $tint = self::lighten($g['color'], 0.55);
            foreach ($g['includedLines'] as $l) {
                $out[(int) $l->id] = array('included' => true, 'color' => $tint);
            }
            foreach ($g['excludedLines'] as $l) {
                $out[(int) $l->id] = array('included' => false, 'color' => $tint);
            }
        }
    }
    return $out;
}
```

`lighten()` est déjà `private` — passe en visibilité utilisée seulement en
interne à la classe (aucun changement de visibilité nécessaire, les deux
nouvelles méthodes sont dans la même classe).

### 4.5 `Dolitab::pdfMarkerHtml()` — révisée (montant inline pour le sous-titre)

Nouveau paramètre optionnel `$amountFmt` (chaîne déjà formatée par l'appelant,
ou `null`) :

```php
public static function pdfMarkerHtml($type, $label, $color, $plain, $amountFmt = null)
{
    // ... type === TYPE_TAB inchangé, $amountFmt ignoré (l'onglet ne l'utilise jamais) ...

    // subtitle :
    $text = trim((string) $label);
    if ($amountFmt !== null && $amountFmt !== '') {
        $text .= ' — '.$amountFmt;
    }
    if ($plain) {
        return '> '.$text;
    }
    $onColor = self::readableTextColor($color);
    return '<div style="background-color:'.$color.';color:'.$onColor.';font-weight:bold;font-style:italic;padding:2px 4px;">'
        .self::escape($text).'</div>';
}
```

`$amountFmt` est calculé par l'appelant (`ActionsDolitab`, qui a accès à
`price()`/`$outputlangs`, contrairement à `Dolitab` qui reste sans dépendance
Dolibarr) à partir de `Dolitab::screenSubtotalMembers()`/`buildTree()` — jamais
recalculé dans `Dolitab` lui-même en devise/locale.

### 4.6 `Dolitab::pdfInsertTabSubtotalRows()` — renommée et réduite (ex-`pdfInsertSubtotalRows`)

Reprend l'algorithme v2b (§4.3 de la spec v2b) **en retirant entièrement
l'étape "sous-titre"** : seule la ligne de sous-total d'onglet subsiste. Le
montant qu'elle agrège reste `subtotalHT($lines, $tabStart+1, $tabEnd)` — donc
**toutes** les lignes du bloc, exclues ou non (cf. §1 : l'onglet ignore
`dolitab_subtotal_exclude`, décision explicite).

`Dolitab::pdfSubtotalRowHtml($level, ...)` perd son paramètre `$level` (plus
appelée qu'avec `'tab'`) — renommée `Dolitab::pdfTabSubtotalRowHtml($label,
$color, $plain)`, branche `'subtitle'` supprimée (code mort après ce
changement).

Chaque ligne synthétique créée reçoit directement `$row->dolitabPdfFillColor =
$color` (couleur brute du marqueur d'onglet source) au moment de sa
construction — jamais via une recherche a posteriori sur `->id`, qui serait
ambiguë puisque le clone partage l'`id` de son marqueur d'onglet (cf. §4.3).

---

## 5. PDF — orchestration (`class/actions_dolitab.class.php`)

### 5.1 `beforePDFCreation()` — étapes ajoutées

```
$ordered = Dolitab::pdfLineOrder($object->lines);
foreach ($ordered as $k => $l) { $ordered[$k] = clone $l; }

// Etape 1 : calculs a partir des donnees BRUTES (couleurs, libelles, total_ht
// pas encore mutes) -- avant toute reecriture de description et avant toute
// insertion de ligne synthetique (cf. §4.3 sur l'ambiguite d'id).
$amountsBySubtitle = /* lineid sous-titre => montant formate via price(), seulement si subtotalEnabled */;
$fillMap           = Dolitab::pdfRowFillMap($ordered);   // lineid => '#RRGGBB', marqueurs subtitle + lignes membres incluses

foreach ($ordered as $l) {
    if (isset($fillMap[$l->id])) { $l->dolitabPdfFillColor = $fillMap[$l->id]; }
}

// Etape 2 : insertion des lignes de sous-total d'onglet -- ENCORE avant la
// reecriture des descriptions de marqueurs (meme contrainte qu'en v2b : cette
// etape lit Dolitab::label() sur le marqueur d'onglet, qui doit encore porter
// son libelle brut, pas le HTML de son bandeau). Chaque ligne synthetique
// recoit son propre dolitabPdfFillColor directement a sa creation (§4.6),
// jamais par une recherche sur id apres coup (id partage avec le marqueur
// d'onglet source).
$ordered = Dolitab::pdfInsertTabSubtotalRows($ordered, $plain);
$n = count($ordered);

// Etape 3 : boucle existante (pagebreak, product_type=9, pdfMarkerHtml) --
// SAUTE les lignes synthetiques (deja entierement mises en forme a l'etape 2,
// meme garde `dolitabSyntheticSubtotal` qu'en v2b) ; pour un marqueur
// subtitle, passe $amountsBySubtitle[$line->id] ?? null en 5e argument.
for ($i = 0; $i < $n; $i++) {
    $line = $ordered[$i];
    if (!empty($line->dolitabSyntheticSubtotal)) {
        continue;
    }
    // ... reste de la boucle v2b inchange (product_type=9, pagebreak, pdfMarkerHtml) ...
}

$object->lines = $ordered;
```

**Point d'ordre corrigé** : l'étape 2 (insertion) doit précéder l'étape 3
(réécriture des descriptions), pas l'inverse — une première version de ce
paragraphe inversait les deux, ce qui aurait réintroduit exactement le bug
d'échappement HTML déjà corrigé en v2b (`Dolitab::label()` lisant une
description déjà transformée en bandeau). Ceci ne change **aucune** décision
de conception validée précédemment : c'est une correction d'ordre
d'implémentation interne, détectée en écrivant le plan à partir de cette spec.

### 5.2 Nouveau hook `ActionsDolitab::pdf_writelinedesc()`

```php
public function pdf_writelinedesc($parameters, &$object, &$action, $hookmanager)
{
    $i = isset($parameters['i']) ? (int) $parameters['i'] : -1;
    if ($i < 0 || empty($object->lines[$i])) {
        return 0;
    }
    $line = $object->lines[$i];
    if (empty($line->dolitabPdfFillColor) || !Dolitab::isValidHexColor($line->dolitabPdfFillColor)) {
        return 0; // pas de fill pour cette ligne : rendu par defaut inchange
    }
    $pdf = isset($parameters['pdf']) ? $parameters['pdf'] : null;
    if (!is_object($pdf)) {
        return 0;
    }
    $margins = $pdf->getMargins();
    $x = $margins['left'];
    $w = $pdf->getPageWidth() - $margins['left'] - $margins['right'];
    $y = isset($parameters['posy']) ? $parameters['posy'] : 0;
    $h = isset($parameters['h']) ? $parameters['h'] : 0;
    list($r, $g, $b) = Dolitab::hexToRgb($line->dolitabPdfFillColor);
    $pdf->RoundedRect($x, $y, $w, $h, 0.001, '1111', 'F', array(), array($r, $g, $b));
    // $reshook reste 0 : le texte de la ligne est ecrit normalement par-dessus, juste apres.
    return 0;
}
```

`Dolitab::hexToRgb()` : petite fonction pure ajoutée (`#RRGGBB` → `[r,g,b]`
entiers), utilisée uniquement ici (TCPDF attend un tableau RGB, pas une chaîne
hexa).

**Pourquoi `$reshook` reste `0`** : contrairement aux hooks
`pdf_getlineqty`/etc. (où on *remplace* la valeur), ici on ne fait
qu'**ajouter** un dessin avant le texte — le texte lui-même (description ou
bandeau déjà réécrit en HTML) doit continuer à s'afficher normalement par le
code par défaut du modèle, juste par-dessus notre rectangle.

Aucun changement aux hooks `pdf_getlineqty`/`pdf_getlinevatrate`/etc. (v2b) —
ils continuent de blanchir Qté/PU HT/TVA pour les marqueurs et la ligne de
sous-total d'onglet exactement comme avant ; le nouveau hook ne fait que du
dessin, jamais de la donnée.

---

## 6. Écran (édition du devis)

### 6.1 Montant inline sur le bandeau de sous-titre

`ActionsDolitab::printObjectLine()` (rendu des marqueurs, inchangé dans sa
structure) calcule le montant du sous-titre de la même façon que côté PDF
(`Dolitab::buildTree()` + `price()`) et l'injecte dans
`dolitab_marker.tpl.php`, à côté du libellé — seulement si
`Dolitab::subtotalEnabled($line)` est vrai. Pas de nouvelle icône : le toggle
`dolitab_setsubtotal` existant (v2b) commande déjà l'affichage ou non.

### 6.2 Surlignage + toggle sur les lignes produit/service

Les lignes produit/service sont rendues par le template natif Dolibarr — non
touché. `dolitab.js` fait le travail après coup, comme pour la barre d'onglets :

- `DOLITAB_CONFIG.subtotalMembers` (nouveau, calqué sur `membership`) :
  `{lineid: {included: bool, color: '#RRGGBB'}}`, présent seulement pour les
  lignes appartenant à un sous-titre "sous-total" actif (sortie de
  `Dolitab::screenSubtotalMembers()`, couleurs déjà éclaircies côté PHP — pas
  de calcul de teinte dupliqué en JS).
- Au chargement, pour chaque ligne dont l'id est une clé de
  `subtotalMembers` : poser `style.setProperty('--dolitab-subtotal-bg', color)`
  et la classe `dolitab-subtotal-member` (+ `.included` si `included`), puis
  injecter un petit bouton toggle (même style que les icônes de marqueur).
- CSS : `.dolitab-subtotal-member.included { background: var(--dolitab-subtotal-bg); }`
  (pas de fond si non incluse — seul le bouton apparaît).
- Clic sur le toggle → `postAction({action: 'dolitab_setlineexclude', lineid, value})`
  (0/1, calque exact du pattern `dolitab_setsubtotal`/`dolitab_setpagebreak` :
  aller-retour serveur, pas d'AJAX, cohérent avec le reste du module).
- Nouvelle action `doActions` : `dolitab_setlineexclude` — pose l'extrafield
  `dolitab_subtotal_exclude` sur la ligne ciblée (garde : la ligne ne doit
  **pas** être un marqueur — `!Dolitab::isMarker($line)`, contrairement aux
  actions existantes qui gardent l'inverse).

Point d'injection exact du bouton dans le DOM de la ligne (quelle cellule
cibler) : **hypothèse à vérifier en implémentation**, voir §11.

---

## 7. Tests

### PHPUnit (helpers purs, sans base)

Ajouts/modifications à `tests/php/DolitabTest.php` :

- `subtotalExcluded()` : absent/vide → `false` ; `1`/`0` explicites.
- `buildTree()` : un groupe avec une ligne exclue → `includedLines`/
  `excludedLines` correctement répartis, `subtotalHT` n'agrège que les
  incluses ; groupe "avant 1er sous-titre" → `subtotalEnabled === false`,
  `color === ''`.
- `pdfRowFillMap()` : sous-titre actif avec 2 lignes dont 1 exclue → fill sur
  le marqueur + la ligne incluse seulement ; sous-titre désactivé → aucun fill
  sur ses lignes (mais le marqueur lui-même garde son fill, bandeau visible
  même sans sous-total) ; marqueur `tab` jamais dans la map.
- `pdfMarkerHtml('subtitle', ..., $amountFmt)` : suffixe `" — ".$amountFmt`
  présent en HTML et en `$plain` ; `$amountFmt = null` → comportement v2b
  inchangé (pas de suffixe).
- `pdfInsertTabSubtotalRows()` (ex `pdfInsertSubtotalRows`) : reprendre les cas
  v2b déjà couverts en retirant toute assertion sur une ligne de sous-total de
  sous-titre (elle n'est plus produite) ; ajouter un cas où une ligne du bloc
  est exclue → le total d'onglet l'agrège quand même (contrairement au
  sous-total de sous-titre, qui ne l'aurait pas comptée).
- `screenSubtotalMembers()` : structure de sortie, lignes hors de tout
  sous-titre absentes de la map.
- `hexToRgb()` : conversion correcte, casse insensible.

Tests existants à réviser (suppression du comportement qu'ils vérifiaient) :
`testPdfInsertSubtotalRowsBothLevels`, `...SubtitleDisabledStillAggregatesInTab`,
`...MultipleSubtitlesTabLast` — la partie "ligne de sous-total de sous-titre"
de leurs assertions disparaît ; la partie "ligne de sous-total d'onglet" doit
rester vraie sous le nouveau nom de fonction.

### Vitest (JS)

- `screenSubtotalMembers`-driven rendering : un fixture avec un sous-titre
  "sous-total" contenant 2 lignes (1 exclue) → la ligne incluse porte
  `--dolitab-subtotal-bg` + classe `.included`, l'exclue porte le bouton mais
  pas la classe.
- Clic sur le toggle → poste `dolitab_setlineexclude` avec le bon `lineid` et
  la valeur inverse de l'état courant (même pattern que le test existant pour
  `dolitab_setsubtotal`).

### Manuel (checklist README, complète celle de v2b)

Sur un devis avec un onglet, un sous-titre "sous-total" contenant ≥ 3 lignes :

- [ ] le bandeau du sous-titre affiche son montant, à l'écran et dans le PDF
- [ ] plus de ligne "Sous-total <sous-titre>" séparée dans le PDF (uniquement
      celle de l'onglet, en fin de section, comme avant)
- [ ] les lignes du sous-titre ont un fond teinté (même couleur que le
      bandeau, plus clair), à l'écran ET dans le PDF, colonnes Qté/PU HT/Total
      HT comprises
- [ ] exclure une ligne (toggle) → elle perd son fond, le montant du bandeau se
      recalcule (après rechargement), le total de l'onglet reste inchangé
      (agrège toujours tout)
- [ ] désactiver le sous-total du sous-titre (`dolitab_setsubtotal` existant)
      → montant et fonds disparaissent, sur toutes ses lignes
- [ ] bandeaux onglet/sous-titre et ligne de sous-total d'onglet en pleine
      largeur dans le PDF (jusqu'au bord de la colonne Total HT)
- [ ] `DOLITAB_PDF_PLAIN = 1` → pas de fond ni de bandeau natif (texte brut
      uniquement, comportement inchangé)
- [ ] Total HT / TVA / TTC du pied de page inchangés
- [ ] mise à jour du module sur un devis existant (pré-v2c) → ses sous-titres
      "sous-total" perdent leur ligne séparée au profit du montant inline dès
      la prochaine génération de PDF (changement visuel assumé, à vérifier)

---

## 8. Fichiers touchés

```
custom-modules/dolitab/
├── core/modules/modDolitab.class.php   # + extrafield dolitab_subtotal_exclude, version -> 1.3.0
├── class/dolitab.class.php             # + subtotalExcluded(), buildTree() etendue, + pdfRowFillMap(),
│                                        #   + screenSubtotalMembers(), pdfMarkerHtml() + $amountFmt,
│                                        #   pdfInsertSubtotalRows -> pdfInsertTabSubtotalRows (tab seulement),
│                                        #   pdfSubtotalRowHtml -> pdfTabSubtotalRowHtml (branche subtitle retiree),
│                                        #   + hexToRgb()
├── class/actions_dolitab.class.php     # beforePDFCreation() etendu (montant inline + fill map),
│                                        #   + hook pdf_writelinedesc(), printObjectLine() (montant inline sous-titre),
│                                        #   + action dolitab_setlineexclude
├── core/tpl/dolitab_marker.tpl.php     # affichage du montant inline sur le bandeau sous-titre
├── js/dolitab.js                       # + injection toggle/surlignage sur les lignes produit, + subtotalMembers
├── css/dolitab.css                     # + .dolitab-subtotal-member(.included)
├── langs/fr_FR/dolitab.lang            # + libelle toggle "compter dans le sous-total" + langs/en_US/
├── tests/php/DolitabTest.php           # cf. §7
├── tests/js/dolitab.test.js            # cf. §7
├── README.md                           # section v2c + checklist mise a jour + limite "point d'injection ecran"
└── ChangeLog.md                        # entree 1.3.0
```

Aucun fichier `infraspackplus` ni `soustotal` modifié. Aucun fichier cœur
Dolibarr modifié. Aucun nouveau modèle PDF.

---

## 9. Gestion d'erreur et robustesse

- `pdf_writelinedesc` défensif : ligne sans `dolitabPdfFillColor`, `$pdf`
  absent du contexte de hook, ou couleur invalide → `return 0` immédiat, aucun
  dessin, rendu par défaut du modèle inchangé.
- Si un autre module (ou une version future d'InfraSPack) déclenche aussi
  `pdf_writelinedesc` et pose déjà `$hookmanager->resPrint`/`$reshook` non
  vide, notre hook n'écrase rien côté texte (il ne touche que `$pdf`
  directement, jamais `$hookmanager->resPrint`) — même prudence que les hooks
  `pdf_getline*` existants.
- `dolitab_setlineexclude` : même garde que les actions existantes
  (`$user->hasRight('propal','creer')`, devis à l'état brouillon), plus une
  garde spécifique — refuse silencieusement (retourne sans effet) si la ligne
  ciblée est un marqueur (`Dolitab::isMarker($line)`), pour ne jamais pouvoir
  exclure un onglet/sous-titre lui-même.
- Le calcul du montant inline (`buildTree()` + `price()`) tolère un sous-titre
  sans contenu (montant à 0, affiché tel quel) — même comportement assumé
  qu'en v2b pour la ligne de sous-total séparée.
- Le fond natif dessiné par `pdf_writelinedesc` ne modifie jamais
  `$object->lines` ni aucune donnée persistée — pur effet visuel côté PDF,
  comme le fond HTML existant.

---

## 10. Limites connues (v2c)

- Le sous-total d'onglet ignore toujours `dolitab_subtotal_exclude` (décision
  explicite : reste un agrégat total du bloc, comme en v2b).
- Pas de rattachement à un sous-total autre que celui du sous-titre parent
  (groupes non contigus) — YAGNI, non couvert.
- Le point d'injection DOM exact du toggle sur une ligne produit à l'écran
  dépend du gabarit HTML natif Dolibarr d'une ligne de propale — non vérifié
  en environnement réel dans cette session (voir §11), à confirmer/ajuster en
  implémentation.
- Le fond pleine largeur PDF dépend du hook InfraSPack `pdf_writelinedesc` :
  sans InfraSPack actif (ou avec un futur modèle PDF natif, cf. le
  brainstorming séparé sur l'indépendance PDF), seul le fond HTML existant
  (limité à la colonne description) s'applique — dégradation propre, pas une
  panne.
- Coexistence avec le module tiers `soustotal` (qui a son propre mécanisme de
  fond sur `product_type == 9` dans `pdf_InfraSPlus_writelinedesc()`, gardé
  par `MAIN_MODULE_SUBTOTAL`) toujours non optimisée (limite déjà documentée
  en v2b) — un rectangle dolitab et un fond `soustotal` actifs simultanément
  sur la même ligne n'ont pas été testés ensemble.

---

## 11. Hypothèses à vérifier en implémentation

1. **Point d'injection du toggle par ligne** (§6.2) : le gabarit HTML réel
   d'une ligne de propale (`<tr id="row-N">...</tr>`) doit être inspecté en
   environnement Docker pour choisir une cellule d'accueil stable (ne pas
   casser la mise en page, ne pas entrer en collision avec une autre extension
   qui y injecterait déjà quelque chose).
2. **`$pdf->getMargins()` au moment de `pdf_writelinedesc`** : le modèle
   manipule `setTopMargin()`/`setPageOrientation()` autour de la boucle de
   lignes (marges haut/bas), mais ne semble pas toucher aux marges
   gauche/droite d'après la lecture du code — à confirmer par un rendu réel
   (une valeur inattendue décalerait le rectangle horizontalement).
3. **Alignement vertical exact du rectangle avec le texte** : `$h` transmis au
   hook (= `$this->heightline`, calculé par une passe de mesure avant
   l'écriture réelle) doit correspondre à la hauteur finale réellement occupée
   par la ligne, y compris sur les lignes multi-lignes (description longue) —
   à vérifier visuellement sur un devis avec des descriptions de longueurs
   variées.
4. **Format du montant inline** (`price()` avec quels paramètres exactement,
   devise/multidevise) : à aligner sur ce que `pdf_InfraSPlus_getlinetotalexcltax()`
   utilise déjà pour la colonne Total HT, afin que le montant inline et un
   éventuel export CSV/total affichent le même formatage.
