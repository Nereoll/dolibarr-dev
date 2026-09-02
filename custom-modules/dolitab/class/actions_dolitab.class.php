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
 *  \file       custom/dolitab/class/actions_dolitab.class.php
 *  \ingroup    dolitab
 *  \brief      Hooks du module dolitab (contexte propalcard).
 */
dol_include_once('/dolitab/class/dolitab.class.php');

/**
 *  Classe de hooks du module dolitab.
 */
class ActionsDolitab
{
	/** @var DoliDB */
	public $db;

	/** @var string Contenu HTML renvoye au moteur de hooks */
	public $resprints = '';

	/** @var int */
	public $results;

	/** @var string */
	public $error = '';

	/** @var string[] */
	public $errors = array();

	/** @var array<int,array> lignes d'origine par rowid de propale, restaurees apres generation PDF */
	private static $dolitabSavedLinesByPropal = array();

	/**
	 * @var array{type:string,lineid:int}|null Sous-titre/texte cree par doActions()
	 * durant CETTE requete, relaye a addHtmlHeader() (meme instance, meme requete,
	 * contexte hook 'propalcard') pour que le JS restaure scroll/focus dessus.
	 * Reste null sur toute requete qui ne vient pas de creer un tel marqueur.
	 */
	private $justCreatedMarker = null;

