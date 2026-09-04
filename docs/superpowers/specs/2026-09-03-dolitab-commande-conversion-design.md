# Dolitab — vérifier/sécuriser la conversion devis→commande (chantier 2/3) — Design

**Statut :** approuvé par l'utilisateur (2026-09-03).

## Contexte

Dernier des 3 chantiers décidés pour le support des commandes :
0. Refactor en traits PHP — terminé, v1.3.6.
1. Généraliser + activer dolitab sur les commandes — terminé, v1.4.0.
2. **Ce chantier** : vérifier que la conversion native devis→commande de
   Dolibarr préserve correctement la structure dolitab (onglets,
   sous-titres, texte libre), et sécuriser les cas limites réels.

## Investigation menée

Deux voies natives de conversion existent, toutes deux lues directement
dans le code source Dolibarr (`dolibarr-source/var/www/html/`) :

1. **Voie manuelle** (`commande/card.php`, action `add` avec
   `origin=propal&originid=X`) : c'est le chemin emprunté par le bouton
   « Créer une commande » depuis la fiche devis. Elle supporte la
   **sélection partielle de lignes** — chaque ligne du devis a une case à
   cocher, et seules les lignes cochées (`$selectedLines`) sont copiées
   (`if (!in_array($lines[$i]->id, $selectedLines)) { continue; }`).
2. **Voie automatisée** (`Commande::createFromProposal()`,
   `commande/class/commande.class.php`) : utilisée uniquement par le
   module Workflow (conversion automatique, ex. à la signature du devis)
   et par l'API REST. Convertit toujours **toutes** les lignes.

### Copie des extrafields de ligne : déjà fonctionnelle

Dans les deux voies, la copie des extrafields de ligne est **inconditionnelle
et non filtrée** :

```php
// commande/card.php (voie manuelle)
$lines[$i]->fetch_optionals();
$array_options = $lines[$i]->array_options;
// ... passé tel quel à $object->addline(..., $array_options, ...)
```

```php
// Commande::createFromProposal() (voie automatisée)
$object->lines[$i]->fetch_optionals();
foreach ($object->lines[$i]->array_options as $options_key => $value) {
    $line->array_options[$options_key] = $value;
}
```

Aucun filtrage par ce qui est défini sur `commandedet` — chaque clé
`array_options` du devis est copiée telle quelle. Les 7 champs
`dolitab_*` (enregistrés sur `commandedet` depuis le chantier 1)
traversent donc déjà la conversion sans aucun code dolitab
supplémentaire, y compris sur les lignes-marqueurs (`dolitab_type`
tab/subtitle/text) : ces lignes n'ont rien de spécial pour Dolibarr
(produit standard, `product_type`/`fk_product`/prix normaux) et ne sont
filtrées par aucune logique de conversion.

Les champs sans dépendance d'identifiant (`dolitab_color`,
`dolitab_collapsed`, `dolitab_page_break`, `dolitab_pdf_subtotal`,
`dolitab_subtotal_exclude`, `dolitab_type`) sont donc correctement
préservés sans aucune ambiguïté.

### `dolitab_fk_tab` : obsolète après conversion, mais déjà toléré

`dolitab_fk_tab` est le rowid de la ligne-marqueur "tab" de rattachement —
un identifiant de ligne **propaldet**. Après conversion, la valeur copiée
reste ce rowid `propaldet`, qui n'a plus aucun sens dans `commandedet`
(nouvelles lignes, nouveaux rowid auto-incrémentés).

**Constat clé** : `Dolitab::resolveMembership()` — le seul endroit du
code qui exploite `dolitab_fk_tab` pour déterminer le rattachement d'une
ligne — a déjà un repli documenté et déjà en place :

```php
$explicit = (int) self::opt($l, 'dolitab_fk_tab');
if ($explicit > 0 && isset($validTabIds[$explicit])) {
    $map[$id] = $explicit;
} else {
    $map[$id] = $current; // repli : onglet precedent le plus proche (ordre rang)
}
```

Comme un rowid `propaldet` obsolète ne correspond quasiment jamais à un
rowid `commandedet` réel de la commande convertie, ce repli s'applique
systématiquement et reconstruit **correctement** le rattachement, à
partir du seul ordre `rang` des lignes (préservé par la conversion, y
compris en conversion partielle — les lignes non sélectionnées sont
simplement omises, sans réordonnancement des autres).

- **Conversion complète** : tous les onglets et leurs lignes convertis
  dans le même ordre → repli parfaitement fidèle à la structure d'origine.
- **Conversion partielle, onglet non sélectionné mais certaines de ses
  lignes le sont** : ces lignes se rattachent à l'onglet précédent le
  plus proche parmi les onglets effectivement convertis (ou à aucun,
  si aucun ne précède) — comportement cohérent avec celui déjà appliqué
  aux lignes précédant le premier onglet sur un devis normal.
- **Conversion partielle, onglet sélectionné mais aucune de ses lignes** :
  l'onglet est converti vide — pas un dysfonctionnement, juste un onglet
  sans contenu.

Aucun autre endroit du code ne lit `dolitab_fk_tab` pour du rattachement :
`Dolitab::buildTree()` (sous-totaux écran et PDF) est purement
positionnel (bornes de blocs par position des marqueurs dans l'ordre
`rang`), indépendant de cet extrafield. `assignOrphanLinesToTab()` ne
touche que les lignes dont `dolitab_fk_tab` est vide (`<= 0`), donc ne
peut pas entrer en conflit avec une valeur obsolète non nulle.

**Conclusion : aucun correctif n'est nécessaire.** Le mécanisme de repli
existant, conçu à l'origine pour un tout autre cas d'usage (marqueurs
sans rattachement explicite), couvre déjà correctement le cas de la
conversion devis→commande.

### Limite théorique connue, assumée sans correctif

Risque résiduel : si un rowid `propaldet` obsolète coïncide numériquement
avec un rowid `commandedet` réel de la commande convertie (deux séquences
d'auto-incrément indépendantes, sans garantie de non-chevauchement), la
ligne se rattacherait silencieusement au mauvais onglet au lieu de
retomber sur le repli. Risque à très faible probabilité, non traité par
décision explicite de l'utilisateur (pas de hook `createFrom`
supplémentaire pour nettoyer `dolitab_fk_tab` à la conversion) — assumé
et documenté comme limite connue.

## Livrable

Aucun changement de code (`class/`, `js/`, `core/modules/`). Uniquement
de la documentation :

1. **README.md** — nouvelle sous-section documentant le comportement de
   conversion (les deux voies, la copie native des extrafields, le repli
   positionnel de `dolitab_fk_tab`, la limite théorique connue).
2. **`docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md`** — statut du chantier
   2/3 mis à jour : vérifié, aucun correctif nécessaire.
3. **ChangeLog.md** — entrée reflétant la vérification. Version 1.4.0 →
   1.4.1 (patch : aucun changement de comportement, cohérent avec le
   patch déjà utilisé pour le chantier 0, refactor pur sans changement
   fonctionnel). Cache-buster JS inchangé (aucun fichier JS/CSS modifié).

Pas de tests nouveaux (aucun code testable ajouté). Pas de vérification
Docker requise (aucun comportement runtime modifié) — mais une
vérification manuelle légère (convertir un devis à onglets en commande,
partiellement et totalement, confirmer visuellement le rattachement) reste
une bonne pratique de clôture, à la discrétion de l'utilisateur.
