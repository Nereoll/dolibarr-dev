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
			L(array('id' => 20, 'description' => 'Pose', 'array_options' => opt(array('dolitab_type' => 'tab')))),
		);
		$tabs = Dolitab::tabList($lines);
		$this->assertCount(2, $tabs);
		$this->assertSame(10, $tabs[0]['lineid']);
		$this->assertSame('Prépa', $tabs[0]['label']);
		$this->assertSame('#C0504D', $tabs[0]['color']);
		$this->assertTrue($tabs[0]['pageBreak']);
		$this->assertSame('', $tabs[1]['color']);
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
		$tab = Dolitab::pdfMarkerHtml('tab', 'Fournitures', 0.0, '#C0504D', '', false);
		$this->assertStringContainsString('background-color:#C0504D', $tab);
		$this->assertStringContainsString('FOURNITURES', $tab); // majuscules
		$this->assertStringStartsWith('<div', $tab);

		$sub = Dolitab::pdfMarkerHtml('subtitle', 'Lot A', 42.0, '#9BBB59', '42,00 €', false);
		$this->assertStringContainsString('#9BBB59', $sub);
		$this->assertStringContainsString('Lot A', $sub);
		$this->assertStringContainsString('42,00', $sub);
	}

	public function testPdfMarkerHtmlPlain()
	{
		$tab = Dolitab::pdfMarkerHtml('tab', 'Pose', 0.0, '#000000', '', true);
		$this->assertStringNotContainsString('<', $tab);
		$this->assertStringContainsString('POSE', $tab);

		$sub = Dolitab::pdfMarkerHtml('subtitle', 'Lot B', 10.0, '#000000', '10,00 €', true);
		$this->assertStringNotContainsString('<', $sub);
		$this->assertStringContainsString('Lot B', $sub);
		$this->assertStringContainsString('10,00', $sub);
	}

	public function testPdfMarkerHtmlEscapesLabel()
	{
		$out = Dolitab::pdfMarkerHtml('subtitle', 'A & <b>B</b>', 0.0, '#111111', '', false);
		$this->assertStringNotContainsString('<b>B</b>', $out);
	}

	public function testPdfMarkerHtmlSubtitleNoSubtotalHidesAmount()
	{
		// sous-titre sans ligne dessous : price(0.0) donne '0,00 €' mais on ne doit pas l'afficher
		$out = Dolitab::pdfMarkerHtml('subtitle', 'Vide', 0.0, '#111111', '0,00 €', false);
		$this->assertStringNotContainsString('0,00', $out);
	}
}
