# Dolitab — support des commandes (chantier 1/3)

**Statut :** design validé, 2026-09-03.

## Contexte

Deuxième des trois chantiers décidés par l'utilisateur pour étendre
dolitab de `propal` (devis) à `commande` : 0-refactor en traits PHP
(terminé, module en 1.3.6), **1-ce chantier**, 2-vérifier/sécuriser la
conversion native devis→commande (pas encore brainstormé).

Objectif énoncé par l'utilisateur : « ne recrée rien qui n'a pas besoin
d'être recréé, l'objectif est d'avoir un rendu au niveau de la commande,
le plus ressemblant, dans la visualisation et au niveau du PDF, aux
propals possible. » Parité maximale écran + PDF, en réutilisant
l'existant (déjà généralisé par le refactor en traits du chantier 0)
plutôt qu'en dupliquant du code.

## Investigation (déjà menée, résumé des conclusions)

- `class/dolitab.class.php` (logique pure) et `core/tpl/dolitab_marker.tpl.php`
  sont déjà 100 % génériques — aucun changement.
- Hook natif `ordercard` (symétrique de `propalcard`) : `commande/card.php`
  déclenche les mêmes hooks (`printObjectLine`, `formAddObjectLine`,
  `doActions`) de la même façon que `comm/propal/card.php`.
- Les hooks PDF (`beforePDFCreation`, `afterPDFCreation`,
  `pdf_writelinedesc`, `pdf_getlineqty`...) tournent déjà sous le contexte
  partagé `pdfgeneration`, déjà déclaré dans `modDolitab.class.php`. Ajouter
  `ordercard` aux hooks déclarés suffit à faire instancier `ActionsDolitab`
  sur les pages commande — ce qui active aussi les hooks PDF pour ces
  mêmes requêtes.
- Les modèles PDF InfraSPack pour les commandes
  (`core/modules/commande/doc/pdf_InfraSPlus_C.modules.php` et variantes)
  appellent la **même fonction partagée** `pdf_InfraSPlus_writelinedesc()`
  que le modèle devis — celle qui déclenche le hook `pdf_writelinedesc` de
  dolitab (le bandeau pleine largeur). **Conséquence : le rendu PDF déjà
  construit pour les devis fonctionnera à l'identique pour les commandes,
  sans aucun changement côté InfraSPack.**
- `llx_commandedet_extrafields` existe nativement, même mécanisme
  `ExtraFields::addExtraField(..., 'commandedet', ...)` que pour
  `propaldet`.
- `Commande::STATUS_DRAFT` = 0, identique à `Propal::STATUS_DRAFT` — les
  vérifications `$object->statut == 0` fonctionnent déjà pour les deux
  types sans changement.
- `Propal::addline()` et `Commande::addline()` ont un ordre positionnel
  différent, mais **partagent les mêmes noms de paramètres** pour tout ce
  dont dolitab a besoin. En PHP 8 (runtime confirmé 8.2.33), un appel avec
  arguments **nommés** fonctionne identiquement pour les deux types, sans
  branchement — et permet de passer les extrafields directement (voir
  conception ci-dessous).
- `Commande::deleteLine($user, $lineid, $id)` a un premier paramètre
  `$user` que `Propal::deleteLine($lineid, $id)` n'a pas — les noms ne se
  recouvrent pas assez pour l'astuce des arguments nommés ; ce cas garde
  un branchement explicite par type.
- `$this->depends` dans `modDolitab.class.php` active **automatiquement**
  (sémantique ET) chaque module listé dès que dolitab est activé
  (`core/lib/admin.lib.php`). Y ajouter `modCommande` activerait donc
  silencieusement le module Commande sur tout site propal-only qui
  réactive dolitab. **`depends` reste inchangé** (`array('modPropale')`
  seul) — le support commande est actif seulement si le client a déjà
  activé le module Commande par ailleurs (Dolibarr bloque nativement
  l'accès à `commande/card.php` sinon, aucune vérification supplémentaire
  nécessaire côté dolitab).
