# ChangeLog — dolitab

## 1.4.1 - 2026-09-03
- Vérification (sans changement de comportement) : la conversion native
  devis → commande de Dolibarr préserve déjà correctement la structure
  dolitab (onglets, sous-titres, texte libre) sans code supplémentaire —
  voir README, section « Conversion devis → commande ».

## 1.4.0 - 2026-09-03
- Dolitab fonctionne désormais aussi sur les commandes (`commande`), à
  parité écran et PDF avec les devis — mêmes onglets/sous-titres/texte
  libre, mêmes bandeaux pleine largeur en PDF, actif uniquement si le
  module Commande est déjà activé sur le site (aucune activation
  automatique, aucun changement pour les sites propal-only).

## 1.3.6 - 2026-09-03
- Refactor interne : `class/actions_dolitab.class.php` et
  `class/dolitab.class.php` sont désormais découpés en une classe fine
  chacune composée de plusieurs traits PHP (`class/traits/`), regroupés
  par responsabilité (rendu PDF, rendu écran, aiguillage d'actions,
  structure d'onglets, couleurs...). Aucun changement de comportement,
  aucune signature modifiée — travail préparatoire au support des
  commandes (`commande`), qui ajoutera du code dans plusieurs de ces
  responsabilités.

## 1.3.5 - 2026-09-02
- Le formulaire natif Dolibarr d'ajout de ligne produit/service (et, si
  activée, sa ligne de plage de dates) apparaît désormais en tête du
  tableau des lignes plutôt qu'en bas — plus besoin de faire défiler la
  page à chaque ajout sur un devis déjà bien rempli. Déplacement purement
  visuel côté écran (mêmes champs, même comportement de saisie), sans
  effet sur l'ordre des lignes enregistrées ni sur le PDF.

## 1.3.4 - 2026-09-02
- Le texte libre s'édite désormais avec l'éditeur riche natif de Dolibarr
  (CKEditor, le même que sur les descriptions de ligne produit) quand le
  réglage `FCKEDITOR_ENABLE_DETAILS` est actif — gras, italique, couleur,
  police... Repli automatique sur le simple champ texte si ce réglage ou le
  module `fckeditor` est désactivé, sans aucune perte de fonctionnalité.

## 1.3.3 - 2026-09-01
- Les lignes sous-titre et texte libre sont désormais glissables (comme une
  ligne produit), pour pouvoir remonter un sous-titre au-dessus d'articles
  déjà saisis sans les déplacer un par un.
- Repli accordéon d'un sous-titre : clic sur son bandeau pour masquer ses
  lignes, instantané à l'écran, état persisté en base (extrafield
  `dolitab_collapsed`, réservé depuis la 1.0.0), sans effet sur le PDF.

## 1.3.2 - 2026-09-01
- L'onglet ★ Infos masque désormais aussi le bloc Montant HT/TVA/TTC en plus
  du bloc infos client (remise, dates, conditions) — les deux étaient
  auparavant masqués séparément, le bloc montants restant toujours visible
  et laissant un grand espace vide au-dessus du tableau sous un onglet
  produit.

## 1.3.1 - 2026-09-01
- Après l'ajout d'un sous-titre ou d'une ligne de texte libre, la page
  rechargée défile désormais jusqu'à la ligne créée et ouvre directement
  l'interaction attendue (champ de recherche produit pour un sous-titre,
  éditeur de texte focus pour un texte) au lieu de revenir en haut de page.

## 1.3.0 - 2026-08-31
- Sous-total de sous-titre : le rédacteur peut désormais exclure une ligne
  précise du calcul (nouvel extrafield `dolitab_subtotal_exclude`), utile pour
  laisser des lignes "orphelines" (pas seulement en début de section, comme en
  v2b, mais n'importe où — typiquement en fin). Coexiste avec le découpage
  implicite existant (avant le sous-titre suivant), qui reste le comportement
  par défaut.
- Le sous-total de sous-titre n'est plus une ligne PDF séparée : son montant
  s'affiche désormais directement sur le bandeau du sous-titre, à l'écran et
  dans le PDF, et les lignes comptées reçoivent un fond de la même teinte
  (écran et PDF). Le sous-total d'**onglet** est inchangé (ligne séparée,
  agrège tout, ignore les exclusions de ligne).
