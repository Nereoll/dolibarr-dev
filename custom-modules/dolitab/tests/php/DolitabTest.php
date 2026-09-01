<?php
/* Tests unitaires de la classe pure Dolitab. Aucun bootstrap Dolibarr requis. */

use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../../class/dolitab.class.php';

/**
 * Fabrique une ligne facon PropalLine.
 *
 * @param  array $o Surcharges
 * @return stdClass
 */
function L(array $o)
{
	$d = array('id' => 0, 'rang' => 0, 'total_ht' => 0.0, 'desc' => '', 'description' => '', 'array_options' => array());
	return (object) array_merge($d, $o);
}

/**
 * Construit un array_options a partir de paires nom => valeur (sans prefixe).
 *
 * @param  array $a
 * @return array
 */
function opt(array $a)
{
	$r = array();
	foreach ($a as $k => $v) {
		$r['options_'.$k] = $v;
	}
	return $r;
}

final class DolitabTest extends TestCase
{
	public function testMarkerDetection()
	{
		$tab = L(array('array_options' => opt(array('dolitab_type' => 'tab'))));
		$sub = L(array('array_options' => opt(array('dolitab_type' => 'subtitle'))));
		$txt = L(array('array_options' => opt(array('dolitab_type' => 'text'))));
		$prod = L(array('array_options' => array()));

		$this->assertTrue(Dolitab::isMarker($tab));
		$this->assertTrue(Dolitab::isTab($tab));
		$this->assertTrue(Dolitab::isSubtitle($sub));
		$this->assertTrue(Dolitab::isText($txt));
		// une ligne texte n'est PAS un marqueur structurel
		$this->assertFalse(Dolitab::isMarker($txt));
		$this->assertFalse(Dolitab::isMarker($prod));
		$this->assertSame('tab', Dolitab::dolitabType($tab));
		$this->assertSame('text', Dolitab::dolitabType($txt));
		$this->assertNull(Dolitab::dolitabType($prod));
	}

	public function testTextLineMembershipResolvesLikeAnyLine()
	{
		$lines = array(
			L(array('id' => 10, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 11, 'array_options' => opt(array('dolitab_type' => 'text', 'dolitab_fk_tab' => 10)))),
			L(array('id' => 20, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 21, 'array_options' => opt(array('dolitab_type' => 'text', 'dolitab_fk_tab' => 10)))),
		);
		$map = Dolitab::resolveMembership($lines);
		$this->assertSame(10, $map[11]);
		$this->assertSame(10, $map[21]); // rattachement explicite respecte
		// tabList ignore les lignes texte
		$this->assertCount(2, Dolitab::tabList($lines));
	}

	public function testHexColorValidation()
	{
		$this->assertTrue(Dolitab::isValidHexColor('#4F81BD'));
		$this->assertFalse(Dolitab::isValidHexColor('4F81BD'));
		$this->assertFalse(Dolitab::isValidHexColor('#xyzxyz'));
		$this->assertFalse(Dolitab::isValidHexColor('#FFF'));
		$this->assertFalse(Dolitab::isValidHexColor(null));
	}

	public function testLineColorFallsBackToEmpty()
	{
		$ok = L(array('array_options' => opt(array('dolitab_color' => '#C0504D'))));
		$bad = L(array('array_options' => opt(array('dolitab_color' => 'red'))));
		$this->assertSame('#C0504D', Dolitab::lineColor($ok));
		$this->assertSame('', Dolitab::lineColor($bad));
	}

