<?php
/* Copyright (C) 2026
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 *  \file       custom/dolitab/class/dolitab.class.php
 *  \ingroup    dolitab
 *  \brief      Logique pure du module dolitab.
 *
 *  Aucune de ces methodes n'accede a la base, aux globales Dolibarr ni au
 *  systeme de fichiers : elles operent uniquement sur des tableaux d'objets
 *  facon PropalLine. Cela les rend testables isolement (PHPUnit sans bootstrap).
 */
class Dolitab
{
	const TYPE_TAB = 'tab';
	const TYPE_SUBTITLE = 'subtitle';
	const TYPE_TEXT = 'text';

	/** Couleur d'onglet par defaut (repli commun hook PDF / marqueur). */
	const DEFAULT_COLOR = '#A9C9E3';

	/**
	 * Lit un extrafield d'une ligne (array_options['options_<name>']).
	 *
	 * @param  object $line Ligne facon PropalLine
	 * @param  string $name Nom de l'extrafield sans prefixe 'options_'
	 * @return mixed        Valeur ou null
	 */
	public static function opt($line, $name)
	{
		if (isset($line->array_options) && is_array($line->array_options)
			&& array_key_exists('options_'.$name, $line->array_options)) {
			return $line->array_options['options_'.$name];
		}
		return null;
	}

	/**
	 * @param  object $line
	 * @return string|null 'tab', 'subtitle' ou null
	 */
	/** @return string|null 'tab' | 'subtitle' | 'text' | null */
	public static function dolitabType($line)
	{
		$t = self::opt($line, 'dolitab_type');
		return in_array($t, array(self::TYPE_TAB, self::TYPE_SUBTITLE, self::TYPE_TEXT), true) ? $t : null;
	}

	/** @deprecated alias historique de dolitabType() */
	public static function markerType($line)
	{
		return self::dolitabType($line);
	}

	/** Marqueur structurel (onglet ou sous-titre) — pas une ligne de contenu. */
	public static function isMarker($line)
	{
		$t = self::dolitabType($line);
		return $t === self::TYPE_TAB || $t === self::TYPE_SUBTITLE;
	}

	/** @param object $line @return bool */
	public static function isText($line)
	{
		return self::dolitabType($line) === self::TYPE_TEXT;
	}

	/** @param object $line @return bool */
	public static function isTab($line)
	{
		return self::markerType($line) === self::TYPE_TAB;
	}

	/** @param object $line @return bool */
	public static function isSubtitle($line)
	{
		return self::markerType($line) === self::TYPE_SUBTITLE;
	}

	/**
	 * @param  mixed $c
	 * @return bool  true si $c est une couleur hexa #RRGGBB
	 */
	public static function isValidHexColor($c)
	{
		return is_string($c) && preg_match('/^#[0-9a-fA-F]{6}$/', $c) === 1;
	}

	/**
	 * @param  object $line
	 * @return string Couleur hexa valide, ou '' sinon
	 */
	public static function lineColor($line)
	{
		$c = self::opt($line, 'dolitab_color');
		return self::isValidHexColor($c) ? $c : '';
	}

	/**
	 * Libelle d'un marqueur (description de la ligne).
	 *
	 * @param  object $line
	 * @return string
	 */
	public static function label($line)
	{
		$d = isset($line->description) ? $line->description : (isset($line->desc) ? $line->desc : '');
		return trim((string) $d);
	}

	/**
	 * Positions (0-based) des marqueurs 'tab' dans l'ordre du tableau.
	 *
	 * @param  array $lines
	 * @return int[]
	 */
	public static function tabPositions(array $lines)
	{
		$p = array();
		foreach ($lines as $i => $l) {
			if (self::isTab($l)) {
				$p[] = $i;
			}
		}
		return $p;
	}

	/**
	 * Index (0-based) du marqueur d'onglet couvrant la ligne a la position $pos.
	 *
	 * @param  array $lines
	 * @param  int   $pos
	 * @return int   -1 si la ligne precede tout onglet
	 */
	public static function tabIndexOfPosition(array $lines, $pos)
	{
		$idx = -1;
		foreach ($lines as $i => $l) {
			if ($i > $pos) {
				break;
			}
			if (self::isTab($l)) {
				$idx++;
			}
		}
		return $idx;
	}

	/**
	 * Bornes demi-ouvertes [start, end) du bloc de l'onglet dont le marqueur
	 * est a la position $tabPos.
	 *
	 * @param  array $lines
	 * @param  int   $tabPos
	 * @return array{0:int,1:int}
	 */
	public static function blockRange(array $lines, $tabPos)
	{
		$n = count($lines);
		$end = $n;
		for ($i = $tabPos + 1; $i < $n; $i++) {
			if (self::isTab($lines[$i])) {
				$end = $i;
				break;
			}
		}
		return array($tabPos, $end);
	}

