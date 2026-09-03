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
 *  \file       custom/dolitab/class/traits/dolitab_pdf.trait.php
 *  \ingroup    dolitab
 *  \brief      Trait Dolitab : construction du HTML/formatage utilise pour le PDF.
 */
trait DolitabPdf
{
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
	 * Le sous-total d'onglet reste une ligne synthetique separee (voir
	 * pdfInsertTabSubtotalRows()) ; le sous-total de sous-titre, lui, s'affiche
	 * inline via $amountFmt (v2c).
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

	/**
	 * Insere une ligne de sous-total synthetique (non persistee) en fin de
	 * chaque bloc d'onglet dont dolitab_pdf_subtotal est actif, agregeant TOUT
	 * le contenu du bloc (sous-titres et lignes exclues du sous-total de
	 * sous-titre compris -- l'exclusion par ligne ne s'applique qu'au niveau
	 * sous-titre, voir Dolitab::subtotalExcluded()). Le niveau sous-titre n'a
	 * plus de ligne synthetique depuis la v2c : voir pdfMarkerHtml().
	 *
	 * IMPORTANT (ordre d'appel) :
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
		// Resolu ICI (pas seulement dans pdfTabSubtotalRowHtml()) : un marqueur
		// sans couleur explicite (cas courant, couleur par defaut du site jamais
		// changee) doit quand meme recevoir un fill -- sinon le rectangle natif
		// pleine largeur ne se dessine jamais alors que le bandeau HTML, lui,
		// s'affiche bien (avec cette meme couleur par defaut).
		$color = self::lineColor($marker);
		if (!self::isValidHexColor($color)) {
			$color = self::DEFAULT_COLOR;
		}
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
		// Pose directe : id partage avec le marqueur d'onglet, jamais retrouve
		// par id apres coup (cf. avertissement d'ordre ci-dessus).
		$row->dolitabPdfFillColor = $color;
		$desc = self::pdfTabSubtotalRowHtml(self::label($marker), $color, $plain);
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
				if ($g['subtitleLineid'] === null) {
					continue;
				}
				// Resolu ICI, pas seulement dans pdfMarkerHtml() : un sous-titre
				// sans couleur explicite (couleur par defaut du site jamais
				// changee) doit quand meme recevoir un fill, sinon son bandeau
				// garde son fond HTML etroit (v2b) sans jamais passer plein largeur.
				$color = self::isValidHexColor($g['color']) ? $g['color'] : self::DEFAULT_COLOR;
				$fill[$g['subtitleLineid']] = $color;
				if (empty($g['subtotalEnabled'])) {
					continue;
				}
				$tint = self::lighten($color, 0.55);
				foreach ($g['includedLines'] as $l) {
					$fill[(int) $l->id] = $tint;
				}
			}
		}
		return $fill;
	}
}