	public function testTabIndexOfPositionAndBlockRange()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab')))),      // pos 0
			L(array('id' => 2)),                                                               // pos 1
			L(array('id' => 3, 'array_options' => opt(array('dolitab_type' => 'subtitle')))), // pos 2
			L(array('id' => 4)),                                                               // pos 3
			L(array('id' => 5, 'array_options' => opt(array('dolitab_type' => 'tab')))),      // pos 4
			L(array('id' => 6)),                                                               // pos 5
		);
		$this->assertSame(0, Dolitab::tabIndexOfPosition($lines, 1));
		$this->assertSame(0, Dolitab::tabIndexOfPosition($lines, 3));
		$this->assertSame(1, Dolitab::tabIndexOfPosition($lines, 5));
		$this->assertSame(array(0, 4), Dolitab::blockRange($lines, 0));
		$this->assertSame(array(4, 6), Dolitab::blockRange($lines, 4));
	}

	public function testSubtotalHT()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 2, 'total_ht' => 100.0)),
			L(array('id' => 3, 'total_ht' => 50.0)),
			L(array('id' => 4, 'array_options' => opt(array('dolitab_type' => 'tab')))),
		);
		$this->assertSame(150.0, Dolitab::subtotalHT($lines, 0, 4));
	}

	public function testBuildTree()
	{
		$lines = array(
			L(array('id' => 10, 'description' => 'Prépa', 'array_options' => opt(array(
				'dolitab_type' => 'tab', 'dolitab_color' => '#C0504D', 'dolitab_page_break' => 1,
			)))),
			L(array('id' => 11, 'total_ht' => 200.0)),
			L(array('id' => 12, 'description' => 'Lot A', 'array_options' => opt(array('dolitab_type' => 'subtitle')))),
			L(array('id' => 13, 'total_ht' => 30.0)),
		);
		$tree = Dolitab::buildTree($lines);

		$this->assertCount(1, $tree['tabs']);
		$this->assertSame('Prépa', $tree['tabs'][0]['label']);
		$this->assertSame('#C0504D', $tree['tabs'][0]['color']);
		$this->assertTrue($tree['tabs'][0]['pageBreak']);
		$this->assertSame(230.0, $tree['tabs'][0]['subtotalHT']);
		$this->assertCount(2, $tree['tabs'][0]['groups']); // groupe implicite + groupe "Lot A"
		$this->assertSame(30.0, $tree['tabs'][0]['groups'][1]['subtotalHT']);
		$this->assertSame('Lot A', $tree['tabs'][0]['groups'][1]['label']);
	}

	public function testRangSequenceAfterInsert()
	{
		// 2 onglets ; la ligne id=99 vient d'etre ajoutee en fin (pos 4),
		// on la remet a la fin du bloc de l'onglet 0.
		$lines = array(
			L(array('id' => 1, 'rang' => 1, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 2, 'rang' => 2)),
			L(array('id' => 3, 'rang' => 3, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 4, 'rang' => 4)),
			L(array('id' => 99, 'rang' => 5)),
		);
		$map = Dolitab::rangSequenceAfterInsert($lines, 4, 0);
		$this->assertSame(array(1 => 1, 2 => 2, 99 => 3, 3 => 4, 4 => 5), $map);
	}

	public function testRangSequenceAfterInsertUnknownTabIsNoop()
	{
		$lines = array(L(array('id' => 1)), L(array('id' => 2)));
		$this->assertSame(array(), Dolitab::rangSequenceAfterInsert($lines, 1, 5));
	}

	public function testRangSequenceAfterMoveTab()
	{
		$lines = array(
			L(array('id' => 1, 'rang' => 1, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 2, 'rang' => 2)),
			L(array('id' => 3, 'rang' => 3, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 4, 'rang' => 4)),
			L(array('id' => 5, 'rang' => 5)),
		);
		// deplacer l'onglet 0 vers la droite -> bloc [3,4,5] avant bloc [1,2]
		$map = Dolitab::rangSequenceAfterMoveTab($lines, 0, 1);
		$this->assertSame(array(3 => 1, 4 => 2, 5 => 3, 1 => 4, 2 => 5), $map);
	}

	public function testRangSequenceAfterMoveTabNoNeighbourIsNoop()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 2)),
		);
		$this->assertSame(array(), Dolitab::rangSequenceAfterMoveTab($lines, 0, -1));
	}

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

	public function testResolveMembershipExplicitAndImplicit()
	{
		$lines = array(
			L(array('id' => 5)),                                                                       // avant tout onglet -> 1er onglet
			L(array('id' => 10, 'array_options' => opt(array('dolitab_type' => 'tab')))),              // onglet
			L(array('id' => 11)),                                                                       // implicite -> 10
			L(array('id' => 12, 'array_options' => opt(array('dolitab_type' => 'subtitle', 'dolitab_fk_tab' => 10)))),
			L(array('id' => 20, 'array_options' => opt(array('dolitab_type' => 'tab')))),              // onglet
			L(array('id' => 21, 'array_options' => opt(array('dolitab_fk_tab' => 10)))),               // explicite -> 10 (bien que place sous 20)
			L(array('id' => 22)),                                                                       // implicite -> 20
			L(array('id' => 23, 'array_options' => opt(array('dolitab_fk_tab' => 999)))),              // fk invalide -> courant (20)
		);
		$map = Dolitab::resolveMembership($lines);
		$this->assertSame(10, $map[5]);
		$this->assertSame(10, $map[10]);
		$this->assertSame(10, $map[11]);
		$this->assertSame(10, $map[12]);
		$this->assertSame(20, $map[20]);
		$this->assertSame(10, $map[21]);
		$this->assertSame(20, $map[22]);
		$this->assertSame(20, $map[23]);
	}

	public function testResolveMembershipNoTabs()
	{
		$lines = array(L(array('id' => 1)), L(array('id' => 2)));
		$map = Dolitab::resolveMembership($lines);
		$this->assertSame(0, $map[1]);
		$this->assertSame(0, $map[2]);
	}

	public function testPdfLineOrderGroupsByTab()
	{
		// rang: onglet A(1), ligne a1(2), onglet B(3), ligne b1(4), ligne a2(5 -> fk_tab=A)
		$A = L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab'))));
		$a1 = L(array('id' => 2));
		$B = L(array('id' => 3, 'array_options' => opt(array('dolitab_type' => 'tab'))));
		$b1 = L(array('id' => 4));
		$a2 = L(array('id' => 5, 'array_options' => opt(array('dolitab_fk_tab' => 1))));
		$ordered = Dolitab::pdfLineOrder(array($A, $a1, $B, $b1, $a2));
		$this->assertSame(array(1, 2, 5, 3, 4), array_map(function ($l) { return (int) $l->id; }, $ordered));
	}

	public function testPdfLineOrderForcesTabMarkerFirst()
	{
		// le marqueur d'onglet a un rang superieur a une de ses lignes -> doit remonter en tete
		$a1 = L(array('id' => 10, 'array_options' => opt(array('dolitab_fk_tab' => 20))));
		$A = L(array('id' => 20, 'array_options' => opt(array('dolitab_type' => 'tab'))));
		$a2 = L(array('id' => 30, 'array_options' => opt(array('dolitab_fk_tab' => 20))));
		$ordered = Dolitab::pdfLineOrder(array($a1, $A, $a2));
		$this->assertSame(array(20, 10, 30), array_map(function ($l) { return (int) $l->id; }, $ordered));
	}

	public function testPdfLineOrderNoTabsUnchanged()
	{
		$lines = array(L(array('id' => 1)), L(array('id' => 2)));
		$this->assertSame($lines, Dolitab::pdfLineOrder($lines));
	}

	public function testPdfSubtotalForSubtitle()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 2, 'array_options' => opt(array('dolitab_type' => 'subtitle')))), // pos 1
			L(array('id' => 3, 'total_ht' => 100.0)),
			L(array('id' => 4, 'total_ht' => 25.5)),
			L(array('id' => 5, 'array_options' => opt(array('dolitab_type' => 'subtitle')))), // pos 4
			L(array('id' => 6, 'total_ht' => 9.0)),
		);
		$this->assertSame(125.5, Dolitab::pdfSubtotalForSubtitle($lines, 1));
		$this->assertSame(9.0, Dolitab::pdfSubtotalForSubtitle($lines, 4));
	}

	public function testPdfSubtotalForSubtitleEmptyWhenFollowedByMarker()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'subtitle')))),
			L(array('id' => 2, 'array_options' => opt(array('dolitab_type' => 'tab')))),
		);
		$this->assertSame(0.0, Dolitab::pdfSubtotalForSubtitle($lines, 0));
	}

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

	public function testPdfMarkerHtmlTabDarkensPastelColorForLegibility()
	{
		// couleur pastel claire : trop peu contrastee telle quelle en texte sur fond blanc PDF
		$tab = Dolitab::pdfMarkerHtml('tab', 'Sonorisation', '#F5E1A4', false);
		$this->assertStringNotContainsString('#F5E1A4', $tab);
		$this->assertStringContainsString(Dolitab::darkenForContrastOnWhite('#F5E1A4'), $tab);
	}

	public function testReadableTextColorPicksBestContrast()
	{
		$this->assertSame('#000000', Dolitab::readableTextColor('#F5E1A4')); // pastel clair -> texte noir
		$this->assertSame('#FFFFFF', Dolitab::readableTextColor('#1A1A1A')); // tres sombre -> texte blanc
		$this->assertSame('#000000', Dolitab::readableTextColor('invalide')); // repli DEFAULT_COLOR (pastel)
	}

	public function testDarkenForContrastOnWhiteAssombritLesCouleursTropClaires()
	{
		$this->assertSame('#72694D', Dolitab::darkenForContrastOnWhite('#F5E1A4'));
	}

	public function testDarkenForContrastOnWhiteNeChangeRienSiDejaLisible()
	{
		$this->assertSame('#000000', Dolitab::darkenForContrastOnWhite('#000000'));
	}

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

	public function testIsCollapsedDefaultsFalseWhenUnset()
	{
		$line = L(array('total_ht' => 10.0));
		$this->assertFalse(Dolitab::isCollapsed($line));
	}

	public function testIsCollapsedTrueWhenExplicitlyOne()
	{
		$line = L(array('array_options' => opt(array('dolitab_collapsed' => 1))));
		$this->assertTrue(Dolitab::isCollapsed($line));
	}

	public function testIsCollapsedFalseWhenExplicitlyZero()
	{
		$line = L(array('array_options' => opt(array('dolitab_collapsed' => 0))));
		$this->assertFalse(Dolitab::isCollapsed($line));
	}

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

	public function testBuildTreeIgnoresTextMarkerLinesEntirely()
	{
		// Regression : une ligne de texte libre dolitab au milieu d'un groupe
		// n'a ni colonne Total HT ni case a cocher a l'ecran -- elle ne doit
		// jamais apparaitre dans lines/includedLines/excludedLines, ni compter
		// dans le sous-total.
		$lines = array(
			L(array('id' => 10, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 11, 'array_options' => opt(array('dolitab_type' => 'subtitle', 'dolitab_color' => '#4F81BD')))),
			L(array('id' => 12, 'total_ht' => 100.0)),
			L(array('id' => 13, 'array_options' => opt(array('dolitab_type' => 'text')))),
		);
		$g = Dolitab::buildTree($lines)['tabs'][0]['groups'][1];
		$this->assertCount(1, $g['lines']);
		$this->assertCount(1, $g['includedLines']);
		$this->assertSame(12, $g['includedLines'][0]->id);
		$this->assertSame(100.0, $g['subtotalHT']);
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

	public function testPdfInsertTabSubtotalRowsDisabledTabProducesNoRow()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab', 'dolitab_pdf_subtotal' => 0)))),
			L(array('id' => 2, 'total_ht' => 15.0)),
		);
		$out = Dolitab::pdfInsertTabSubtotalRows($lines);
		$this->assertCount(2, $out); // aucune ligne synthetique
	}

	public function testPdfInsertTabSubtotalRowsDefaultEnabledWhenExtrafieldAbsent()
	{
		// dolitab_pdf_subtotal absent (devis cree avant v2b) -> traite comme actif
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 2, 'total_ht' => 10.0)),
		);
		$out = Dolitab::pdfInsertTabSubtotalRows($lines);
		$this->assertCount(3, $out);
		$this->assertSame(10.0, $out[2]->total_ht);
	}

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

	public function testPdfInsertTabSubtotalRowsStampsFillColorDirectly()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab', 'dolitab_color' => '#E8A33D')))),
			L(array('id' => 2, 'total_ht' => 10.0)),
		);
		$out = Dolitab::pdfInsertTabSubtotalRows($lines);
		$this->assertSame('#E8A33D', $out[2]->dolitabPdfFillColor);
	}

	public function testPdfInsertTabSubtotalRowsStampsDefaultColorWhenTabHasNoExplicitColor()
	{
		// Regression : meme bug que pour le sous-titre (testPdfRowFillMapFallsBackToDefaultColorWhenSubtitleHasNoExplicitColor).
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab')))), // pas de couleur
			L(array('id' => 2, 'total_ht' => 10.0)),
		);
		$out = Dolitab::pdfInsertTabSubtotalRows($lines);
		$this->assertSame(Dolitab::DEFAULT_COLOR, $out[2]->dolitabPdfFillColor);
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

	public function testHexToRgb()
	{
		$this->assertSame(array(79, 129, 189), Dolitab::hexToRgb('#4F81BD'));
		$this->assertSame(array(0, 0, 0), Dolitab::hexToRgb('#000000'));
		$this->assertSame(array(255, 255, 255), Dolitab::hexToRgb('#ffffff')); // insensible a la casse
	}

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

	public function testPdfRowFillMapFallsBackToDefaultColorWhenSubtitleHasNoExplicitColor()
	{
		// Regression : un sous-titre sans dolitab_color explicite (jamais
		// recolore, cas courant) doit quand meme recevoir un fill, sinon le
		// rectangle natif pleine largeur ne se dessine jamais alors que le
		// bandeau HTML, lui, s'affiche bien (avec la couleur par defaut).
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 2, 'array_options' => opt(array('dolitab_type' => 'subtitle')))), // pas de couleur
			L(array('id' => 3, 'total_ht' => 100.0)),
		);
		$fill = Dolitab::pdfRowFillMap($lines);
		$this->assertSame(Dolitab::DEFAULT_COLOR, $fill[2]);
		$this->assertArrayHasKey(3, $fill); // la ligne membre recoit aussi une teinte
	}

	public function testPdfRowFillMapNoTabsIsEmpty()
	{
		$lines = array(L(array('id' => 1)), L(array('id' => 2)));
		$this->assertSame(array(), Dolitab::pdfRowFillMap($lines));
	}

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

	public function testScreenSubtotalMembersFallsBackToDefaultColorWhenSubtitleHasNoExplicitColor()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 2, 'array_options' => opt(array('dolitab_type' => 'subtitle')))), // pas de couleur
			L(array('id' => 3, 'total_ht' => 100.0)),
		);
		$members = Dolitab::screenSubtotalMembers($lines);
		$this->assertArrayHasKey(3, $members);
	}

	public function testScreenSubtotalMembersEmptyWhenNoSubtitle()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 2, 'total_ht' => 100.0)),
		);
		$this->assertSame(array(), Dolitab::screenSubtotalMembers($lines));
	}
}