- `js/dolitab.js` : aucune vraie dépendance à `propal`, mais
  `activeTabStorageKey()`/`filoStorageKey()` construisent une clé
  `localStorage` du type `dolitab:propal:<id>` en utilisant uniquement
  l'id numérique — **collision possible** entre un devis et une commande
  partageant le même id (séquences distinctes). À corriger.

## Inventaire exact des points à généraliser (post-refactor chantier 0)

| Fichier | Ligne(s) | Contenu actuel |
|---|---|---|
| `class/traits/actions_dolitab_assets.trait.php` | 50, 70 | `$GLOBALS['object']->element === 'propal'` (positif) |
| `class/traits/actions_dolitab_pdf.trait.php` | 47 | `$object->element !== 'propal'` (négatif, `beforePDFCreation`) |
| `class/traits/actions_dolitab_pdf.trait.php` | 176, 178 | `=== 'propal'` (positif ×2, `afterPDFCreation`) |
| `class/traits/actions_dolitab_render.trait.php` | 38 | `!== 'propal'` (négatif, `printObjectLine`) |
| `class/traits/actions_dolitab_render.trait.php` | 64 | `hasRight('propal', 'creer')` |
| `class/traits/actions_dolitab_actions.trait.php` | 38, 304 | `!== 'propal'` (négatif ×2, `doActions`/`formConfirm`) |
| `class/traits/actions_dolitab_actions.trait.php` | 49 | `hasRight('propal', 'creer')` |
| `class/traits/actions_dolitab_actions.trait.php` | 111, 204, 226, 227 | `UPDATE ... propaldet ...` (4 requêtes SQL brutes) |
| `class/traits/actions_dolitab_lineops.trait.php` | 72, 192 | `new PropaleLigne($this->db)` (`createMarker`, `setExtraField`) |
| `class/traits/actions_dolitab_lineops.trait.php` | 156, 176, 177 | `SELECT`/`DELETE ... propaldet ...` (3 requêtes SQL brutes) |
| `core/modules/modDolitab.class.php` | hooks, extrafields | `module_parts['hooks']`, 7 `addExtraField(..., 'propaldet', ...)` |
| `js/dolitab.js` | `activeTabStorageKey`/`filoStorageKey` | clé localStorage sans discriminant de type |

## Conception détaillée

### Helpers de dispatch (sur `ActionsDolitab`, pas un nouveau trait)

Petits utilitaires transverses, utilisés par tous les traits existants —
placés directement sur la classe fine `ActionsDolitab`
(`class/actions_dolitab.class.php`), dans le même esprit que
`$justCreatedMarker`/`__construct` déjà présents là : ce ne sont pas un
« concern » au sens des traits existants (Pdf/Actions/Render/...), mais de
l'infrastructure partagée par tous.

```php
/** Types d'objet supportés par dolitab. */
const SUPPORTED_ELEMENTS = array('propal', 'commande');

/** @param CommonObject $object @return bool */
private function isSupportedElement($object)
{
    return is_object($object) && isset($object->element)
        && in_array($object->element, self::SUPPORTED_ELEMENTS, true);
}

/** @param CommonObject $object @return string module de droits Dolibarr ('propal'|'commande') */
private function rightsModule($object)
{
    return $object->element === 'commande' ? 'commande' : 'propal';
}

/** @param CommonObject $object @return string nom de table des lignes ('propaldet'|'commandedet') */
private function lineTable($object)
{
    return $object->element === 'commande' ? 'commandedet' : 'propaldet';
}

/**
 * Instancie l'objet-ligne natif adapté au type de $object, requis pour
 * lire/ecrire un extrafield sur une ligne EXISTANTE (setExtraField()) --
 * PropaleLigne::addline() n'est PAS concerne, voir createMarker().
 * @param CommonObject $object
 * @return PropaleLigne|OrderLine
 */
private function lineObject($object)
{
    if ($object->element === 'commande') {
        require_once DOL_DOCUMENT_ROOT.'/commande/class/orderline.class.php';
        return new OrderLine($this->db);
    }
    require_once DOL_DOCUMENT_ROOT.'/comm/propal/class/propal.class.php';
    return new PropaleLigne($this->db);
}
```

