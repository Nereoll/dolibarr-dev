# ChangeLog — dolitab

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