	/**
	 * Somme des total_ht des lignes non-marqueur dans [start, end).
	 *
	 * @param  array $lines
	 * @param  int   $start
	 * @param  int   $end
	 * @return float
	 */
	public static function subtotalHT(array $lines, $start, $end)
	{
		$s = 0.0;
		$n = count($lines);
		for ($i = $start; $i < $end && $i < $n; $i++) {
			if (!self::isMarker($lines[$i])) {
				$s += (float) (isset($lines[$i]->total_ht) ? $lines[$i]->total_ht : 0);
			}
		}
		return $s;
	}

	/**
	 * Liste ordonnee des onglets (marqueurs 'tab') avec leurs metadonnees.
	 *
	 * @param  array $lines
	 * @return array[] [ ['lineid'=>int,'label'=>string,'color'=>string,'pageBreak'=>bool], ... ]
	 */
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

	/**
	 * Resout l'appartenance de chaque ligne a un onglet.
	 *
	 * Regle : extrafield dolitab_fk_tab s'il pointe un onglet existant, sinon
	 * l'onglet courant (dernier marqueur 'tab' rencontre), sinon le premier
	 * onglet (cas des lignes situees avant tout onglet). Les marqueurs 'tab'
	 * s'appartiennent a eux-memes.
	 *
	 * @param  array $lines
	 * @return array<int,int> lineid => tabLineId (0 si aucun onglet du tout)
	 */
	public static function resolveMembership(array $lines)
	{
		$validTabIds = array();
		foreach ($lines as $l) {
			if (self::isTab($l)) {
				$validTabIds[(int) $l->id] = true;
			}
		}
		$firstTabId = 0;
		foreach ($lines as $l) {
			if (self::isTab($l)) { $firstTabId = (int) $l->id; break; }
		}

		$map = array();
		$current = $firstTabId;
		foreach ($lines as $l) {
			$id = (int) (isset($l->id) ? $l->id : 0);
			if (self::isTab($l)) {
				$current = $id;
				$map[$id] = $id;
				continue;
			}
			$explicit = (int) self::opt($l, 'dolitab_fk_tab');
			if ($explicit > 0 && isset($validTabIds[$explicit])) {
				$map[$id] = $explicit;
			} else {
				$map[$id] = $current;
			}
		}
		return $map;
	}

	/**
	 * Regroupe les lignes par onglet pour le rendu PDF : chaque onglet contigu,
	 * marqueur d'onglet en tete de son bloc, ordre relatif d'origine conserve a
	 * l'interieur. Aucune inversion (FILO sans effet sur le PDF).
	 *
	 * @param  array $lines
	 * @return array
	 */
	public static function pdfLineOrder(array $lines)
	{
		$tabIds = array();
		foreach ($lines as $l) {
			if (self::isTab($l)) {
				$tabIds[] = (int) $l->id;
			}
		}
		if (empty($tabIds)) {
			return $lines;
		}

		$membership = self::resolveMembership($lines);
		$blocks = array();
		foreach ($tabIds as $tid) {
			$blocks[$tid] = array();
		}
		$orphans = array();

		foreach ($lines as $l) {
			$owner = (int) (isset($membership[(int) $l->id]) ? $membership[(int) $l->id] : 0);
			if (isset($blocks[$owner])) {
				$blocks[$owner][] = $l;
			} else {
				$orphans[] = $l;
			}
		}

		$out = array();
		foreach ($tabIds as $tid) {
			$block = $blocks[$tid];
			// marqueur d'onglet en tete
			$marker = null;
			$rest = array();
			foreach ($block as $l) {
				if ($marker === null && self::isTab($l) && (int) $l->id === $tid) {
					$marker = $l;
				} else {
					$rest[] = $l;
				}
			}
			if ($marker !== null) {
				$out[] = $marker;
			}
			foreach ($rest as $l) {
				$out[] = $l;
			}
		}
		foreach ($orphans as $l) {
			$out[] = $l;
		}
		return $out;
	}

