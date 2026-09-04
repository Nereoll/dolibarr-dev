# dolitab — Onglets de devis pour Dolibarr

Remplace les titres/sous-titres de devis par des **onglets filtrants colorés**, façon
classeur multi-feuilles. Un seul onglet visible à la fois dans l'écran d'édition de la
proposition commerciale. Fonctionne aussi sur les **commandes** (`commande`) dès lors
que le module Commandes clients est activé sur le site — mêmes onglets/sous-titres,
même rendu écran et PDF, aucune activation automatique du module Commandes requise.

- Conception : `../../docs/superpowers/specs/2026-08-28-dolitab-design.md`
- Plan d'implémentation : `../../docs/superpowers/plans/2026-08-28-dolitab.md`

## Prérequis

- Dolibarr ≥ 18 (testé sur 23.0.2)
- PHP ≥ 7.4
- Module **Propositions commerciales** activé

## Installation

Le module vit dans `custom/dolitab` (déjà en place via le montage `./custom-modules`).

1. Accueil → Configuration → Modules/Applications
2. Chercher « Onglets de devis » → **activer**

L'activation crée les extrafields suivants (supprimés si vous désactivez ? **non** :
ils sont conservés pour ne pas perdre la structure des devis existants) :

| Table       | Champ                | Rôle |
|-------------|----------------------|------|
| `propaldet` | `dolitab_type`       | `tab` ou `subtitle` (marqueur) |
| `propaldet` | `dolitab_color`      | couleur hexa de l'onglet |
| `propaldet` | `dolitab_page_break` | saut de page PDF avant l'onglet (défaut 1) |
| `propaldet` | `dolitab_fk_tab`     | onglet de rattachement d'une ligne |
| `propaldet` | `dolitab_collapsed`  | sous-titre replié à l'écran (état partagé, n'affecte jamais le PDF) |

## Configuration

Accueil → Configuration → Modules → « Onglets de devis » (roue crantée) :

| Constante                   | Défaut  | Rôle |
|-----------------------------|---------|------|
| `DOLITAB_PALETTE`           | 10 codes hex pastel | pastilles du sélecteur de couleur (texte noir garanti lisible dessus, ratio WCAG ≥ 11:1) |
| `DOLITAB_DEFAULT_COLOR`     | `#A9C9E3` | couleur d'un nouvel onglet |
| `DOLITAB_FILO_DEFAULT`      | `0`     | inversion FILO par défaut (site-wide ; le choix fait sur un devis précis est ensuite retenu en localStorage, jamais en base — voir « 1.1.0 → 1.2.1 » ci-dessous) |
| `DOLITAB_PAGEBREAK_DEFAULT` | `1`     | saut de page PDF d'un nouvel onglet |

## Utilisation

Sur un devis **brouillon**, une barre d'onglets apparaît au-dessus du tableau des lignes.

- **★ Infos** : affiche le bloc d'en-tête natif (remise, dates, conditions…, et le
  bloc Montant HT/TVA/TTC) et masque le tableau des lignes — les deux masqués
  ensemble sous un onglet produit, pour laisser le tableau remonter. Les crayons
  d'édition Dolibarr fonctionnent normalement.
- **+ Onglet** : crée un onglet. Le **premier** onglet absorbe toutes les lignes
  existantes.
- **+ Sous-titre** : ajoute un sous-titre rattaché à l'onglet actif ; ✎ renommer,
  🎨 couleur (fond teinté clair + liseré), 🗑 supprimer.
- **+ Texte** : ajoute une ligne de texte libre pleine largeur, rattachée à l'onglet
  actif, éditée en place (✎ ouvre un champ multi-lignes ; 🗑 supprime). Distincte d'un
  produit/service, sans prix ni quantité. L'édition (✎) utilise l'éditeur riche natif
  de Dolibarr (CKEditor — gras, italique, couleur, police...) si le réglage
  `FCKEDITOR_ENABLE_DETAILS` est actif sur le site, avec repli automatique sur un
  simple champ texte sinon — aucune configuration supplémentaire côté dolitab.
- Cliquer un onglet le sélectionne (pastille pleine couleur) et affiche sa mini-barre
  d'outils : **✎** renommer · **🎨** couleur (palette + roue) · **✂** saut de page PDF ·
  **◀ ▶** réordonner · **🗑** supprimer (avec choix : rattacher les lignes à l'onglet
  voisin, ou les supprimer).