	/**
	 * @param DoliDB $db Handler de base
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Hook addHtmlHeader : injecte le CSS et le JS du module, uniquement sur la
	 * fiche devis. Ce hook est declenche depuis main.inc.php (top_htmlhead) sans
	 * $object en parametre -> on recupere la propale via la globale / GETPOST.
	 *
	 * @param  array       $parameters  Contexte du hook (contient 'context')
	 * @param  CommonObject $object     Peut etre vide ici
	 * @param  string      $action
	 * @param  HookManager $hookmanager
	 * @return int                      0 (hook de type "output", on n'empeche rien)
	 */
	public function addHtmlHeader($parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $conf;

		$context = isset($parameters['context']) ? $parameters['context'] : '';
		if (strpos($context, 'propalcard') === false) {
			return 0;
		}

		$langs->load('dolitab@dolitab');

		// Id de la propale : globale $object si disponible, sinon parametre d'URL.
		$propalId = 0;
		if (!empty($GLOBALS['object']) && is_object($GLOBALS['object'])
			&& isset($GLOBALS['object']->element) && $GLOBALS['object']->element === 'propal') {
			$propalId = (int) $GLOBALS['object']->id;
		}
		if (!$propalId) {
			$propalId = GETPOSTINT('id');
		}

		// FILO : reglage d'affichage pur cote redacteur, sans aucun effet sur le devis
		// ou son PDF -> pas d'extrafield, pas de valeur par-devis stockee en base.
		// Seul le defaut site-wide vient du serveur ; la valeur effective par devis
		// est lue/ecrite en localStorage par js/dolitab.js (cf. DOLITAB_FILO_DEFAULT).
		$filo = getDolGlobalInt('DOLITAB_FILO_DEFAULT');

		$palette = array_values(array_filter(array_map('trim', explode(',', getDolGlobalString('DOLITAB_PALETTE')))));

		// Onglets + appartenance de chaque ligne, calcules server-side.
		$tabs = array();
		$membership = array();
		$subtotalMembers = array();
		if (!empty($GLOBALS['object']) && is_object($GLOBALS['object'])
			&& isset($GLOBALS['object']->element) && $GLOBALS['object']->element === 'propal'
			&& !empty($GLOBALS['object']->lines) && is_array($GLOBALS['object']->lines)) {
			$lines = $GLOBALS['object']->lines;
			$tabs = Dolitab::tabList($lines);
			$membership = Dolitab::resolveMembership($lines);
			$subtotalMembers = Dolitab::screenSubtotalMembers($lines);
		}

		$cfg = array(
			'propalId' => $propalId,
			'filo' => $filo,
			'palette' => $palette,
			'defaultColor' => getDolGlobalString('DOLITAB_DEFAULT_COLOR', '#A9C9E3'),
			'tabs' => $tabs,
			'membership' => (object) $membership, // objet JSON {lineId: tabId}
			'subtotalMembers' => (object) $subtotalMembers, // objet JSON {lineId: {included, color}}
			'justCreated' => $this->justCreatedMarker, // {type, lineid} si un sous-titre/texte vient d'etre cree, sinon null
			// Meme logique que Dolibarr pour ses propres lignes produit
			// (core/tpl/objectline_edit.tpl.php) : la barre reduite pour les
			// descriptions courtes, la barre complete si ce reglage global est
			// active. CKEDITOR (script + config des barres nommees) est deja
			// charge sur la page des que le module fckeditor est actif, quel
			// que soit ce reglage -- js/dolitab.js verifie donc aussi
			// `typeof CKEDITOR !== 'undefined'` avant de l'utiliser.
			'wysiwyg' => array(
				'enable' => getDolGlobalInt('FCKEDITOR_ENABLE_DETAILS'),
				'toolbar' => getDolGlobalString('FCKEDITOR_ENABLE_DETAILS_FULL') ? 'dolibarr_notes' : 'dolibarr_details',
			),
			'i18n' => array(
				'infos' => $langs->transnoentitiesnoconv('DolitabTabInfos'),
				'filo' => $langs->transnoentitiesnoconv('DolitabFilo'),
				'tab' => $langs->transnoentitiesnoconv('DolitabTab'),
				'subtitle' => $langs->transnoentitiesnoconv('DolitabSubtitleWord'),
				'text' => $langs->transnoentitiesnoconv('DolitabTextWord'),
				'subtotal' => $langs->transnoentitiesnoconv('DolitabSubtotal'),
				'showsubtotal' => $langs->transnoentitiesnoconv('DolitabShowSubtotal'),
				'hidesubtotal' => $langs->transnoentitiesnoconv('DolitabHideSubtotal'),
				'includeline' => $langs->transnoentitiesnoconv('DolitabIncludeInSubtotal'),
				'excludeline' => $langs->transnoentitiesnoconv('DolitabExcludeFromSubtotal'),
				'newtab' => $langs->transnoentitiesnoconv('DolitabNewTabName'),
				'newsubtitle' => $langs->transnoentitiesnoconv('DolitabNewSubtitleName'),
				'newtabprompt' => $langs->transnoentitiesnoconv('DolitabNewTabPrompt'),
				'newsubtitleprompt' => $langs->transnoentitiesnoconv('DolitabNewSubtitlePrompt'),
				'renameprompt' => $langs->transnoentitiesnoconv('DolitabRenamePrompt'),
				'customcolor' => $langs->transnoentitiesnoconv('DolitabCustomColor'),
				'nohint' => $langs->transnoentitiesnoconv('DolitabNoTabHint'),
				'rename' => $langs->transnoentitiesnoconv('DolitabRenameTab'),
				'color' => $langs->transnoentitiesnoconv('DolitabTabColor'),
				'pagebreak' => $langs->transnoentitiesnoconv('DolitabPageBreak'),
				'moveleft' => $langs->transnoentitiesnoconv('DolitabMoveTabLeft'),
				'moveright' => $langs->transnoentitiesnoconv('DolitabMoveTabRight'),
				'deletetab' => $langs->transnoentitiesnoconv('DolitabDeleteTab'),
				'save' => $langs->transnoentitiesnoconv('Save'),
				'cancel' => $langs->transnoentitiesnoconv('Cancel'),
			),
		);

		$base = dol_buildpath('/dolitab', 1);
		$v = '1.3.5';
		$out = "\n<!-- dolitab -->\n";
		$out .= '<link rel="stylesheet" type="text/css" href="'.$base.'/css/dolitab.css?v='.$v.'">'."\n";
		$out .= '<script>window.DOLITAB_CONFIG='.json_encode($cfg).';</script>'."\n";
		$out .= '<script src="'.$base.'/js/dolitab.js?v='.$v.'"></script>'."\n";

		$this->resprints = $out;
		return 0;
	}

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

	/**
	 * Hook printObjectLine : rendu personnalise des lignes-marqueurs (onglet / sous-titre).
	 *
	 * @param  array        $parameters  Contexte du hook (contient 'line')
	 * @param  CommonObject $object      Objet courant (propal attendu)
	 * @param  string       $action      Action courante (par reference)
	 * @param  HookManager  $hookmanager Gestionnaire de hooks
	 * @return int                       0 = non gere, 1 = gere (HTML dans $this->resprints)
	 */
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
		$dolitabCollapsed = Dolitab::isCollapsed($line);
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

