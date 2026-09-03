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
 *  \file       custom/dolitab/class/traits/actions_dolitab_pdf.trait.php
 *  \ingroup    dolitab
 *  \brief      Trait ActionsDolitab : hooks de generation PDF.
 */
trait ActionsDolitabPdf
{
	/** @var array<int,array> lignes d'origine par rowid de propale, restaurees apres generation PDF */
	private static $dolitabSavedLinesByPropal = array();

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
	 * @param  array     $lines        Sortie de pdfLineOrder() (avant toute mutation/insertion)
	 * @param  Translate $outputlangs
	 * @return array<int,string>       lineid du sous-titre => montant formate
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

	/**
	 * Hook afterPDFCreation : restaure $object->lines d'origine apres la generation.
	 * Les modeles PDF passent l'instance du modele (pas la propale) en 3e argument ;
	 * la propale est dans $parameters['object']. L'etat est conserve dans une map
	 * statique par rowid pour survivre a une eventuelle recreation de ce hook.
	 *
	 * @param  array        $parameters
	 * @param  object       $object       instance du modele PDF (ignoree si non-propale)
	 * @param  string       $action
	 * @param  HookManager  $hookmanager
	 * @return int                        toujours 0
	 */
	public function afterPDFCreation($parameters, &$object, &$action, $hookmanager)
	{
		$propal = null;
		if (isset($parameters['object']) && is_object($parameters['object'])
			&& isset($parameters['object']->element) && $parameters['object']->element === 'propal') {
			$propal = $parameters['object'];
		} elseif (is_object($object) && isset($object->element) && $object->element === 'propal') {
			$propal = $object;
		}
		if ($propal === null) {
			return 0;
		}
		$pid = (int) $propal->id;
		if (isset(self::$dolitabSavedLinesByPropal[$pid])) {
			$propal->lines = self::$dolitabSavedLinesByPropal[$pid];
			unset(self::$dolitabSavedLinesByPropal[$pid]);
		}
		return 0;
	}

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

	/**
	 * Hooks pdf_getlineqty / pdf_getlinevatrate / pdf_getlineupexcltax /
	 * pdf_getlineupwithtax / pdf_getlinetotalexcltax / pdf_getlinetotalwithtax
	 * (contexte pdfgeneration) : le modele tiers ne verifie jamais product_type
	 * dans le rendu de ces colonnes (style legacy : pas de suppression par ligne
	 * basee sur le type, seul un flag global masque TOUTES les colonnes pour
	 * TOUTES les lignes). Ces hooks sont le seul point d'extension par ligne
	 * disponible sans forker le modele. Renvoient une chaine vide pour les
	 * lignes-marqueurs et lignes de texte dolitab (product_type=9) ; laissent le
	 * rendu standard pour la colonne Total HT/TTC des lignes de sous-total
	 * synthetiques (elles portent un vrai montant a afficher).
	 *
	 * @param  array        $parameters  contient 'i' (index de la ligne dans object->lines)
	 * @param  CommonObject $object      la propale (object->lines[i] est la ligne visee)
	 * @param  string       $action
	 * @param  HookManager  $hookmanager
	 * @return int                      1 si la colonne est videe, 0 sinon (rendu standard)
	 */
	public function pdf_getlineqty($parameters, &$object, &$action, $hookmanager)
	{
		return $this->blankDolitabColumn($parameters, $object, $hookmanager, false);
	}

	/** @see self::pdf_getlineqty() */
	public function pdf_getlinevatrate($parameters, &$object, &$action, $hookmanager)
	{
		return $this->blankDolitabColumn($parameters, $object, $hookmanager, false);
	}

	/** @see self::pdf_getlineqty() */
	public function pdf_getlineupexcltax($parameters, &$object, &$action, $hookmanager)
	{
		return $this->blankDolitabColumn($parameters, $object, $hookmanager, false);
	}

	/** @see self::pdf_getlineqty() */
	public function pdf_getlineupwithtax($parameters, &$object, &$action, $hookmanager)
	{
		return $this->blankDolitabColumn($parameters, $object, $hookmanager, false);
	}

	/** @see self::pdf_getlineqty() */
	public function pdf_getlinetotalexcltax($parameters, &$object, &$action, $hookmanager)
	{
		return $this->blankDolitabColumn($parameters, $object, $hookmanager, true);
	}

	/** @see self::pdf_getlineqty() */
	public function pdf_getlinetotalwithtax($parameters, &$object, &$action, $hookmanager)
	{
		return $this->blankDolitabColumn($parameters, $object, $hookmanager, true);
	}

	/**
	 * @param  array        $parameters    contient 'i'
	 * @param  CommonObject $object
	 * @param  HookManager  $hookmanager
	 * @param  bool         $isTotalColumn true pour Total HT/TTC : laisse le rendu standard
	 *                                     sur les lignes de sous-total synthetiques
	 * @return int
	 */
	private function blankDolitabColumn($parameters, &$object, $hookmanager, $isTotalColumn)
	{
		$i = isset($parameters['i']) ? (int) $parameters['i'] : -1;
		if ($i < 0 || empty($object->lines[$i])) {
			return 0;
		}
		$line = $object->lines[$i];
		if ((int) (isset($line->product_type) ? $line->product_type : 0) !== 9) {
			return 0; // pas une ligne pleine largeur dolitab : rendu standard
		}
		if (Dolitab::dolitabType($line) === null && empty($line->dolitabSyntheticSubtotal)) {
			return 0; // ligne "titre" product_type=9 non geree par dolitab : rendu standard
		}
		if ($isTotalColumn && !empty($line->dolitabSyntheticSubtotal)) {
			return 0; // ligne de sous-total : le vrai montant doit s'afficher
		}
		$hookmanager->resPrint = '';
		return 1;
	}
}