- **Affichage inversé** : bascule l'ordre des lignes de l'onglet (dernière saisie en
  haut). Purement visuel — l'ordre stocké (`rang`) et le PDF ne changent pas.
- Ajouter une ligne produit/service : elle est rattachée à l'onglet actif. Le
  formulaire natif Dolibarr d'ajout de ligne (recherche produit/service,
  quantité, prix...) apparaît en tête du tableau plutôt qu'en bas — plus
  besoin de faire défiler la page à chaque ajout sur un devis déjà bien
  rempli. Purement visuel (même formulaire, mêmes champs), sans effet sur
  l'ordre des lignes enregistrées ni sur le PDF.

Sans JavaScript ou en cas d'erreur JS : l'écran reste l'écran Dolibarr standard,
toutes les lignes visibles (aucune donnée masquée de façon irréversible).

## PDF

Le module rend le devis PDF cohérent avec la structure en onglets (hook
`beforePDFCreation`, compatible avec le modèle du client et les modèles cœur) :

- chaque onglet devient un titre de section (texte simple souligné) ;
- chaque sous-titre devient une sous-section en bandeau coloré ;
- `dolitab_page_break` sur un onglet insère un saut de page avant lui (sauf le premier) ;
- les lignes d'un même onglet sont regroupées, dans leur ordre `rang` (l'inversion
  FILO de l'écran n'affecte **pas** le PDF).

Voir la section « v2b » ci-dessous pour les sous-totaux et le masquage de la TVA.

> **Mise à jour depuis la 1.0.0** : désactiver puis réactiver le module une fois — cela enregistre le contexte de hook `pdfgeneration` (sans quoi le PDF n'est pas modifié). La réactivation réinitialise aussi `DOLITAB_PDF_ENABLED` / `DOLITAB_PDF_PLAIN` à leurs valeurs par défaut.
>
> **Mise à jour depuis la 1.1.0** : désactiver puis réactiver le module une fois — cela crée l'extrafield `dolitab_pdf_subtotal` (sans quoi les sous-totaux PDF ne s'affichent pas). Les onglets/sous-titres existants affichent leur sous-total par défaut après cette mise à jour (comportement assumé, voir section « v2b »).
>
> **Mise à jour depuis une version < 1.2.1** : l'extrafield `dolitab_filo` (créé par les versions précédentes) n'est plus utilisé — l'affichage inversé ne vit plus qu'en localStorage, côté navigateur (voir « Limites connues »). Il n'est pas supprimé automatiquement : sur une install déjà en place, supprimez-le manuellement (Configuration → Autres → Champs complémentaires → Proposition commerciale → `dolitab_filo` → supprimer) sans quoi il reste en base, inerte pour dolitab mais toujours visible d'un module tiers qui listerait tous les extrafields d'un devis (c'est exactement le bug corrigé ici).

Configuration (Configuration → Modules → Onglets de devis) :

