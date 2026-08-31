# Dolitab — modèle PDF natif (indépendance InfraSPack) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Livrer un modèle de document PDF de propale (`pdf_azur_dolitab`), fork du modèle standard Dolibarr `pdf_azur`, qui rend correctement les onglets/sous-titres/sous-totaux dolitab **sans dépendre d'InfraSPack**.

**Architecture:** Le fork copie le fichier vanilla `pdf_azur.modules.php` (Dolibarr 24.0.0) et n'y modifie que deux points : blanchiment direct des colonnes Qté/PU/TVA/Total HT sur les lignes-marqueurs (appel direct `Dolitab::` au lieu des hooks InfraSPack), et un rectangle de fond plein-largeur dessiné juste avant l'écriture de chaque description. `ActionsDolitab::beforePDFCreation()`/`afterPDFCreation()` (déjà des hooks Dolibarr génériques) tournent sans modification et orchestrent tout le reste (réordonnancement, texte des bandeaux, injection des lignes de sous-total). Le chemin InfraSPack existant n'est pas touché : coexistence totale.

**Tech Stack:** PHP 7.4+, Dolibarr 24.0.0 (module descriptor / hooks / modèle PDF), TCPDF (`RoundedRect`).

## Global Constraints

- Aucune modification de `class/dolitab.class.php` ni de `class/actions_dolitab.class.php` — seule l'API statique publique existante de `Dolitab::` est consommée (`isValidHexColor()`, `hexToRgb()`, `dolitabType()`), et la propriété `dolitabPdfFillColor` déjà posée par le hook `beforePDFCreation()` existant est réutilisée telle quelle.
- Le chemin InfraSPack (hooks `pdf_getlineqty`/`pdf_writelinedesc`/etc. dans `ActionsDolitab`) reste inchangé et coexiste — zéro régression pour les clients InfraSPack actuels.
- Hors périmètre strict, ne pas traiter comme des tâches : fusion PDF/CGV, retrait du support InfraSPack, extraction en module compagnon séparé.
- PHPUnit (`tests/php/DolitabTest.php`) n'est jamais relancé par l'agent — préférence utilisateur explicite. `php -l` (lint uniquement) EST exécuté par l'agent après chaque édition PHP.
- Les modèles de documents PDF Dolibarr ne sont pas unitairement testables (TCPDF, objets DB complets) — chaque tâche touchant `pdf_azur_dolitab.modules.php` se termine par une checklist de vérification manuelle en Docker remplie par l'utilisateur, jamais par une exécution automatisée.
- Convention de commit : l'agent ne commite jamais lui-même, fournit toujours la commande `git commit` en copier-coller.
- Base Dolibarr de référence pour le fork : `dolibarr-source/var/www/html/core/modules/propale/doc/pdf_azur.modules.php` (24.0.0, 1895 lignes) et sa dépendance `core/lib/pdf.lib.php` — présents dans le conteneur Docker de dev, PAS dans ce dépôt custom-modules.

---

### Task 1: Fork mécanique de pdf_azur → pdf_azur_dolitab

**Files:**
- Create: `custom-modules/dolitab/core/modules/propale/doc/pdf_azur_dolitab.modules.php` (copie de `dolibarr-source/var/www/html/core/modules/propale/doc/pdf_azur.modules.php`)
- Modify: `custom-modules/dolitab/core/modules/modDolitab.class.php` (`module_parts['models']`)
- Modify: `custom-modules/dolitab/langs/fr_FR/dolitab.lang`, `custom-modules/dolitab/langs/en_US/dolitab.lang`

**Interfaces:**
- Consumes: rien de dolitab pour l'instant — cette tâche ne fait AUCUN changement de logique, seulement des renommages mécaniques. Le fichier copié doit produire un PDF **strictement identique** à `pdf_azur` standard.
- Produces: le modèle `pdf_azur_dolitab` (classe `pdf_azur_dolitab`), sélectionnable dans Configuration > Propales > Modèles de documents. Les tâches 2 et 3 modifient ce même fichier.

- [ ] **Step 1: Créer le dossier et copier le fichier vanilla**

