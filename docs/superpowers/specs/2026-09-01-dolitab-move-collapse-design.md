# Dolitab — glisser-déposer pour sous-titre/texte + repli accordéon

## Contexte

Chantier 2 du retour client du 2026-09-01 (voir
`docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md`). Deux demandes regroupées
parce qu'elles touchent la même ligne (le bandeau sous-titre) et doivent
cohabiter sans se gêner.

## Partie A — glisser-déposer pour sous-titre et texte libre

**Problème réel** (clarifié avec l'utilisateur, ne pas confondre avec un
échange de blocs) : un sous-titre saisi *après* des lignes d'articles déjà
en place ne peut pas remonter au-dessus d'elles, obligeant à déplacer
chaque article un par un. Le rattachement d'une ligne à un sous-titre étant
purement positionnel (« tout ce qui suit jusqu'au sous-titre suivant » —
`Dolitab::buildTree()`), il suffit de rendre le **marqueur seul** glissable
— les lignes se retrouvent naturellement en dessous de sa nouvelle
position, sans logique de « bloc » à construire.

**Cause confirmée par lecture de code et par le HTML réel du navigateur**
(fourni par l'utilisateur) : une ligne produit standard porte
`class="drag drop"` sur son `<tr>`, plus une cellule
`<td class="linecolmove tdlineupdown center">` (poignée à fond `grip.png`,
géré par le CSS du thème Dolibarr) qui sert de prise pour le glisser-déposer
natif déjà actif sur la page. `core/tpl/dolitab_marker.tpl.php` remplace
entièrement le HTML d'une ligne-marqueur et n'inclut ni l'une ni l'autre.

**Fix** : ajouter ces mêmes classes/cellule aux lignes de type `subtitle`
et `text` (pas `tab`, qui a déjà son propre mécanisme de déplacement
gauche/droite dans la barre d'onglets, sans rapport avec ce problème).
Réduire le `colspan="99"` actuel d'une unité pour laisser la place à la
cellule poignée — `colspan="98"` reste largement suffisant pour couvrir le
reste du tableau quel que soit le nombre réel de colonnes.

**Incertitude technique assumée** : je n'ai pas réussi à localiser dans le
code source où ce mécanisme natif sauvegarde le nouvel ordre côté serveur
(recherche infructueuse dans `core/tpl/objectline_view.tpl.php` et
`core/js/lib_head.js.php`). Une vérification manuelle en Docker sera
nécessaire pour confirmer que le glisser-déposer fonctionne une fois les
classes ajoutées, avec une marge de débogage si le comportement diffère
d'une ligne produit standard.

## Partie B — repli accordéon

- **Déclenchement** : clic sur le bandeau du sous-titre lui-même (en dehors
  des icônes d'action existantes — renommer, couleur, sous-total,
  supprimer).
- **Effet** : masque/affiche les lignes situées entre ce sous-titre et le
  marqueur suivant (onglet ou sous-titre), le bandeau du sous-titre restant
  toujours visible. Calculable entièrement côté JS à partir de l'ordre du
  DOM déjà connu (même famille de logique que le filtrage par onglet
  existant) — aucune nouvelle donnée serveur nécessaire pour déterminer
  quelles lignes masquer.
- **Persistance** : en base, via l'extrafield `dolitab_collapsed` déjà
  réservé (créé depuis la version 1.0, jamais utilisé jusqu'ici) — partagée
  entre tous les utilisateurs du devis, pas un réglage local au navigateur
  (contrairement au FILO/à l'onglet actif). `dolitab_marker.tpl.php` lit
  cet état à l'affichage et pose une classe/attribut sur la ligne
  (`data-collapsed="1"`) pour que le JS applique le bon état dès le
  chargement.
- **Réactivité** : le repli/dépli s'applique **instantanément** à l'écran
  (JS pur, pas de rechargement de page) — la sauvegarde en base part en
  tâche de fond, sans bloquer ni recharger. C'est la **première exception**
  au principe « toute action dolitab recharge la page » établi jusqu'ici
  (et réaffirmé explicitement au chantier 1) — justifiée ici parce qu'un
  repli/dépli est une action qu'on répète souvent en consultant un devis,
  contrairement aux autres actions (ajout, renommage...) qui sont
  ponctuelles. Implémentation : `fetch(url, {method: 'POST', body: ...,
  keepalive: true})`, réponse ignorée (le serveur traite et persiste
  normalement côté `doActions()`, mais son HTML de retour n'est jamais
  utilisé) ; nouvelle action serveur `dolitab_setcollapsed` (même schéma
  que `dolitab_setpagebreak`/`dolitab_setsubtotal` déjà existants :
  `lineid` + `value`, `setExtraField()`).
- **PDF** : jamais affecté — un sous-titre replié à l'écran génère toujours
  un PDF complet et déroulé, cohérent avec tous les autres réglages
  d'affichage du module (FILO, onglet actif).

## Interaction entre les deux parties

Le glisser-déposer et le clic-pour-replier vivent sur la même ligne. Le
gestionnaire de clic du repli doit ignorer les clics qui font partie d'un
début de glissement (le plugin de glisser-déposer natif absorbe
généralement l'événement `mousedown`/`dragstart` avant qu'un clic simple ne
se déclenche, donc pas de conflit attendu tant que le clic de repli
n'écoute que sur le bandeau texte/titre, pas sur la cellule poignée
elle-même) — à confirmer en vérification manuelle.

## Hors périmètre

- Onglets (`tab`) : mécanisme de déplacement déjà existant (gauche/droite),
  non concerné par ce chantier.
- Impact PDF du repli : explicitement exclu, voir ci-dessus.

## Tests

- **Vitest** : logique de calcul des lignes à masquer/afficher pour un
  repli donné (bornes = marqueur suivant), lecture de l'état initial
  `data-collapsed`, non-déclenchement du clic-repli quand l'interaction
  vient de la poignée de glissement.
- **PHPUnit** : hors sujet pour la partie A (pas de logique pure nouvelle).
  Pour la nouvelle action serveur `dolitab_setcollapsed` : `ActionsDolitab`
  est une classe I/O sans tests PHPUnit existants, cohérent avec le reste
  du module (`dolitab_setpagebreak`/`dolitab_setsubtotal` n'en ont pas non
  plus).
- **Vérification manuelle Docker** : glisser-déposer réel d'un sous-titre
  et d'une ligne de texte (avant/après des articles existants, vérifier
  que le regroupement suit) ; repli/dépli instantané ; persistance de
  l'état de repli après rechargement de page ; absence de conflit entre
  clic-repli et début de glissement ; PDF toujours complet quel que soit
  l'état de repli.
