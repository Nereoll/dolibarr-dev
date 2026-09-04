# Retour client — 2026-09-01

Retranscription et tri du deuxième lot de retours client sur dolitab, reçu par
téléphone et remonté par l'utilisateur. Objectif énoncé par l'utilisateur :
nettoyer le module devis-par-onglets (UX) avant de l'exporter aussi aux
commandes (`commande`), pas seulement aux propales.

Chaque point est classé par futur chantier, avec la cause racine identifiée
(quand trouvée par lecture de code cette session) et une recommandation.
Aucun code n'a été modifié pour produire ce document — c'est un inventaire
avant mise en plans, pas un état d'avancement.

## Chantier 1 — Rechargement de page après une action dolitab

**Statut : livré (1.3.1, 2026-09-01).** Le point "CLIC (focus produit)" a
été explicitement écarté de ce chantier après clarification avec
l'utilisateur : confirmé comme un comportement Dolibarr natif,
indépendant de dolitab (se reproduit aussi sans action dolitab dans le
trajet).

Cause racine commune identifiée : `postAction()` (`js/dolitab.js`) fait un
vrai `POST` + rechargement complet de page pour **chaque** action dolitab
(ajout d'onglet/sous-titre/texte, renommage, couleur, sous-total, exclusion
de ligne...) — jamais d'AJAX. Après rechargement, le navigateur revient en
haut de page par défaut ; rien ne restaure le scroll ni ne rouvre l'éditeur
sur l'élément qui vient d'être créé/modifié.

Points client concernés :
- **SCROLL + CLIC (texte)** : ajouter un texte libre ramène en haut de page
  au lieu d'atterrir directement dans son champ de saisie, prêt à éditer.
- **SCROLL + CLIC (sous-titre)** : ajouter un sous-titre ramène en haut de
  page au lieu d'atterrir dans le champ de saisie produit/service.
- **CLIC (focus produit)** — point d'interrogation client, cause non
  confirmée : le curseur ne revient pas automatiquement dans le champ de
  recherche d'article/service prédéfini après ajout d'une ligne. Le client
  soupçonne lui-même que ça pourrait être un comportement natif Dolibarr,
  sans lien avec dolitab — **mais si ce symptôme apparaît spécifiquement
  juste après une action dolitab (donc après un rechargement de page
  provoqué par nous), il pourrait s'agir du même phénomène vu sous un autre
  angle.** À vérifier explicitement avant de le classer hors périmètre.

## Chantier 2 — Déplacement de sous-titre + repli accordéon

**Statut : livré (1.3.3, 2026-09-01).** Le déplacement se fait par
glisser-déposer natif (comme une ligne produit), pas par échange de blocs
entiers : le rattachement à un sous-titre étant positionnel, déplacer le
marqueur seul suffit à changer ce qui se trouve dessous. Le repli
accordéon est la première action dolitab à ne pas recharger la page
(instantané, sauvegarde en base en tâche de fond).

- **Sous-titre non déplaçable** (facile) : cause identifiée par lecture de
  code. `core/tpl/dolitab_marker.tpl.php` remplace entièrement le HTML natif
  d'une ligne-marqueur (onglet/sous-titre/texte) et **n'inclut pas** les
  flèches natives Dolibarr de déplacement haut/bas — elles n'existent
  simplement pas sur ces lignes, contrairement aux lignes produit classiques
  qui gardent le template natif intact. Un sous-titre saisi après des lignes
  d'articles ne peut donc jamais remonter au-dessus d'elles.
- **Replier un sous-titre (accordéon)** : le champ extrafield
  `dolitab_collapsed` existe déjà en base depuis la création du module,
  explicitement réservé pour cet usage (voir `README.md`, table des
  extrafields), mais n'est utilisé nulle part dans le code actuel (vérifié :
  aucune occurrence dans `js/dolitab.js` ni `class/`). Aucune migration
  nécessaire pour l'activer — juste le comportement écran à coder.

## Chantier 3 — Éditeur de texte libre (UX)

**Statut : pas encore brainstormé.**

- **CLIC-CLIC pour vider "Nouveau texte (cliquez le crayon pour éditer)"** :
  cause probable (non encore vérifiée en profondeur) — ce texte par défaut
  est stocké tel quel en base comme description de la ligne, donc l'éditeur
  s'ouvre pré-rempli avec ce texte à sélectionner/effacer manuellement.
  `dolitab.css` a déjà un vrai placeholder CSS
  (`.dolitab-text-content:empty::before`) qui ne sert que si la description
  est réellement vide en base — la ligne créée devrait probablement l'être,
  plutôt que de contenir ce texte littéral.
