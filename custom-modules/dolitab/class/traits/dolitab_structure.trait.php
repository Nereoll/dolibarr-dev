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
 *  \file       custom/dolitab/class/traits/dolitab_structure.trait.php
 *  \ingroup    dolitab
 *  \brief      Trait Dolitab : structure onglets/arbre/appartenance/reordonnancement.
 */
trait DolitabStructure
{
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

			$g = self::emptyGroup();
			for ($i = $bs + 1; $i < $be; $i++) {
				$l = $lines[$i];
				if (self::isSubtitle($l)) {
					$tab['groups'][] = $g;
					$g = self::emptyGroup($l);
				} elseif (self::dolitabType($l) === null) {
					// vraie ligne de contenu (produit/service) -- une ligne de
					// texte libre dolitab n'a pas de colonne Total HT/case a
					// cocher a l'ecran, elle ne doit jamais entrer dans
					// includedLines/excludedLines (ni dans le calcul du sous-total).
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
				if (empty($g['subtotalEnabled'])) {
					continue;
				}
				// Resolu ICI, comme dans pdfRowFillMap() : un sous-titre sans
				// couleur explicite utilise quand meme la couleur par defaut
				// pour teinter ses lignes membres.
				$color = self::isValidHexColor($g['color']) ? $g['color'] : self::DEFAULT_COLOR;
				$tint = self::lighten($color, 0.55);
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
