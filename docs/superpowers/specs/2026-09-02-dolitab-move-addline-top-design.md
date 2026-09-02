# Dolitab — déplacer le champ de saisie produit en tête de tableau

**Statut :** design validé, 2026-09-02.

## Contexte

Dernier point d'interrogation du retour client (voir
`docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md`, section « Chantier à
ré-évaluer — déplacer le champ de saisie produit en tête de tableau ») : le
formulaire natif Dolibarr d'ajout de ligne produit/service est positionné
par le core en bas du tableau des lignes, obligeant à faire défiler la page
à chaque ajout sur un devis déjà bien rempli.

## Investigation technique (déjà menée, ne pas refaire)

Lecture directe du code source Dolibarr :

- Le « formulaire d'ajout de ligne » n'est **pas** un `<form>` séparé : ce
  sont 2 à 3 `<tr>` (`core/tpl/objectline_create.tpl.php`, core Dolibarr)
  imprimés **dans le même** `<table id="tablelines">` que les lignes de
  contenu, juste après elles (`comm/propal/card.php` :
  `printObjectLines()` puis `formAddObjectLine()`).
- Ces `<tr>` portent tous la classe native `nodrag nodrop` (dont
  `#trlinefordates` pour la ligne optionnelle de plage de dates). Vérifié :
  aucune collision — ni les lignes produit natives
  (`core/tpl/objectline_view.tpl.php`) ni les lignes-marqueur dolitab
  (`core/tpl/dolitab_marker.tpl.php`) n'utilisent cette classe. Le
  sélecteur `#tablelines tr.nodrag.nodrop` (+ `#trlinefordates`) cible donc
  précisément et uniquement ces lignes.
- `js/dolitab.js` a déjà un point d'ancrage réutilisable :
  `table.querySelector('tr.liste_titre')` (déjà utilisé ailleurs dans le
  fichier, ex. `countTableColumns()`). C'est la toute première ligne réelle
  du tableau — la barre d'onglets colorée (`.dolitab-tabbar`) est un
  élément **sibling avant** le `<table>`
  (`table.parentNode.insertBefore(bar, table)`, `js/dolitab.js:935`), pas
  une ligne à l'intérieur. Insérer juste après `tr.liste_titre` place donc
  le formulaire au sommet visuel réel du tableau, quel que soit l'onglet
  actif.

## Approche retenue

Déplacement DOM côté client, dans `js/dolitab.js` (fonction `init()`) :
repérer les lignes cibles, les insérer juste après `tr.liste_titre` via
`insertBefore` — un déplacement de nœuds DOM **existants**, pas une
reconstruction via `innerHTML`. Ce point est important : déplacer un nœud
DOM déjà présent préserve par construction tous ses écouteurs
d'événements et bindings déjà attachés (Select2 sur `#idprod`, calcul
prix/quantité, etc.), puisque ce sont les mêmes nœuds, pas des copies.

Deux alternatives ont été considérées et écartées :
- **Forker `comm/propal/card.php`** pour changer l'ordre d'impression
  côté serveur : fork lourd et fragile aux montées de version Dolibarr,
  contraire à la philosophie « aucun fork » du module (déjà tranchée pour
  le chantier PDF natif abandonné plus tôt cette session).
- **Utiliser le hook natif `formAddObjectLine`** pour « avancer » le
  rendu : ce hook permet de remplacer CE QUI s'imprime à cet endroit du
  flux, pas OÙ dans la page. Dupliquer le rendu plus tôt créerait des ID
  HTML en double (`#idprod` deux fois sur la page), cassant tout le JS
  natif qui cible ces ID par sélecteur.

## Conception détaillée

### Toujours actif, aucun réglage

Le déplacement est un comportement par défaut du module, sans interrupteur
`DOLITAB_XXX` — cohérent avec le reste : les seuls réglages Dolibarr
existants dans dolitab (`DOLITAB_FILO_DEFAULT`, `DOLITAB_PDF_ENABLED`,
`DOLITAB_PDF_PLAIN`...) sont des valeurs par défaut ajustables, pas des
interrupteurs de fonctionnalité. Le filet de sécurité en cas de problème
constaté est un simple revert git, comme pour tous les chantiers
précédents de cette session.