- **Boutons Enregistrer/Annuler à droite (flex-end)** : changement CSS pur
  sur `.dolitab-text-editor` (`js/dolitab.js` construit ces boutons,
  `dolitab.css` n'a actuellement aucune règle de mise en page pour ce
  conteneur).

## Chantier 4 — Espace perdu en haut de la page de saisie

**Statut : livré (1.3.2, 2026-09-01).** La capture d'écran, reçue lors
d'une relance ultérieure, montrait le bloc Montant HT/TVA/TTC
(`.fichehalfright`) toujours visible sous un onglet produit, laissant un
grand espace vide à côté et empêchant le tableau de remonter. Corrigé en
élargissant le masquage de l'onglet Infos (déjà appliqué à
`.fichehalfleft`) à `.fichecenter` tout entier.

Rappel du contexte déjà en place : l'onglet ★ Infos masque uniquement
`.fichecenter .fichehalfleft` (colonne de gauche du haut de fiche) —
`.fichehalfright` (montants) reste toujours visible par choix explicite
(voir commentaire dans `dolitab.css` et `js/dolitab.js:113`). Le client
demande d'étendre ce masquage au « reste » de l'espace inutilisé, sans
préciser exactement quel bloc — probablement visible seulement sur capture
d'écran.

## Chantiers déclinés / hors périmètre (déjà tranchés)

Décision prise directement, sans brainstorming dédié, par cohérence avec les
discussions déjà eues cette session (chantier InfraSPack/PDF natif) :

- **Fusion PDF pour ajouter des CGV (à la InfraSPack)** : **non**. Ajouter
  ça ferait exactement du module le « fourre-tout monolithique » que
  l'utilisateur cherche justement à éviter (sa propre formulation, déjà
  utilisée deux fois cette session pour refuser des extensions de périmètre
  similaires). Les clients qui ont besoin de fusion PDF gardent InfraSPack.
- **Option pour changer l'ordre des colonnes PDF** : techniquement possible
  uniquement en forkant un modèle PDF (même famille de coût que le chantier
  « modèle PDF natif » abandonné le 2026-09-01, cf. git log) — même verdict
  de disproportion tant qu'aucun signal fort ne justifie cet investissement.

## Chantier non scopé — support des commandes

**Statut : les 3 chantiers sont terminés.**
« Je veux régler cela afin que le module de devis par onglet soit propre
avant de l'exporter aussi aux commandes. » Étendre dolitab de `propal` à
`commande` a été découpé en 3 chantiers successifs :
0. Refactor en traits PHP (préparatoire) — **livré (1.3.6, 2026-09-03)**.
1. Généraliser + activer dolitab sur les commandes (parité écran + PDF) —
   **livré (1.4.0, 2026-09-03)**.
2. Vérifier/sécuriser la conversion native devis → commande —
   **vérifié (1.4.1, 2026-09-03), aucun correctif nécessaire** : la
   copie native des extrafields et le repli positionnel déjà présent
   dans dolitab pour le rattachement des onglets couvrent déjà tous les
   cas réels (conversion complète et partielle). Détails dans le README
   du module, section « Conversion devis → commande ».

`facture` n'a pas été redemandé et reste hors périmètre.

## Point d'interrogation non classé — WYSIWYG

**Statut : livré (1.3.4, 2026-09-02).** Confirmé avec l'utilisateur : le
client a déjà l'éditeur riche natif de Dolibarr (CKEditor) actif sur son
installation pour les lignes produit standard — la demande portait
uniquement sur le texte libre dolitab qui y échappait. Chantier finalement
petit : la sauvegarde (`restricthtml`) et le rendu (écran et PDF) étaient
déjà compatibles avec du HTML riche, seul l'éditeur en lui-même
(`<textarea>` brut) manquait. `editText()` bascule désormais sur
`CKEDITOR.replace()` — le même éditeur, la même barre d'outils que sur les
lignes produit natives — quand `FCKEDITOR_ENABLE_DETAILS` est actif, avec
repli automatique et sans régression sinon. Aucun éditeur maison, aucune
duplication de la configuration CKEditor de Dolibarr.

## Chantier à ré-évaluer — déplacer le champ de saisie produit en tête de tableau

**Statut : livré (1.3.5, 2026-09-02).** Le formulaire natif Dolibarr
d'ajout de ligne n'est pas un `<form>` séparé mais 2-3 `<tr>` imprimés par
Dolibarr à la fin du même tableau que les lignes — tous marqués par la
classe native `nodrag nodrop`, sans collision avec les lignes produit ou
les marqueurs dolitab. Déplacés côté client (JS) juste après la ligne
d'en-tête via `insertBefore` — un déplacement de nœuds DOM existants, pas
une reconstruction, donc sans impact sur les bindings natifs (Select2,
calcul de prix...) déjà attachés. Aucun fork du core, aucun changement
serveur.
