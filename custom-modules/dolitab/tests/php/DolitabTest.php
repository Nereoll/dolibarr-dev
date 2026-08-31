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

	public function testPdfSubtotalRowHtmlTabAndSubtitleShades()
	{
		$tab = Dolitab::pdfSubtotalRowHtml('tab', 'Salle A', '#E8A33D', false);
		$this->assertStringContainsString('background-color:#E8A33D', $tab);
		// texte noir ou blanc choisi selon le contraste le plus favorable sur #E8A33D (orange clair)
		$this->assertStringContainsString('color:'.Dolitab::readableTextColor('#E8A33D'), $tab);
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
}