```bash
mkdir -p custom-modules/dolitab/core/modules/propale/doc
cp dolibarr-source/var/www/html/core/modules/propale/doc/pdf_azur.modules.php \
   custom-modules/dolitab/core/modules/propale/doc/pdf_azur_dolitab.modules.php
```

- [ ] **Step 2: Renommer l'en-tête de fichier (doc-comment `\file`/`\brief`)**

Dans `custom-modules/dolitab/core/modules/propale/doc/pdf_azur_dolitab.modules.php`, remplacer :

```php
/**
 *	\file       htdocs/core/modules/propale/doc/pdf_azur.modules.php
 *	\ingroup    propale
 *	\brief      File of Class to generate PDF proposal with Azur template
 */
```

par :

```php
/**
 *	\file       custom/dolitab/core/modules/propale/doc/pdf_azur_dolitab.modules.php
 *	\ingroup    propale
 *	\brief      File of Class to generate PDF proposal with Azur template
 *	            (dolitab native fork -- renders dolitab tabs/subtitles/subtotals
 *	            without depending on InfraSPack, see
 *	            docs/superpowers/specs/2026-08-31-dolitab-pdf-native-design.md)
 */
```

- [ ] **Step 3: Renommer la classe**

Remplacer :

```php
/**
 *	Class to generate PDF proposal Azur
 */
class pdf_azur extends ModelePDFPropales
```

par :

```php
/**
 *	Class to generate PDF proposal Azur (dolitab native fork)
 */
class pdf_azur_dolitab extends ModelePDFPropales
```

- [ ] **Step 4: Renommer le nom/la description du modèle, charger le lang dolitab**

Remplacer :

```php
		// Translations
		$langs->loadLangs(array("main", "bills"));

		$this->db = $db;
		$this->name = "azur";
		$this->description = $langs->trans('DocModelAzurDescription');
```

par :

```php
		// Translations
		$langs->loadLangs(array("main", "bills"));
		$langs->load('dolitab@dolitab');

		$this->db = $db;
		$this->name = "azur_dolitab";
		$this->description = $langs->trans('DocModelAzurDolitabDescription');
```

- [ ] **Step 5: Ajouter la clé de langue du libellé du modèle**

Dans `custom-modules/dolitab/langs/fr_FR/dolitab.lang`, ajouter à la fin :

```
DocModelAzurDolitabDescription=Modèle Azur adapté pour dolitab (onglets/sous-titres/sous-totaux natifs, sans InfraSPack)
```

Dans `custom-modules/dolitab/langs/en_US/dolitab.lang`, ajouter à la fin :

```
DocModelAzurDolitabDescription=Azur template adapted for dolitab (native tabs/subtitles/subtotals, no InfraSPack dependency)
```

- [ ] **Step 6: Vérifier la syntaxe PHP**

Run: `php -l custom-modules/dolitab/core/modules/propale/doc/pdf_azur_dolitab.modules.php`
Expected: `No syntax errors detected`

- [ ] **Step 7: Activer la découverte du modèle par Dolibarr**

Dans `custom-modules/dolitab/core/modules/modDolitab.class.php`, remplacer :

```php
			'barcode' => 0,
			'models' => 0,
			'css' => array(),
```

par :

```php
			'barcode' => 0,
			'models' => 1,
			'css' => array(),
```

Run: `php -l custom-modules/dolitab/core/modules/modDolitab.class.php`
Expected: `No syntax errors detected`

**Pourquoi c'est nécessaire (à savoir avant la vérification Docker) :** Dolibarr écrit la constante `MAIN_MODULE_DOLITAB_MODELS` en base **au moment de l'activation** du module, à partir de `module_parts['models']` (voir `core/class/conf.class.php`, méthode qui traite les clés `MAIN_MODULE_<NOM>_<PART>`). Passer `'models'` à `1` dans le code ne suffit donc pas tant que le module n'a pas été désactivé puis réactivé une fois — pattern déjà documenté dans le README pour les précédentes mises à jour structurelles (1.0.0, 1.1.0, 1.2.1).

- [ ] **Step 8: Vérification manuelle Docker — parité stricte avec azur**

Checklist à remplir par l'utilisateur (aucune de ces étapes n'est exécutée par l'agent) :

