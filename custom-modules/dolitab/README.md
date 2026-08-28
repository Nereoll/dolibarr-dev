# dolitab — Onglets de devis pour Dolibarr

Remplace les titres/sous-titres de devis par des **onglets filtrants colorés**, façon
classeur multi-feuilles. Un seul onglet visible à la fois dans l'écran d'édition de la
proposition commerciale.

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
| `propaldet` | `dolitab_page_break` | saut de page PDF (défaut 1, non consommé en v1) |
| `propaldet` | `dolitab_fk_tab`     | onglet de rattachement d'une ligne |
| `propaldet` | `dolitab_collapsed`  | réservé (repli des sous-titres, v2) |
| `propal`    | `dolitab_filo`       | affichage inversé actif pour ce devis |

## Configuration

Accueil → Configuration → Modules → « Onglets de devis » (roue crantée) :

| Constante                   | Défaut  | Rôle |
|-----------------------------|---------|------|
| `DOLITAB_PALETTE`           | 10 codes hex | pastilles du sélecteur de couleur |
| `DOLITAB_DEFAULT_COLOR`     | `#4F81BD` | couleur d'un nouvel onglet |
| `DOLITAB_FILO_DEFAULT`      | `0`     | inversion FILO par défaut (écran de création only) |
| `DOLITAB_PAGEBREAK_DEFAULT` | `1`     | saut de page PDF d'un nouvel onglet |

## Utilisation

Sur un devis **brouillon**, une barre d'onglets apparaît au-dessus du tableau des lignes.

- **★ Infos** : affiche le bloc d'en-tête natif (remise, dates, conditions…) et masque
  le tableau des lignes. Les crayons d'édition Dolibarr fonctionnent normalement.
- **+ Onglet** : crée un onglet. Le **premier** onglet absorbe toutes les lignes
  existantes.
- **+ Sous-titre** : ajoute un sous-titre rattaché à l'onglet actif ; ✎ renommer,
  🎨 couleur (fond teinté clair + liseré), 🗑 supprimer.
- **+ Texte** : ajoute une ligne de texte libre pleine largeur, rattachée à l'onglet
  actif, éditée en place (✎ ouvre un champ multi-lignes ; 🗑 supprime). Distincte d'un
  produit/service, sans prix ni quantité.
- Cliquer un onglet le sélectionne (pastille pleine couleur) et affiche sa mini-barre
  d'outils : **✎** renommer · **🎨** couleur (palette + roue) · **✂** saut de page PDF ·
  **◀ ▶** réordonner · **🗑** supprimer (avec choix : rattacher les lignes à l'onglet
  voisin, ou les supprimer).
- **Affichage inversé** : bascule l'ordre des lignes de l'onglet (dernière saisie en
  haut). Purement visuel — l'ordre stocké (`rang`) et le PDF ne changent pas.
- Ajouter une ligne produit/service : elle est rattachée à l'onglet actif.

Sans JavaScript ou en cas d'erreur JS : l'écran reste l'écran Dolibarr standard,
toutes les lignes visibles (aucune donnée masquée de façon irréversible).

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
- [ ] Affichage inversé on/off → ordre des lignes inversé/rétabli, PDF inchangé
- [ ] recharger la page → onglet actif et état FILO conservés (localStorage + extrafield)
- [ ] onglet ★ Infos → éditer la remise et la date de validité via les crayons natifs
- [ ] désactiver le module → le devis reste lisible, aucune erreur

## Limites connues (v1)

- Pas de rendu PDF des onglets : les marqueurs apparaissent comme des lignes de texte
  libre dans les modèles standard. `dolitab_page_break` est stocké mais inexploité.
- Transformation propale → commande / facture : les onglets ne sont pas recopiés.
- Pas de sous-total par sous-titre (regroupement par position incompatible avec le
  rattachement explicite).
- `DOLITAB_FILO_DEFAULT` ne s'applique qu'à l'écran de création non encore enregistré.
- Coexistence avec le module `soustotal` autorisée mais non optimisée.