### Mécanisme (`js/dolitab.js`, fonction `init()`)

Nouvelle étape ajoutée après les ajustements déjà présents dans `init()`
(dans la même zone que `fixDraggableMarkerColspans()`) :

1. Trouver la ligne d'en-tête : `table.querySelector('tr.liste_titre')`.
   Si absente, ne rien faire (page sans tableau de lignes, ex. devis
   vide sans droit de création — rien à déplacer).
2. Sélectionner les lignes cibles, dans l'ordre où elles apparaissent
   actuellement dans le tableau : `table.querySelectorAll('tr.nodrag.nodrop, #trlinefordates')`.
   Si la liste est vide (utilisateur sans droit de créer une ligne,
   propale non brouillon), ne rien faire.
3. Insérer chaque ligne cible juste après la ligne d'en-tête, dans l'ordre
   d'origine (en insérant chacune juste après la précédente déjà déplacée,
   pour préserver l'ordre relatif entre elles — notamment la ligne
   d'en-tête du formulaire d'ajout avant la ligne des champs, avant la
   ligne de dates).

### Ce qui ne change pas

- Aucun changement PHP, aucun changement de template — uniquement un
  déplacement DOM côté client, après le rendu initial de la page.
- Aucune nouvelle règle de visibilité par onglet : une ligne sans
  `lineid`/appartenance à un onglet reste déjà visible sous tous les
  onglets produit et cachée sous ★ Infos (règle existante de
  `selectTab()`, indépendante de la position DOM de la ligne).
- Aucun changement au comportement de glisser-déposer, repli accordéon,
  filtrage — ce chantier ne touche que la position initiale de ces
  quelques lignes précises.

### Risque résiduel (point de vigilance, pas un blocage)

Un script natif Dolibarr (autocomplete produit, calcul prix/quantité,
gestion TVA/unités...) pourrait en théorie naviguer le DOM par position
relative (« la ligne juste avant/après ») plutôt que par sélecteur d'ID —
seul un test réel en Docker après implémentation peut confirmer l'absence
de régression sur ces comportements natifs. Ce n'est pas vérifiable par un
test automatisé headless (jsdom n'exécute pas les scripts natifs
Dolibarr). À documenter explicitement dans le plan d'implémentation, avec
verification manuelle Docker couvrant : ajout d'une ligne produit
(autocomplete, calcul du total), ajout d'une ligne avec dates si le
sélecteur de dates est actif, comportement inchangé du glisser-déposer et
du filtrage par onglet.

## Tests

**Vitest** (`tests/js/dolitab.test.js`) — nouveau `describe` dédié avec sa
propre fixture locale (suivant le pattern déjà établi dans ce fichier) :
une table avec `tr.liste_titre`, quelques lignes de contenu, puis des
`<tr class="nodrag nodrop">` (label distinctif) et un `<tr id="trlinefordates">`
en fin de tableau, comme le fait Dolibarr aujourd'hui. Après `init()`,
vérifier que ces lignes sont désormais les premières lignes du `<tbody>`
après `tr.liste_titre` (dans leur ordre d'origine), avant toute ligne de
contenu ou ligne-marqueur dolitab.

**PHPUnit** : aucun nouveau test — ce chantier ne touche aucun fichier PHP.

**Vérification manuelle Docker** (obligatoire, voir « Risque résiduel »
ci-dessus) : le formulaire d'ajout de ligne apparaît bien en tête de
tableau ; ajouter un produit fonctionne normalement (autocomplete,
calcul du prix/total, soumission) ; si le sélecteur de dates est actif,
la ligne de dates fonctionne aussi ; le glisser-déposer et le filtrage par
onglet restent inchangés ; le rendu reste correct sous chaque onglet et
sous ★ Infos.

## Version

1.3.4 → 1.3.5 (`core/modules/modDolitab.class.php`), cache-buster `$v`
dans `class/actions_dolitab.class.php` (JS modifié). `ChangeLog.md` :
nouvelle entrée. `README.md` et
`docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md` : statut mis à jour.
