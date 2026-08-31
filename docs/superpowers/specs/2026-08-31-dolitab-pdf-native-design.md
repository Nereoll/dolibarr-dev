# Dolitab — modèle PDF natif (indépendance vis-à-vis d'InfraSPack)

## Contexte

Point 4 de l'appel client, mis de côté lors du brainstorming v2c : dolitab ne
doit plus **dépendre** d'InfraSPack pour afficher correctement les onglets,
sous-titres et sous-totaux dans le PDF de devis. Aujourd'hui, le rendu PDF
repose entièrement sur des hooks qu'InfraSPack Plus est seul à émettre
(`pdf_getlineqty`, `pdf_getlinevatrate`, `pdf_getlineupexcltax`,
`pdf_getlineupwithtax`, `pdf_getlinetotalexcltax`, `pdf_getlinetotalwithtax`,
`pdf_writelinedesc`) — sans InfraSPack actif, dolitab n'a aucun rendu PDF
correct (colonnes non blanchies, pas de fond coloré).

Constat technique qui cadre toute la conception : **`beforePDFCreation` et
`afterPDFCreation` sont de vrais hooks Dolibarr**, tirés par n'importe quel
modèle de document standard (confirmé en lisant le code source vanilla de
`pdf_azur.modules.php`, présent dans le conteneur Docker de dev sous
`dolibarr-source/var/www/html/core/modules/propale/doc/pdf_azur.modules.php`,
1895 lignes, Dolibarr **24.0.0**). Toute la logique de réordonnancement des
lignes, réécriture du texte des bandeaux et injection des lignes de
sous-total tourne donc déjà, sans rien y changer, avec n'importe quel modèle.

Ce qui est réellement propre à InfraSPack, ce sont **uniquement** les deux
points suivants — vérifié en lisant `core/lib/pdf.lib.php` (24.0.0) : dans un
modèle standard, `pdf_writelinedesc()` (ligne 1848) et `pdf_getlineqty()` /
`pdf_getlinevatrate()` / `pdf_getlineupexcltax()` / `pdf_getlineupwithtax()`
/ `pdf_getlinetotalexcltax()` / `pdf_getlinetotalwithtax()` (à partir de la
ligne 2551) sont des **fonctions globales appelées directement**, pas des
hooks. C'est InfraSPack qui les a réécrites en enrobant chaque appel d'un
`$hookmanager->executeHooks(...)`. Un modèle standard non modifié n'émettra
donc jamais ces hooks.

Précédent déjà présent dans ce dépôt : le module tiers **soustotal**
(indépendant, sans lien avec dolitab) résout un besoin voisin en forkant
directement `pdf_azur.modules.php` dans son propre module
(`custom-modules/soustotal/core/modules/propale/doc/pdf_azur_soustotal.modules.php`).
Ça confirme que forker un modèle standard est une approche déjà éprouvée
dans cet écosystème.

## Décision de version

Le module documente aujourd'hui une cible Dolibarr 23.0.2, mais
l'environnement Docker de développement/production réel tourne en
**24.0.0**. Décision explicite de l'utilisateur : le fork se base sur le
`pdf_azur.modules.php` de 24.0.0 (celui du Docker local), et la documentation
du module (HANDOFF, README, commentaires de version) est mise à jour pour
refléter 24.0.0 comme cible réelle plutôt que 23.0.2.

## Objectif

Fournir un modèle de document PDF pour les propales, livré **avec dolitab**,
qui rend correctement les onglets/sous-titres/sous-totaux **sans aucune
dépendance à InfraSPack ni à aucun autre module tiers**. InfraSPack reste
supporté en parallèle, sans changement, pour les clients qui l'utilisent
déjà (notamment pour la fusion PDF de CGV, hors périmètre ici).

## Portée

**Dans le périmètre :**
- Un nouveau modèle de document `pdf_azur_dolitab` (fork de `pdf_azur`),
  livré dans `custom-modules/dolitab/core/modules/propale/doc/`.
- Parité complète avec le rendu actuel obtenu via InfraSPack + hooks v2b/v2c :
  colonnes Qté/PU/Total blanchies sur les lignes onglet/sous-titre/texte,
  fond coloré plein-largeur sur les bandeaux et les lignes comptées dans un
  sous-total, lignes de sous-total d'onglet et de sous-titre.
- Le modèle apparaît dans la liste des modèles de documents de propale dès
  que dolitab est actif. Ça nécessite un changement dans le descripteur du
  module : `modDolitab.class.php` déclare aujourd'hui
  `'models' => 0` dans `$this->module_parts` (vérifié dans le code actuel)
  — il faut le passer à `'models' => 1`, comme le fait déjà InfraSPack
  (`'models' => 1`) et soustotal (`'models' => 1`), pour que Dolibarr
  scanne `core/modules/propale/doc/` du module et y trouve
  `pdf_azur_dolitab.modules.php`. Aucune autre inscription n'est requise.
  Le modèle n'est **pas** activé par défaut — l'utilisateur le sélectionne
  manuellement dans Configuration > Propales > Modèles de documents,
  exactement comme il choisirait azur/sponge/InfraSPack aujourd'hui.
- Mise à jour de la documentation du module (HANDOFF, README) pour la cible
  de version 24.0.0.

**Hors périmètre (explicitement) :**
- La fusion PDF (ex. ajout de CGV/annexes) — les utilisateurs qui en ont
  besoin gardent InfraSPack.