- [ ] Désactiver puis réactiver le module « Onglets de devis » dans Configuration → Modules.
- [ ] Configuration → Propositions commerciales → Modèles de documents : le modèle « azur_dolitab » (libellé « Modèle Azur adapté pour dolitab... ») apparaît dans la liste.
- [ ] Sélectionner ce modèle sur un devis **sans aucun onglet/sous-titre dolitab** (devis "normal", lignes de produits classiques uniquement) et générer le PDF.
- [ ] Comparer ce PDF avec le même devis généré via le modèle « azur » standard : mise en page, colonnes, totaux, pied de page **strictement identiques**.
- [ ] Sélectionner ce modèle sur un devis **avec** des onglets/sous-titres dolitab et générer le PDF. Résultat attendu à ce stade (pas encore un bug, les tâches 2 et 3 le corrigent) : les colonnes Qté/PU/TVA/Total HT des lignes-marqueurs affichent encore des valeurs parasites, et le fond coloré des bandeaux reste limité à la colonne description.

- [ ] **Step 9: Commit**

```bash
git add custom-modules/dolitab/core/modules/propale/doc/pdf_azur_dolitab.modules.php \
        custom-modules/dolitab/core/modules/modDolitab.class.php \
        custom-modules/dolitab/langs/fr_FR/dolitab.lang \
        custom-modules/dolitab/langs/en_US/dolitab.lang
git commit -m "feat: fork mecanique pdf_azur -> pdf_azur_dolitab (modele PDF natif)"
```

---

### Task 2: Blanchiment des colonnes sur les lignes-marqueurs (appel direct, sans hook)

**Files:**
- Modify: `custom-modules/dolitab/core/modules/propale/doc/pdf_azur_dolitab.modules.php`