	/**
	 * Hook doActions : traite les actions de creation / edition des marqueurs.
	 *
	 * @param  array        $parameters
	 * @param  CommonObject $object
	 * @param  string       $action
	 * @param  HookManager  $hookmanager
	 * @return int
	 */
	public function doActions($parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $user;

		if (empty($object) || empty($object->element) || $object->element !== 'propal') {
			return 0;
		}

		$handled = array('dolitab_addtab', 'dolitab_addsubtitle', 'dolitab_addtext', 'dolitab_renamemarker', 'dolitab_edittext', 'dolitab_setpagebreak', 'dolitab_setcolor', 'dolitab_setsubtotal', 'dolitab_setlineexclude', 'dolitab_setcollapsed', 'dolitab_movetab', 'dolitab_delete', 'dolitab_delmarker');
		if (!in_array($action, $handled, true)) {
			return 0;
		}

		$langs->load('dolitab@dolitab');

		if (!$user->hasRight('propal', 'creer') || (isset($object->statut) && $object->statut != 0)) {
			setEventMessages($langs->trans('NotEnoughPermissions'), null, 'errors');
			$action = '';
			return 0;
		}

		if ($action === 'dolitab_addtab' || $action === 'dolitab_addsubtitle') {
			$isTab = ($action === 'dolitab_addtab');
			$label = GETPOST('dolitab_label', 'alphanohtml');
			if ($label === '') {
				$label = $langs->trans($isTab ? 'DolitabNewTabName' : 'DolitabNewSubtitleName');
			}

			// Premier onglet ? (avant creation)
			$this->reloadLines($object);
			$isFirstTab = $isTab && count(Dolitab::tabList(isset($object->lines) ? $object->lines : array())) === 0;

			// Sous-titre : rattache a l'onglet actif via l'extrafield dolitab_fk_tab.
			$fkTab = $isTab ? 0 : GETPOSTINT('dolitab_target_tab');

			$newid = $this->createMarker($object, $isTab ? Dolitab::TYPE_TAB : Dolitab::TYPE_SUBTITLE, $label, $fkTab);
			if ($newid <= 0) {
				setEventMessages($this->error ?: $langs->trans('Error'), $this->errors, 'errors');
				$action = '';
				return 0;
			}

			// Le 1er onglet absorbe toutes les lignes existantes sans rattachement.
			if ($isFirstTab) {
				$this->assignOrphanLinesToTab($object, $newid);
			}

			// Restauration scroll/focus cote JS (uniquement sous-titre, pas onglet :
			// la barre d'onglets est deja visible sans scroll en haut de page).
			if (!$isTab) {
				$this->justCreatedMarker = array('type' => 'subtitle', 'lineid' => $newid);
			}

			setEventMessages($langs->trans('RecordSaved'), null);
			$action = '';
			return 1;
		}

		if ($action === 'dolitab_addtext') {
			$fkTab = GETPOSTINT('dolitab_target_tab');
			$newid = $this->createMarker($object, Dolitab::TYPE_TEXT, $langs->trans('DolitabNewTextLine'), $fkTab);
			if ($newid <= 0) {
				setEventMessages($this->error ?: $langs->trans('Error'), $this->errors, 'errors');
				$action = '';
				return 0;
			}
			$this->justCreatedMarker = array('type' => 'text', 'lineid' => $newid);
			setEventMessages($langs->trans('RecordSaved'), null);
			$action = '';
			return 1;
		}

		if ($action === 'dolitab_renamemarker') {
			$lineid = GETPOSTINT('lineid');
			$label = GETPOST('dolitab_label', 'alphanohtml');
			$line = $this->findLine($object, $lineid);
			if ($line && Dolitab::isMarker($line)) {
				$this->db->query('UPDATE '.MAIN_DB_PREFIX."propaldet SET description='".$this->db->escape($label)."' WHERE rowid=".((int) $lineid));
				$this->reloadLines($object);
				setEventMessages($langs->trans('RecordSaved'), null);
			}
			$action = '';
			return 1;
		}

		if ($action === 'dolitab_setpagebreak') {
			$lineid = GETPOSTINT('lineid');
			$val = GETPOSTINT('value') ? 1 : 0;
			$line = $this->findLine($object, $lineid);
			if ($line && Dolitab::isTab($line)) {
				$this->setExtraField($lineid, 'dolitab_page_break', $val);
				$this->reloadLines($object);
			}
			$action = '';
			return 1;
		}

		if ($action === 'dolitab_setcollapsed') {
			// Appelee en tache de fond (fetch keepalive, cf. js/dolitab.js) : la
			// reponse HTML complete de cette requete n'est jamais lue cote client,
			// inutile de preparer un message ou de recharger les lignes.
			$lineid = GETPOSTINT('lineid');
			$val = GETPOSTINT('value') ? 1 : 0;
			$line = $this->findLine($object, $lineid);
			if ($line && Dolitab::dolitabType($line) === Dolitab::TYPE_SUBTITLE) {
				$this->setExtraField($lineid, 'dolitab_collapsed', $val);
			}
			$action = '';
			return 1;
		}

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

		if ($action === 'dolitab_setcolor') {
			$lineid = GETPOSTINT('lineid');
			$color = GETPOST('dolitab_color', 'alpha');
			if ($color !== '' && !Dolitab::isValidHexColor($color)) {
				setEventMessages($langs->trans('ErrorBadValue'), null, 'errors');
				$action = '';
				return 0;
			}
			$line = $this->findLine($object, $lineid);
			if ($line && Dolitab::isMarker($line)) {
				$this->setExtraField($lineid, 'dolitab_color', $color);
				$this->reloadLines($object);
				setEventMessages($langs->trans('RecordSaved'), null);
			}
			$action = '';
			return 1;
		}

		if ($action === 'dolitab_delmarker') {
			$lineid = GETPOSTINT('lineid');
			$line = $this->findLine($object, $lineid);
			if ($line && (Dolitab::isSubtitle($line) || Dolitab::isText($line))) {
				$this->deleteLine($object, $lineid);
				$this->reloadLines($object);
				setEventMessages($langs->trans('RecordSaved'), null);
			}
			$action = '';
			return 1;
		}

		if ($action === 'dolitab_edittext') {
			$lineid = GETPOSTINT('lineid');
			$html = GETPOST('dolitab_html', 'restricthtml');
			$line = $this->findLine($object, $lineid);
			if ($line && Dolitab::isText($line)) {
				$this->db->query('UPDATE '.MAIN_DB_PREFIX."propaldet SET description='".$this->db->escape($html)."' WHERE rowid=".((int) $lineid));
				$this->reloadLines($object);
				setEventMessages($langs->trans('RecordSaved'), null);
			}
			$action = '';
			return 1;
		}

		if ($action === 'dolitab_movetab') {
			$lineid = GETPOSTINT('lineid');
			$dir = GETPOSTINT('direction') < 0 ? -1 : 1;
			$this->reloadLines($object);
			$tabs = Dolitab::tabList(isset($object->lines) ? $object->lines : array());
			$idx = -1;
			foreach ($tabs as $i => $tb) {
				if ((int) $tb['lineid'] === $lineid) { $idx = $i; break; }
			}
			$other = $idx + $dir;
			if ($idx >= 0 && isset($tabs[$other])) {
				$otherId = (int) $tabs[$other]['lineid'];
				$rangA = $this->lineRang($lineid);
				$rangB = $this->lineRang($otherId);
				$this->db->query('UPDATE '.MAIN_DB_PREFIX.'propaldet SET rang='.((int) $rangB).' WHERE rowid='.$lineid);
				$this->db->query('UPDATE '.MAIN_DB_PREFIX.'propaldet SET rang='.((int) $rangA).' WHERE rowid='.$otherId);
				$this->reloadLines($object);
				setEventMessages($langs->trans('RecordSaved'), null);
			}
			$action = '';
			return 1;
		}

		if ($action === 'dolitab_delete' && GETPOST('confirm') === 'yes') {
			$lineid = GETPOSTINT('lineid');
			$mode = GETPOST('dolitab_delmode', 'alpha') === 'delete' ? 'delete' : 'move';
			$this->reloadLines($object);
			$lines = isset($object->lines) ? $object->lines : array();
			$tabline = $this->findLine($object, $lineid);
			if (!$tabline || !Dolitab::isTab($tabline)) {
				$action = '';
				return 1;
			}

			// Onglet de repli : le precedent, sinon le suivant.
			$tabs = Dolitab::tabList($lines);
			$fallback = 0;
			foreach ($tabs as $i => $tb) {
				if ((int) $tb['lineid'] === $lineid) {
					if ($i > 0) {
						$fallback = (int) $tabs[$i - 1]['lineid'];
					} elseif (isset($tabs[$i + 1])) {
						$fallback = (int) $tabs[$i + 1]['lineid'];
					}
					break;
				}
			}

			$membership = Dolitab::resolveMembership($lines);
			foreach ($lines as $l) {
				$id = (int) $l->id;
				if ($id === $lineid) {
					continue;
				}
				if ((int) (isset($membership[$id]) ? $membership[$id] : 0) !== $lineid) {
					continue;
				}
				if ($mode === 'delete') {
					$this->deleteLine($object, $id);
				} elseif ($fallback > 0) {
					$this->setExtraField($id, 'dolitab_fk_tab', $fallback);
				} else {
					// plus aucun onglet : on detache
					$this->setExtraField($id, 'dolitab_fk_tab', '');
				}
			}
			$this->deleteLine($object, $lineid);
			$this->reloadLines($object);
			setEventMessages($langs->trans('RecordSaved'), null);
			$action = '';
			return 1;
		}

		return 0;
	}