- Le retrait du support InfraSPack existant (`ActionsDolitab::pdf_getlineqty()`,
  `pdf_writelinedesc()`, etc.) — coexistence totale, zéro régression pour les
  clients InfraSPack actuels.
- L'extraction en module compagnon séparé — le fork vit dans dolitab pour
  l'instant ; conçu pour rester extractible plus tard sans réécriture (voir
  ci-dessous), mais l'extraction elle-même n'est pas faite maintenant.

## Architecture

```
custom-modules/dolitab/
  class/dolitab.class.php          <- AUCUNE modification d'API requise :
                                       le fork consomme les mêmes méthodes
                                       statiques publiques que ActionsDolitab.
  class/actions_dolitab.class.php  <- AUCUNE modification : le chemin
                                       InfraSPack (hooks pdf_getlineqty,
                                       pdf_writelinedesc, etc.) reste intact.
  core/modules/propale/doc/
    pdf_azur_dolitab.modules.php   <- NOUVEAU : fork de pdf_azur (24.0.0),
                                       classe pdf_azur_dolitab.
```

Le fork appelle directement `Dolitab::` (le module et la classe pure vivent
dans le même arbre de fichiers) plutôt que de passer par un hookmanager — il
n'y a pas besoin de hooks quand le code consommateur est déjà dans le module.
Ça élimine même la couche d'indirection actuelle (6 méthodes de hook nommées
comme des fonctions core) pour ce chemin-là.

### Ce qui ne change pas (partagé entre les deux chemins)

`ActionsDolitab::beforePDFCreation()` reste le point d'orchestration unique :
réordonnancement des lignes (`Dolitab::pdfLineOrder()`), calcul de la carte
de remplissage (`Dolitab::pdfRowFillMap()`), injection des lignes de
sous-total d'onglet (`Dolitab::pdfInsertTabSubtotalRows()`), réécriture du
texte des bandeaux (`Dolitab::pdfMarkerHtml()`/`pdfTabSubtotalRowHtml()`).
Ce hook est tiré par `pdf_azur_dolitab` exactement comme par tout modèle
standard — aucune modification n'y est nécessaire.

### Ce que le fork adapte (le vrai écart avec azur vanilla)

1. **Blanchiment de colonnes.** Aux points où `pdf_azur.modules.php` appelle
   `pdf_getlinevatrate()`/`pdf_getlineupexcltax()`/`pdf_getlineqty()`/
   `pdf_getlinetotalexcltax()` (lignes ~584-615 en 24.0.0), le fork insère un
   test direct : si `Dolitab::isMarker($object->lines[$i])`, la valeur de
   colonne correspondante est vidée (chaîne vide), sinon la fonction core
   d'origine est appelée normalement. Pas de nouvelle fonction `Dolitab::`
   requise — `isMarker()` existe déjà.

2. **Fond plein-largeur.** Au point où `pdf_azur.modules.php` appelle
   `pdf_writelinedesc()` (lignes ~529/536), le fork lit
   `$object->lines[$i]->dolitabPdfFillColor` (déjà posé par
   `beforePDFCreation()`) et, si présent, dessine le rectangle de fond avec
   `Dolitab::hexToRgb()` + `$pdf->RoundedRect(...)` **avant** l'appel à
   `pdf_writelinedesc()` — reprenant le corps exact de l'actuel hook
   `ActionsDolitab::pdf_writelinedesc()`, mais en appel direct plutôt que via
   `$hookmanager->executeHooks()`.

Aucune autre partie de `pdf_azur.modules.php` n'est modifiée : mise en page,
en-tête, pied de page, gestion des sauts de page, TVA, totaux — tout reste
le comportement standard azur.

## Pérennité / extraction future

Le fork ne référence que l'API statique publique de `Dolitab::` (jamais
l'intérieur de `ActionsDolitab`). Si le besoin de séparer en module
compagnon devient concret plus tard, seul le fichier
`pdf_azur_dolitab.modules.php` (+ son entrée dans le descripteur de module)
aurait à migrer, sans changement de logique.

## Tests

Les modèles PDF Dolibarr ne sont pas unitairement testables (TCPDF, objets
DB complets) — aucun test PHPUnit n'est ajouté pour `pdf_azur_dolitab.modules.php`
lui-même, cohérent avec l'absence de tests sur `pdf_InfraSPlus_D.modules.php`
côté InfraSPack. Vérification par génération manuelle de PDF en Docker
(checklist de scénarios couvrant : ligne onglet, ligne sous-titre avec et
sans sous-total actif, ligne de texte libre, ligne produit incluse/exclue
d'un sous-total, saut de page sur onglet).

## Risques connus

- Le fork duplique ~1900 lignes de code core Dolibarr : toute mise à jour de
  sécurité ou correction de bug dans `pdf_azur.modules.php` upstream ne sera
  pas répercutée automatiquement dans `pdf_azur_dolitab.modules.php`. À
  surveiller lors des montées de version Dolibarr.
- Le fork est basé sur 24.0.0 (version de dev), alors que le module cible
  aujourd'hui 23.0.2 dans sa documentation — la mise à jour de cette
  documentation fait partie du périmètre (voir ci-dessus), mais l'écart de
  compatibilité réelle avec un Dolibarr 23.0.2 en production n'a pas été
  vérifié.