**Interfaces:**
- Consumes: `Dolitab::dolitabType($line)` (retourne `null`/`'tab'`/`'subtitle'`/`'text'`, déjà public), propriété `$line->product_type` (déjà posée à `9` par `beforePDFCreation()` sur toute ligne dolitab), propriété `$line->dolitabSyntheticSubtotal` (déjà posée par `Dolitab::pdfInsertTabSubtotalRows()` sur la ligne de sous-total d'onglet).
- Produces: méthode privée `pdf_azur_dolitab::dolitabShouldBlankColumn($line, $isTotalColumn)` — utilisée par cette tâche uniquement, pas par la tâche 3.

- [ ] **Step 1: Inclure la classe Dolitab**

Dans `custom-modules/dolitab/core/modules/propale/doc/pdf_azur_dolitab.modules.php`, remplacer :

```php
require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
```

par :

```php
require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';

dol_include_once('/dolitab/class/dolitab.class.php');
```

- [ ] **Step 2: Ajouter la méthode de politique de blanchiment**

Reproduit exactement la logique de `ActionsDolitab::blankDolitabColumn()` (`custom-modules/dolitab/class/actions_dolitab.class.php`), en appel direct plutôt que via un hook.

Remplacer :

```php
		// Get source company
		$this->emetteur = $mysoc;
		if (empty($this->emetteur->country_code)) {
			$this->emetteur->country_code = substr($langs->defaultlang, -2); // By default, if was not defined
		}
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
	/**
	 *  Function to build pdf onto disk
```

par :

```php
		// Get source company
		$this->emetteur = $mysoc;
		if (empty($this->emetteur->country_code)) {
			$this->emetteur->country_code = substr($langs->defaultlang, -2); // By default, if was not defined
		}
	}

	/**
	 * Reproduit la politique de blanchiment des colonnes Qte/PU/TVA/Total pour
	 * les lignes-marqueurs dolitab (onglet/sous-titre/texte) et les lignes de
	 * sous-total d'onglet synthetiques, en appel direct plutot que via un hook
	 * tiers -- cf. ActionsDolitab::blankDolitabColumn() dans custom/dolitab,
	 * dont cette methode reprend exactement la logique.
	 *
	 * @param  object $line          objet ligne (object->lines[i])
	 * @param  bool   $isTotalColumn true pour Total HT : ne blanchit jamais une
	 *                                ligne de sous-total synthetique (son
	 *                                montant doit s'afficher)
	 * @return bool                  true si la colonne doit etre videe
	 */
	private function dolitabShouldBlankColumn($line, $isTotalColumn)
	{
		if ((int) (isset($line->product_type) ? $line->product_type : 0) !== 9) {
			return false; // pas une ligne pleine largeur dolitab : rendu standard
		}
		if (Dolitab::dolitabType($line) === null && empty($line->dolitabSyntheticSubtotal)) {
			return false; // ligne "titre" product_type=9 non geree par dolitab : rendu standard
		}
		if ($isTotalColumn && !empty($line->dolitabSyntheticSubtotal)) {
			return false; // ligne de sous-total : le vrai montant doit s'afficher
		}
		return true;
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
	/**
	 *  Function to build pdf onto disk
```

- [ ] **Step 3: Blanchir la colonne TVA**

Remplacer :

```php
					if (!getDolGlobalString('MAIN_GENERATE_DOCUMENTS_WITHOUT_VAT') && !getDolGlobalString('MAIN_GENERATE_DOCUMENTS_WITHOUT_VAT_COLUMN')) {
						$vat_rate = pdf_getlinevatrate($object, $i, $outputlangs, $hidedetails);
						$pdf->SetXY($this->posxtva - 5, $curY);
						$pdf->MultiCell($this->posxup - $this->posxtva + 4, 3, $vat_rate, 0, 'R');
					}
```

par :

```php
					if (!getDolGlobalString('MAIN_GENERATE_DOCUMENTS_WITHOUT_VAT') && !getDolGlobalString('MAIN_GENERATE_DOCUMENTS_WITHOUT_VAT_COLUMN')) {
						$vat_rate = $this->dolitabShouldBlankColumn($object->lines[$i], false) ? '' : pdf_getlinevatrate($object, $i, $outputlangs, $hidedetails);
						$pdf->SetXY($this->posxtva - 5, $curY);
						$pdf->MultiCell($this->posxup - $this->posxtva + 4, 3, $vat_rate, 0, 'R');
					}
```

- [ ] **Step 4: Blanchir la colonne PU HT**

Remplacer :

```php
					// Unit price before discount
					$up_excl_tax = pdf_getlineupexcltax($object, $i, $outputlangs, $hidedetails);
```

par :

```php
					// Unit price before discount
					$up_excl_tax = $this->dolitabShouldBlankColumn($object->lines[$i], false) ? '' : pdf_getlineupexcltax($object, $i, $outputlangs, $hidedetails);
```

- [ ] **Step 5: Blanchir la colonne Qté**

Remplacer :

```php
					// Quantity
					$qty = pdf_getlineqty($object, $i, $outputlangs, $hidedetails);
```

par :

```php
					// Quantity
					$qty = $this->dolitabShouldBlankColumn($object->lines[$i], false) ? '' : pdf_getlineqty($object, $i, $outputlangs, $hidedetails);
```

- [ ] **Step 6: Blanchir la colonne Total HT (sauf ligne de sous-total)**

Remplacer :

```php
					// Total HT line
					$total_excl_tax = pdf_getlinetotalexcltax($object, $i, $outputlangs, $hidedetails);
```

par :

```php
					// Total HT line
					$total_excl_tax = $this->dolitabShouldBlankColumn($object->lines[$i], true) ? '' : pdf_getlinetotalexcltax($object, $i, $outputlangs, $hidedetails);
```

- [ ] **Step 7: Vérifier la syntaxe PHP**

Run: `php -l custom-modules/dolitab/core/modules/propale/doc/pdf_azur_dolitab.modules.php`
Expected: `No syntax errors detected`

- [ ] **Step 8: Vérification manuelle Docker — blanchiment des colonnes**

- [ ] Devis avec : un onglet, un sous-titre marqué "sous-total" actif, une ligne de texte libre dolitab, un produit compté dans le sous-total, un produit exclu du sous-total. Générer le PDF avec le modèle `azur_dolitab`.
- [ ] Colonnes TVA/PU HT/Qté/Total HT **vides** sur la ligne onglet, la ligne sous-titre et la ligne de texte libre.
- [ ] La ligne de sous-total d'onglet (synthétique, en fin de section) affiche bien son montant dans la colonne Total HT — elle n'est PAS blanchie.
- [ ] Les lignes produit normales (comptée et exclue) affichent leurs colonnes normalement, comme avec le modèle azur standard.
- [ ] Comparer avec le même devis généré via InfraSPack (modèle existant + hooks) : comportement de blanchiment identique.

- [ ] **Step 9: Commit**

```bash
git add custom-modules/dolitab/core/modules/propale/doc/pdf_azur_dolitab.modules.php
git commit -m "feat: blanchiment des colonnes sur les lignes-marqueurs (modele PDF natif)"
```

---

### Task 3: Fond plein-largeur sur les bandeaux et lignes de sous-total

**Files:**
- Modify: `custom-modules/dolitab/core/modules/propale/doc/pdf_azur_dolitab.modules.php`

**Interfaces:**
- Consumes: `Dolitab::isValidHexColor($color)`, `Dolitab::hexToRgb($hex)` (déjà publiques), propriété `$line->dolitabPdfFillColor` (déjà posée par `ActionsDolitab::beforePDFCreation()` via `Dolitab::pdfRowFillMap()`, aucun changement necessaire de ce côté).
- Produces: rien consommé par une tâche suivante — dernière modification de logique du fichier.

- [ ] **Step 1: Dessiner le rectangle de fond avant la description (premier appel)**

Remplacer :

```php
					// Description of product line
					$curX = $this->posxdesc - 1;

					$pdf->startTransaction();
					pdf_writelinedesc($pdf, $object, $i, $outputlangs, $this->posxpicture - $curX, 3, $curX, $curY, $hideref, $hidedesc);
```

par :

```php
					// Description of product line
					$curX = $this->posxdesc - 1;

					// Fond plein-largeur dolitab (onglets/sous-titres/lignes comptees dans un
					// sous-total) : dessine AVANT l'ecriture de la description pour rester
					// derriere le texte. Coherent avec ActionsDolitab::pdf_writelinedesc()
					// (chemin InfraSPack), mais en appel direct : pas besoin de hook ici, le
					// modele connait deja ses propres marges.
					$dolitabFillColor = isset($object->lines[$i]->dolitabPdfFillColor) ? $object->lines[$i]->dolitabPdfFillColor : '';
					if (Dolitab::isValidHexColor($dolitabFillColor)) {
						list($dolitabR, $dolitabG, $dolitabB) = Dolitab::hexToRgb($dolitabFillColor);
						$dolitabFillWidth = $this->page_largeur - $this->marge_gauche - $this->marge_droite;
						$pdf->RoundedRect($this->marge_gauche, $curY, $dolitabFillWidth, 3, 0.001, '1111', 'F', array(), array($dolitabR, $dolitabG, $dolitabB));
					}

					$pdf->startTransaction();
					pdf_writelinedesc($pdf, $object, $i, $outputlangs, $this->posxpicture - $curX, 3, $curX, $curY, $hideref, $hidedesc);
```

- [ ] **Step 2: Dessiner le rectangle de fond avant la description (nouvelle page après rollback)**

Remplacer :

```php
						$pdf->setPageOrientation('', true, $heightforfooter); // The only function to edit the bottom margin of current page to set it.
						pdf_writelinedesc($pdf, $object, $i, $outputlangs, $this->posxpicture - $curX, 3, $curX, $curY, $hideref, $hidedesc);
```

par :

```php
						$pdf->setPageOrientation('', true, $heightforfooter); // The only function to edit the bottom margin of current page to set it.
						if (Dolitab::isValidHexColor($dolitabFillColor)) {
							$pdf->RoundedRect($this->marge_gauche, $curY, $dolitabFillWidth, 3, 0.001, '1111', 'F', array(), array($dolitabR, $dolitabG, $dolitabB));
						}
						pdf_writelinedesc($pdf, $object, $i, $outputlangs, $this->posxpicture - $curX, 3, $curX, $curY, $hideref, $hidedesc);
```

- [ ] **Step 3: Vérifier la syntaxe PHP**

Run: `php -l custom-modules/dolitab/core/modules/propale/doc/pdf_azur_dolitab.modules.php`
Expected: `No syntax errors detected`

- [ ] **Step 4: Vérification manuelle Docker — fond plein-largeur**

- [ ] Même devis que la tâche 2, modèle `azur_dolitab` : le fond coloré des bandeaux onglet/sous-titre, et des lignes produit comptées dans un sous-total, s'étend jusqu'au bord droit de la page (pas seulement la colonne description).
- [ ] Comparer avec le rendu InfraSPack équivalent (déjà validé en v2c) : rendu visuellement identique.
- [ ] Un devis **sans** onglet dolitab généré avec le modèle natif ne présente aucun fond parasite nulle part.
- [ ] Un sous-titre dont le sous-total n'est PAS activé n'a pas de fond sur ses lignes de contenu (seul le bandeau du sous-titre lui-même, s'il a une couleur, est teinté).
- [ ] Un devis avec description de ligne assez longue pour provoquer un saut de page en cours de ligne : le fond suit correctement sur la page suivante (pas de bande tronquée ou dédoublée).

- [ ] **Step 5: Commit**

```bash
git add custom-modules/dolitab/core/modules/propale/doc/pdf_azur_dolitab.modules.php
git commit -m "feat: fond PDF plein-largeur sur le modele natif (parite avec le chemin InfraSPack)"
```

---

### Task 4: Version, documentation, ChangeLog

**Files:**
- Modify: `custom-modules/dolitab/core/modules/modDolitab.class.php` (`$this->version`)
- Modify: `custom-modules/dolitab/README.md`
- Modify: `docs/dolitab/HANDOFF-2026-08-29.md`
- Modify: `custom-modules/dolitab/ChangeLog.md`

**Interfaces:**
- Consumes: rien de nouveau — cette tâche ne touche à aucun comportement, uniquement de la documentation et le numéro de version.
- Produces: rien consommé ailleurs — dernière tâche du plan.

- [ ] **Step 1: Bump de version du module**

Dans `custom-modules/dolitab/core/modules/modDolitab.class.php`, remplacer :

```php
		$this->version = '1.3.0';
```

par :

```php
		$this->version = '1.4.0';
```

Pas de changement du cache-buster JS/CSS (`$v` dans `ActionsDolitab::addHtmlHeader()`) : cette feature est 100% PDF/backend, aucun fichier JS/CSS n'est modifié par ce plan.

Pas de changement de `$this->need_dolibarr_version = array(18, 0);` : c'est un plancher minimum pour l'ensemble du module, pas une cible — il reste valide.

Run: `php -l custom-modules/dolitab/core/modules/modDolitab.class.php`
Expected: `No syntax errors detected`

- [ ] **Step 2: Mettre à jour la cible de version documentée (23.0.2 → 24.0.0)**

Dans `custom-modules/dolitab/README.md`, remplacer :

```
- Dolibarr ≥ 18 (testé sur 23.0.2)
```

par :

```
- Dolibarr ≥ 18 (testé sur 24.0.0)
```

Dans `docs/dolitab/HANDOFF-2026-08-29.md`, remplacer :

```
Le client (CENTRIS, support technique d'événements) rédige ses devis (propositions
commerciales / « propale ») dans Dolibarr **23.0.2**. Historiquement il utilisait un
```

par :

```
Le client (CENTRIS, support technique d'événements) rédige ses devis (propositions
commerciales / « propale ») dans Dolibarr **24.0.0**. Historiquement il utilisait un
```

- [ ] **Step 3: Documenter le modèle natif dans le README**

Dans `custom-modules/dolitab/README.md`, section `## PDF`, remplacer :

```
Aucun modèle PDF n'est ajouté ni modifié. Rendu limité à la largeur de la colonne
description (pas de bande edge-to-edge) — un modèle PDF dédié serait nécessaire
pour ça, hors périmètre actuel.
```

par :

```
Un modèle PDF dédié (`azur_dolitab`) est fourni par le module depuis la 1.4.0 —
voir section « Modèle PDF natif » ci-dessous. En dehors de ce modèle, avec un
autre modèle actif (azur standard, sponge, InfraSPack sans hooks, etc.), le
rendu reste limité à la largeur de la colonne description (pas de bande
edge-to-edge).
```

Après la section `### v2c — sous-total de sous-titre à la carte` (juste avant `## Tests`), ajouter :

```markdown
### Modèle PDF natif — indépendance vis-à-vis d'InfraSPack

Depuis la 1.4.0, le module fournit son propre modèle de document PDF pour les
propales : **azur_dolitab**, fork du modèle standard Dolibarr `azur`. Il rend
les onglets/sous-titres/sous-totaux dolitab (colonnes blanchies sur les
lignes-marqueurs, fond plein-largeur) **sans nécessiter InfraSPack ni aucun
autre module tiers**.

- Il n'est pas activé par défaut : sélectionnez-le dans Configuration →
  Propositions commerciales → Modèles de documents, comme n'importe quel autre
  modèle.
- Le chemin InfraSPack existant (hooks `pdf_getlineqty`, `pdf_writelinedesc`,
  etc.) reste disponible en parallèle, sans changement — utile notamment si
  vous avez besoin de la fusion PDF (ajout de CGV) qu'InfraSPack propose et
  que `azur_dolitab` ne fournit pas.
- Le fond plein-largeur et le blanchiment des colonnes fonctionnent
  identiquement avec `azur_dolitab`, qu'InfraSPack soit installé ou non.

> **Mise à jour depuis une version < 1.4.0** : désactiver puis réactiver le
> module une fois — cela déclare le modèle `azur_dolitab` auprès de Dolibarr
> (sans quoi il n'apparaît pas dans la liste des modèles de documents).
```

- [ ] **Step 4: Mettre à jour la checklist d'intégration manuelle**

Dans `custom-modules/dolitab/README.md`, section `## Checklist d'intégration manuelle`, ajouter à la fin :

```
- [ ] modèle « azur_dolitab » sélectionnable dans Config > Propales > Modèles
      de documents ; PDF généré identique au rendu InfraSPack pour un même
      devis (colonnes blanchies, fond plein-largeur, sous-totaux)
```

- [ ] **Step 5: Mettre à jour les limites connues**

Dans `custom-modules/dolitab/README.md`, section `## Limites connues`, remplacer :

```
- Le fond PDF pleine largeur dépend du hook InfraSPack `pdf_writelinedesc` :
  sans InfraSPack actif, seul le fond HTML existant (limité à la colonne
  description) s'applique — dégradation propre, pas une panne.
```

par :

```
- Le fond PDF pleine largeur dépend du hook InfraSPack `pdf_writelinedesc` **si
  le modèle InfraSPack est utilisé** : sans InfraSPack actif ni le modèle natif
  `azur_dolitab` sélectionné, seul le fond HTML existant (limité à la colonne
  description) s'applique — dégradation propre, pas une panne.
- Le modèle natif `azur_dolitab` duplique le code du modèle standard Dolibarr
  `azur` (24.0.0) : une mise à jour de sécurité ou un correctif appliqué en
  amont sur `pdf_azur.modules.php` ne sera pas répercuté automatiquement ici.
  À vérifier lors des montées de version Dolibarr.
- Le modèle natif ne gère pas la fusion PDF (ex. ajout de CGV) — les
  utilisateurs qui en ont besoin gardent InfraSPack.
```

- [ ] **Step 6: ChangeLog**

Dans `custom-modules/dolitab/ChangeLog.md`, ajouter en tête (juste après le titre `# ChangeLog — dolitab`) :

```markdown
## 1.4.0 - 2026-08-31
- Nouveau modèle de document PDF pour les propales, **azur_dolitab** (fork du
  modèle standard Dolibarr azur), rendant les onglets/sous-titres/sous-totaux
  dolitab sans dépendre d'InfraSPack : colonnes Qté/PU/TVA/Total HT blanchies
  sur les lignes-marqueurs, fond plein-largeur sur les bandeaux et les lignes
  comptées dans un sous-total. Non activé par défaut (à sélectionner dans
  Config > Propales > Modèles de documents). Le chemin InfraSPack existant est
  inchangé et reste utilisable en parallèle.
- Cible Dolibarr documentée mise à jour : 23.0.2 → 24.0.0 (version réellement
  utilisée par l'environnement de développement).

```

- [ ] **Step 7: Commit**

```bash
git add custom-modules/dolitab/core/modules/modDolitab.class.php \
        custom-modules/dolitab/README.md \
        docs/dolitab/HANDOFF-2026-08-29.md \
        custom-modules/dolitab/ChangeLog.md
git commit -m "docs: modele PDF natif azur_dolitab, cible Dolibarr 24.0.0, version 1.4.0"
```
