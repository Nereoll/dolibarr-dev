# Dolitab — éditeur riche (WYSIWYG) pour le texte libre

**Statut :** design validé, 2026-09-02.

## Contexte

Retour client (voir `docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md`, section « Point
d'interrogation non classé — WYSIWYG ») : « le texte n'est pas éditable avec le
module wysiwyg, on ne peut donc pas changer la casse, la police, la couleur... ».

Confirmé avec l'utilisateur : le client a déjà l'éditeur riche natif de Dolibarr
(CKEditor, module `fckeditor`) actif sur son installation — visible quand il
modifie normalement la description d'une ligne produit standard, hors dolitab.
Seul le texte libre dolitab (marqueur de type `text`, édité via
`editText()` dans `js/dolitab.js`) y échappe : c'est un `<textarea>` en texte
brut, sans aucune mise en forme possible.

## Root cause / pourquoi ce chantier est petit

Lecture directe du code Dolibarr (`htdocs/`) et de dolitab :

- **Sauvegarde** (`ActionsDolitab::doActions()`, action `dolitab_edittext`) lit
  déjà `GETPOST('dolitab_html', 'restricthtml')` — le filtre HTML natif de
  Dolibarr, celui-là même qui nettoie les descriptions de ligne produit
  éditées via CKEditor ailleurs dans l'application. Aucun changement requis.
- **Rendu écran** (`core/tpl/dolitab_marker.tpl.php`) appelle
  `dol_htmlentitiesbr($dtLabel)`. Cette fonction native détecte si la chaîne
  contient déjà du HTML (`dol_textishtml()`, qui reconnaît notamment
  `<b>`, `<i>`, `<u>`, `<span ...>`, `<font ...>`, `<p>`, `<strong>`, `<br>`)
  et, si oui, laisse ces balises intactes au lieu de tout échapper. Une
  description contenant du HTML riche (produit par CKEditor puis filtré par
  `restricthtml`) s'affichera donc déjà correctement. Aucun changement requis.
- **Rendu PDF** : InfraSPack dessine la description via
  `$pdf->writeHTMLCell(...)` (TCPDF), qui interprète déjà du HTML basique
  (gras, italique, couleur, listes...). Aucun changement requis.

Le seul trou réel : l'éditeur d'édition lui-même ne permet pas de produire ce
HTML — juste du texte brut avec conversion `\n` → `<br>`.

## Approche retenue

Appel direct de `CKEDITOR.replace()` en JS, au moment où `editText()` ouvre
l'éditeur — sans aller-retour serveur (le module ne fait aujourd'hui aucun
appel réseau pour *ouvrir* un éditeur, seulement pour sauvegarder). Repli
inchangé sur le `<textarea>` actuel si CKEditor n'est pas disponible
(`FCKEDITOR_ENABLE_DETAILS` désactivé côté Dolibarr, ou module `fckeditor`
désactivé — dans ce cas le script CKEditor n'est jamais chargé sur la page et
`window.CKEDITOR` n'existe pas).

Deux autres approches ont été considérées et écartées pour ce chantier :
- Une mini barre d'outils maison (contenteditable + `execCommand`) :
  autonome mais ne correspond pas à ce que le client a nommé (« le module
  wysiwyg ») et réinvente une UI que Dolibarr fournit déjà.
- Réutiliser la classe native `DolEditor` via un fetch serveur qui renvoie le
  fragment HTML+JS déjà généré par `DolEditor::Create()` : zéro duplication
  de la configuration CKEditor (skin, plugins désactivés...), mais premier
  aller-retour serveur du module pour du contenu réellement consommé (pas du
  fire-and-forget comme l'accordéon) — investissement jugé disproportionné
  pour un gain surtout théorique (cette configuration change rarement).

## Conception détaillée

### Config serveur → JS

Dans `ActionsDolitab::addHtmlHeader()`, ajout au `$cfg` existant (transmis au
JS via `window.DOLITAB_CONFIG`), calculé exactement comme le fait Dolibarr
pour ses propres lignes produit (`htdocs/core/tpl/objectline_edit.tpl.php`,
lignes ~207-213) :

```php
'wysiwyg' => array(
    'enable'  => getDolGlobalInt('FCKEDITOR_ENABLE_DETAILS'),
    'toolbar' => getDolGlobalString('FCKEDITOR_ENABLE_DETAILS_FULL') ? 'dolibarr_notes' : 'dolibarr_details',
),
```

`FCKEDITOR_ENABLE_DETAILS_FULL` sélectionne la barre d'outils plus complète
utilisée par Dolibarr pour les notes ; sinon la barre réduite utilisée pour
les descriptions de ligne. Même logique, même noms de barre que le natif —
CKEditor les résout via le fichier `ckeditor/config.js` du thème, déjà chargé
sur la page dès que le module `fckeditor` est actif (indépendamment du
réglage `FCKEDITOR_ENABLE_DETAILS`, qui ne concerne que les lignes produit
natives).

### `editText()` — bascule CKEditor / repli textarea

Comportement actuel conservé à l'identique (construction du `<textarea>`,
des boutons Enregistrer/Annuler) ; ajout d'une étape après la création du
`<textarea>` :

```js
var editorInstance = null;
if (CFG.wysiwyg && CFG.wysiwyg.enable && typeof CKEDITOR !== 'undefined') {
  ta.id = 'dolitab-text-ta-' + lineid;
  editorInstance = CKEDITOR.replace(ta.id, {
    customConfig: (typeof ckeditorConfig !== 'undefined') ? ckeditorConfig : '',
    toolbar: CFG.wysiwyg.toolbar,
    toolbarStartupExpanded: true,
    height: 150,
  });
}
```

- `ta.id` doit être unique par ligne (les lignes texte peuvent coexister sur
  la même page) — dérivé de `lineid`, jamais réutilisé tant que l'instance
  précédente n'a pas été détruite (voir plus bas).
- `customConfig` réutilise la variable globale `ckeditorConfig` déjà définie
  par `main.inc.php` lorsque le module `fckeditor` est actif (chemin vers le
  `config.js` du thème courant, où les barres `dolibarr_details` /
  `dolibarr_notes` sont définies) — comme le fait `DolEditor::Create()`.
  Absente (variable non définie) : on passe une chaîne vide plutôt que de
  planter, CKEditor utilisera sa config par défaut.
- Hauteur fixée à 150px (compacte) plutôt que de lire
  `MAIN_DOLEDITOR_HEIGHT` : ce réglage global est pensé pour des zones de
  notes pleine page, pas pour de courts textes libres de devis.

Sur *Enregistrer* :

```js
save.addEventListener('click', function () {
  var html = editorInstance ? editorInstance.getData() : ta.value.replace(/\n/g, '<br>');
  if (editorInstance) { editorInstance.destroy(); editorInstance = null; }
  postAction({
    action: 'dolitab_edittext',
    lineid: lineid,
    dolitab_html: html,
  });
});
```

Sur *Annuler* :

```js
cancel.addEventListener('click', function () {
  if (editorInstance) { editorInstance.destroy(); editorInstance = null; }
  box.parentNode.removeChild(box);
  content.style.display = '';
});
```

La destruction de l'instance sur Annuler est nécessaire : `postAction()` sur
*Enregistrer* recharge toujours la page (comportement établi du module), donc
l'état JS est de toute façon réinitialisé après une sauvegarde — mais
*Annuler* ne recharge rien, et rouvrir l'éditeur sur la même ligne sans avoir
détruit l'instance précédente échouerait (CKEditor refuse de remplacer un
`<textarea>` déjà remplacé par une instance vivante).

