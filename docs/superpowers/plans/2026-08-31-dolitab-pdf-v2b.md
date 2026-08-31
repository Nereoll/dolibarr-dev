# dolitab v2b — TVA, sous-totaux, écran — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ajouter des sous-totaux PDF à deux niveaux (onglet + sous-titre), activables par marqueur, plus un toggle TVA site-wide, sans forker le modèle PDF tiers ni dépendre d'un autre module.

**Architecture:** Les helpers purs de `Dolitab` regroupent déjà les lignes par onglet pour le PDF (`pdfLineOrder`, v2a). On ajoute une nouvelle passe pure `pdfInsertSubtotalRows()` qui insère des lignes **synthétiques** (clones jamais persistés) portant un `total_ht` réel — le modèle tiers l'affiche nativement dans la colonne Total HT sans jamais regarder `product_type`, donc aucune modification du modèle n'est nécessaire. Le hook `beforePDFCreation` appelle cette passe après avoir mis en forme les marqueurs existants. Le toggle TVA reste site-wide : il pilote directement la constante Dolibarr `INFRASPLUS_PDF_WITHOUT_VAT_COLUMN` au moment où l'admin sauvegarde le setup dolitab (pas par devis — limite technique documentée).

**Tech Stack:** PHP 8.2 (classe pure testable + hooks Dolibarr), JS vanilla (barre d'onglets), PHPUnit 10 (phar), Vitest. Modèle PDF client : `pdf_InfraSPlus_D` / `pdf_InfraSPlus_DST` (module tiers `infraspackplus`, jamais modifié).

**Spec:** `docs/superpowers/specs/2026-08-31-dolitab-pdf-v2b-design.md`

**Prédécesseur :** v2a (`docs/superpowers/plans/2026-08-29-dolitab-pdf.md`), mergée sur `main` (HEAD `ac18737` au moment d'écrire ce plan, working tree propre).

## Global Constraints

- Ne modifier **aucun** fichier du cœur Dolibarr, d'InfraSPack Plus, ni de `soustotal`. Tout vit dans `custom-modules/dolitab/`.
- Aucune dépendance à `MAIN_MODULE_SUBTOTAL` / au module `soustotal` — écarté par choix de généricité (spec §1).
- Les lignes synthétiques de sous-total ne sont **jamais persistées** : elles n'existent que dans le tableau `$object->lines` muté en mémoire pendant la génération PDF, restauré ensuite par `afterPDFCreation()` (mécanisme v2a inchangé).
- `dolitab_pdf_subtotal` absent/`null` (marqueurs créés avant v2b) = **actif** (affiché par défaut), jamais traité comme désactivé. Seule une valeur explicitement `0` désactive.
- Le toggle TVA (`DOLITAB_PDF_HIDE_VAT_COLUMN`) est **site-wide**, jamais par devis — limite technique du modèle tiers (`hide_vat_col` lu une seule fois au `__construct()`, jamais relu depuis `$hookmanager->resArray`), pas un choix produit.
- Réordonnancement des colonnes PDF : **hors périmètre v2b**, nécessite un fork (non traité dans ce plan).
- Commits : convention `convention-git.md` (`type: résumé impératif`, ≤50 caractères idéalement). **L'exécutant ne lance jamais `git commit` lui-même : il fournit la commande et s'arrête.**
- PHPUnit s'exécute uniquement via l'humain (`docker compose exec ... phpunit.phar`), Claude n'a pas accès à Docker/PHP local. Vitest s'exécute en local par Claude (`cd custom-modules/dolitab/tests/js && npx vitest run`, Node 20 disponible).
- Réactivation du module nécessaire après l'ajout de l'extrafield `dolitab_pdf_subtotal` (Task 2) — même contrainte qu'en v2a pour le contexte de hook.

**État initial :** branche à créer depuis `main` (`ac18737`) — voir note de fin de document. Node local disponible ; Docker/PHP délégués à l'humain aux points de contrôle marqués.

---

## File Structure

```
custom-modules/dolitab/
├── class/dolitab.class.php             # pdfMarkerHtml() revise (signature changee), + subtotalEnabled(),
│                                        #   + pdfSubtotalRowHtml(), + pdfInsertSubtotalRows(), + lighten() (prive),
│                                        #   tabList() + cle 'subtotal'
├── class/actions_dolitab.class.php     # beforePDFCreation() simplifie (appelle pdfInsertSubtotalRows),
│                                        #   createMarker() pose dolitab_pdf_subtotal=1, printObjectLine()
│                                        #   calcule $dolitabSubtotal, doActions() += dolitab_setsubtotal
├── core/modules/modDolitab.class.php   # version 1.2.0, + extrafield dolitab_pdf_subtotal (T2),
│                                        #   + constante DOLITAB_PDF_HIDE_VAT_COLUMN (T4)
├── core/tpl/dolitab_marker.tpl.php     # + icone bascule sous-total sur la ligne sous-titre
├── js/dolitab.js                       # + outil "subtotal" sur la pastille d'onglet, + case dans handleAct
├── css/dolitab.css                     # + styles etat on/off des deux nouvelles icones
├── admin/setup.php                     # + case "masquer la colonne TVA" (section InfraSPack), + sync constante tierce
├── langs/fr_FR/dolitab.lang            # + libelles (+ langs/en_US/)
├── tests/php/DolitabTest.php           # tests revises/ajoutes pour tous les helpers ci-dessus
├── README.md                           # section v2b + checklist
└── ChangeLog.md                        # entree 1.2.0
```

Quatre tâches : (1) helpers purs + tests, (2) extrafield + hook PDF + vérification manuelle du rendu, (3) bascule écran (JS + template), (4) toggle TVA + docs.

---

## Task 1 : Helpers PDF sous-total dans `Dolitab`

**Files:**
- Modify: `custom-modules/dolitab/class/dolitab.class.php`
- Modify: `custom-modules/dolitab/tests/php/DolitabTest.php`

**Interfaces:**
- Consumes : `Dolitab::isTab`, `isSubtitle`, `isMarker`, `label`, `lineColor`, `isValidHexColor`, `tabPositions`, `blockRange`, `subtotalHT`, `opt` (tous existants v1/v2a).
- Produces :
  - `Dolitab::pdfMarkerHtml(string $type, string $label, string $color, bool $plain): string` — **signature changée** (retrait de `$subtotal` et `$amountFmt` — plus aucun montant dans la description d'un marqueur).
  - `Dolitab::subtotalEnabled(object $line): bool` — `true` si absent/vide, `false` seulement si explicitement `0`.
  - `Dolitab::pdfSubtotalRowHtml(string $level, string $label, string $color, bool $plain): string` — `$level` ∈ {`tab`,`subtitle`}.
  - `Dolitab::pdfInsertSubtotalRows(array $ordered, bool $plain = false): array` — prend la sortie de `pdfLineOrder()`, retourne un nouveau tableau avec les lignes de sous-total synthétiques insérées.
  - `Dolitab::tabList(array $lines): array` — chaque élément gagne une clé `'subtotal' => bool`.

- [ ] **Step 1 : Écrire les tests qui échouent**

Dans `custom-modules/dolitab/tests/php/DolitabTest.php`, **remplacer** les 3 méthodes suivantes (signature de `pdfMarkerHtml` changée) :

```php
	public function testPdfMarkerHtmlBands()
	{
		$tab = Dolitab::pdfMarkerHtml('tab', 'Fournitures', '#C0504D', false);
		$this->assertStringNotContainsString('background-color', $tab);
		$this->assertStringContainsString('#C0504D', $tab);
		$this->assertStringContainsString('Fournitures', $tab); // plus de majuscules forcees en HTML
		$this->assertStringStartsWith('<div', $tab);

		$sub = Dolitab::pdfMarkerHtml('subtitle', 'Lot A', '#9BBB59', false);
		$this->assertStringContainsString('background-color:#9BBB59', $sub);
		$this->assertStringContainsString('Lot A', $sub);
	}

	public function testPdfMarkerHtmlPlain()
	{
		$tab = Dolitab::pdfMarkerHtml('tab', 'Pose', '#000000', true);
		$this->assertStringNotContainsString('<', $tab);
		$this->assertStringContainsString('POSE', $tab); // texte brut : majuscules conservees (inchange depuis v2a)

		$sub = Dolitab::pdfMarkerHtml('subtitle', 'Lot B', '#000000', true);
		$this->assertSame('> Lot B', $sub);
	}

	public function testPdfMarkerHtmlEscapesLabel()
	{
		$out = Dolitab::pdfMarkerHtml('subtitle', 'A & <b>B</b>', '#111111', false);
		$this->assertStringNotContainsString('<b>B</b>', $out);
	}
```

**Supprimer entièrement** `testPdfMarkerHtmlSubtitleNoSubtotalHidesAmount()` (obsolète : `pdfMarkerHtml` ne porte plus aucun montant).

Dans `testTabList()`, changer la ligne du 2e onglet et ajouter deux assertions :

```php
	public function testTabList()
	{
		$lines = array(
			L(array('id' => 10, 'description' => 'Prépa', 'array_options' => opt(array('dolitab_type' => 'tab', 'dolitab_color' => '#C0504D', 'dolitab_page_break' => 1)))),
			L(array('id' => 11)),
			L(array('id' => 20, 'description' => 'Pose', 'array_options' => opt(array('dolitab_type' => 'tab', 'dolitab_pdf_subtotal' => 0)))),
		);
		$tabs = Dolitab::tabList($lines);
		$this->assertCount(2, $tabs);
		$this->assertSame(10, $tabs[0]['lineid']);
		$this->assertSame('Prépa', $tabs[0]['label']);
		$this->assertSame('#C0504D', $tabs[0]['color']);
		$this->assertTrue($tabs[0]['pageBreak']);
		$this->assertSame('', $tabs[1]['color']);
		$this->assertTrue($tabs[0]['subtotal']);  // absent -> actif par defaut
		$this->assertFalse($tabs[1]['subtotal']); // explicitement desactive
	}
```

Ajouter à la fin de la classe `DolitabTest` (avant l'accolade finale) :

```php
	public function testSubtotalEnabledDefaultsTrueWhenUnset()
	{
		$line = L(array('array_options' => opt(array('dolitab_type' => 'subtitle'))));
		$this->assertTrue(Dolitab::subtotalEnabled($line));
	}

	public function testSubtotalEnabledFalseWhenExplicitlyZero()
	{
		$line = L(array('array_options' => opt(array('dolitab_type' => 'subtitle', 'dolitab_pdf_subtotal' => 0))));
		$this->assertFalse(Dolitab::subtotalEnabled($line));
	}

	public function testPdfSubtotalRowHtmlTabAndSubtitleShades()
	{
		$tab = Dolitab::pdfSubtotalRowHtml('tab', 'Salle A', '#E8A33D', false);
		$this->assertStringContainsString('background-color:#E8A33D', $tab);
		$this->assertStringContainsString('color:#FFFFFF', $tab);
		$this->assertStringContainsString('Sous-total Salle A', $tab);

		$sub = Dolitab::pdfSubtotalRowHtml('subtitle', 'Sonorisation', '#4F81BD', false);
		$this->assertStringContainsString('Sous-total Sonorisation', $sub);
		// teinte melangee au blanc : jamais la couleur brute en fond pour un sous-titre
		$this->assertStringNotContainsString('background-color:#4F81BD;', $sub);
	}

	public function testPdfSubtotalRowHtmlPlain()
	{
		$out = Dolitab::pdfSubtotalRowHtml('subtitle', 'Sonorisation', '#4F81BD', true);
		$this->assertSame('> Sous-total Sonorisation', $out);
	}

	public function testPdfInsertSubtotalRowsBothLevels()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 2, 'array_options' => opt(array('dolitab_type' => 'subtitle')))),
			L(array('id' => 3, 'total_ht' => 100.0)),
			L(array('id' => 4, 'total_ht' => 25.0)),
		);
		$out = Dolitab::pdfInsertSubtotalRows($lines);
		// id1, id2, id3, id4, SUB(sous-titre, 125), SUB(onglet, 125)
		$this->assertCount(6, $out);
		$this->assertSame(125.0, $out[4]->total_ht);
		$this->assertSame(125.0, $out[5]->total_ht);
		$this->assertStringContainsString('Sous-total', $out[4]->description);
	}

	public function testPdfInsertSubtotalRowsSubtitleDisabledStillAggregatesInTab()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 2, 'array_options' => opt(array('dolitab_type' => 'subtitle', 'dolitab_pdf_subtotal' => 0)))),
			L(array('id' => 3, 'total_ht' => 60.0)),
		);
		$out = Dolitab::pdfInsertSubtotalRows($lines);
		// pas de ligne de sous-total pour le sous-titre desactive, seulement celle de l'onglet
		$this->assertCount(4, $out);
		$this->assertSame(60.0, $out[3]->total_ht);
	}

	public function testPdfInsertSubtotalRowsEmptySubtitle()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab', 'dolitab_pdf_subtotal' => 0)))),
			L(array('id' => 2, 'array_options' => opt(array('dolitab_type' => 'subtitle')))),
			L(array('id' => 3, 'array_options' => opt(array('dolitab_type' => 'subtitle')))), // suit immediatement id=2 : contenu vide
		);
		$out = Dolitab::pdfInsertSubtotalRows($lines);
		// id1, id2, SUB(id2, 0.0), id3, SUB(id3, 0.0) -- pas de sous-total d'onglet (desactive)
		$this->assertCount(5, $out);
		$this->assertSame(0.0, $out[2]->total_ht);
		$this->assertSame(3, $out[3]->id);
	}

	public function testPdfInsertSubtotalRowsDefaultEnabledWhenExtrafieldAbsent()
	{
		// dolitab_pdf_subtotal absent (devis cree avant v2b) -> traite comme actif
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 2, 'total_ht' => 10.0)),
		);
		$out = Dolitab::pdfInsertSubtotalRows($lines);
		$this->assertCount(3, $out);
		$this->assertSame(10.0, $out[2]->total_ht);
	}

	public function testPdfInsertSubtotalRowsMultipleSubtitlesTabLast()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 2, 'array_options' => opt(array('dolitab_type' => 'subtitle')))),
			L(array('id' => 3, 'total_ht' => 10.0)),
			L(array('id' => 4, 'array_options' => opt(array('dolitab_type' => 'subtitle')))),
			L(array('id' => 5, 'total_ht' => 20.0)),
		);
		$out = Dolitab::pdfInsertSubtotalRows($lines);
		// id1, id2, id3, SUB(sous-titre 1, 10), id4, id5, SUB(sous-titre 2, 20), SUB(onglet, 30)
		$this->assertCount(8, $out);
		$this->assertSame(10.0, $out[3]->total_ht);
		$this->assertSame(4, $out[4]->id);
		$this->assertSame(20.0, $out[6]->total_ht);
		$this->assertSame(30.0, $out[7]->total_ht); // agrege les deux sous-titres
	}

	public function testPdfInsertSubtotalRowsNoTabsUnchanged()
	{
		$lines = array(L(array('id' => 1)), L(array('id' => 2)));
		$this->assertSame($lines, Dolitab::pdfInsertSubtotalRows($lines));
	}

	public function testPdfInsertSubtotalRowsPlainMode()
	{
		$lines = array(
			L(array('id' => 1, 'description' => 'Salle A', 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 2, 'total_ht' => 5.0)),
		);
		$out = Dolitab::pdfInsertSubtotalRows($lines, true);
		$this->assertSame('> Sous-total Salle A', $out[2]->description);
	}
```

- [ ] **Step 2 : Lancer les tests (échec attendu)**

```bash
docker compose exec -T dolibarr php /var/www/html/custom/dolitab/tests/php/phpunit.phar --configuration /var/www/html/custom/dolitab/tests/php/phpunit.xml
```
Attendu : erreurs de type « too few arguments to `Dolitab::pdfMarkerHtml()` », « Call to undefined method `Dolitab::subtotalEnabled()` », etc., et échecs sur `testTabList` (clé `subtotal` absente).

- [ ] **Step 3 : Implémenter dans `Dolitab`**

Dans `custom-modules/dolitab/class/dolitab.class.php`, **remplacer entièrement** la méthode `pdfMarkerHtml()` existante (celle qui prend `$type, $label, $subtotal, $color, $amountFmt, $plain`) par :

```php
	/**
	 * Description formatee d'un marqueur pour le PDF (titre d'onglet ou sous-titre).
	 * Ne porte plus de montant : le sous-total est une ligne synthetique separee,
	 * voir pdfInsertSubtotalRows().
	 *
	 * @param  string $type  'tab' | 'subtitle'
	 * @param  string $label libelle brut
	 * @param  string $color couleur hexa #RRGGBB
	 * @param  bool   $plain true -> texte brut au lieu de HTML
	 * @return string
	 */
	public static function pdfMarkerHtml($type, $label, $color, $plain)
	{
		$label = trim((string) $label);
		if (!self::isValidHexColor($color)) {
			$color = self::DEFAULT_COLOR;
		}
		if ($type === self::TYPE_TAB) {
			if ($plain) {
				return '=====  '.self::mbStrtoupper($label).'  =====';
			}
			// style sobre : texte simple gras/italique/souligne, pas de bandeau plein
			return '<div style="font-weight:bold;font-style:italic;border-bottom:0.5px solid '.$color.';color:'.$color.';">'
				.self::escape($label).'</div>';
		}
		// subtitle : bandeau plein, libelle seul (le sous-total est une ligne a part)
		if ($plain) {
			return '> '.$label;
		}
		return '<div style="background-color:'.$color.';color:#FFFFFF;font-weight:bold;font-style:italic;padding:2px 4px;">'
			.self::escape($label).'</div>';
	}

	/**
	 * true si le sous-total PDF de ce marqueur (tab ou subtitle) doit s'afficher.
	 * Une valeur absente (marqueur cree avant v2b) est traitee comme active.
	 *
	 * @param  object $line
	 * @return bool
	 */
	public static function subtotalEnabled($line)
	{
		$v = self::opt($line, 'dolitab_pdf_subtotal');
		if ($v === null || $v === '') {
			return true;
		}
		return (int) $v !== 0;
	}

	/**
	 * Description formatee d'une ligne de sous-total synthetique.
	 *
	 * @param  string $level 'tab' | 'subtitle'
	 * @param  string $label libelle du marqueur parent
	 * @param  string $color couleur hexa #RRGGBB du marqueur parent
	 * @param  bool   $plain true -> texte brut au lieu de HTML
	 * @return string
	 */
	public static function pdfSubtotalRowHtml($level, $label, $color, $plain)
	{
		$text = 'Sous-total '.trim((string) $label);
		if ($plain) {
			return '> '.$text;
		}
		if (!self::isValidHexColor($color)) {
			$color = self::DEFAULT_COLOR;
		}
		if ($level === self::TYPE_TAB) {
			// teinte soutenue (couleur brute du marqueur, texte blanc) : se distingue
			// du sous-total de sous-titre.
			return '<div style="background-color:'.$color.';color:#FFFFFF;font-weight:bold;font-style:italic;padding:2px 4px;">'
				.self::escape($text).'</div>';
		}
		// sous-titre : teinte plus claire (melangee a du blanc), texte dans la couleur du marqueur.
		$tint = self::lighten($color, 0.55);
		return '<div style="background-color:'.$tint.';color:'.$color.';font-weight:bold;font-style:italic;padding:2px 4px;">'
			.self::escape($text).'</div>';
	}

	/**
	 * Melange une couleur hexa avec du blanc.
	 *
	 * @param  string $hex   #RRGGBB (suppose deja valide par l'appelant)
	 * @param  float  $ratio 0 = couleur d'origine, 1 = blanc
	 * @return string #RRGGBB
	 */
	private static function lighten($hex, $ratio)
	{
		$mix = function ($c) use ($ratio) {
			return (int) round($c + (255 - $c) * $ratio);
		};
		$r = $mix(hexdec(substr($hex, 1, 2)));
		$g = $mix(hexdec(substr($hex, 3, 2)));
		$b = $mix(hexdec(substr($hex, 5, 2)));
		return sprintf('#%02X%02X%02X', $r, $g, $b);
	}

	/**
	 * Insere des lignes de sous-total synthetiques (non persistees) dans un
	 * tableau deja regroupe par onglet (sortie de pdfLineOrder()) : une par
	 * sous-titre dont dolitab_pdf_subtotal est actif (juste apres son contenu),
	 * une par onglet dont dolitab_pdf_subtotal est actif (en fin de bloc,
	 * agregeant tout le contenu de l'onglet, sous-titres compris).
	 *
	 * @param  array $ordered Sortie de pdfLineOrder()
	 * @param  bool  $plain   true -> descriptions en texte brut
	 * @return array
	 */
	public static function pdfInsertSubtotalRows(array $ordered, $plain = false)
	{
		$tabPos = self::tabPositions($ordered);
		if (empty($tabPos)) {
			return $ordered;
		}

		$out = array();
		foreach ($tabPos as $tp) {
			list($tabStart, $tabEnd) = self::blockRange($ordered, $tp);
			$pendingSubtitlePos = null;
			for ($i = $tabStart; $i < $tabEnd; $i++) {
				$line = $ordered[$i];
				if (self::isSubtitle($line)) {
					if ($pendingSubtitlePos !== null) {
						self::appendSubtotalRow($out, $ordered, $pendingSubtitlePos, $i, self::TYPE_SUBTITLE, $plain);
					}
					$pendingSubtitlePos = $i;
				}
				$out[] = $line;
			}
			if ($pendingSubtitlePos !== null) {
				self::appendSubtotalRow($out, $ordered, $pendingSubtitlePos, $tabEnd, self::TYPE_SUBTITLE, $plain);
			}
			self::appendSubtotalRow($out, $ordered, $tp, $tabEnd, self::TYPE_TAB, $plain);
		}
		return $out;
	}

	/**
	 * Ajoute a $out la ligne de sous-total du marqueur a $markerPos, si actif.
	 *
	 * @param  array  $out       (par reference) tableau de sortie en construction
	 * @param  array  $lines     tableau source (pour le calcul de la somme)
	 * @param  int    $markerPos position du marqueur (tab ou subtitle)
	 * @param  int    $endPos    fin (exclusive) du contenu a sommer
	 * @param  string $level     'tab' | 'subtitle'
	 * @param  bool   $plain     true -> description en texte brut
	 * @return void
	 */
	private static function appendSubtotalRow(array &$out, array $lines, $markerPos, $endPos, $level, $plain)
	{
		$marker = $lines[$markerPos];
		if (!self::subtotalEnabled($marker)) {
			return;
		}
		$amount = self::subtotalHT($lines, $markerPos + 1, $endPos);
		$row = clone $marker;
		$row->product_type = 9;
		$row->qty = 1;
		$row->subprice = 0;
		$row->tva_tx = 0;
		$row->total_tva = 0;
		$row->total_ht = $amount;
		$row->total_ttc = $amount;
		$desc = self::pdfSubtotalRowHtml($level, self::label($marker), self::lineColor($marker), $plain);
		$row->desc = $desc;
		$row->description = $desc;
		$out[] = $row;
	}
```

Puis, dans `tabList()`, ajouter la clé `'subtotal'` :

```php
	public static function tabList(array $lines)
	{
		$out = array();
		foreach ($lines as $l) {
			if (self::isTab($l)) {
				$out[] = array(
					'lineid' => (int) (isset($l->id) ? $l->id : 0),
					'label' => self::label($l),
					'color' => self::lineColor($l),
					'pageBreak' => (bool) self::opt($l, 'dolitab_page_break'),
					'subtotal' => self::subtotalEnabled($l),
				);
			}
		}
		return $out;
	}
```

`pdfSubtotalForSubtitle()` reste en place inchangée (méthode pure déjà testée, plus appelée par le hook mais conservée — même précédent que `buildTree()`, cf. spec v2a §10).

- [ ] **Step 4 : Lancer les tests (succès attendu)**

```bash
docker compose exec -T dolibarr php /var/www/html/custom/dolitab/tests/php/phpunit.phar --configuration /var/www/html/custom/dolitab/tests/php/phpunit.xml
```
Attendu : `OK (33 tests, …)` (23 existants − 1 supprimée (`testPdfMarkerHtmlSubtotalNoSubtotalHidesAmount`) + 11 nouvelles ; les 4 autres modifiées — `testPdfMarkerHtmlBands`, `testPdfMarkerHtmlPlain`, `testPdfMarkerHtmlEscapesLabel`, `testTabList` — remplacent des tests existants sans changer le total). Corriger jusqu'au vert.

- [ ] **Step 5 : Commit (copier-coller — ne pas exécuter)**

```bash
cd /home/caillace/dev/dolibarr/dolibarr-dev
git add custom-modules/dolitab/class/dolitab.class.php custom-modules/dolitab/tests/php/DolitabTest.php
git commit -m "feat: ajoute les helpers de sous-total PDF"
```

---

## Task 2 : Extrafield + hook `beforePDFCreation` + vérification manuelle

**Files:**
- Modify: `custom-modules/dolitab/core/modules/modDolitab.class.php`
- Modify: `custom-modules/dolitab/class/actions_dolitab.class.php`

**Interfaces:**
- Consumes : `Dolitab::pdfLineOrder`, `pdfInsertSubtotalRows`, `pdfMarkerHtml` (nouvelle signature), `tabList`, `dolitabType`, `lineColor`, `label`, `opt`, `isTab`, `isSubtitle`, `TYPE_TAB`, `TYPE_TEXT` (tous existants après Task 1).
- Produces : `ActionsDolitab::beforePDFCreation(...)` mis à jour (même signature qu'en v2a) ; `ActionsDolitab::createMarker(...)` pose désormais `dolitab_pdf_subtotal` sur les marqueurs `tab` et `subtitle`.

- [ ] **Step 1 : Extrafield + version**

Dans `custom-modules/dolitab/core/modules/modDolitab.class.php`, changer :
```php
		$this->version = '1.1.0';
```
en :
```php
		$this->version = '1.2.0';
```

Dans `init()`, ajouter après la ligne `dolitab_fk_tab` (avant la ligne `dolitab_filo` sur `propal`) :
```php
		$extrafields->addExtraField('dolitab_pdf_subtotal', 'Dolitab - afficher le sous-total PDF', 'boolean', 105, 1, 'propaldet', 0, 0, '1', '', 1, '', 0);
```

- [ ] **Step 2 : Réécrire `beforePDFCreation()`**

Dans `custom-modules/dolitab/class/actions_dolitab.class.php`, **remplacer entièrement** la méthode `beforePDFCreation()` existante (de `public function beforePDFCreation($parameters, &$object, &$action, $hookmanager)` jusqu'à son accolade fermante, juste avant `afterPDFCreation()`) par :

```php
	/**
	 * Hook beforePDFCreation : rend le PDF coherent avec la structure en onglets.
	 * Ne mute que des CLONES des lignes (aucun objet-ligne d'origine n'est touche) et
	 * remplace $object->lines EN MEMOIRE le temps de la generation ; les lignes
	 * d'origine sont sauvegardees dans une map statique par rowid de propale puis
	 * restaurees par afterPDFCreation() (map statique pour survivre a une eventuelle
	 * recreation de ce hook durant la requete). Aucune ecriture en base.
	 * Ne touche jamais $hookmanager->resArray (utilise par InfraSPack).
	 *
	 * @param  array        $parameters  contient 'object'
	 * @param  CommonObject $object
	 * @param  string       $action
	 * @param  HookManager  $hookmanager
	 * @return int                       toujours 0 (on n'empeche pas le rendu standard)
	 */
	public function beforePDFCreation($parameters, &$object, &$action, $hookmanager)
	{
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

		$plain = (bool) getDolGlobalInt('DOLITAB_PDF_PLAIN', 0);
		$defaultColor = getDolGlobalString('DOLITAB_DEFAULT_COLOR', Dolitab::DEFAULT_COLOR);

		$ordered = Dolitab::pdfLineOrder($object->lines);
		// On ne mute que des clones : les objets-lignes d'origine restent intacts.
		foreach ($ordered as $k => $l) {
			$ordered[$k] = clone $l;
		}
		$n = count($ordered);

		for ($i = 0; $i < $n; $i++) {
			$line = $ordered[$i];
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
				$desc = Dolitab::pdfMarkerHtml('subtitle', $label, $color, $plain);
			}

			// InfraSPack lit ->desc puis ->description
			$line->desc = $desc;
			$line->description = $desc;
		}

		$ordered = Dolitab::pdfInsertSubtotalRows($ordered, $plain);

		self::$dolitabSavedLinesByPropal[(int) $object->id] = $object->lines;
		$object->lines = $ordered;
		return 0;
	}
```

Ce qui change par rapport à v2a : plus de calcul de sous-total ni d'appel à `price()` dans le hook (les montants viennent désormais de `pdfInsertSubtotalRows`, sur des lignes réelles) ; `global $conf, $langs;` supprimé (devenu inutile) ; `pdfMarkerHtml()` appelée avec la nouvelle signature à 4 arguments ; nouvel appel à `Dolitab::pdfInsertSubtotalRows()` juste avant la sauvegarde/substitution de `$object->lines`.

`afterPDFCreation()` **n'est pas modifiée** (la restauration remplace tout `$object->lines`, les lignes synthétiques disparaissent avec le reste).

- [ ] **Step 3 : Poser `dolitab_pdf_subtotal` à la création d'un marqueur**

Dans `createMarker()`, remplacer :
```php
			$pline->array_options['options_dolitab_type'] = $type;
			if ($type === Dolitab::TYPE_TAB) {
				$pline->array_options['options_dolitab_color'] = getDolGlobalString('DOLITAB_DEFAULT_COLOR', '#4F81BD');
				$pline->array_options['options_dolitab_page_break'] = getDolGlobalInt('DOLITAB_PAGEBREAK_DEFAULT', 1) ? 1 : 0;
			} elseif ($fkTab > 0) {
				$pline->array_options['options_dolitab_fk_tab'] = (int) $fkTab;
			}
```
par :
```php
			$pline->array_options['options_dolitab_type'] = $type;
			if ($type === Dolitab::TYPE_TAB) {
				$pline->array_options['options_dolitab_color'] = getDolGlobalString('DOLITAB_DEFAULT_COLOR', '#4F81BD');
				$pline->array_options['options_dolitab_page_break'] = getDolGlobalInt('DOLITAB_PAGEBREAK_DEFAULT', 1) ? 1 : 0;
				$pline->array_options['options_dolitab_pdf_subtotal'] = 1;
			} else {
				if ($type === Dolitab::TYPE_SUBTITLE) {
					$pline->array_options['options_dolitab_pdf_subtotal'] = 1;
				}
				if ($fkTab > 0) {
					$pline->array_options['options_dolitab_fk_tab'] = (int) $fkTab;
				}
			}
```

- [ ] **Step 4 : Réactiver le module**

```bash
docker compose restart dolibarr
```
UI : Configuration → Modules → « Onglets de devis » → **désactiver puis réactiver** (crée l'extrafield `dolitab_pdf_subtotal`). Vérifier l'absence d'erreur :
```bash
docker compose logs --tail=30 dolibarr
```

- [ ] **Step 5 : Vérification manuelle du rendu PDF**

Sur un devis existant (≥ 2 onglets, ≥ 1 sous-titre par onglet, comme en v2a) :

- [ ] chaque sous-titre affiche une ligne « Sous-total <label> » juste après son contenu, montant correct dans la colonne Total HT
- [ ] chaque onglet affiche une ligne « Sous-total <label onglet> » en fin de bloc, montant = somme de tout l'onglet (sous-titres compris)
- [ ] Qté / PU HT restent vides sur ces lignes de sous-total (comme sur les bandeaux existants)
- [ ] le titre d'onglet s'affiche en texte simple souligné, **sans** fond coloré (changement visuel vs v2a)
- [ ] Total HT / Total TVA / Total TTC du pied de page **inchangés** par rapport à avant l'ajout des lignes de sous-total
- [ ] `DOLITAB_PDF_PLAIN = 1` (via le setup ou `UPDATE llx_const SET value=1 WHERE name="DOLITAB_PDF_PLAIN"`) → sous-totaux en texte brut (`> Sous-total …`), pas de balises visibles ; remettre à 0
- [ ] `DOLITAB_PDF_ENABLED = 0` → PDF identique à avant v2b (aucune ligne de sous-total) ; remettre à 1
- [ ] un devis créé avant v2b (aucun `dolitab_pdf_subtotal` en base pour ses marqueurs) → affiche quand même ses sous-totaux par défaut (comportement assumé, spec §3)

Logs : `docker compose logs --tail=40 dolibarr` — aucune erreur PHP pendant la génération.

- [ ] **Step 6 : Commit (copier-coller)**

```bash
cd /home/caillace/dev/dolibarr/dolibarr-dev
git add custom-modules/dolitab/core/modules/modDolitab.class.php custom-modules/dolitab/class/actions_dolitab.class.php
git commit -m "feat: sous-totaux PDF à deux niveaux (onglet, sous-titre)"
```

---

## Task 3 : Bascule écran du sous-total (icônes + action)

**Files:**
- Modify: `custom-modules/dolitab/class/actions_dolitab.class.php`
- Modify: `custom-modules/dolitab/core/tpl/dolitab_marker.tpl.php`
- Modify: `custom-modules/dolitab/js/dolitab.js`
- Modify: `custom-modules/dolitab/css/dolitab.css`
- Modify: `custom-modules/dolitab/langs/fr_FR/dolitab.lang`, `custom-modules/dolitab/langs/en_US/dolitab.lang`

**Interfaces:**
- Consumes : `Dolitab::isMarker`, `subtotalEnabled` (Task 1), `ActionsDolitab::findLine`, `reloadLines`, `setExtraField` (existants).
- Produces : nouvelle action `dolitab_setsubtotal` (doActions) ; `window.DOLITAB_CONFIG.tabs[].subtotal` déjà fourni par `tabList()` (Task 1) et consommé ici en JS.

- [ ] **Step 1 : Nouvelle action `dolitab_setsubtotal`**

Dans `custom-modules/dolitab/class/actions_dolitab.class.php`, méthode `doActions()`, ajouter `'dolitab_setsubtotal'` à la liste `$handled` :

```php
		$handled = array('dolitab_addtab', 'dolitab_addsubtitle', 'dolitab_addtext', 'dolitab_renamemarker', 'dolitab_edittext', 'dolitab_setpagebreak', 'dolitab_setcolor', 'dolitab_setsubtotal', 'dolitab_togglefilo', 'dolitab_movetab', 'dolitab_delete', 'dolitab_delmarker');
```

Puis ajouter ce bloc juste après celui de `dolitab_setpagebreak` :

```php
		if ($action === 'dolitab_setsubtotal') {
			$lineid = GETPOSTINT('lineid');
			$val = GETPOSTINT('value') ? 1 : 0;
			$line = $this->findLine($object, $lineid);
			if ($line && Dolitab::isMarker($line)) {
				$this->setExtraField($lineid, 'dolitab_pdf_subtotal', $val);
				$this->reloadLines($object);
			}
			$action = '';
			return 1;
		}
```

- [ ] **Step 2 : Icône sur la ligne sous-titre (template)**

Dans `printObjectLine()` (même fichier), ajouter le calcul de `$dolitabSubtotal` à côté de `$dolitabPageBreak`/`$dolitabEditable` :

```php
		$dolitabColor = Dolitab::lineColor($line);
		$dolitabPageBreak = (bool) Dolitab::opt($line, 'dolitab_page_break');
		$dolitabSubtotal = Dolitab::subtotalEnabled($line);
		$dolitabEditable = (isset($object->statut) && $object->statut == 0) && $user->hasRight('propal', 'creer');
```

Dans `custom-modules/dolitab/core/tpl/dolitab_marker.tpl.php`, dans le bloc `subtitle` de `dolitab-marker-actions`, ajouter une 4e icône (avant `delmarker`) :

```php
			<?php if ($dolitabEditable && $dolitabType === 'subtitle') { ?>
				<span class="dolitab-marker-actions">
					<a href="#" class="dolitab-act" data-act="rename" data-lineid="<?php echo $dtId; ?>"
						title="<?php echo dol_escape_htmltag($langs->trans('DolitabRenameTab')); ?>"><?php echo img_edit(); ?></a>
					<a href="#" class="dolitab-act" data-act="color" data-lineid="<?php echo $dtId; ?>"
						title="<?php echo dol_escape_htmltag($langs->trans('DolitabTabColor')); ?>">&#127912;</a>
					<a href="#" class="dolitab-act dolitab-subtotal-toggle<?php echo $dolitabSubtotal ? ' on' : ''; ?>" data-act="subtotal" data-lineid="<?php echo $dtId; ?>"
						title="<?php echo dol_escape_htmltag($langs->trans('DolitabToggleSubtotal')); ?>">&Sigma;</a>
					<a href="#" class="dolitab-act" data-act="delmarker" data-lineid="<?php echo $dtId; ?>"
						title="<?php echo dol_escape_htmltag($langs->trans('Delete')); ?>"><?php echo img_delete(); ?></a>
				</span>
```

(Le bloc `text` juste après reste inchangé — pas de sous-total pour une ligne de texte libre.)

- [ ] **Step 3 : Outil sur la pastille d'onglet (JS)**

Dans `custom-modules/dolitab/js/dolitab.js`, fonction `tabItem()`, ajouter l'outil après `pagebreak` :

```javascript
		tools.appendChild(toolBtn('pagebreak', tab.lineid, '✂', t('pagebreak', 'Saut de page PDF'),
			'dolitab-pagebreak' + (tab.pageBreak ? ' on' : '')));
		tools.appendChild(toolBtn('subtotal', tab.lineid, 'Σ', t('togglesubtotal', 'Afficher le sous-total PDF'),
			'dolitab-subtotal' + (tab.subtotal ? ' on' : '')));
```

Dans `handleAct()`, ajouter un `case` après `'pagebreak'` :

```javascript
			case 'pagebreak': {
				var on = anchor.classList.contains('on');
				return postAction({ action: 'dolitab_setpagebreak', lineid: lineid, value: on ? 0 : 1 });
			}
			case 'subtotal': {
				var onSub = anchor.classList.contains('on');
				return postAction({ action: 'dolitab_setsubtotal', lineid: lineid, value: onSub ? 0 : 1 });
			}
```

(La délégation d'événements de `wireActions()` route déjà tout `.dolitab-act` — pastille d'onglet **et** icône de sous-titre — vers `handleAct()` ; aucun câblage supplémentaire nécessaire.)

- [ ] **Step 4 : Libellé i18n**

Dans `custom-modules/dolitab/class/actions_dolitab.class.php`, méthode `addHtmlHeader()`, ajouter dans le tableau `'i18n'` (après l'entrée `'subtotal'`) :

```php
				'togglesubtotal' => $langs->transnoentitiesnoconv('DolitabToggleSubtotal'),
```

Dans `custom-modules/dolitab/langs/fr_FR/dolitab.lang`, ajouter :
```
DolitabToggleSubtotal=Afficher le sous-total PDF
```
Dans `custom-modules/dolitab/langs/en_US/dolitab.lang`, ajouter la même clé traduite (créer le fichier sur le modèle de `fr_FR` s'il n'a pas encore cette clé — vérifier son contenu existant avant d'ajouter) :
```
DolitabToggleSubtotal=Show PDF subtotal
```

- [ ] **Step 5 : CSS des deux nouvelles icônes**

Dans `custom-modules/dolitab/css/dolitab.css`, ajouter après la règle `.dolitab-tabtools .dolitab-act.dolitab-pagebreak.on { ... }` :

```css
.dolitab-tabtools .dolitab-act.dolitab-subtotal.on { background: rgba(255, 255, 255, 0.35); opacity: 1; }

.dolitab-marker-actions .dolitab-act.dolitab-subtotal-toggle { opacity: 0.5; }
.dolitab-marker-actions .dolitab-act.dolitab-subtotal-toggle.on { opacity: 1; }
```

- [ ] **Step 6 : Vérification manuelle + régression Vitest**

```bash
cd custom-modules/dolitab/tests/js && npx vitest run
```
Attendu : `29 passed` (aucun test JS existant ne couvre les pastilles/icônes, donc aucun nouveau test à écrire ici — comportement déjà cohérent avec le traitement de `pagebreak`, jamais testé unitairement non plus).

Dans l'UI, fiche devis avec au moins un onglet et un sous-titre :

- [ ] cliquer l'icône Σ sur la pastille d'un onglet → elle passe en état « actif », rechargement de la page, état persistant
- [ ] cliquer l'icône Σ sur une ligne de sous-titre → même comportement
- [ ] désactiver puis réactiver → régénérer le PDF (Task 2 step 5) → la ligne de sous-total correspondante apparaît/disparaît en conséquence
- [ ] confirmer que les titres et sous-titres n'affichent **aucun** champ qté/TVA/PU HT à l'écran, ni en lecture ni en édition (déjà livré depuis la v1 via `colspan="99"` dans `dolitab_marker.tpl.php` — aucune régression attendue, pas de code à ajouter pour ce point)

- [ ] **Step 7 : Commit (copier-coller)**

```bash
cd /home/caillace/dev/dolibarr/dolibarr-dev
git add custom-modules/dolitab/class/actions_dolitab.class.php custom-modules/dolitab/core/tpl/dolitab_marker.tpl.php custom-modules/dolitab/js/dolitab.js custom-modules/dolitab/css/dolitab.css custom-modules/dolitab/langs/
git commit -m "feat: bascule d'affichage du sous-total à l'écran"
```

---

## Task 4 : Toggle TVA site-wide + documentation

**Files:**
- Modify: `custom-modules/dolitab/core/modules/modDolitab.class.php`
- Modify: `custom-modules/dolitab/admin/setup.php`
- Modify: `custom-modules/dolitab/langs/fr_FR/dolitab.lang`, `custom-modules/dolitab/langs/en_US/dolitab.lang`
- Modify: `custom-modules/dolitab/README.md`
- Modify: `custom-modules/dolitab/ChangeLog.md`

**Interfaces:**
- Consumes : `getDolGlobalInt`, `dolibarr_set_const` (Dolibarr core, déjà utilisés dans `setup.php`).
- Produces : constante `DOLITAB_PDF_HIDE_VAT_COLUMN` ; effet de bord sur la constante tierce `INFRASPLUS_PDF_WITHOUT_VAT_COLUMN` à la sauvegarde du setup.

- [ ] **Step 1 : Constante dans le descripteur**

Dans `custom-modules/dolitab/core/modules/modDolitab.class.php`, tableau `$this->const`, ajouter après `DOLITAB_PDF_PLAIN` :

```php
			array('DOLITAB_PDF_HIDE_VAT_COLUMN', 'chaine', '0', 'Masque la colonne TVA dans le PDF (integration InfraSPack, site-wide)', 0, 'current', 1),
```

- [ ] **Step 2 : Case à cocher + synchronisation dans `admin/setup.php`**

Dans `custom-modules/dolitab/admin/setup.php`, ajouter `'DOLITAB_PDF_HIDE_VAT_COLUMN' => 'bool'` au tableau `$fields` :

```php
$fields = array(
	'DOLITAB_PALETTE'             => 'text',
	'DOLITAB_DEFAULT_COLOR'       => 'color',
	'DOLITAB_FILO_DEFAULT'        => 'bool',
	'DOLITAB_PAGEBREAK_DEFAULT'   => 'bool',
	'DOLITAB_PDF_ENABLED'         => 'bool',
	'DOLITAB_PDF_PLAIN'           => 'bool',
	'DOLITAB_PDF_HIDE_VAT_COLUMN' => 'bool',
);
```

Dans le bloc `if ($action == 'update') { ... }`, juste après la boucle `foreach ($fields as $code => $type) { ... }` et avant `if (!$error) { ... }`, ajouter :

```php
	// Integration InfraSPack (optionnelle) : repercute le choix sur la constante du modele tiers.
	$hideVat = GETPOST('DOLITAB_PDF_HIDE_VAT_COLUMN', 'int') ? '1' : '0';
	if (dolibarr_set_const($db, 'INFRASPLUS_PDF_WITHOUT_VAT_COLUMN', $hideVat, 'chaine', 0, '', $conf->entity) <= 0) {
		$error++;
	}
```

Dans la vue, après le bloc `DolitabPdfPlain` et avant `print '</table>';`, ajouter une section dédiée :

```php
// Integration InfraSPack (optionnelle)
print '<tr class="liste_titre"><td colspan="2">'.$langs->trans("DolitabInfraSPackSection").'</td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans("DolitabPdfHideVatColumn").'</td><td>';
print '<input type="checkbox" name="DOLITAB_PDF_HIDE_VAT_COLUMN" value="1"'.(getDolGlobalInt('DOLITAB_PDF_HIDE_VAT_COLUMN') ? ' checked' : '').'>';
print '<br><span class="opacitymedium">'.$langs->trans("DolitabPdfHideVatColumnHelp").'</span>';
print '</td></tr>';
```

- [ ] **Step 3 : Libellés**

Dans `custom-modules/dolitab/langs/fr_FR/dolitab.lang`, ajouter :
```
DolitabInfraSPackSection=Intégration InfraSPack (optionnelle)
DolitabPdfHideVatColumn=Masquer la colonne TVA dans le PDF
DolitabPdfHideVatColumnHelp=Ce réglage n'a d'effet que si le module InfraSPack Plus est installé et actif ; il s'applique à l'ensemble du site, pas devis par devis.
```
Dans `custom-modules/dolitab/langs/en_US/dolitab.lang`, ajouter les mêmes clés traduites :
```
DolitabInfraSPackSection=InfraSPack integration (optional)
DolitabPdfHideVatColumn=Hide the VAT column in the PDF
DolitabPdfHideVatColumnHelp=This setting only has an effect if the InfraSPack Plus module is installed and active; it applies site-wide, not per quote.
```

- [ ] **Step 4 : Vérification manuelle**

```bash
docker compose restart dolibarr
```
Configuration → Modules → dolitab → Configurer :

- [ ] la nouvelle section « Intégration InfraSPack (optionnelle) » s'affiche avec sa case et son texte d'aide
- [ ] cocher, enregistrer → régénérer un PDF de devis → colonne TVA absente
- [ ] décocher, enregistrer → régénérer → colonne TVA revient
- [ ] sur une instance sans InfraSPack (si vérifiable), la case reste sans effet visible (documenté, pas testable ici faute d'instance de comparaison — à noter dans le README)

- [ ] **Step 5 : Documentation**

Dans `custom-modules/dolitab/README.md`, dans la section « PDF » existante (ajoutée en v2a), ajouter après le tableau de constantes v2a :

```markdown
### v2b — sous-totaux et TVA

- Chaque onglet et chaque sous-titre peut afficher un **sous-total PDF** (icône Σ
  sur la pastille d'onglet / sur la ligne de sous-titre) : une ligne dédiée
  apparaît en fin de section, montant dans la colonne Total HT. Actif par défaut,
  y compris sur les onglets/sous-titres créés avant la mise à jour.
- Le titre d'onglet passe en texte simple souligné dans le PDF (au lieu du
  bandeau plein coloré de la v2a) ; le sous-titre garde son bandeau plein.

| Constante | Défaut | Rôle |
|-----------|--------|------|
| `DOLITAB_PDF_HIDE_VAT_COLUMN` | `0` | Masque la colonne TVA dans le PDF. **Site-wide** (pas par devis), n'a d'effet que si InfraSPack Plus est installé — pilote directement sa constante `INFRASPLUS_PDF_WITHOUT_VAT_COLUMN`. |

**Limite connue** : l'ordre des colonnes du PDF n'est pas configurable (nécessiterait
de forker le modèle tiers) — hors périmètre.
```

Dans `custom-modules/dolitab/ChangeLog.md`, ajouter en tête :
```markdown
## 1.2.0 - 2026-08-31
- PDF : sous-total optionnel par onglet et par sous-titre, en ligne separee
  (colonne Total HT), actif par defaut. Titre d'onglet en texte simple souligne
  (plus de bandeau plein). Nouvelle option site-wide pour masquer la colonne TVA
  (integration InfraSPack). Aucun modele PDF modifie ni ajoute.
```

Mettre à jour le numéro de version affiché si le README le mentionne ailleurs (vérifier par une recherche rapide de `1.1.0` dans `README.md`).

- [ ] **Step 6 : Commit (copier-coller)**

```bash
cd /home/caillace/dev/dolibarr/dolibarr-dev
git add custom-modules/dolitab/core/modules/modDolitab.class.php custom-modules/dolitab/admin/setup.php custom-modules/dolitab/langs/ custom-modules/dolitab/README.md custom-modules/dolitab/ChangeLog.md
git commit -m "feat: option TVA site-wide et documentation v2b"
```

---

## Self-Review

**1. Couverture de la spec**

| Élément spec | Tâche |
|---|---|
| §3 extrafield `dolitab_pdf_subtotal`, défaut 1, absent = actif | T1 (`subtotalEnabled`) + T2 (extrafield + `createMarker`) |
| §4.1 `pdfMarkerHtml` révisé (tab sobre, subtitle sans montant) | T1 |
| §4.2 `pdfSubtotalRowHtml` (deux niveaux, teintes distinctes) | T1 |
| §4.3 `pdfInsertSubtotalRows` (algorithme complet, ordre sous-titre puis onglet) | T1 |
| §4.4 `beforePDFCreation` orchestration révisée | T2 |
| §5.1 toggle écran (icônes + action `dolitab_setsubtotal`) | T3 |
| §5.2 masquage qté/TVA/PU HT déjà livré | T3 step 6 (vérification, pas de code) |
| §6 constante `DOLITAB_PDF_HIDE_VAT_COLUMN`, section setup dédiée | T4 |
| §7 tests PHPUnit (tous les cas listés) | T1 |
| §7 checklist manuelle | T2 step 5, T3 step 6, T4 step 4 |
| §8 fichiers touchés | T1–T4 |
| §9 sécurité des totaux globaux (pas de recalcul depuis les lignes) | T2 step 5 (vérification manuelle explicite) |
| §10 limites documentées (ordre colonnes, TVA site-wide, ODT, FILO) | T4 step 5 (README) |
| §11 hypothèses (rendu exact Qté/PU HT pour product_type=9, soustotal non actif) | T2 step 5 checklist |

Aucun trou.

**2. Placeholders**

Aucun TBD/TODO. La date `2026-08-31` dans le ChangeLog est fixée (jour de rédaction de ce plan, cohérent avec la convention déjà en place en v2a — date du jour au moment du commit).

**3. Cohérence des types**

- `pdfMarkerHtml(string $type, string $label, string $color, bool $plain)` — 4 arguments partout : définition (T1), tests (T1), appels dans `beforePDFCreation` (T2, `('tab', $label, $color, $plain)` et `('subtitle', $label, $color, $plain)`). Cohérent (ancienne signature à 6 arguments totalement abandonnée, aucun appelant restant).
- `pdfSubtotalRowHtml(string $level, string $label, string $color, bool $plain)` — identique en définition (T1) et en usage interne (`appendSubtotalRow`, T1).
- `pdfInsertSubtotalRows(array $ordered, bool $plain = false): array` — appelée sans 2e argument dans la plupart des tests (défaut `false`), avec `true` explicite dans `testPdfInsertSubtotalRowsPlainMode` ; appelée avec `$plain` dans `beforePDFCreation` (T2). Cohérent.
- `subtotalEnabled(object $line): bool` — même nom/signature en définition (T1), tests (T1), `tabList()` (T1), `doActions()` `dolitab_setsubtotal` n'appelle pas `subtotalEnabled` mais `Dolitab::isMarker` (guard) — cohérent, pas de confusion entre les deux prédicats.
- `Dolitab::tabList()` retourne désormais 5 clés (`lineid,label,color,pageBreak,subtotal`) — cohérent entre T1 (définition + test) et T3 (consommation JS via `tab.subtotal`, `window.DOLITAB_CONFIG` sérialisé par `addHtmlHeader()` sans changement nécessaire côté PHP puisque `tabs` y est déjà `Dolitab::tabList($lines)` telle quelle).
- Action `dolitab_setsubtotal` : nom identique dans `$handled` (T3), le `if ($action === …)` (T3), et le `postAction({ action: 'dolitab_setsubtotal', … })` JS (T3). Cohérent.
- `dolitab_pdf_subtotal` (nom d'extrafield) : identique dans `modDolitab::init()` (T2), `createMarker()` (T2), `subtotalEnabled()` (T1), l'action `dolitab_setsubtotal` (T3 : `$this->setExtraField($lineid, 'dolitab_pdf_subtotal', $val)`). Cohérent.
- `DOLITAB_PDF_HIDE_VAT_COLUMN` (constante dolitab) vs `INFRASPLUS_PDF_WITHOUT_VAT_COLUMN` (constante tierce pilotée) : noms distincts et corrects, pas de confusion dans T4 step 1/2.

---

## Note pour l'exécutant : branche

Le handoff (§8.5) demande une nouvelle branche pour v2b, base `main`. Avant de démarrer Task 1 :

```bash
git -C /home/caillace/dev/dolibarr/dolibarr-dev checkout main
git -C /home/caillace/dev/dolibarr/dolibarr-dev pull --ff-only   # si un remote existe ; sinon ignorer
git -C /home/caillace/dev/dolibarr/dolibarr-dev checkout -b feat/dolitab-pdf-v2b
```

(Commande fournie pour copier-coller, comme toute commande git — l'exécutant ne la lance pas seul si ce n'est pas explicitement délégué.)

---

## Execution Handoff

Plan complet et enregistré dans `docs/superpowers/plans/2026-08-31-dolitab-pdf-v2b.md`.