| Constante             | Défaut | Rôle |
|-----------------------|--------|------|
| `DOLITAB_PDF_ENABLED` | `1`    | Active le traitement PDF |
| `DOLITAB_PDF_PLAIN`   | `0`    | Marqueurs en texte brut (repli si le modèle n'affiche pas le HTML des descriptions) |

Aucun modèle PDF n'est ajouté ni modifié. Rendu limité à la largeur de la colonne
description (pas de bande edge-to-edge) — un modèle PDF dédié serait nécessaire
pour ça, hors périmètre actuel.

### v2b — sous-totaux et TVA

- Chaque onglet et chaque sous-titre peut afficher un **sous-total PDF** (icône 🧮
  sur la pastille d'onglet / sur la ligne de sous-titre) : une ligne dédiée
  apparaît en fin de section, montant dans la colonne Total HT. Actif par défaut,
  y compris sur les onglets/sous-titres créés avant la mise à jour.
- Le titre d'onglet est en texte simple souligné dans le PDF (plus de bandeau
  plein coloré comme en v2a) ; le sous-titre garde son bandeau plein.
- Contraste garanti quelle que soit la couleur choisie (palette pastel ou couleur
  personnalisée) : texte noir/blanc choisi automatiquement sur les bandeaux pleins,
  et couleur assombrie juste ce qu'il faut quand elle sert de texte sur fond blanc
  (titre d'onglet, texte du sous-total de sous-titre) — la teinte affichée dans le
  PDF peut donc être plus soutenue que celle vue à l'écran pour une couleur pastel.

| Constante | Défaut | Rôle |
|-----------|--------|------|
| `DOLITAB_PDF_HIDE_VAT_COLUMN` | `0` | Masque la colonne TVA dans le PDF. **Site-wide** (pas par devis), n'a d'effet que si InfraSPack Plus est installé — pilote directement sa constante `INFRASPLUS_PDF_WITHOUT_VAT_COLUMN`. |

**Limite connue** : l'ordre des colonnes du PDF n'est pas configurable (nécessiterait
de forker le modèle tiers) — hors périmètre.

### v2c — sous-total de sous-titre à la carte

- Chaque ligne produit/service peut être **exclue** du sous-total de son
  sous-titre (bouton ✓/— sur sa ligne, visible seulement sous un sous-titre
  "sous-total" actif) — coexiste avec le découpage implicite (tout ce qui suit
  un sous-titre), qui reste le comportement par défaut. L'exclusion ne
  s'applique **qu'au sous-titre** : le sous-total d'onglet agrège toujours tout.
- Le sous-total de sous-titre n'est plus une ligne séparée : son montant
  s'affiche sur la même ligne que le bandeau du sous-titre, à l'écran et dans
  le PDF ; les lignes comptées ont un fond de la même teinte. Le sous-total
  d'**onglet** reste une ligne séparée, inchangé depuis la v2b.
- Bandeaux onglet/sous-titre et ligne de sous-total d'onglet en pleine largeur
  dans le PDF (plus limités à la colonne description comme en v2b).

> **Mise à jour depuis une version < 1.3.0** : désactiver puis réactiver le
> module une fois — cela crée l'extrafield `dolitab_subtotal_exclude` (sans
> quoi le bouton d'exclusion par ligne n'a aucun effet persistant). Les
> sous-titres "sous-total" existants perdent leur ligne PDF séparée au profit
> du montant inline dès la prochaine génération de PDF (changement visuel
> assumé).

### 1.3.1 — scroll/focus après ajout d'un sous-titre ou d'un texte

Ajouter un sous-titre ou une ligne de texte libre recharge la page (comme
toute action dolitab), mais la page rechargée défile désormais jusqu'à la
ligne créée et ouvre directement l'interaction attendue :

- **sous-titre** : le champ de recherche produit/service s'ouvre, prêt à
  taper le premier article de la section.
- **texte** : son éditeur s'ouvre avec le focus dans le champ, prêt à
  écrire.

Comportement inchangé pour l'ajout d'un onglet (la barre d'onglets est
déjà visible sans scroll en haut de page).

### 1.3.3 — glisser-déposer sous-titre/texte, repli accordéon

- Les lignes sous-titre et texte libre ont désormais la même poignée de
  glisser-déposer que les lignes produit — un sous-titre saisi après des
  articles existants peut remonter au-dessus d'eux sans avoir à déplacer
  chaque ligne une par une (le rattachement étant positionnel, ils se
  retrouvent automatiquement dessous).
- Cliquer sur le bandeau d'un sous-titre replie/déplie ses lignes,
  instantanément à l'écran (pas de rechargement de page — première
  exception à ce principe dans ce module). L'état est partagé entre tous
  les utilisateurs du devis et n'affecte jamais le PDF généré, toujours
  complet. Un chevron sur le bandeau indique l'état (déplié/replié).

## Compatibilité InfraSPack — texte parasite sur le PDF (`BadValueForParamExtraFieldsObjectKey`)

**Symptôme :** chaque ligne du PDF (produit, onglet, sous-titre...) affiche un
bloc de texte listant tous les extrafields dolitab avec la valeur
`BadValueForParamExtraFieldsObjectKey` au lieu de rien.