Les 10 vérifications de type d'objet (`=== 'propal'` / `!== 'propal'`)
deviennent des appels à `self::isSupportedElement($object)` (inversé selon
le sens d'origine — positif ou négatif). Les 2 `hasRight('propal', 'creer')`
deviennent `hasRight($this->rightsModule($object), 'creer')`. Les 6
requêtes SQL brutes utilisent `$this->lineTable($object)` au lieu de
`'propaldet'` en dur.

### `createMarker()` simplifié (argument nommé, un seul appel)

Remplace l'actuel `$object->addline(...)` positionnel (sans extrafields)
suivi d'un `require_once`+`new PropaleLigne`+`fetch`+`set`+`insertExtraFields()`
séparé, par un unique appel avec arguments nommés — fonctionne
identiquement pour `Propal` et `Commande` car les deux classes utilisent
les mêmes noms pour tous les paramètres dont dolitab a besoin :

```php
$arrayOptions = array('options_dolitab_type' => $type);
if ($type === Dolitab::TYPE_TAB) {
    $arrayOptions['options_dolitab_color'] = getDolGlobalString('DOLITAB_DEFAULT_COLOR', '#A9C9E3');
    $arrayOptions['options_dolitab_page_break'] = getDolGlobalInt('DOLITAB_PAGEBREAK_DEFAULT', 1) ? 1 : 0;
    $arrayOptions['options_dolitab_pdf_subtotal'] = 1;
} else {
    if ($type === Dolitab::TYPE_SUBTITLE) {
        $arrayOptions['options_dolitab_pdf_subtotal'] = 1;
    }
    if ($fkTab > 0) {
        $arrayOptions['options_dolitab_fk_tab'] = (int) $fkTab;
    }
}

$res = $object->addline(
    desc: $label,
    pu_ht: 0,
    qty: 1,
    txtva: 0,
    fk_product: 0,
    price_base_type: 'HT',
    type: 0,
    rang: -1,
    array_options: $arrayOptions
);
```

Ceci **supprime** le besoin de `require_once`/`PropaleLigne` dans
`createMarker()` — moins de code qu'aujourd'hui, un seul chemin pour les
deux types.

### `deleteLine()` : branchement explicite (pas d'unification possible)

`Commande::deleteLine($user, $lineid, $id)` n'a pas d'équivalent chez
`Propal::deleteLine($lineid, $id)` — noms non partagés, arguments nommés
inapplicables ici :

```php
private function deleteLine(&$object, $lineid)
{
    global $user;
    if ($object->element === 'commande' && method_exists($object, 'deleteLine')) {
        $object->deleteLine($user, (int) $lineid);
    } elseif (method_exists($object, 'deleteLine')) {
        $object->deleteLine((int) $lineid);
    } elseif (method_exists($object, 'deleteline')) {
        $object->deleteline((int) $lineid, $user);
    } else {
        $this->db->query('DELETE FROM '.MAIN_DB_PREFIX.$this->lineTable($object).' WHERE rowid='.((int) $lineid));
        $this->db->query('DELETE FROM '.MAIN_DB_PREFIX.$this->lineTable($object).'_extrafields WHERE fk_object='.((int) $lineid));
    }
}
```

### `setExtraField()` : dispatch via `lineObject()`

```php
private function setExtraField($object, $lineid, $key, $value)
{
    $pline = $this->lineObject($object);
    if ($pline->fetch((int) $lineid) > 0) {
        $pline->array_options['options_'.$key] = $value;
        $pline->insertExtraFields();
    }
}
```

(Changement de signature : `setExtraField()` doit désormais recevoir
`$object` pour savoir quelle classe de ligne instancier — tous ses
appelants actuels ont déjà `$object` en portée.)

### `modDolitab.class.php`

- `module_parts['hooks']` : `array('propalcard', 'ordercard', 'pdfgeneration')`.
- `depends` : **inchangé**, `array('modPropale')`.
- 7 nouveaux `addExtraField(..., 'commandedet', ...)`, mêmes noms/paramètres
  que les 7 existants sur `propaldet` (`dolitab_type`, `dolitab_color`,
  `dolitab_collapsed`, `dolitab_page_break`, `dolitab_fk_tab`,
  `dolitab_pdf_subtotal`, `dolitab_subtotal_exclude` —
  `core/modules/modDolitab.class.php:145-152`).
- Bump de version.

### JS : éviter la collision de clé localStorage

`ActionsDolitabAssets::addHtmlHeader()` ajoute `'element' => $object->element`
(ou `'propal'` par défaut si `$object` absent) au `$cfg` transmis au JS.
Dans `js/dolitab.js`, `activeTabStorageKey()`/`filoStorageKey()`
incorporent `CFG.element` dans la clé :

```js
function activeTabStorageKey(id) {
  return "dolitab:" + (CFG.element || "propal") + ":" + id;
}
function filoStorageKey(id) {
  return "dolitab:filo:" + (CFG.element || "propal") + ":" + id;
}
```

Changement mineur et rétrocompatible en pratique : un devis déjà ouvert
par un rédacteur perd son onglet actif mémorisé une seule fois (préférence
d'affichage pure, aucune donnée métier) — cohérent avec la nature déjà
« best effort » de ce cache (voir `README.md`, FILO/onglet actif déjà
documentés comme réglages d'affichage purs).

## Tests

- **PHPUnit** : `class/dolitab.class.php` ne change pas → aucun nouveau
  test sur ce fichier. Les nouveaux helpers de dispatch vivent sur
  `ActionsDolitab` (hooks I/O, jamais couvert par PHPUnit dans ce module —
  cohérent avec le découpage établi).
- **Vitest** : `activeTabStorageKey`/`filoStorageKey` sont des fonctions
  pures déjà testées (`tests/js/dolitab.test.js`) — les tests existants
  qui appellent `Dolitab.activeTabStorageKey(7)`/`filoStorageKey(7)`
  doivent être mis à jour pour la nouvelle signature (ou un paramètre
  `element` par défaut ajouté côté test), plus un nouveau test confirmant
  que deux éléments différents avec le même id produisent des clés
  différentes.
- **Vérification manuelle Docker** (obligatoire, aucun test automatisé ne
  couvre le rendu réel Dolibarr/PDF) : sur une commande brouillon avec le
  module Commande actif — ajouter un onglet/sous-titre/texte, glisser-
  déposer, replier un sous-titre, changer de couleur, générer le PDF et
  comparer visuellement au rendu devis (bandeaux pleine largeur, sous-
  totaux). Confirmer aussi qu'un site où le module Commande est resté
  désactivé n'est pas affecté (activation de dolitab seule ne déclenche
  rien côté commande).

## Hors périmètre (rappel)

La conversion native devis→commande (`Commande::createFromProposal()`) et
la vérification que les extrafields dolitab survivent à cette conversion
sont le chantier 2, séparé, pas traité ici.

## Version

Bump mineur (prochain numéro après 1.3.6), cache-buster JS mis à jour
(JS modifié). `ChangeLog.md` : nouvelle entrée. `README.md` : mention que
dolitab fonctionne désormais aussi sur les commandes si le module Commande
est actif. `docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md` : statut du
chantier commande mis à jour (partiellement — la conversion reste à
vérifier au chantier 2).
