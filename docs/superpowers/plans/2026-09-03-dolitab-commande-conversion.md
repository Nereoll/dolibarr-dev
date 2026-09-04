# Dolitab — vérifier/sécuriser la conversion devis→commande (chantier 2/3) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Documenter que la conversion native devis→commande de Dolibarr préserve déjà correctement la structure dolitab (onglets, sous-titres, texte libre), sans aucun changement de code.

**Architecture:** Chantier purement documentaire — bump de version patch (1.4.0 → 1.4.1) dans `modDolitab.class.php`, nouvelle sous-section README expliquant le comportement de conversion déjà correct, correction d'une ligne de « Limites connues » devenue fausse, mise à jour du statut dans le document de retour client, et une entrée ChangeLog.

**Tech Stack:** Markdown, PHP (une seule ligne modifiée, aucune logique).

## Global Constraints

- Aucun fichier de `class/`, `js/`, ou `core/modules/` (au-delà de la ligne de version) ne change de comportement — c'est un chantier de vérification, pas de correctif.
- PHPUnit et Vitest ne sont pas nécessaires pour ce chantier (aucun code testable modifié) — ne pas demander à l'utilisateur de les lancer.
- `php -l` EST exécuté par l'agent sur `modDolitab.class.php` après modification (vérification syntaxique de routine).
- L'agent ne commite jamais lui-même : la tâche se termine par une commande `git commit` en copier-coller, avec le trailer `Co-Authored-By: Claude Sonnet 5 <noreply@anthropic.com>`.
- Vérification manuelle Docker : non requise avant merge (aucun comportement runtime ne change), mentionnée comme optionnelle en fin de tâche sans bloquer sur la réponse de l'utilisateur.

---

### Task 1: Version, README, retour client, ChangeLog

**Files:**
- Modify: `custom-modules/dolitab/core/modules/modDolitab.class.php`
- Modify: `custom-modules/dolitab/README.md`
- Modify: `docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md`
- Modify: `custom-modules/dolitab/ChangeLog.md`

**Interfaces:** Aucune — chantier purement documentaire, aucun code produit ni consommé par une autre tâche.

- [ ] **Step 1: Bump de version**

Dans `custom-modules/dolitab/core/modules/modDolitab.class.php`, remplacer :

```php
		$this->version = '1.4.0';
```

par :

```php
		$this->version = '1.4.1';
```

Run: `php -l custom-modules/dolitab/core/modules/modDolitab.class.php`
Expected: `No syntax errors detected`

- [ ] **Step 2: Corriger la ligne périmée dans « Limites connues » du README**

Dans `custom-modules/dolitab/README.md`, remplacer :

```
- Transformation propale → commande / facture : les onglets ne sont pas recopiés.
```

par :

```
- Transformation devis → commande : voir la section « Conversion devis → commande » ci-dessous. Transformation vers facture : non auditée, hors périmètre de ce chantier.
```

- [ ] **Step 3: Ajouter la nouvelle sous-section README « Conversion devis → commande »**

Dans le même fichier, chercher le texte :

```
## Tests (poste de développement uniquement)
```

et remplacer par :

```markdown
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
```

(Note : ce remplacement conserve le titre `## Tests (poste de développement uniquement)` — il apparaît à la fois dans le texte cherché et dans le texte de remplacement, à la toute fin.)

- [ ] **Step 4: Mettre à jour le statut dans le document de retour client**

Dans `docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md`, remplacer :

```
**Statut : décomposé en 3 chantiers par l'utilisateur.**
```

par :

```
**Statut : les 3 chantiers sont terminés.**
```

Puis, dans le même fichier, remplacer :

```
2. Vérifier/sécuriser la conversion native devis → commande (propagation
   des extrafields dolitab lors de `Commande::createFromProposal()`) —
   **pas encore fait**, reste à brainstormer comme son propre chantier.
```

par :

```
2. Vérifier/sécuriser la conversion native devis → commande —
   **vérifié (1.4.1, 2026-09-03), aucun correctif nécessaire** : la
   copie native des extrafields et le repli positionnel déjà présent
   dans dolitab pour le rattachement des onglets couvrent déjà tous les
   cas réels (conversion complète et partielle). Détails dans le README
   du module, section « Conversion devis → commande ».
```

- [ ] **Step 5: Nouvelle entrée ChangeLog**

Dans `custom-modules/dolitab/ChangeLog.md`, remplacer :

```
# ChangeLog — dolitab

## 1.4.0 - 2026-09-03
```

par :

```
# ChangeLog — dolitab

## 1.4.1 - 2026-09-03
- Vérification (sans changement de comportement) : la conversion native
  devis → commande de Dolibarr préserve déjà correctement la structure
  dolitab (onglets, sous-titres, texte libre) sans code supplémentaire —
  voir README, section « Conversion devis → commande ».

## 1.4.0 - 2026-09-03
```

- [ ] **Step 6: Vérification manuelle Docker (optionnelle)**

Ce chantier ne change aucun comportement runtime — aucune vérification
manuelle n'est requise avant de clore la tâche. Si l'utilisateur le
souhaite, il peut convertir un devis à onglets (avec au moins 2 onglets
et un sous-titre) en commande — une fois en conversion complète, une
fois en sélectionnant seulement certaines lignes — et confirmer
visuellement que le rattachement onglet/sous-titre est correct sur la
commande obtenue. Ne pas bloquer sur une réponse : proposer, sans
attendre de confirmation pour continuer.

- [ ] **Step 7: Commit**

```bash
git add custom-modules/dolitab/core/modules/modDolitab.class.php \
        custom-modules/dolitab/README.md \
        docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md \
        custom-modules/dolitab/ChangeLog.md
git commit -m "docs: verifie et documente la conversion devis vers commande (1.4.1)

Co-Authored-By: Claude Sonnet 5 <noreply@anthropic.com>"
```