- Bandeaux onglet/sous-titre et ligne de sous-total d'onglet en **pleine
  largeur** dans le PDF (nouveau hook InfraSPack `pdf_writelinedesc`, aucun
  fork) — le fond HTML existant est conservé en parallèle, donc pas de
  régression si ce hook ne se déclenche pas (autre modèle PDF, InfraSPack
  désactivé).

## 1.2.1 - 2026-08-31
- Correctif : l'affichage inversé (FILO) n'est plus stocké en extrafield `propal`
  (supprimé de `init()`, et supprimé automatiquement des installs existantes à la
  réactivation du module) — c'est un réglage d'affichage pur pour le rédacteur, sans
  effet sur le devis ; il ne vit plus qu'en localStorage, côté navigateur, comme
  l'onglet actif. Corrige une fuite : le module tiers InfraSPack imprime tous les
  extrafields d'un devis dans les notes du PDF (réglage `INFRASPLUS_PDF_EXF_D`), ce
  qui faisait apparaître `dolitab_filo` (et son texte d'erreur associé) dans le PDF
  généré.
- Palette de couleurs par défaut (`DOLITAB_PALETTE`, `DOLITAB_DEFAULT_COLOR`) passée
  à des tons pastel. Pour compenser, texte noir/blanc choisi automatiquement selon
  le contraste sur tous les bandeaux pleins (écran et PDF), et couleur assombrie
  automatiquement quand elle sert de texte sur fond blanc dans le PDF — garantit un
  rendu lisible quelle que soit la couleur choisie, palette ou personnalisée.

## 1.2.0 - 2026-08-31
- PDF : sous-total optionnel par onglet et par sous-titre, en ligne separee
  (colonne Total HT), actif par defaut. Titre d'onglet en texte simple souligne
  (plus de bandeau plein). Nouvelle option site-wide pour masquer la colonne TVA
  (integration InfraSPack). Aucun modele PDF modifie ni ajoute.

## 1.1.0 - 2026-08-29
- PDF : onglets rendus en bandeaux de section colorés, sous-titres avec sous-total,
  sauts de page respectés, lignes regroupées par onglet (hook beforePDFCreation,
  sans modèle PDF dédié). FILO reste sans effet sur le PDF.

## 1.0.0 — 2026-08-28

Première version.

- Barre d'onglets filtrants sur l'écran d'édition de la proposition commerciale
  (un seul onglet visible à la fois).
- Onglet « Infos » : bascule d'affichage du bloc d'en-tête natif Dolibarr.
- Sous-titres rattachés à un onglet.
- Création / renommage / recoloration / réordonnancement / suppression d'onglet,
  contrôles regroupés sur la pastille de l'onglet actif.
- Sélecteur de couleur : palette configurable + roue native (`<input type="color">`),
  pour les onglets et les sous-titres (sous-titre : fond teinté + liseré).
- Ligne de texte libre pleine largeur (« + Texte »), rattachée à l'onglet actif,
  éditée en place sans passer par l'éditeur natif.
- Rattachement explicite des lignes à un onglet via l'extrafield `dolitab_fk_tab` ;
  le premier onglet absorbe les lignes préexistantes ; une nouvelle ligne prend
  l'onglet actif.
- Affichage inversé (FILO) par devis, purement visuel.
- Indicateur de saut de page PDF par onglet (stocké, non consommé).
- Dégradation gracieuse : sans JavaScript, écran Dolibarr standard.
- Tests : logique pure PHP (PHPUnit) + comportement JS (Vitest/jsdom).