	/**
	 * Somme des total_ht des lignes non-marqueur situees apres le sous-titre a
	 * la position $pos, jusqu'au prochain marqueur.
	 *
	 * @param  array $lines
	 * @param  int   $pos
	 * @return float
	 */
	public static function pdfSubtotalForSubtitle(array $lines, $pos)
	{
		$sum = 0.0;
		$n = count($lines);
		for ($i = $pos + 1; $i < $n; $i++) {
			if (self::isMarker($lines[$i])) {
				break;
			}
			$sum += (float) (isset($lines[$i]->total_ht) ? $lines[$i]->total_ht : 0);
		}
		return $sum;
	}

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
			// style sobre : texte simple gras/italique/souligne, pas de bandeau plein.
			// $color sert ici de couleur de TEXTE sur fond blanc (page PDF) : une
			// couleur pastel trop claire y serait illisible -> on l'assombrit juste
			// assez pour rester lisible, sans perdre la teinte choisie.
			$textColor = self::darkenForContrastOnWhite($color);
			return '<div style="font-weight:bold;font-style:italic;border-bottom:0.5px solid '.$textColor.';color:'.$textColor.';">'
				.self::escape($label).'</div>';
		}
		// subtitle : bandeau plein, libelle seul (le sous-total est une ligne a part).
		// Texte noir ou blanc choisi selon le contraste le plus favorable sur $color.
		if ($plain) {
			return '> '.$label;
		}
		$onColor = self::readableTextColor($color);
		return '<div style="background-color:'.$color.';color:'.$onColor.';font-weight:bold;font-style:italic;padding:2px 4px;">'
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
			// teinte soutenue (couleur brute du marqueur) : se distingue du sous-total
			// de sous-titre. Texte noir ou blanc selon le contraste le plus favorable.
			$onColor = self::readableTextColor($color);
			return '<div style="background-color:'.$color.';color:'.$onColor.';font-weight:bold;font-style:italic;padding:2px 4px;">'
				.self::escape($text).'</div>';
		}
		// sous-titre : teinte plus claire (melangee a du blanc), texte dans une variante
		// de la couleur du marqueur assez sombre pour rester lisible sur ce fond clair.
		$tint = self::lighten($color, 0.55);
		$textColor = self::darkenForContrastOnWhite($color);
		return '<div style="background-color:'.$tint.';color:'.$textColor.';font-weight:bold;font-style:italic;padding:2px 4px;">'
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
	 * Assombrit une couleur hexa (vers le noir).
	 *
	 * @param  string $hex   #RRGGBB (suppose deja valide par l'appelant)
	 * @param  float  $ratio 0 = couleur d'origine, 1 = noir
	 * @return string #RRGGBB
	 */
	private static function darken($hex, $ratio)
	{
		$mix = function ($c) use ($ratio) {
			return (int) round($c * (1 - $ratio));
		};
		$r = $mix(hexdec(substr($hex, 1, 2)));
		$g = $mix(hexdec(substr($hex, 3, 2)));
		$b = $mix(hexdec(substr($hex, 5, 2)));
		return sprintf('#%02X%02X%02X', $r, $g, $b);
	}

	/**
	 * Luminance relative (WCAG) d'une couleur hexa, dans [0, 1].
	 *
	 * @param  string $hex #RRGGBB (suppose deja valide par l'appelant)
	 * @return float
	 */
	private static function relativeLuminance($hex)
	{
		$lin = function ($c) {
			$c = $c / 255;
			return ($c <= 0.03928) ? ($c / 12.92) : pow(($c + 0.055) / 1.055, 2.4);
		};
		$r = $lin(hexdec(substr($hex, 1, 2)));
		$g = $lin(hexdec(substr($hex, 3, 2)));
		$b = $lin(hexdec(substr($hex, 5, 2)));
		return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
	}

	/**
	 * Ratio de contraste WCAG entre deux couleurs hexa (>= 1, plus haut = plus contraste).
	 *
	 * @param  string $hex1 #RRGGBB
	 * @param  string $hex2 #RRGGBB
	 * @return float
	 */
	private static function contrastRatio($hex1, $hex2)
	{
		$l1 = self::relativeLuminance($hex1);
		$l2 = self::relativeLuminance($hex2);
		if ($l1 < $l2) {
			$tmp = $l1;
			$l1 = $l2;
			$l2 = $tmp;
		}
		return ($l1 + 0.05) / ($l2 + 0.05);
	}

	/**
	 * Choisit du texte noir ou blanc selon le contraste le plus favorable sur $hex
	 * utilise en fond. Toujours l'un des deux (jamais une teinte intermediaire) :
	 * usage prevu pour du texte sur un bandeau plein.
	 *
	 * @param  string $hex couleur de fond, #RRGGBB
	 * @return string '#000000' ou '#FFFFFF'
	 */
	public static function readableTextColor($hex)
	{
		if (!self::isValidHexColor($hex)) {
			$hex = self::DEFAULT_COLOR;
		}
		$onWhite = self::contrastRatio($hex, '#FFFFFF');
		$onBlack = self::contrastRatio($hex, '#000000');
		return ($onWhite >= $onBlack) ? '#FFFFFF' : '#000000';
	}

	/**
	 * Assombrit $hex juste assez pour rester lisible utilise comme couleur de TEXTE
	 * sur un fond blanc (page PDF) : une couleur pastel resterait sinon quasi
	 * invisible. Conserve la teinte choisie, ne change que sa clarte.
	 *
	 * @param  string $hex     couleur d'origine, #RRGGBB
	 * @param  float  $minimum ratio de contraste WCAG minimal vise contre blanc
	 * @return string #RRGGBB
	 */
	public static function darkenForContrastOnWhite($hex, $minimum = 4.5)
	{
		if (!self::isValidHexColor($hex)) {
			$hex = self::DEFAULT_COLOR;
		}
		$c = $hex;
		for ($i = 0; $i < 20 && self::contrastRatio($c, '#FFFFFF') < $minimum; $i++) {
			$c = self::darken($c, 0.12);
		}
		return $c;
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
		$row->dolitabSyntheticSubtotal = true; // ligne generee, jamais persistee ; a ignorer par toute passe de mise en forme ulterieure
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

	/** Echappe pour insertion dans le HTML inline TCPDF. */
	private static function escape($s)
	{
		return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
	}

	/** mb_strtoupper si dispo, sinon strtoupper. */
	private static function mbStrtoupper($s)
	{
		return function_exists('mb_strtoupper') ? mb_strtoupper($s, 'UTF-8') : strtoupper($s);
	}

	/**
	 * Arbre onglets / groupes / lignes.
	 *
	 * @param  array $lines
	 * @return array
	 */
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

			$g = array('subtitleLineid' => null, 'label' => null, 'lines' => array(), 'subtotalHT' => 0.0);
			for ($i = $bs + 1; $i < $be; $i++) {
				$l = $lines[$i];
				if (self::isSubtitle($l)) {
					$tab['groups'][] = $g;
					$g = array(
						'subtitleLineid' => (int) $l->id,
						'label' => self::label($l),
						'lines' => array(),
						'subtotalHT' => 0.0,
					);
				} else {
					$g['lines'][] = $l;
					$g['subtotalHT'] += (float) (isset($l->total_ht) ? $l->total_ht : 0);
				}
			}
			$tab['groups'][] = $g;

			$tree['tabs'][] = $tab;
		}
		return $tree;
	}

	/**
	 * Nouvelle map lineid => rang pour deplacer la ligne a $insertedPos a la fin
	 * du bloc du $targetTabIndex-ieme onglet (0-based).
	 *
	 * @param  array $lines
	 * @param  int   $insertedPos
	 * @param  int   $targetTabIndex
	 * @return array<int,int> vide si l'onglet cible n'existe pas
	 */
	public static function rangSequenceAfterInsert(array $lines, $insertedPos, $targetTabIndex)
	{
		$tabPos = self::tabPositions($lines);
		if (!isset($tabPos[$targetTabIndex])) {
			return array();
		}
		list(, $be) = self::blockRange($lines, $tabPos[$targetTabIndex]);

		$moved = $lines[$insertedPos];
		$rest = array();
		foreach ($lines as $i => $l) {
			if ($i !== $insertedPos) {
				$rest[] = $l;
			}
		}

		// Index d'insertion = fin du bloc, corrige si la ligne retiree etait avant.
		$insertAt = ($insertedPos < $be) ? $be - 1 : $be;
		array_splice($rest, $insertAt, 0, array($moved));

		$map = array();
		foreach ($rest as $k => $l) {
			$map[(int) $l->id] = $k + 1;
		}
		return $map;
	}

	/**
	 * Permute le bloc de l'onglet $tabIndex avec le bloc voisin.
	 *
	 * @param  array $lines
	 * @param  int   $tabIndex
	 * @param  int   $direction -1 (gauche) ou +1 (droite)
	 * @return array<int,int> vide si pas de voisin dans cette direction
	 */
	public static function rangSequenceAfterMoveTab(array $lines, $tabIndex, $direction)
	{
		$tabPos = self::tabPositions($lines);
		$other = $tabIndex + $direction;
		if (!isset($tabPos[$tabIndex]) || !isset($tabPos[$other])) {
			return array();
		}

		list($aS, $aE) = self::blockRange($lines, $tabPos[$tabIndex]);
		list($bS, $bE) = self::blockRange($lines, $tabPos[$other]);
		if ($aS > $bS) {
			list($aS, $aE, $bS, $bE) = array($bS, $bE, $aS, $aE);
		}

		$before = array_slice($lines, 0, $aS);
		$blockA = array_slice($lines, $aS, $aE - $aS);
		$between = array_slice($lines, $aE, $bS - $aE); // vide si blocs adjacents
		$blockB = array_slice($lines, $bS, $bE - $bS);
		$after = array_slice($lines, $bE);

		$reordered = array_merge($before, $blockB, $between, $blockA, $after);

		$map = array();
		foreach ($reordered as $k => $l) {
			$map[(int) $l->id] = $k + 1;
		}
		return $map;
	}
}
