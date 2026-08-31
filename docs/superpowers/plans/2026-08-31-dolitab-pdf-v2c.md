# Dolitab v2c Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Sous-total de sous-titre à la carte (exclusion de ligne, montant inline sur le bandeau, surlignage des lignes comptées) et bandeaux/lignes de sous-total d'onglet en pleine largeur dans le PDF — sans forker InfraSPack.

**Architecture:** Extension de la couche de logique pure (`Dolitab`) avec un nouvel extrafield d'exclusion par ligne, une carte de couleurs de fond calculée une fois par génération PDF, et un nouveau hook InfraSPack (`pdf_writelinedesc`) qui dessine ces fonds nativement sur le canevas TCPDF. Côté écran, la même donnée (recalculée côté serveur) pilote une décoration purement client (`dolitab.js`) des lignes produit natives, sans toucher à leur rendu Dolibarr.

**Tech Stack:** PHP 7.4+/Dolibarr 23.0.2 (module `custom/dolitab`), JS vanilla (`dolitab.js`), PHPUnit 10 (logique pure), Vitest 2 + jsdom (JS).

## Global Constraints

- Spec de référence : `docs/superpowers/specs/2026-08-31-dolitab-pdf-v2c-design.md` (v2c). Prédécesseur : v2b, déjà mergée (module en version 1.2.1).
- PHPUnit (`tests/php/DolitabTest.php`) : jamais exécuté par l'agent (préférence utilisateur explicite, économie de tokens — cf. mémoire `dont-self-run-phpunit`). Chaque tâche qui ajoute des tests PHPUnit se termine par une étape "à faire vérifier par l'utilisateur en Docker", jamais par une exécution directe.
- Vitest (`tests/js/dolitab.test.js`) : exécutable localement par l'agent (`cd tests/js && npx vitest run`), à lancer réellement après chaque tâche JS.
- `php -l` (lint seul, pas de tests) est exécutable localement par l'agent sur chaque fichier PHP modifié — à faire systématiquement après édition.
- Commits : l'agent ne lance jamais `git commit` lui-même. Chaque tâche se termine par une commande à copier-coller pour l'utilisateur.
- **Ordre de calcul obligatoire dans `beforePDFCreation()` (Tâche 5), à ne jamais inverser :**
  1. `Dolitab::pdfRowFillMap()` sur le tableau **juste après `pdfLineOrder()` + clonage**, avant toute insertion de ligne synthétique (la ligne de sous-total d'onglet partage l'`id` de son marqueur — l'appeler après ferait croire à `buildTree()` qu'il y a deux onglets).
  2. `Dolitab::pdfInsertTabSubtotalRows()` ensuite, **avant** la boucle qui réécrit les descriptions des marqueurs en HTML (cette fonction lit `Dolitab::label()` sur le marqueur d'onglet, qui doit encore porter son libellé brut — même contrainte qu'en v2b).
  3. La boucle de réécriture des descriptions tourne en dernier, et saute les lignes synthétiques (déjà entièrement mises en forme).
  Cet ordre est vérifié par un test PHPUnit dédié (Tâche 3, `testPdfInsertTabSubtotalRowsStampsFillColorDirectly` + `testPdfRowFillMapCalledAfterInsertionWouldMisreadBlocks`), pas seulement documenté en commentaire.
