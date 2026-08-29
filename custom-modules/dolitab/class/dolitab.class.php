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
	const DEFAULT_COLOR = '#4F81BD';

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
	 * Description formatee d'un marqueur pour le PDF.
	 *
	 * @param  string $type      'tab' | 'subtitle'
	 * @param  string $label     libelle brut
	 * @param  float  $subtotal  sous-total (sous-titre uniquement) ; conditionne l'affichage du montant : a 0.0 le montant n'est pas rendu
	 * @param  string $color     couleur hexa #RRGGBB
	 * @param  string $amountFmt montant deja formate (chaine), '' si absent
	 * @param  bool   $plain     true -> texte brut au lieu de HTML
	 * @return string
	 */
	public static function pdfMarkerHtml($type, $label, $subtotal, $color, $amountFmt, $plain)
	{
		$label = trim((string) $label);
		if (!self::isValidHexColor($color)) {
			$color = self::DEFAULT_COLOR;
		}
		if ($type === self::TYPE_TAB) {
			$text = self::mbStrtoupper($label);
			if ($plain) {
				return '=====  '.$text.'  =====';
			}
			return '<div style="background-color:'.$color.';color:#FFFFFF;font-weight:bold;font-size:11px;padding:2px 4px;">'
				.self::escape($text).'</div>';
		}
		// subtitle
		$showAmount = ($amountFmt !== '' && $subtotal != 0.0);
		$suffix = $showAmount ? '   —   '.$amountFmt : '';
		if ($plain) {
			return '> '.$label.$suffix;
		}
		return '<div style="color:'.$color.';font-weight:bold;font-style:italic;border-bottom:0.5px solid '.$color.';">'
			.self::escape($label).($showAmount ? ' &nbsp;—&nbsp; '.self::escape($amountFmt) : '').'</div>';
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