	/**
	 * Hook formConfirm : boite de confirmation de suppression d'onglet.
	 *
	 * @param  array        $parameters
	 * @param  CommonObject $object
	 * @param  string       $action
	 * @param  HookManager  $hookmanager
	 * @return int
	 */
	public function formConfirm($parameters, &$object, &$action, $hookmanager)
	{
		global $langs;

		if ($action !== 'dolitab_ask_delete') {
			return 0;
		}
		if (empty($object) || empty($object->element) || $object->element !== 'propal') {
			return 0;
		}

		$langs->load('dolitab@dolitab');
		require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
		$form = new Form($this->db);

		$lineid = GETPOSTINT('lineid');
		$formquestion = array(
			array(
				'type' => 'select',
				'name' => 'dolitab_delmode',
				'label' => $langs->trans('DolitabConfirmDeleteTab'),
				'values' => array(
					'move' => $langs->trans('DolitabDeleteTabMoveLines'),
					'delete' => $langs->trans('DolitabDeleteTabDeleteLines'),
				),
				'default' => 'move',
			),
			array('type' => 'hidden', 'name' => 'lineid', 'value' => $lineid),
		);

		$this->resprints = $form->formconfirm(
			$_SERVER['PHP_SELF'].'?id='.((int) $object->id),
			$langs->trans('DolitabDeleteTab'),
			$langs->trans('DolitabConfirmDeleteTab'),
			'dolitab_delete',
			$formquestion,
			'yes',
			1,
			250,
			500
		);
		return 1;
	}