- Renommages actés en spec (ne pas en proposer d'autres) : `pdfInsertSubtotalRows` → `pdfInsertTabSubtotalRows` ; `pdfSubtotalRowHtml($level, ...)` → `pdfTabSubtotalRowHtml($label, $color, $plain)` (paramètre `$level` retiré, branche `'subtitle'` supprimée).
- Version du module (`modDolitab::$this->version`) et cache-buster JS/CSS (`$v` dans `ActionsDolitab::addHtmlHeader()`) : `1.3.0`.
- Point d'incertitude documenté en spec §11 : la cellule HTML exacte où injecter le toggle par ligne à l'écran. La Tâche 7 utilise `.linecolht` comme hypothèse de travail (classe Dolibarr déjà utilisée par les fixtures de test existantes dans ce dépôt) et prévoit un point de décision explicite si elle ne convient pas en Docker.

---

### Task 1: Extrafield d'exclusion + `Dolitab::subtotalExcluded()` + `buildTree()` étendue

**Files:**
- Modify: `custom-modules/dolitab/core/modules/modDolitab.class.php`
- Modify: `custom-modules/dolitab/class/dolitab.class.php`
- Test: `custom-modules/dolitab/tests/php/DolitabTest.php`

**Interfaces:**
- Produces: `Dolitab::subtotalExcluded($line): bool` ; `buildTree()` groupes enrichis de `color` (string), `subtotalEnabled` (bool), `includedLines`/`excludedLines` (array de lignes) ; `subtotalHT` du groupe n'agrège plus que les lignes incluses.

- [ ] **Step 1: Bumper la version du module et enregistrer le nouvel extrafield**

Dans `custom-modules/dolitab/core/modules/modDolitab.class.php` :

```php
		$this->version = '1.3.0';
```

Et dans `init()`, juste après la ligne `dolitab_pdf_subtotal` :

```php
		$extrafields->addExtraField('dolitab_pdf_subtotal', 'Dolitab - afficher le sous-total PDF', 'boolean', 105, 1, 'propaldet', 0, 0, '1', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_subtotal_exclude', 'Dolitab - exclure du sous-total', 'boolean', 106, 1, 'propaldet', 0, 0, '0', '', 1, '', 0);
```

- [ ] **Step 2: `php -l` sur le fichier modifié**

Run: `php -l custom-modules/dolitab/core/modules/modDolitab.class.php`
Expected: `No syntax errors detected`

- [ ] **Step 3: Écrire les tests `subtotalExcluded()`**

Dans `tests/php/DolitabTest.php`, ajouter après `testSubtotalEnabledFalseWhenExplicitlyZero()` :

```php
	public function testSubtotalExcludedDefaultsFalseWhenUnset()
	{
		$line = L(array('total_ht' => 10.0));
		$this->assertFalse(Dolitab::subtotalExcluded($line));
	}

	public function testSubtotalExcludedTrueWhenExplicitlyOne()
	{
		$line = L(array('array_options' => opt(array('dolitab_subtotal_exclude' => 1))));
		$this->assertTrue(Dolitab::subtotalExcluded($line));
	}

	public function testSubtotalExcludedFalseWhenExplicitlyZero()
	{
		$line = L(array('array_options' => opt(array('dolitab_subtotal_exclude' => 0))));
		$this->assertFalse(Dolitab::subtotalExcluded($line));
	}
```

- [ ] **Step 4: Implémenter `Dolitab::subtotalExcluded()`**

Dans `class/dolitab.class.php`, juste après `subtotalEnabled()` :

```php
	/**
	 * true si cette ligne (produit/service) est explicitement exclue du
	 * sous-total de son sous-titre parent. Une valeur absente/vide (ligne
	 * creee avant v2c, ou tout autre marqueur) est traitee comme incluse.
	 *
	 * @param  object $line
	 * @return bool
	 */
	public static function subtotalExcluded($line)
	{
		$v = self::opt($line, 'dolitab_subtotal_exclude');
		return $v !== null && $v !== '' && (int) $v !== 0;
	}
```

- [ ] **Step 5: Écrire les tests `buildTree()` étendue**

Ajouter après `testBuildTree()` :

```php
	public function testBuildTreeSeparatesIncludedAndExcludedLines()
	{
		$lines = array(
			L(array('id' => 10, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 11, 'description' => 'Sono', 'array_options' => opt(array(
				'dolitab_type' => 'subtitle', 'dolitab_color' => '#4F81BD',
			)))),
			L(array('id' => 12, 'total_ht' => 100.0)),
			L(array('id' => 13, 'total_ht' => 40.0, 'array_options' => opt(array('dolitab_subtotal_exclude' => 1)))),
		);
		$tree = Dolitab::buildTree($lines);
		$g = $tree['tabs'][0]['groups'][1]; // groupe "Sono"
		$this->assertSame('#4F81BD', $g['color']);
		$this->assertTrue($g['subtotalEnabled']);
		$this->assertCount(1, $g['includedLines']);
		$this->assertCount(1, $g['excludedLines']);
		$this->assertSame(12, $g['includedLines'][0]->id);
		$this->assertSame(13, $g['excludedLines'][0]->id);
		$this->assertSame(100.0, $g['subtotalHT']); // exclut la ligne 13
	}

	public function testBuildTreePretabGroupHasNoSubtotal()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 2, 'total_ht' => 20.0)), // groupe implicite (avant le 1er sous-titre)
		);
		$tree = Dolitab::buildTree($lines);
		$g0 = $tree['tabs'][0]['groups'][0];
		$this->assertNull($g0['subtitleLineid']);
		$this->assertSame('', $g0['color']);
		$this->assertFalse($g0['subtotalEnabled']);
		$this->assertCount(1, $g0['includedLines']);
	}
```

- [ ] **Step 6: Étendre `buildTree()`**

Dans `class/dolitab.class.php`, remplacer le corps de `buildTree()` :

```php
	public static function buildTree(array $lines)
	{
		$tabPos = self::tabPositions($lines);
		$firstTab = empty($tabPos) ? count($lines) : $tabPos[0];

		$tree = array('pretab' => array_slice($lines, 0, $firstTab), 'tabs' => array());

		foreach ($tabPos as $tp) {
			list($bs, $be) = self::blockRange($lines, $tp);
			$marker = $lines[$tp];
			$tab = array(
				'lineid' => (int) (isset($marker->id) ? $marker->id : 0),
				'label' => self::label($marker),
				'color' => self::lineColor($marker),
				'pageBreak' => (bool) self::opt($marker, 'dolitab_page_break'),
				'groups' => array(),
				'subtotalHT' => self::subtotalHT($lines, $bs + 1, $be),
			);

			$g = self::emptyGroup();
			for ($i = $bs + 1; $i < $be; $i++) {
				$l = $lines[$i];
				if (self::isSubtitle($l)) {
					$tab['groups'][] = $g;
					$g = self::emptyGroup($l);
				} else {
					$g['lines'][] = $l;
					if (self::subtotalExcluded($l)) {
						$g['excludedLines'][] = $l;
					} else {
						$g['includedLines'][] = $l;
						$g['subtotalHT'] += (float) (isset($l->total_ht) ? $l->total_ht : 0);
					}
				}
			}
			$tab['groups'][] = $g;

			$tree['tabs'][] = $tab;
		}
		return $tree;
	}

	/**
	 * Groupe vide de buildTree() : sans sous-titre (groupe "avant le 1er
	 * sous-titre", jamais de sous-total) si $subtitleMarker est null, sinon
	 * initialise ses metadonnees depuis le marqueur.
	 *
	 * @param  object|null $subtitleMarker
	 * @return array
	 */
	private static function emptyGroup($subtitleMarker = null)
	{
		if ($subtitleMarker === null) {
			return array(
				'subtitleLineid' => null,
				'label' => null,
				'color' => '',
				'subtotalEnabled' => false,
				'lines' => array(),
				'includedLines' => array(),
				'excludedLines' => array(),
				'subtotalHT' => 0.0,
			);
		}
		return array(
			'subtitleLineid' => (int) $subtitleMarker->id,
			'label' => self::label($subtitleMarker),
			'color' => self::lineColor($subtitleMarker),
			'subtotalEnabled' => self::subtotalEnabled($subtitleMarker),
			'lines' => array(),
			'includedLines' => array(),
			'excludedLines' => array(),
			'subtotalHT' => 0.0,
		);
	}
```

- [ ] **Step 7: `php -l` sur le fichier modifié**

Run: `php -l custom-modules/dolitab/class/dolitab.class.php`
Expected: `No syntax errors detected`

- [ ] **Step 8: Faire vérifier les tests PHPUnit par l'utilisateur**

Ne pas lancer PHPUnit soi-même. Demander à l'utilisateur de lancer, en Docker :

```bash
docker compose exec -T dolibarr php /var/www/html/custom/dolitab/tests/php/phpunit.phar \
  --configuration /var/www/html/custom/dolitab/tests/php/phpunit.xml
```

Expected: tous les tests passent, y compris les 5 nouveaux et `testBuildTree()` (inchangé, doit toujours passer avec les nouveaux champs ajoutés autour).

- [ ] **Step 9: Commit**

```bash
git add custom-modules/dolitab/core/modules/modDolitab.class.php custom-modules/dolitab/class/dolitab.class.php custom-modules/dolitab/tests/php/DolitabTest.php
git commit -m "feat: extrafield d'exclusion de ligne + buildTree() distingue lignes incluses/exclues"
```

---

### Task 2: `Dolitab::hexToRgb()` + `Dolitab::pdfRowFillMap()`

**Files:**
- Modify: `custom-modules/dolitab/class/dolitab.class.php`
- Test: `custom-modules/dolitab/tests/php/DolitabTest.php`

**Interfaces:**
- Consumes: `buildTree()` étendue (Tâche 1), `lighten()` (privée, existante).
- Produces: `Dolitab::hexToRgb($hex): int[3]` ; `Dolitab::pdfRowFillMap(array $orderedLines): array<int,string>` (lineid => '#RRGGBB'), **à appeler uniquement sur la sortie de `pdfLineOrder()`, jamais après `pdfInsertTabSubtotalRows()`** (cf. Global Constraints).

- [ ] **Step 1: Écrire les tests `hexToRgb()`**

Ajouter en fin de `tests/php/DolitabTest.php` (avant l'accolade fermante de la classe) :

```php
	public function testHexToRgb()
	{
		$this->assertSame(array(79, 129, 189), Dolitab::hexToRgb('#4F81BD'));
		$this->assertSame(array(0, 0, 0), Dolitab::hexToRgb('#000000'));
		$this->assertSame(array(255, 255, 255), Dolitab::hexToRgb('#ffffff')); // insensible a la casse
	}
```

- [ ] **Step 2: Implémenter `Dolitab::hexToRgb()`**

Dans `class/dolitab.class.php`, ajouter après `escape()`/`mbStrtoupper()` (avant `buildTree()`) :

```php
	/**
	 * Convertit une couleur hexa #RRGGBB en triplet RGB entier -- TCPDF attend
	 * un tableau [r,g,b], pas une chaine hexa.
	 *
	 * @param  string $hex #RRGGBB (suppose deja valide par l'appelant)
	 * @return int[]       [r, g, b]
	 */
	public static function hexToRgb($hex)
	{
		return array(
			hexdec(substr($hex, 1, 2)),
			hexdec(substr($hex, 3, 2)),
			hexdec(substr($hex, 5, 2)),
		);
	}
```

- [ ] **Step 3: `php -l` + faire vérifier ce test isolément n'est pas possible sans PHPUnit — passer directement à l'étape suivante (tests groupés en fin de tâche)**

Run: `php -l custom-modules/dolitab/class/dolitab.class.php`
Expected: `No syntax errors detected`

- [ ] **Step 4: Écrire les tests `pdfRowFillMap()`**

Ajouter à la suite :

```php
	public function testPdfRowFillMap()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab', 'dolitab_color' => '#E8A33D')))),
			L(array('id' => 2, 'array_options' => opt(array('dolitab_type' => 'subtitle', 'dolitab_color' => '#4F81BD')))),
			L(array('id' => 3, 'total_ht' => 100.0)),
			L(array('id' => 4, 'total_ht' => 40.0, 'array_options' => opt(array('dolitab_subtotal_exclude' => 1)))),
		);
		$fill = Dolitab::pdfRowFillMap($lines);

		$this->assertArrayNotHasKey(1, $fill); // marqueur 'tab' : jamais de fill (style "sobre" v2b conserve)
		$this->assertSame('#4F81BD', $fill[2]); // marqueur 'subtitle' : sa propre couleur
		$this->assertSame('#B0C6E1', $fill[3]); // ligne incluse : teinte claire (lighten('#4F81BD', 0.55))
		$this->assertArrayNotHasKey(4, $fill); // ligne exclue : pas de fill
	}

	public function testPdfRowFillMapSubtitleDisabledKeepsBandeauButNoMemberFill()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 2, 'array_options' => opt(array(
				'dolitab_type' => 'subtitle', 'dolitab_color' => '#E8A33D', 'dolitab_pdf_subtotal' => 0,
			)))),
			L(array('id' => 3, 'total_ht' => 10.0)),
		);
		$fill = Dolitab::pdfRowFillMap($lines);
		$this->assertSame('#E8A33D', $fill[2]); // le bandeau reste colore meme sous-total desactive
		$this->assertArrayNotHasKey(3, $fill);  // pas de surlignage sur ses lignes
	}

	public function testPdfRowFillMapNoTabsIsEmpty()
	{
		$lines = array(L(array('id' => 1)), L(array('id' => 2)));
		$this->assertSame(array(), Dolitab::pdfRowFillMap($lines));
	}
```

- [ ] **Step 5: Implémenter `Dolitab::pdfRowFillMap()`**

Ajouter juste après `hexToRgb()` :

```php
	/**
	 * Calcule, pour chaque ligne d'un tableau deja regroupe par onglet (sortie
	 * de pdfLineOrder(), AVANT toute insertion de ligne synthetique -- voir la
	 * note d'ordre dans pdfInsertTabSubtotalRows()), la couleur de fond PDF a
	 * dessiner derriere elle.
	 *
	 * - Marqueur 'subtitle' : sa propre couleur (meme teinte que son bandeau).
	 * - Ligne incluse d'un groupe dont le sous-total est actif : teinte claire
	 *   (lighten() a 0.55, meme formule que l'ancien fond de ligne de sous-total v2b).
	 * - Tout le reste (marqueurs 'tab', lignes exclues, lignes hors sous-titre
	 *   ou sous un groupe desactive) : absent de la map, aucun fond.
	 *
	 * @param  array $orderedLines Sortie de pdfLineOrder() -- PAS pdfInsertTabSubtotalRows()
	 * @return array<int,string>   lineid => '#RRGGBB'
	 */
	public static function pdfRowFillMap(array $orderedLines)
	{
		$tree = self::buildTree($orderedLines);
		$fill = array();
		foreach ($tree['tabs'] as $tab) {
			foreach ($tab['groups'] as $g) {
				if ($g['subtitleLineid'] !== null && self::isValidHexColor($g['color'])) {
					$fill[$g['subtitleLineid']] = $g['color'];
				}
				if (empty($g['subtotalEnabled']) || !self::isValidHexColor($g['color'])) {
					continue;
				}
				$tint = self::lighten($g['color'], 0.55);
				foreach ($g['includedLines'] as $l) {
					$fill[(int) $l->id] = $tint;
				}
			}
		}
		return $fill;
	}
```

- [ ] **Step 6: `php -l` sur le fichier modifié**

Run: `php -l custom-modules/dolitab/class/dolitab.class.php`
Expected: `No syntax errors detected`

- [ ] **Step 7: Faire vérifier les tests PHPUnit par l'utilisateur (Docker, cf. Task 1 Step 8)**

- [ ] **Step 8: Commit**

```bash
git add custom-modules/dolitab/class/dolitab.class.php custom-modules/dolitab/tests/php/DolitabTest.php
git commit -m "feat: Dolitab::pdfRowFillMap() - carte des couleurs de fond PDF par ligne"
```

---

### Task 3: Montant inline (`pdfMarkerHtml`), renommage `pdfTabSubtotalRowHtml`/`pdfInsertTabSubtotalRows`

**Files:**
- Modify: `custom-modules/dolitab/class/dolitab.class.php`
- Test: `custom-modules/dolitab/tests/php/DolitabTest.php`

**Interfaces:**
- Consumes: `Dolitab::hexToRgb()`, `Dolitab::pdfRowFillMap()` (non utilisée directement ici mais dans le même fichier — pas de dépendance d'appel).
- Produces: `Dolitab::pdfMarkerHtml($type, $label, $color, $plain, $amountFmt = null)` (nouveau 5e paramètre, ignoré pour `$type === 'tab'`) ; `Dolitab::pdfTabSubtotalRowHtml($label, $color, $plain)` (remplace `pdfSubtotalRowHtml`) ; `Dolitab::pdfInsertTabSubtotalRows(array $ordered, $plain = false)` (remplace `pdfInsertSubtotalRows`, ne gère plus que le niveau onglet, stampe `dolitabPdfFillColor` sur la ligne synthétique qu'elle crée).

- [ ] **Step 1: Écrire les tests du montant inline sur `pdfMarkerHtml()`**

Ajouter après `testPdfMarkerHtmlTabDarkensPastelColorForLegibility()` :

```php
	public function testPdfMarkerHtmlSubtitleWithAmountInline()
	{
		$sub = Dolitab::pdfMarkerHtml('subtitle', 'Sonorisation', '#4F81BD', false, '1 234,56 €');
		$this->assertStringContainsString('Sonorisation — 1 234,56 €', $sub);
	}

	public function testPdfMarkerHtmlSubtitlePlainWithAmountInline()
	{
		$sub = Dolitab::pdfMarkerHtml('subtitle', 'Sonorisation', '#4F81BD', true, '1 234,56 €');
		$this->assertSame('> Sonorisation — 1 234,56 €', $sub);
	}

	public function testPdfMarkerHtmlSubtitleNullAmountOmitsSuffix()
	{
		$sub = Dolitab::pdfMarkerHtml('subtitle', 'Sonorisation', '#4F81BD', false, null);
		$this->assertStringNotContainsString('—', $sub);
	}

	public function testPdfMarkerHtmlTabIgnoresAmountParam()
	{
		$tab = Dolitab::pdfMarkerHtml('tab', 'Salle A', '#4F81BD', false, '999,00 €');
		$this->assertStringNotContainsString('999,00', $tab);
	}
```

- [ ] **Step 2: Run pour vérifier que la signature actuelle échoue**

Non applicable sans PHPUnit local — passer directement à l'implémentation (Step 3), ces tests seront vérifiés avec le reste à l'étape Docker de fin de tâche.

- [ ] **Step 3: Ajouter le paramètre `$amountFmt` à `pdfMarkerHtml()`**

Remplacer entièrement le corps de `pdfMarkerHtml()` dans `class/dolitab.class.php` :

```php
	/**
	 * Description formatee d'un marqueur pour le PDF (titre d'onglet ou sous-titre).
	 *
	 * @param  string      $type      'tab' | 'subtitle'
	 * @param  string      $label     libelle brut
	 * @param  string      $color     couleur hexa #RRGGBB
	 * @param  bool        $plain     true -> texte brut au lieu de HTML
	 * @param  string|null $amountFmt montant de sous-total deja formate, affiche sur
	 *                                la meme ligne que le libelle -- uniquement pour
	 *                                $type === 'subtitle' ; ignore pour 'tab' (l'onglet
	 *                                garde sa ligne de sous-total separee, v2b inchange)
	 * @return string
	 */
	public static function pdfMarkerHtml($type, $label, $color, $plain, $amountFmt = null)
	{
		$label = trim((string) $label);
		if (!self::isValidHexColor($color)) {
			$color = self::DEFAULT_COLOR;
		}
		if ($type === self::TYPE_TAB) {
			if ($plain) {
				return '=====  '.self::mbStrtoupper($label).'  =====';
			}
			// style sobre : texte simple gras/italique/souligne, pas de bandeau plein.
			// $color sert ici de couleur de TEXTE sur fond blanc (page PDF) : une
			// couleur pastel trop claire y serait illisible -> on l'assombrit juste
			// assez pour rester lisible, sans perdre la teinte choisie.
			$textColor = self::darkenForContrastOnWhite($color);
			return '<div style="font-weight:bold;font-style:italic;border-bottom:0.5px solid '.$textColor.';color:'.$textColor.';">'
				.self::escape($label).'</div>';
		}
		// subtitle : bandeau plein ; le montant du sous-total, si fourni, s'affiche
		// sur la meme ligne que le libelle (v2c -- remplace la ligne separee v2b).
		$text = $label;
		if ($amountFmt !== null && $amountFmt !== '') {
			$text .= ' — '.$amountFmt;
		}
		if ($plain) {
			return '> '.$text;
		}
		$onColor = self::readableTextColor($color);
		return '<div style="background-color:'.$color.';color:'.$onColor.';font-weight:bold;font-style:italic;padding:2px 4px;">'
			.self::escape($text).'</div>';
	}
```

- [ ] **Step 4: `php -l` sur le fichier modifié**

Run: `php -l custom-modules/dolitab/class/dolitab.class.php`
Expected: `No syntax errors detected`

- [ ] **Step 5: Renommer `pdfSubtotalRowHtml` en `pdfTabSubtotalRowHtml` et supprimer la branche sous-titre**

Remplacer entièrement la méthode `pdfSubtotalRowHtml()` :

```php
	/**
	 * Description formatee de la ligne de sous-total d'onglet (synthetique).
	 * Ne gere plus le niveau sous-titre depuis la v2c : son montant s'affiche
	 * desormais inline sur son propre bandeau, voir pdfMarkerHtml().
	 *
	 * @param  string $label libelle du marqueur d'onglet
	 * @param  string $color couleur hexa #RRGGBB du marqueur d'onglet
	 * @param  bool   $plain true -> texte brut au lieu de HTML
	 * @return string
	 */
	public static function pdfTabSubtotalRowHtml($label, $color, $plain)
	{
		$text = 'Sous-total '.trim((string) $label);
		if ($plain) {
			return '> '.$text;
		}
		if (!self::isValidHexColor($color)) {
			$color = self::DEFAULT_COLOR;
		}
		$onColor = self::readableTextColor($color);
		return '<div style="background-color:'.$color.';color:'.$onColor.';font-weight:bold;font-style:italic;padding:2px 4px;">'
			.self::escape($text).'</div>';
	}
```

- [ ] **Step 6: Remplacer les tests de l'ancienne `pdfSubtotalRowHtml()`**

Dans `tests/php/DolitabTest.php`, remplacer `testPdfSubtotalRowHtmlTabAndSubtitleShades()` et `testPdfSubtotalRowHtmlPlain()` par :

```php
	public function testPdfTabSubtotalRowHtml()
	{
		$tab = Dolitab::pdfTabSubtotalRowHtml('Salle A', '#E8A33D', false);
		$this->assertStringContainsString('background-color:#E8A33D', $tab);
		$this->assertStringContainsString('color:'.Dolitab::readableTextColor('#E8A33D'), $tab);
		$this->assertStringContainsString('Sous-total Salle A', $tab);
	}

	public function testPdfTabSubtotalRowHtmlPlain()
	{
		$out = Dolitab::pdfTabSubtotalRowHtml('Salle A', '#4F81BD', true);
		$this->assertSame('> Sous-total Salle A', $out);
	}
```

- [ ] **Step 7: Renommer `pdfInsertSubtotalRows` en `pdfInsertTabSubtotalRows` et retirer le niveau sous-titre**

Remplacer entièrement `pdfInsertSubtotalRows()` et `appendSubtotalRow()` :

```php
	/**
	 * Insere une ligne de sous-total synthetique (non persistee) en fin de
	 * chaque bloc d'onglet dont dolitab_pdf_subtotal est actif, agregeant TOUT
	 * le contenu du bloc (sous-titres et lignes exclues du sous-total de
	 * sous-titre compris -- l'exclusion par ligne ne s'applique qu'au niveau
	 * sous-titre, voir Dolitab::subtotalExcluded()). Le niveau sous-titre n'a
	 * plus de ligne synthetique depuis la v2c : voir pdfMarkerHtml().
	 *
	 * IMPORTANT (ordre d'appel, cf. Global Constraints du plan) :
	 * - a appeler APRES Dolitab::pdfRowFillMap() (et apres avoir stampe son
	 *   resultat sur les lignes) -- la ligne inseree ici est un CLONE du
	 *   marqueur d'onglet et partage donc son id ; l'appeler avant ferait
	 *   croire a un futur buildTree()/pdfRowFillMap() sur ce meme tableau
	 *   qu'il y a deux marqueurs 'tab', coupant le bloc en deux a tort.
	 * - a appeler AVANT la reecriture des descriptions de marqueurs en HTML
	 *   (meme contrainte qu'en v2b : cette methode lit Dolitab::label() sur le
	 *   marqueur d'onglet, qui doit encore porter son libelle brut).
	 *
	 * @param  array $ordered Sortie de pdfLineOrder()
	 * @param  bool  $plain   true -> descriptions en texte brut
	 * @return array
	 */
	public static function pdfInsertTabSubtotalRows(array $ordered, $plain = false)
	{
		$tabPos = self::tabPositions($ordered);
		if (empty($tabPos)) {
			return $ordered;
		}

		$out = array();
		foreach ($tabPos as $tp) {
			list($tabStart, $tabEnd) = self::blockRange($ordered, $tp);
			for ($i = $tabStart; $i < $tabEnd; $i++) {
				$out[] = $ordered[$i];
			}
			self::appendTabSubtotalRow($out, $ordered, $tp, $tabEnd, $plain);
		}
		return $out;
	}

	/**
	 * Ajoute a $out la ligne de sous-total d'onglet du marqueur a $markerPos, si actif.
	 *
	 * @param  array $out       (par reference) tableau de sortie en construction
	 * @param  array $lines     tableau source (pour le calcul de la somme)
	 * @param  int   $markerPos position du marqueur 'tab'
	 * @param  int   $endPos    fin (exclusive) du contenu a sommer
	 * @param  bool  $plain     true -> description en texte brut
	 * @return void
	 */
	private static function appendTabSubtotalRow(array &$out, array $lines, $markerPos, $endPos, $plain)
	{
		$marker = $lines[$markerPos];
		if (!self::subtotalEnabled($marker)) {
			return;
		}
		$color = self::lineColor($marker);
		$amount = self::subtotalHT($lines, $markerPos + 1, $endPos);
		$row = clone $marker;
		$row->dolitabSyntheticSubtotal = true; // ligne generee, jamais persistee
		$row->product_type = 9;
		$row->qty = 1;
		$row->subprice = 0;
		$row->tva_tx = 0;
		$row->total_tva = 0;
		$row->total_ht = $amount;
		$row->total_ttc = $amount;
		if (self::isValidHexColor($color)) {
			// Pose directe : id partage avec le marqueur d'onglet, jamais
			// retrouve par id apres coup (cf. avertissement d'ordre ci-dessus).
			$row->dolitabPdfFillColor = $color;
		}
		$desc = self::pdfTabSubtotalRowHtml(self::label($marker), $color, $plain);
		$row->desc = $desc;
		$row->description = $desc;
		$out[] = $row;
	}
```

- [ ] **Step 8: `php -l` sur le fichier modifié**

Run: `php -l custom-modules/dolitab/class/dolitab.class.php`
Expected: `No syntax errors detected`

- [ ] **Step 9: Réviser les tests existants de `pdfInsertSubtotalRows()`**

Dans `tests/php/DolitabTest.php`, remplacer les 6 tests suivants (dans l'ordre où ils apparaissent) :

Remplacer `testPdfInsertSubtotalRowsBothLevels()` par :

```php
	public function testPdfInsertTabSubtotalRowsAggregatesWholeBlock()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 2, 'array_options' => opt(array('dolitab_type' => 'subtitle')))),
			L(array('id' => 3, 'total_ht' => 100.0)),
			L(array('id' => 4, 'total_ht' => 25.0)),
		);
		$out = Dolitab::pdfInsertTabSubtotalRows($lines);
		// id1, id2, id3, id4, SUB(onglet, 125) -- plus de ligne de sous-total de sous-titre (v2c)
		$this->assertCount(5, $out);
		$this->assertSame(125.0, $out[4]->total_ht);
		$this->assertStringContainsString('Sous-total', $out[4]->description);
	}
```

Remplacer `testPdfInsertSubtotalRowsSubtitleDisabledStillAggregatesInTab()` par :

```php
	public function testPdfInsertTabSubtotalRowsIgnoresSubtitleToggleAndLineExclusion()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 2, 'array_options' => opt(array('dolitab_type' => 'subtitle', 'dolitab_pdf_subtotal' => 0)))),
			L(array('id' => 3, 'total_ht' => 60.0, 'array_options' => opt(array('dolitab_subtotal_exclude' => 1)))),
		);
		$out = Dolitab::pdfInsertTabSubtotalRows($lines);
		// une seule ligne synthetique (celle de l'onglet) ; elle agrege TOUT le
		// bloc, y compris une ligne exclue du sous-total de sous-titre
		// (l'exclusion ne s'applique qu'a ce niveau-la, jamais au total d'onglet).
		$this->assertCount(4, $out);
		$this->assertSame(60.0, $out[3]->total_ht);
	}
```

Remplacer `testPdfInsertSubtotalRowsEmptySubtitle()` par :

```php
	public function testPdfInsertTabSubtotalRowsDisabledTabProducesNoRow()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab', 'dolitab_pdf_subtotal' => 0)))),
			L(array('id' => 2, 'total_ht' => 15.0)),
		);
		$out = Dolitab::pdfInsertTabSubtotalRows($lines);
		$this->assertCount(2, $out); // aucune ligne synthetique
	}
```

Remplacer `testPdfInsertSubtotalRowsDefaultEnabledWhenExtrafieldAbsent()` par :

```php
	public function testPdfInsertTabSubtotalRowsDefaultEnabledWhenExtrafieldAbsent()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 2, 'total_ht' => 10.0)),
		);
		$out = Dolitab::pdfInsertTabSubtotalRows($lines);
		$this->assertCount(3, $out);
		$this->assertSame(10.0, $out[2]->total_ht);
	}
```

Remplacer `testPdfInsertSubtotalRowsMultipleSubtitlesTabLast()` par :

```php
	public function testPdfInsertTabSubtotalRowsMultipleSubtitlesAggregatedInOneTabRow()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 2, 'array_options' => opt(array('dolitab_type' => 'subtitle')))),
			L(array('id' => 3, 'total_ht' => 10.0)),
			L(array('id' => 4, 'array_options' => opt(array('dolitab_type' => 'subtitle')))),
			L(array('id' => 5, 'total_ht' => 20.0)),
		);
		$out = Dolitab::pdfInsertTabSubtotalRows($lines);
		// id1, id2, id3, id4, id5, SUB(onglet, 30) -- agrege les deux sous-titres en une seule ligne
		$this->assertCount(6, $out);
		$this->assertSame(30.0, $out[5]->total_ht);
	}
```

Remplacer `testPdfInsertSubtotalRowsNoTabsUnchanged()` et `testPdfInsertSubtotalRowsPlainMode()` par :

```php
	public function testPdfInsertTabSubtotalRowsNoTabsUnchanged()
	{
		$lines = array(L(array('id' => 1)), L(array('id' => 2)));
		$this->assertSame($lines, Dolitab::pdfInsertTabSubtotalRows($lines));
	}

	public function testPdfInsertTabSubtotalRowsPlainMode()
	{
		$lines = array(
			L(array('id' => 1, 'description' => 'Salle A', 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 2, 'total_ht' => 5.0)),
		);
		$out = Dolitab::pdfInsertTabSubtotalRows($lines, true);
		$this->assertSame('> Sous-total Salle A', $out[2]->description);
	}
```

- [ ] **Step 10: Ajouter les deux tests garants de l'ordre d'appel**

Ajouter à la suite :

```php
	public function testPdfInsertTabSubtotalRowsStampsFillColorDirectly()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab', 'dolitab_color' => '#E8A33D')))),
			L(array('id' => 2, 'total_ht' => 10.0)),
		);
		$out = Dolitab::pdfInsertTabSubtotalRows($lines);
		$this->assertSame('#E8A33D', $out[2]->dolitabPdfFillColor);
	}

	public function testPdfRowFillMapCalledAfterInsertionWouldMisreadBlocks()
	{
		// Documente pourquoi l'ordre impose dans beforePDFCreation() (pdfRowFillMap()
		// AVANT pdfInsertTabSubtotalRows(), jamais apres) est obligatoire : le clone
		// synthetique partage l'id de son marqueur d'onglet -- buildTree() le voit
		// comme un second onglet et coupe le bloc en deux.
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab', 'dolitab_color' => '#4F81BD')))),
			L(array('id' => 2, 'array_options' => opt(array('dolitab_type' => 'subtitle', 'dolitab_color' => '#E8A33D')))),
			L(array('id' => 3, 'total_ht' => 100.0)),
		);
		$withSynthetic = Dolitab::pdfInsertTabSubtotalRows($lines);
		$tree = Dolitab::buildTree($withSynthetic);
		// le clone synthetique (id=1, en derniere position) est vu comme un
		// second onglet vide -> deux entrees dans tabs au lieu d'une.
		$this->assertCount(2, $tree['tabs']);
	}
```

- [ ] **Step 11: `php -l` sur le fichier de tests**

Run: `php -l custom-modules/dolitab/tests/php/DolitabTest.php`
Expected: `No syntax errors detected`

- [ ] **Step 12: Faire vérifier les tests PHPUnit par l'utilisateur (Docker, cf. Task 1 Step 8)**

- [ ] **Step 13: Commit**

```bash
git add custom-modules/dolitab/class/dolitab.class.php custom-modules/dolitab/tests/php/DolitabTest.php
git commit -m "feat: montant inline sur le bandeau sous-titre, pdfInsertTabSubtotalRows (onglet seul)"
```

---

### Task 4: `Dolitab::screenSubtotalMembers()`

**Files:**
- Modify: `custom-modules/dolitab/class/dolitab.class.php`
- Test: `custom-modules/dolitab/tests/php/DolitabTest.php`

**Interfaces:**
- Consumes: `buildTree()` étendue (Tâche 1).
- Produces: `Dolitab::screenSubtotalMembers(array $lines): array<int,array{included:bool,color:string}>`.

- [ ] **Step 1: Écrire les tests**

Ajouter en fin de `tests/php/DolitabTest.php` :

```php
	public function testScreenSubtotalMembers()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 2, 'array_options' => opt(array('dolitab_type' => 'subtitle', 'dolitab_color' => '#4F81BD')))),
			L(array('id' => 3, 'total_ht' => 100.0)),
			L(array('id' => 4, 'total_ht' => 40.0, 'array_options' => opt(array('dolitab_subtotal_exclude' => 1)))),
		);
		$members = Dolitab::screenSubtotalMembers($lines);
		$this->assertTrue($members[3]['included']);
		$this->assertFalse($members[4]['included']);
		$this->assertSame('#B0C6E1', $members[3]['color']);
		$this->assertSame('#B0C6E1', $members[4]['color']); // meme teinte, juste pas appliquee si included=false
		$this->assertArrayNotHasKey(2, $members); // le marqueur sous-titre lui-meme n'est pas une "ligne membre"
	}

	public function testScreenSubtotalMembersEmptyWhenSubtotalDisabled()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 2, 'array_options' => opt(array('dolitab_type' => 'subtitle', 'dolitab_color' => '#4F81BD', 'dolitab_pdf_subtotal' => 0)))),
			L(array('id' => 3, 'total_ht' => 100.0)),
		);
		$this->assertSame(array(), Dolitab::screenSubtotalMembers($lines));
	}

	public function testScreenSubtotalMembersEmptyWhenNoSubtitle()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 2, 'total_ht' => 100.0)),
		);
		$this->assertSame(array(), Dolitab::screenSubtotalMembers($lines));
	}
```

- [ ] **Step 2: Implémenter `Dolitab::screenSubtotalMembers()`**

Ajouter dans `class/dolitab.class.php`, juste après `pdfRowFillMap()` :

```php
	/**
	 * Vue "ecran" des lignes appartenant a un sous-titre "sous-total" actif :
	 * pour chaque ligne concernee (incluse ou explicitement exclue), indique
	 * si elle compte dans le calcul et la teinte a appliquer (deja eclaircie,
	 * le JS n'a pas a recalculer de teinte). Les lignes hors de tout
	 * sous-titre "sous-total" actif sont absentes du resultat.
	 *
	 * @param  array $lines
	 * @return array<int,array{included:bool,color:string}>
	 */
	public static function screenSubtotalMembers(array $lines)
	{
		$tree = self::buildTree($lines);
		$out = array();
		foreach ($tree['tabs'] as $tab) {
			foreach ($tab['groups'] as $g) {
				if (empty($g['subtotalEnabled']) || !self::isValidHexColor($g['color'])) {
					continue;
				}
				$tint = self::lighten($g['color'], 0.55);
				foreach ($g['includedLines'] as $l) {
					$out[(int) $l->id] = array('included' => true, 'color' => $tint);
				}
				foreach ($g['excludedLines'] as $l) {
					$out[(int) $l->id] = array('included' => false, 'color' => $tint);
				}
			}
		}
		return $out;
	}
```

- [ ] **Step 3: `php -l` sur le fichier modifié**

Run: `php -l custom-modules/dolitab/class/dolitab.class.php`
Expected: `No syntax errors detected`

- [ ] **Step 4: Faire vérifier les tests PHPUnit par l'utilisateur (Docker, cf. Task 1 Step 8)**

- [ ] **Step 5: Commit**

```bash
git add custom-modules/dolitab/class/dolitab.class.php custom-modules/dolitab/tests/php/DolitabTest.php
git commit -m "feat: Dolitab::screenSubtotalMembers() - vue ecran des lignes membres d'un sous-total"
```

---

### Task 5: Orchestration PDF (`beforePDFCreation`) + hook `pdf_writelinedesc`

**Files:**
- Modify: `custom-modules/dolitab/class/actions_dolitab.class.php`

**Interfaces:**
- Consumes: `Dolitab::pdfLineOrder()`, `Dolitab::pdfRowFillMap()`, `Dolitab::pdfInsertTabSubtotalRows()`, `Dolitab::buildTree()`, `Dolitab::pdfMarkerHtml($type, $label, $color, $plain, $amountFmt = null)`, `Dolitab::hexToRgb()`, `Dolitab::isValidHexColor()` (toutes disponibles depuis les Tâches 1-4).
- Produces: `ActionsDolitab::pdf_writelinedesc($parameters, &$object, &$action, $hookmanager)` (nouveau hook, contexte `pdfgeneration`, déjà déclaré dans `modDolitab::$module_parts['hooks']`).

Pas de test PHPUnit possible ici (dépend de `getDolGlobalInt`, `price()`, TCPDF — globales Dolibarr, comme le reste de `ActionsDolitab`). Vérification manuelle en Docker à la fin de la tâche.

- [ ] **Step 1: Réécrire `beforePDFCreation()` avec le bon ordre de calcul**

Dans `class/actions_dolitab.class.php`, remplacer entièrement la méthode `beforePDFCreation()` :

```php
	public function beforePDFCreation($parameters, &$object, &$action, $hookmanager)
	{
		global $langs;

		if (empty($object) || empty($object->element) || $object->element !== 'propal') {
			return 0;
		}
		if (!getDolGlobalInt('DOLITAB_PDF_ENABLED', 1)) {
			return 0;
		}
		if (empty($object->lines) || !is_array($object->lines)) {
			return 0;
		}
		if (count(Dolitab::tabList($object->lines)) === 0) {
			return 0;
		}

		$langs->load('dolitab@dolitab');
		$plain = (bool) getDolGlobalInt('DOLITAB_PDF_PLAIN', 0);
		$defaultColor = getDolGlobalString('DOLITAB_DEFAULT_COLOR', Dolitab::DEFAULT_COLOR);

		$ordered = Dolitab::pdfLineOrder($object->lines);
		// On ne mute que des clones : les objets-lignes d'origine restent intacts.
		foreach ($ordered as $k => $l) {
			$ordered[$k] = clone $l;
		}

		// Etape 1 : calculs a partir des donnees BRUTES (couleurs, libelles,
		// total_ht pas encore mutes), AVANT toute insertion de ligne
		// synthetique -- pdfRowFillMap() lirait mal le decoupage par onglet si
		// la ligne de sous-total d'onglet (qui partage l'id de son marqueur)
		// existait deja. Voir Dolitab::pdfInsertTabSubtotalRows() pour le detail.
		$amountsBySubtitle = $this->subtotalAmountsBySubtitle($ordered, $langs);
		$fillMap = Dolitab::pdfRowFillMap($ordered);
		foreach ($ordered as $l) {
			if (isset($fillMap[$l->id])) {
				$l->dolitabPdfFillColor = $fillMap[$l->id];
			}
		}

		// Etape 2 : insertion des lignes de sous-total d'onglet -- ENCORE avant
		// la reecriture des descriptions de marqueurs (meme contrainte qu'en
		// v2b : cette etape lit Dolitab::label() sur le marqueur d'onglet, qui
		// doit encore porter son libelle brut, pas le HTML de son bandeau).
		// Chaque ligne synthetique recoit son propre dolitabPdfFillColor
		// directement a sa creation (id partage avec son marqueur source).
		$ordered = Dolitab::pdfInsertTabSubtotalRows($ordered, $plain);
		$n = count($ordered);

		// Etape 3 : reecriture des descriptions de marqueurs -- saute les
		// lignes synthetiques, deja entierement mises en forme a l'etape 2.
		for ($i = 0; $i < $n; $i++) {
			$line = $ordered[$i];
			if (!empty($line->dolitabSyntheticSubtotal)) {
				continue;
			}
			$type = Dolitab::dolitabType($line);
			if ($type === null) {
				continue;
			}

			// rendu pleine largeur pour tous les marqueurs
			$line->product_type = 9;

			if ($type === Dolitab::TYPE_TEXT) {
				continue; // description inchangee
			}

			$color = Dolitab::lineColor($line);
			if ($color === '') {
				$color = $defaultColor;
			}
			$label = Dolitab::label($line);

			if ($type === Dolitab::TYPE_TAB) {
				if (!empty(Dolitab::opt($line, 'dolitab_page_break')) && $i > 0) {
					$line->pagebreak = 1;
				}
				$desc = Dolitab::pdfMarkerHtml('tab', $label, $color, $plain);
			} else { // subtitle
				$amountFmt = isset($amountsBySubtitle[(int) $line->id]) ? $amountsBySubtitle[(int) $line->id] : null;
				$desc = Dolitab::pdfMarkerHtml('subtitle', $label, $color, $plain, $amountFmt);
			}

			// InfraSPack lit ->desc puis ->description
			$line->desc = $desc;
			$line->description = $desc;
		}

		self::$dolitabSavedLinesByPropal[(int) $object->id] = $object->lines;
		$object->lines = $ordered;
		return 0;
	}

	/**
	 * Montant deja formate du sous-total de chaque sous-titre actif.
	 *
	 * @param  array  $lines        Sortie de pdfLineOrder() (avant toute mutation/insertion)
	 * @param  Translate $outputlangs
	 * @return array<int,string>    lineid du sous-titre => montant formate
	 */
	private function subtotalAmountsBySubtitle(array $lines, $outputlangs)
	{
		global $conf;
		$tree = Dolitab::buildTree($lines);
		$out = array();
		foreach ($tree['tabs'] as $tab) {
			foreach ($tab['groups'] as $g) {
				if ($g['subtitleLineid'] === null || empty($g['subtotalEnabled'])) {
					continue;
				}
				$out[$g['subtitleLineid']] = price($g['subtotalHT'], 0, $outputlangs, 1, -1, -1, $conf->currency);
			}
		}
		return $out;
	}
```

- [ ] **Step 2: Ajouter le hook `pdf_writelinedesc()`**

Ajouter juste après `afterPDFCreation()` :

```php
	/**
	 * Hook pdf_writelinedesc (contexte pdfgeneration) : dessine un rectangle de
	 * fond PLEINE LARGEUR derriere une ligne, juste avant que sa description
	 * (et, un peu plus loin dans la boucle du modele, ses colonnes Qte/PU
	 * HT/Total HT) ne soit ecrite -- bon ordre de calque sans avoir besoin
	 * d'intercepter ces colonnes. Ne fait QUE du dessin : ne touche jamais
	 * $hookmanager->resPrint ni $action, le texte continue de s'ecrire
	 * normalement par-dessus (cf. Dolitab::pdfRowFillMap()/dolitabPdfFillColor).
	 *
	 * @param  array        $parameters  contient 'i', 'pdf', 'posy', 'h'
	 * @param  CommonObject $object      la propale (object->lines[i] est la ligne visee)
	 * @param  string       $action
	 * @param  HookManager  $hookmanager
	 * @return int                       toujours 0 (jamais de prise en charge du texte)
	 */
	public function pdf_writelinedesc($parameters, &$object, &$action, $hookmanager)
	{
		$i = isset($parameters['i']) ? (int) $parameters['i'] : -1;
		if ($i < 0 || empty($object->lines[$i])) {
			return 0;
		}
		$line = $object->lines[$i];
		$color = isset($line->dolitabPdfFillColor) ? $line->dolitabPdfFillColor : '';
		if (!Dolitab::isValidHexColor($color)) {
			return 0;
		}
		$pdf = isset($parameters['pdf']) ? $parameters['pdf'] : null;
		if (!is_object($pdf) || !method_exists($pdf, 'RoundedRect') || !method_exists($pdf, 'getMargins')) {
			return 0;
		}
		$y = isset($parameters['posy']) ? $parameters['posy'] : null;
		$h = isset($parameters['h']) ? $parameters['h'] : null;
		if ($y === null || $h === null) {
			return 0;
		}
		$margins = $pdf->getMargins();
		$x = $margins['left'];
		$w = $pdf->getPageWidth() - $margins['left'] - $margins['right'];
		list($r, $g, $b) = Dolitab::hexToRgb($color);
		$pdf->RoundedRect($x, $y, $w, $h, 0.001, '1111', 'F', array(), array($r, $g, $b));
		return 0;
	}
```

- [ ] **Step 3: `php -l` sur le fichier modifié**

Run: `php -l custom-modules/dolitab/class/actions_dolitab.class.php`
Expected: `No syntax errors detected`

- [ ] **Step 4: Vérification manuelle en Docker**

Demander à l'utilisateur, sur un devis avec un onglet contenant un sous-titre "sous-total" (≥ 2 lignes) :

- [ ] régénérer le PDF : le bandeau du sous-titre affiche son montant sur sa propre ligne (plus de ligne "Sous-total <sous-titre>" séparée)
- [ ] le bandeau du sous-titre et la ligne de sous-total d'onglet s'étendent maintenant jusqu'au bord de la colonne Total HT (pleine largeur), au lieu de s'arrêter à la colonne description
- [ ] Total HT / TVA / TTC du pied de page inchangés par rapport à avant cette tâche
- [ ] `DOLITAB_PDF_PLAIN = 1` → aucun fond dessiné, texte brut inchangé
- [ ] si un `Notice`/`Warning` PHP apparaît autour de `getMargins()`/`RoundedRect` : noter le message exact et le signaler avant de continuer (hypothèse §11 de la spec à ajuster si besoin, ex. clé `left`/`right` absente de `getMargins()` selon la version de TCPDF embarquée)

- [ ] **Step 5: Commit**

```bash
git add custom-modules/dolitab/class/actions_dolitab.class.php
git commit -m "feat: montant inline sous-titre + hook pdf_writelinedesc pour les fonds PDF pleine largeur"
```

---

### Task 6: Montant inline à l'écran (bandeau de sous-titre)

**Files:**
- Modify: `custom-modules/dolitab/class/actions_dolitab.class.php`
- Modify: `custom-modules/dolitab/core/tpl/dolitab_marker.tpl.php`
- Modify: `custom-modules/dolitab/css/dolitab.css`

**Interfaces:**
- Consumes: `Dolitab::buildTree()` (Tâche 1).
- Produces: variable locale `$dolitabAmountFmt` (string|null) disponible dans `dolitab_marker.tpl.php` via `include` (même mécanisme que `$dolitabColor`/`$dolitabSubtotal`).

Pas de test PHPUnit (rendu HTML dépendant de `$langs`/`$conf`/le hook `printObjectLine`, déjà hors couverture PHPUnit avant cette tâche). Vérification manuelle en Docker.

- [ ] **Step 1: Calculer le montant dans `printObjectLine()`**

Dans `class/actions_dolitab.class.php`, modifier la signature de la fonction globale utilisée et le corps de `printObjectLine()` :

```php
	public function printObjectLine($parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $user, $conf;

		if (empty($object) || empty($object->element) || $object->element !== 'propal') {
			return 0;
		}

		$line = isset($parameters['line']) ? $parameters['line'] : null;
		if (!is_object($line)) {
			return 0;
		}

		$dolitabType = Dolitab::dolitabType($line);
		if ($dolitabType === null) {
			return 0;
		}

		// Ligne de texte en cours d'edition : laisser Dolibarr afficher son editeur.
		if ($dolitabType === Dolitab::TYPE_TEXT
			&& $action === 'editline' && GETPOSTINT('lineid') === (int) $line->id) {
			return 0;
		}

		$langs->load('dolitab@dolitab');

		$dolitabColor = Dolitab::lineColor($line);
		$dolitabPageBreak = (bool) Dolitab::opt($line, 'dolitab_page_break');
		$dolitabSubtotal = Dolitab::subtotalEnabled($line);
		$dolitabEditable = (isset($object->statut) && $object->statut == 0) && $user->hasRight('propal', 'creer');

		// Montant inline du sous-titre "sous-total" (v2c) : recalcule a chaque
		// rendu de ligne, a partir des lignes REELLES de l'ecran (pas des clones
		// PDF) -- coherent avec Dolitab::screenSubtotalMembers() utilise par le JS.
		$dolitabAmountFmt = null;
		if ($dolitabType === Dolitab::TYPE_SUBTITLE && $dolitabSubtotal) {
			$tree = Dolitab::buildTree(isset($object->lines) ? $object->lines : array());
			foreach ($tree['tabs'] as $tab) {
				foreach ($tab['groups'] as $g) {
					if ($g['subtitleLineid'] === (int) $line->id) {
						$dolitabAmountFmt = price($g['subtotalHT'], 0, $langs, 1, -1, -1, $conf->currency);
						break 2;
					}
				}
			}
		}

		// Important : le template ecrit directement dans le flux de sortie.
		// L'appelant printObjectLines() n'imprime PAS $hookmanager->resPrint apres
		// un hook printObjectLine non vide (il saute juste le rendu par defaut).
		// C'est aussi la maniere dont procede le module soustotal.
		include dol_buildpath('/dolitab/core/tpl/dolitab_marker.tpl.php');

		return 1;
	}
```

- [ ] **Step 2: `php -l` sur le fichier modifié**

Run: `php -l custom-modules/dolitab/class/actions_dolitab.class.php`
Expected: `No syntax errors detected`

- [ ] **Step 3: Afficher le montant dans le template**

Dans `core/tpl/dolitab_marker.tpl.php`, remplacer :

```php
				<?php if ($dolitabType === 'text') { ?>
					<span class="dolitab-text-content" data-raw="<?php echo dol_escape_htmltag($dtLabel); ?>"><?php echo dol_htmlentitiesbr($dtLabel); ?></span>
				<?php } else { ?>
					<span class="dolitab-marker-title"><?php echo dol_htmlentitiesbr(trim($dtLabel)); ?></span>
				<?php } ?>
```

par :

```php
				<?php if ($dolitabType === 'text') { ?>
					<span class="dolitab-text-content" data-raw="<?php echo dol_escape_htmltag($dtLabel); ?>"><?php echo dol_htmlentitiesbr($dtLabel); ?></span>
				<?php } else { ?>
					<span class="dolitab-marker-title">
						<?php echo dol_htmlentitiesbr(trim($dtLabel)); ?><?php if ($dolitabType === 'subtitle' && !empty($dolitabAmountFmt)) { ?> — <span class="dolitab-marker-amount"><?php echo dol_escape_htmltag($dolitabAmountFmt); ?></span><?php } ?>
					</span>
				<?php } ?>
```

- [ ] **Step 4: CSS pour le montant inline**

Ajouter dans `css/dolitab.css`, après la règle `.dolitab-marker-subtotal` :

```css
.dolitab-marker-amount { font-weight: normal; opacity: 0.85; }
```

- [ ] **Step 5: Vérification manuelle en Docker**

Sur un devis avec un sous-titre "sous-total" contenant ≥ 2 lignes :

- [ ] à l'écran, le bandeau du sous-titre affiche le montant à côté de son libellé
- [ ] désactiver le sous-total (icône 🧮 existante) → le montant disparaît de l'écran (et du PDF, cf. Task 5)
- [ ] modifier le prix/la quantité d'une ligne du sous-titre puis enregistrer → le montant affiché se met à jour au rechargement

- [ ] **Step 6: Commit**

```bash
git add custom-modules/dolitab/class/actions_dolitab.class.php custom-modules/dolitab/core/tpl/dolitab_marker.tpl.php custom-modules/dolitab/css/dolitab.css
git commit -m "feat: montant du sous-total affiche inline sur le bandeau du sous-titre a l'ecran"
```

---

### Task 7: Écran — toggle d'exclusion par ligne + surlignage

**Files:**
- Modify: `custom-modules/dolitab/class/actions_dolitab.class.php` (config JS + action `dolitab_setlineexclude`, bump `$v`)
- Modify: `custom-modules/dolitab/js/dolitab.js`
- Modify: `custom-modules/dolitab/css/dolitab.css`
- Modify: `custom-modules/dolitab/langs/fr_FR/dolitab.lang`, `custom-modules/dolitab/langs/en_US/dolitab.lang`
- Test: `custom-modules/dolitab/tests/js/dolitab.test.js`

**Interfaces:**
- Consumes: `Dolitab::screenSubtotalMembers()` (Tâche 4).
- Produces: `DOLITAB_CONFIG.subtotalMembers` (`{lineid: {included, color}}`), action `dolitab_setlineexclude` (POST `lineid`, `value`), classe CSS `.dolitab-subtotal-member(.included)`, JS `decorateSubtotalMember(tr, lineid, member)`.

- [ ] **Step 1: Ajouter les clés de langue**

Dans `langs/fr_FR/dolitab.lang`, ajouter à la fin :

```
DolitabIncludeInSubtotal=Compter dans le sous-total
DolitabExcludeFromSubtotal=Exclure du sous-total
```

Dans `langs/en_US/dolitab.lang`, ajouter à la fin :

```
DolitabIncludeInSubtotal=Count in subtotal
DolitabExcludeFromSubtotal=Exclude from subtotal
```

- [ ] **Step 2: Exposer `subtotalMembers` et les nouveaux libellés dans `addHtmlHeader()`**

Dans `class/actions_dolitab.class.php`, méthode `addHtmlHeader()` : juste après le calcul de `$tabs`/`$membership`, ajouter :

```php
		$subtotalMembers = array();
		if (!empty($GLOBALS['object']) && is_object($GLOBALS['object'])
			&& isset($GLOBALS['object']->element) && $GLOBALS['object']->element === 'propal'
			&& !empty($GLOBALS['object']->lines) && is_array($GLOBALS['object']->lines)) {
			$subtotalMembers = Dolitab::screenSubtotalMembers($GLOBALS['object']->lines);
		}
```

Puis, dans le tableau `$cfg`, ajouter la clé (juste après `'membership'`) :

```php
			'subtotalMembers' => (object) $subtotalMembers, // objet JSON {lineId: {included, color}}
```

Et dans le sous-tableau `'i18n'`, ajouter (juste après `'hidesubtotal'`) :

```php
				'includeline' => $langs->transnoentitiesnoconv('DolitabIncludeInSubtotal'),
				'excludeline' => $langs->transnoentitiesnoconv('DolitabExcludeFromSubtotal'),
```

- [ ] **Step 3: Bumper le cache-buster JS/CSS**

Dans la même méthode, remplacer :

```php
		$v = '1.2.1';
```

par :

```php
		$v = '1.3.0';
```

- [ ] **Step 4: Ajouter l'action `dolitab_setlineexclude`**

Dans `doActions()`, ajouter `'dolitab_setlineexclude'` dans le tableau `$handled` :

```php
		$handled = array('dolitab_addtab', 'dolitab_addsubtitle', 'dolitab_addtext', 'dolitab_renamemarker', 'dolitab_edittext', 'dolitab_setpagebreak', 'dolitab_setcolor', 'dolitab_setsubtotal', 'dolitab_setlineexclude', 'dolitab_movetab', 'dolitab_delete', 'dolitab_delmarker');
```

Puis ajouter le bloc de traitement juste après le bloc `dolitab_setsubtotal` existant :

```php
		if ($action === 'dolitab_setlineexclude') {
			$lineid = GETPOSTINT('lineid');
			$val = GETPOSTINT('value') ? 1 : 0;
			$line = $this->findLine($object, $lineid);
			if ($line && !Dolitab::isMarker($line)) {
				$this->setExtraField($lineid, 'dolitab_subtotal_exclude', $val);
				$this->reloadLines($object);
			}
			$action = '';
			return 1;
		}
```

- [ ] **Step 5: `php -l` sur le fichier modifié**

Run: `php -l custom-modules/dolitab/class/actions_dolitab.class.php`
Expected: `No syntax errors detected`

- [ ] **Step 6: Écrire les tests Vitest**

Dans `tests/js/dolitab.test.js`, ajouter dans le bloc `describe('Dolitab — comportement', ...)` (par exemple juste après le test `'construit la barre et filtre le 1er onglet'`) :

```js
	it('surligne et ajoute un toggle sur les lignes membres d un sous-total actif', () => {
		const w = load(TABLE, {
			subtotalMembers: { 2: { included: true, color: '#B0C6E1' }, 4: { included: false, color: '#B0C6E1' } }
		});
		const row2 = w.document.getElementById('row-2');
		const row4 = w.document.getElementById('row-4');
		expect(row2.classList.contains('dolitab-subtotal-member')).toBe(true);
		expect(row2.classList.contains('included')).toBe(true);
		expect(row2.style.getPropertyValue('--dolitab-subtotal-bg')).toBe('#B0C6E1');
		expect(row2.querySelector('.dolitab-subtotal-line-toggle')).not.toBeNull();
		expect(row4.classList.contains('included')).toBe(false);
	});

	it('le toggle de ligne poste dolitab_setlineexclude avec la valeur attendue', () => {
		const w = load(TABLE, { subtotalMembers: { 2: { included: true, color: '#B0C6E1' } } });
		let submitted = null;
		w.HTMLFormElement.prototype.submit = function () { submitted = this; };
		w.document.getElementById('row-2').querySelector('.dolitab-subtotal-line-toggle').click();
		const data = Object.fromEntries([...submitted.querySelectorAll('input')].map(i => [i.name, i.value]));
		expect(data.action).toBe('dolitab_setlineexclude');
		expect(data.lineid).toBe('2');
		expect(data.value).toBe('1'); // etait inclus -> on l'exclut
	});

	it('lignes hors sous-total actif : ni classe ni toggle', () => {
		const w = load(TABLE, { subtotalMembers: {} });
		expect(w.document.getElementById('row-2').classList.contains('dolitab-subtotal-member')).toBe(false);
		expect(w.document.getElementById('row-2').querySelector('.dolitab-subtotal-line-toggle')).toBeNull();
	});
```

- [ ] **Step 7: Run pour vérifier que ces tests échouent**

Run: `cd custom-modules/dolitab/tests/js && npx vitest run`
Expected: FAIL sur les 2 premiers tests (`subtotalMembers` inconnu du JS, aucune décoration posée)

- [ ] **Step 8: Initialiser `CFG.subtotalMembers` et exposer les helpers d'i18n**

Dans `js/dolitab.js`, ajouter avec les autres valeurs par défaut de `CFG` (en tête du fichier) :

```js
	CFG.subtotalMembers = CFG.subtotalMembers || {};
```

- [ ] **Step 9: Implémenter la décoration des lignes membres**

Ajouter dans `js/dolitab.js`, après la fonction `toolBtn()` (avant `tabItem()`) :

```js
	/* Decore une ligne produit appartenant a un sous-titre "sous-total" actif :
	   pose la teinte de fond (si incluse) et injecte un toggle inclusion/exclusion.
	   Point d'ancrage : la cellule Total HT native Dolibarr (.linecolht), deja
	   utilisee comme reference dans les fixtures de test de ce fichier. */
	function decorateSubtotalMember(tr, lineid, member) {
		tr.classList.add('dolitab-subtotal-member');
		tr.classList.toggle('included', !!member.included);
		tr.style.setProperty('--dolitab-subtotal-bg', member.color);

		var anchor = tr.querySelector('.linecolht') || tr.lastElementChild;
		if (!anchor) return;

		var btn = document.createElement('button');
		btn.type = 'button';
		btn.className = 'dolitab-act dolitab-subtotal-line-toggle' + (member.included ? ' on' : '');
		btn.setAttribute('data-act', 'lineexclude');
		btn.setAttribute('data-lineid', lineid);
		btn.title = member.included ? t('excludeline', 'Exclure du sous-total') : t('includeline', 'Compter dans le sous-total');
		btn.textContent = member.included ? '✓' : '—';
		anchor.insertBefore(btn, anchor.firstChild);
	}
```

- [ ] **Step 10: Appliquer la décoration dans `init()`**

Dans `js/dolitab.js`, fonction `init()`, ajouter juste après `STATE.canon = STATE.rows.slice();` :

```js
		STATE.rows.forEach(function (tr) {
			if (rowKind(tr) !== 'line') return;
			var lid = rowLineId(tr);
			if (!lid) return;
			var member = CFG.subtotalMembers[lid] || CFG.subtotalMembers[String(lid)];
			if (member) decorateSubtotalMember(tr, lid, member);
		});
```

- [ ] **Step 11: Wirer le clic du toggle**

Dans `js/dolitab.js`, fonction `handleAct()`, ajouter un `case` dans le `switch` :

```js
			case 'lineexclude': {
				var onIncl = anchor.classList.contains('on');
				return postAction({ action: 'dolitab_setlineexclude', lineid: lineid, value: onIncl ? 1 : 0 });
			}
```

- [ ] **Step 12: Run pour vérifier que les tests passent**

Run: `cd custom-modules/dolitab/tests/js && npx vitest run`
Expected: PASS (tous les tests, y compris les nouveaux)

- [ ] **Step 13: CSS du surlignage et du toggle**

Dans `css/dolitab.css`, ajouter après la règle `.dolitab-marker-actions a, ... label { ... }` :

```css
tr.dolitab-subtotal-member.included > td { background: var(--dolitab-subtotal-bg, transparent); }
.dolitab-act.dolitab-subtotal-line-toggle { opacity: 0.6; margin-right: 4px; }
.dolitab-act.dolitab-subtotal-line-toggle.on { opacity: 1; }
```

- [ ] **Step 14: Vérification manuelle en Docker (hypothèse d'injection DOM)**

Sur un devis avec un sous-titre "sous-total" contenant ≥ 2 lignes produit réelles :

- [ ] les lignes du sous-titre affichent un fond teinté et un petit bouton (✓/—) dans leur colonne Total HT
- [ ] cliquer le bouton d'une ligne incluse → elle perd son fond, le bouton passe à "—", le montant du bandeau (Task 6) se recalcule après rechargement
- [ ] re-cliquer → la ligne redevient incluse
- [ ] **point de décision explicite si `.linecolht` ne correspond pas à la colonne Total HT réelle, ou si le bouton casse visuellement la mise en page de la cellule** : inspecter le DOM réel d'une ligne de propale (F12 → Éléments) pour trouver la bonne classe/cellule cible, corriger le sélecteur `tr.querySelector('.linecolht')` dans `decorateSubtotalMember()` en conséquence, puis relancer Vitest et cette vérification manuelle. Ne pas committer tant que le rendu réel n'est pas propre.

- [ ] **Step 15: Commit**

```bash
git add custom-modules/dolitab/class/actions_dolitab.class.php custom-modules/dolitab/js/dolitab.js custom-modules/dolitab/css/dolitab.css custom-modules/dolitab/langs/fr_FR/dolitab.lang custom-modules/dolitab/langs/en_US/dolitab.lang custom-modules/dolitab/tests/js/dolitab.test.js
git commit -m "feat: toggle d'exclusion par ligne + surlignage a l'ecran (sous-total de sous-titre)"
```

---

### Task 8: Documentation et checklist finale

**Files:**
- Modify: `custom-modules/dolitab/README.md`
- Modify: `custom-modules/dolitab/ChangeLog.md`

**Interfaces:**
- Consumes: rien (tâche de documentation pure, aucun nouveau code).

- [ ] **Step 1: ChangeLog**

Dans `ChangeLog.md`, ajouter en tête :

```markdown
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
```

- [ ] **Step 2: README**

Dans `README.md`, section "v2b — sous-totaux et TVA" : ajouter une sous-section juste après (avant "## Tests") :

```markdown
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
```

Puis, dans la section "Limites connues", ajouter :

```markdown
- Sous-total de sous-titre : l'exclusion par ligne ne s'applique qu'à ce
  niveau — le sous-total d'onglet ignore toujours `dolitab_subtotal_exclude`
  (comportement assumé, voir section « v2c »).
- Le fond PDF pleine largeur dépend du hook InfraSPack `pdf_writelinedesc` :
  sans InfraSPack actif, seul le fond HTML existant (limité à la colonne
  description) s'applique — dégradation propre, pas une panne.
```

Et retirer la ligne devenue obsolète (la limite "Rendu PDF limité à la largeur de la colonne description... pas de bande edge-to-edge" ne s'applique plus depuis cette version — remplacée par la note ci-dessus sur la dépendance au hook).

- [ ] **Step 3: Checklist d'intégration manuelle complète (README)**

Ajouter à la checklist existante (`## Checklist d'intégration manuelle`) :

```markdown
- [ ] sous-titre "sous-total" avec 3 lignes : le bandeau affiche son montant,
      les 3 lignes ont un fond teinté (écran et PDF)
- [ ] exclure une ligne (bouton ✓/—) → elle perd son fond, le montant du
      bandeau se met à jour au rechargement, le total d'onglet reste inchangé
- [ ] bandeaux et ligne de sous-total d'onglet en pleine largeur dans le PDF
```

- [ ] **Step 4: Commit**

```bash
git add custom-modules/dolitab/README.md custom-modules/dolitab/ChangeLog.md
git commit -m "docs: v2c - sous-total de sous-titre a la carte, montant inline, bandeaux pleine largeur"
```

---

## Self-Review

**Spec coverage** :
- §3 (extrafield) → Task 1. §4.1-4.6 (helpers purs) → Tasks 1-4. §5 (orchestration PDF + hook) → Task 5. §6.1 (montant inline écran) → Task 6. §6.2 (toggle écran) → Task 7. §7 (tests) → répartis dans chaque tâche correspondante. §8 (fichiers touchés) → couvert par l'ensemble des tâches. §9/§10 (robustesse/limites) → gardes reprises dans le code de chaque tâche (ex. `pdf_writelinedesc` défensif Step 2 Task 5, garde `!Dolitab::isMarker($line)` Task 7 Step 4). §11 (hypothèses) → point 1 (DOM écran) traité en Task 7 Step 14 avec point de décision explicite ; points 2-3 (marges/hauteur TCPDF) traités en Task 5 Step 4 ; point 4 (format `price()`) implémenté en Task 5/6, à confirmer visuellement lors des vérifications manuelles.
- Correction apportée en cours de rédaction (documentée aussi dans la spec) : l'ordre `pdfRowFillMap()` → `pdfInsertTabSubtotalRows()` → réécriture des descriptions est maintenant explicite dans le code de la Task 5 et vérifié par deux tests dédiés en Task 3, alors qu'une première version de la spec plaçait par erreur l'insertion après la réécriture.

**Placeholder scan** : aucun "TBD"/"TODO" ; chaque étape de code contient le code complet, pas de description sans implémentation.

**Type consistency** : `Dolitab::pdfRowFillMap()` (Task 2) et `Dolitab::screenSubtotalMembers()` (Task 4) consomment tous deux `buildTree()` étendue (Task 1) avec les mêmes clés (`color`, `subtotalEnabled`, `includedLines`, `excludedLines`) ; `dolitabPdfFillColor` est stampé de la même façon (propriété directe sur l'objet-ligne) dans la boucle `beforePDFCreation()` (Task 5) et dans `appendTabSubtotalRow()` (Task 3), et lu de la même façon dans `pdf_writelinedesc()` (Task 5) ; `Dolitab::pdfMarkerHtml()` conserve sa signature à 4 arguments comme repli (5e optionnel) donc aucun appel existant (v2a/v2b) n'est cassé par le nouveau paramètre.