**Ce n'est pas un bug dolitab.** InfraSPack a une fonctionnalité indépendante
— « afficher les attributs supplémentaires des lignes sur le PDF » — avec un
interrupteur **par type de document** (`INFRASPLUS_PDF_EXFL_D` pour les
devis, `INFRASPLUS_PDF_EXFL_C` pour les commandes, etc.). Un bug préexistant
d'InfraSPack (`pdf_InfraSPlus_ExtraFieldsLines()` dans
`infraspackplus.pdf.lib.php`, appel à `showOutputField()` sans son 4ᵉ
paramètre requis) fait que, dès que cet interrupteur est actif pour un type
de document, **tout** extrafield de ligne défini sur la table correspondante
affiche ce texte — y compris les extrafields dolitab, pourtant enregistrés en
`list=0` (« jamais visible »), car le bug empêche ce flag d'être respecté.
Ce n'est visible que si l'interrupteur du type de document concerné est
activé **et** que la table a au moins un extrafield custom enregistré —
c'est pour ça que ça peut être invisible côté devis depuis des années et
apparaître seulement à l'activation de dolitab sur les commandes (ou tout
autre module ajoutant un extrafield de ligne).

**Diagnostic :** Configuration → InfraSPackPlus → icône de configuration →
onglet « Attributs Supplémentaires », **second bloc** de la page (« Afficher
les attributs supplémentaires des **Lignes de** Devis/Commandes... » —
attention à ne pas confondre avec le premier bloc « ... dans les notes »,
sans rapport). Vérifier l'état de l'interrupteur pour le type de document
concerné (`INFRASPLUS_PDF_EXFL_D`/`_C`/`_CT`/...).

**Correctif (config, aucun code touché) :** désactiver l'interrupteur
concerné pour retrouver la parité avec les types de document où il est déjà
désactivé. Si le widget on/off de cette page ne réagit pas au clic (bug
distinct, JS silencieux) :

1. Aller sur `/admin/const.php?visible=all&name=INFRASPLUS_PDF_EXFL_C`
   (adapter le nom de la constante) — cette page native Dolibarr liste
   *toutes* les constantes par nom, y compris celles créées en `visible=0`
   par InfraSPack (masquées de la liste par défaut de cette même page).
2. Éditer le champ valeur à `0`, cliquer « Modifier ».
3. Régénérer le PDF pour confirmer.