	/* ------------------------------------------------------------------ *
	 * Helpers internes                                                    *
	 * ------------------------------------------------------------------ */

	/**
	 * Cree une ligne dolitab (onglet, sous-titre ou texte libre) : une ligne
	 * texte Dolibarr (prix 0) portant l'extrafield dolitab_type.
	 *
	 * @param  Propal $object
	 * @param  string $type   Dolitab::TYPE_TAB | TYPE_SUBTITLE | TYPE_TEXT
	 * @param  string $label
	 * @param  int    $fkTab  rowid de l'onglet de rattachement (0 pour un onglet)
	 * @return int            rowid de la ligne creee, ou <= 0 si echec
	 */
	private function createMarker(&$object, $type, $label, $fkTab = 0)
	{
		// Ligne texte : product_type 0, pas de produit, qty 1, prix 0 -> total 0.
		$res = $object->addline(
			$label,   // desc
			0,        // pu_ht
			1,        // qty
			0,        // txtva
			0, 0,     // localtax1, localtax2
			0,        // fk_product
			0,        // remise_percent
			'HT',     // price_base_type
			0,        // pu_ttc
			0,        // info_bits
			0,        // type (product_type)
			-1,       // rang (append)
			0,        // special_code
			0,        // fk_parent_line
			0, 0,     // fk_fournprice, pa_ht
			'',       // label
			'', ''    // date_start, date_end
		);

		if ($res <= 0) {
			$this->error = $object->error;
			$this->errors = $object->errors;
			return 0;
		}

		$lineid = (int) $res;

		// Ecriture des extrafields via l'API native de la ligne.
		require_once DOL_DOCUMENT_ROOT.'/comm/propal/class/propal.class.php';
		$pline = new PropaleLigne($this->db);
		if ($pline->fetch($lineid) > 0) {
			$pline->array_options['options_dolitab_type'] = $type;
			if ($type === Dolitab::TYPE_TAB) {
				$pline->array_options['options_dolitab_color'] = getDolGlobalString('DOLITAB_DEFAULT_COLOR', '#A9C9E3');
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
			$pline->insertExtraFields();
		}

		$this->reloadLines($object);
		return $lineid;
	}

	/**
	 * Recharge $object->lines apres modification directe en base.
	 *
	 * @param  Propal $object
	 * @return void
	 */
	private function reloadLines(&$object)
	{
		if (method_exists($object, 'fetch_lines')) {
			$object->fetch_lines();
		} elseif (method_exists($object, 'fetchLines')) {
			$object->fetchLines();
		}
	}

	/**
	 * @param  Propal $object
	 * @param  int    $lineid
	 * @return object|null
	 */
	private function findLine($object, $lineid)
	{
		if (empty($object->lines) || !is_array($object->lines)) {
			return null;
		}
		foreach ($object->lines as $l) {
			if ((int) $l->id === (int) $lineid) {
				return $l;
			}
		}
		return null;
	}

	/**
	 * Rattache a l'onglet $tabLineId toutes les lignes non-marqueur de la propale
	 * qui n'ont pas encore de dolitab_fk_tab.
	 *
	 * @param  Propal $object
	 * @param  int    $tabLineId
	 * @return void
	 */
	private function assignOrphanLinesToTab(&$object, $tabLineId)
	{
		$this->reloadLines($object);
		foreach ((isset($object->lines) ? $object->lines : array()) as $l) {
			if (Dolitab::isMarker($l)) {
				continue;
			}
			$cur = (int) Dolitab::opt($l, 'dolitab_fk_tab');
			if ($cur <= 0) {
				$this->setExtraField((int) $l->id, 'dolitab_fk_tab', (int) $tabLineId);
			}
		}
		$this->reloadLines($object);
	}

	/**
	 * @param  int $lineid
	 * @return int rang de la ligne (0 si introuvable)
	 */
	private function lineRang($lineid)
	{
		$r = $this->db->query('SELECT rang FROM '.MAIN_DB_PREFIX.'propaldet WHERE rowid='.((int) $lineid));
		$o = $r ? $this->db->fetch_object($r) : null;
		return $o ? (int) $o->rang : 0;
	}

	/**
	 * Supprime une ligne de propale (nom de methode variable selon version).
	 *
	 * @param  Propal $object
	 * @param  int    $lineid
	 * @return void
	 */
	private function deleteLine(&$object, $lineid)
	{
		global $user;
		if (method_exists($object, 'deleteLine')) {
			$object->deleteLine((int) $lineid);
		} elseif (method_exists($object, 'deleteline')) {
			$object->deleteline((int) $lineid, $user);
		} else {
			$this->db->query('DELETE FROM '.MAIN_DB_PREFIX.'propaldet WHERE rowid='.((int) $lineid));
			$this->db->query('DELETE FROM '.MAIN_DB_PREFIX.'propaldet_extrafields WHERE fk_object='.((int) $lineid));
		}
	}

	/**
	 * Met a jour un extrafield d'une ligne de propale via l'API native.
	 *
	 * @param  int    $lineid
	 * @param  string $key    Nom d'extrafield sans prefixe 'options_'
	 * @param  mixed  $value
	 * @return void
	 */
	private function setExtraField($lineid, $key, $value)
	{
		require_once DOL_DOCUMENT_ROOT.'/comm/propal/class/propal.class.php';
		$pline = new PropaleLigne($this->db);
		if ($pline->fetch((int) $lineid) > 0) {
			$pline->array_options['options_'.$key] = $value;
			$pline->insertExtraFields();
		}
	}
}