### Ce qui ne change pas

- `class/dolitab.class.php` (logique pure) — aucune modification.
- `core/tpl/dolitab_marker.tpl.php` (rendu écran) — aucune modification.
- La sauvegarde serveur (`dolitab_edittext`, filtre `restricthtml`) — aucune
  modification.
- Le hook PDF InfraSPack (`writeHTMLCell`) — aucune modification.
- Les marqueurs onglet/sous-titre (renommage par `prompt()`) — hors
  périmètre, ce chantier ne concerne que les lignes de type texte libre.

## Tests

**Vitest** (`tests/js/dolitab.test.js`) — stub `window.CKEDITOR` :

```js
window.CKEDITOR = {
  instances: {},
  replace: function (id, opts) {
    var inst = { data: '', getData: function () { return this.data; }, destroy: function () { delete window.CKEDITOR.instances[id]; } };
    window.CKEDITOR.instances[id] = inst;
    return inst;
  },
};
```

Cas à couvrir :
1. `CFG.wysiwyg.enable = 1` + `CKEDITOR` défini → `editText()` appelle
   `CKEDITOR.replace()` avec le bon id et `toolbar: CFG.wysiwyg.toolbar`.
2. Sur Enregistrer avec une instance active : la valeur postée
   (`dolitab_html`) vient de `getData()`, pas de `ta.value` ; l'instance est
   détruite.
3. Sur Annuler avec une instance active : l'instance est détruite, la vue
   d'origine réapparaît.
4. `CFG.wysiwyg.enable = 0` (ou `CKEDITOR` non défini) → comportement
   inchangé, tests existants du textarea brut toujours verts sans
   modification.

**PHPUnit** : aucun nouveau test. Le seul changement PHP
(`addHtmlHeader()`) est de la configuration I/O transmise au JS, pas de la
logique pure testée par `tests/php/DolitabTest.php` — cohérent avec le
découpage établi du module (Dolitab = logique pure testée, ActionsDolitab =
hooks I/O non couverts par PHPUnit).

**Vérification manuelle Docker** (obligatoire, aucun test automatisé ne peut
couvrir le rendu CKEditor réel ni le PDF) :
- `FCKEDITOR_ENABLE_DETAILS` actif : ouvrir l'éditeur d'un texte libre
  dolitab affiche bien une barre d'outils CKEditor (pas un textarea nu) ;
  mettre du texte en gras/couleur, Enregistrer, vérifier que le rendu écran
  du bandeau reflète la mise en forme.
- Rouvrir l'éditeur sur la même ligne après un Annuler (sans recharger la
  page) fonctionne toujours (pas d'erreur console CKEditor).
- Générer le PDF du devis : la mise en forme (gras/couleur) apparaît dans le
  PDF.
- Désactiver `FCKEDITOR_ENABLE_DETAILS` (ou le module `fckeditor`) : repli
  sur le `<textarea>` actuel, comportement inchangé, pas de régression.

## Version

1.3.3 → 1.3.4 (`core/modules/modDolitab.class.php`), cache-buster `$v` dans
`class/actions_dolitab.class.php` (JS modifié). `ChangeLog.md` : nouvelle
entrée. `README.md` : mention de la dépendance à `FCKEDITOR_ENABLE_DETAILS`
et du repli automatique si absent.