Ne **jamais** essayer de forcer le lien du widget cassé en navigation directe
(clic molette, copier/coller l'URL) : la page est protégée par un jeton
anti-CSRF, la requête est rejetée sans lui.

## Conversion devis → commande

La conversion native Dolibarr d'un devis vers une commande (bouton
« Créer une commande » depuis la fiche devis, ou conversion automatique
via le module Workflow / l'API REST) préserve déjà correctement la
structure dolitab, **sans aucun code supplémentaire** :

- Les extrafields de ligne (`dolitab_type`, `dolitab_color`,
  `dolitab_collapsed`, `dolitab_page_break`, `dolitab_pdf_subtotal`,
  `dolitab_subtotal_exclude`, `dolitab_fk_tab`) sont copiés nativement
  par Dolibarr sur chaque ligne convertie — y compris les lignes-marqueurs
  (onglet, sous-titre, texte libre), qui n'ont rien de spécial pour le
  mécanisme de conversion.
- Le bouton manuel de conversion permet de ne sélectionner qu'une partie
  des lignes du devis. Dans ce cas, le rattachement onglet/ligne se
  reconstruit automatiquement via le même mécanisme de repli positionnel
  déjà utilisé pour les lignes sans rattachement explicite (l'onglet
  précédent le plus proche, dans l'ordre d'affichage) — pas besoin que
  l'onglet d'origine soit lui-même sélectionné pour que ses lignes
  restantes retrouvent un rattachement cohérent.

**Limite théorique connue, assumée** : `dolitab_fk_tab` (rattachement
explicite à un onglet) référence un identifiant de ligne du devis
d'origine, qui n'a plus de sens après conversion (nouvelles lignes,
nouveaux identifiants). Le repli positionnel s'applique alors
systématiquement et reconstruit correctement le rattachement — **sauf**
dans le cas, très improbable, où cet ancien identifiant coïnciderait par
pur hasard avec l'identifiant d'une ligne de la commande convertie
elle-même : la ligne se rattacherait alors silencieusement au mauvais
onglet. Risque non traité (probabilité jugée négligeable au regard de la
complexité d'un correctif dédié).

## Tests (poste de développement uniquement)

Le dossier `tests/` n'est pas nécessaire en production.

**PHP (logique pure, sans base) :**
```bash
cd tests/php && curl -sL https://phar.phpunit.de/phpunit-10.phar -o phpunit.phar
docker compose exec -T dolibarr php /var/www/html/custom/dolitab/tests/php/phpunit.phar \
  --configuration /var/www/html/custom/dolitab/tests/php/phpunit.xml
```

**JavaScript (Vitest + jsdom, Node ≥ 18) :**
```bash
cd tests/js && npm install && npm test
```

## Checklist d'intégration manuelle

Sur `http://localhost:8080`, devis brouillon neuf :

- [ ] créer 2 onglets ; le 1er contient les lignes préexistantes
- [ ] basculer d'onglet → seules les lignes de l'onglet actif sont visibles, le
      formulaire d'ajout reste visible
- [ ] ajouter une ligne dans l'onglet actif → elle y reste après changement d'onglet
- [ ] recolorer un onglet (palette puis roue) → couleur conservée au rechargement
- [ ] renommer un onglet
- [ ] ◀ ▶ → l'ordre des pastilles change
- [ ] supprimer un onglet → « rattacher » : lignes déplacées ; « supprimer » : lignes
      enlevées
- [ ] ajouter un sous-titre, le renommer, le supprimer
- [ ] Affichage inversé on/off → ordre des lignes inversé/rétabli immédiatement (sans
      rechargement), PDF inchangé
- [ ] recharger la page → onglet actif et état FILO conservés (localStorage uniquement)
- [ ] ouvrir le même devis dans un autre navigateur/onglet privé → l'état FILO n'est
      pas repris (attendu : réglage purement local au navigateur)
- [ ] onglet ★ Infos → éditer la remise et la date de validité via les crayons natifs
- [ ] désactiver le module → le devis reste lisible, aucune erreur
- [ ] sous-titre "sous-total" avec 3 lignes : le bandeau affiche son montant,
      les 3 lignes ont un fond teinté (écran et PDF)
- [ ] exclure une ligne (bouton ✓/—) → elle perd son fond, le montant du
      bandeau se met à jour au rechargement, le total d'onglet reste inchangé
- [ ] bandeaux et ligne de sous-total d'onglet en pleine largeur dans le PDF
- [ ] ajouter un sous-titre → page rechargée scrollée dessus, champ produit
      ouvert ; ajouter un texte → page rechargée scrollée dessus, éditeur
      ouvert et focus
- [ ] glisser un sous-titre au-dessus de lignes produit existantes → elles
      lui sont rattachées après rechargement
- [ ] replier/déplier un sous-titre → instantané, persiste au rechargement,
      PDF toujours complet

## Limites connues

- Ordre des colonnes du PDF non configurable (nécessiterait de forker le modèle
  tiers) — hors périmètre.
- Masquage de la colonne TVA (`DOLITAB_PDF_HIDE_VAT_COLUMN`) : site-wide, pas
  par devis — limite technique du modèle tiers.
- Sous-total de sous-titre : l'exclusion par ligne ne s'applique qu'à ce
  niveau — le sous-total d'onglet ignore toujours `dolitab_subtotal_exclude`
  (comportement assumé, voir section « v2c »).
- Le fond PDF pleine largeur dépend du hook InfraSPack `pdf_writelinedesc` :
  sans InfraSPack actif, seul le fond HTML existant (limité à la colonne
  description) s'applique — dégradation propre, pas une panne.
- Transformation devis → commande : voir la section « Conversion devis → commande » ci-dessous. Transformation vers facture : non auditée, hors périmètre de ce chantier.
- Affichage inversé (FILO) : réglage purement local au navigateur (localStorage), non
  partagé entre navigateurs/appareils pour un même devis — cohérent avec l'onglet actif
  sélectionné, qui suit déjà cette même règle. `DOLITAB_FILO_DEFAULT` ne fixe que la
  valeur initiale avant tout choix explicite du rédacteur sur ce devis.
- Coexistence avec le module `soustotal` autorisée mais non optimisée.
- Après un glisser-déposer d'un sous-titre ou d'une ligne de texte, le
  rattachement réel (en base) est immédiatement correct, mais les
  décorations calculées par dolitab (couleurs, surlignage de sous-total)
  restent celles d'avant le déplacement tant que la page n'est pas
  rechargée manuellement (le glisser-déposer natif sauvegarde en AJAX,
  sans redéclencher le rendu dolitab).
