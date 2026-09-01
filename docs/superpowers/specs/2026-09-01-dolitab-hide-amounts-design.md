# Dolitab — masquer aussi le bloc montants HT/TVA/TTC hors de l'onglet Infos

## Contexte

Chantier 4 du retour client du 2026-09-01 (voir
`docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md`). Sur la fiche devis, la zone
d'en-tête Dolibarr (`.fichecenter`) contient deux moitiés côte à côte :
`.fichehalfleft` (infos client, dates, conditions) et `.fichehalfright`
(bloc Montant HT / Montant TVA / Montant TTC). Aujourd'hui, l'onglet dolitab
« Infos » ne masque que `.fichehalfleft` quand un onglet produit est actif —
`.fichehalfright` reste toujours visible, ce qui laisse un grand espace
blanc à côté de lui et empêche le tableau de lignes de remonter (capture
d'écran fournie par le client).

Demande client, confirmée par l'utilisateur : masquer aussi le bloc
montants hors de l'onglet Infos, pour que le tableau remonte.

## Conception

Le mécanisme existant (`js/dolitab.js`) fait déjà exactement ce qu'il faut
pour `.fichehalfleft` : `headerBlockEl()` résout l'élément à
montrer/masquer, `toggleHeaderBlock(show)` bascule son `style.display`,
appelée depuis `selectTab()` avec `toggleHeaderBlock(isInfos)`. Il suffit
d'élargir la cible de `headerBlockEl()` de `.fichecenter .fichehalfleft` à
`.fichecenter` lui-même — les deux moitiés (infos client et montants) sont
alors masquées/affichées ensemble, sans changement du mécanisme de
bascule ni déplacement physique dans le DOM (confirmé comme suffisant par
l'utilisateur — pas besoin que le montant apparaisse visuellement *dans*
le contenu de l'onglet Infos, juste qu'il soit masqué en dehors).

Simplification en prime : le repli conditionnel actuel
(`document.querySelector('.fichecenter .fichehalfleft') || document.querySelector('.fichecenter')`)
devient inutile — `.fichecenter` est ciblé directement, sans repli.

## Mises à jour en cascade

- **Tests Vitest** (`tests/js/dolitab.test.js`) : les deux tests existants
  qui vérifient le masquage (`onglet actif` et `onglet Infos`) inspectent
  aujourd'hui `document.getElementById('hdr').style.display` (`hdr` =
  l'actuel `.fichehalfleft`) — à corriger pour vérifier le style de
  `.fichecenter` lui-même, puisque c'est lui qui porte désormais le
  `display:none`/`''`. Le fixture de test doit aussi gagner un élément
  `.fichehalfright` sœur de `#hdr`, pour vérifier explicitement qu'il est
  bien masqué/affiché en même temps (pas seulement `.fichecenter`
  lui-même, qui pourrait rester visible par erreur si `.fichehalfright`
  n'était pas un vrai enfant direct dans un cas réel).
- **Documentation** : le commentaire CSS (`css/dolitab.css`, section sur
  `.fichehalfright`) et la phrase équivalente du `README.md` affirment
  aujourd'hui que le bloc montants reste toujours visible — plus vrai
  après ce chantier, à corriger dans les deux fichiers.

## Hors périmètre

Aucun déplacement physique du bloc montants dans le DOM (ex : le
réinsérer visuellement au milieu du contenu affiché sous l'onglet Infos) —
un simple masquage/affichage synchronisé avec `.fichehalfleft` suffit,
confirmé par l'utilisateur.

## Tests

- Vitest : les deux tests existants adaptés (voir ci-dessus) couvrent
  entièrement ce changement — comportement purement DOM/CSS, testable en
  jsdom sans navigateur réel.
- Vérification manuelle Docker : confirmation visuelle que le bloc
  montants disparaît bien sous un onglet produit et réapparaît sous
  Infos, et que le tableau de lignes remonte comme attendu.
