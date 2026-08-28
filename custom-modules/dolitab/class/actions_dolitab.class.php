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

		$filo = 0;
		if ($propalId && !empty($GLOBALS['object']->array_options['options_dolitab_filo'])) {
			$filo = 1;
		} elseif (!$propalId) {
			$filo = getDolGlobalInt('DOLITAB_FILO_DEFAULT');
		}

		$palette = array_values(array_filter(array_map('trim', explode(',', getDolGlobalString('DOLITAB_PALETTE')))));

		$cfg = array(
			'propalId' => $propalId,
			'filo' => $filo,
			'palette' => $palette,
			'defaultColor' => getDolGlobalString('DOLITAB_DEFAULT_COLOR', '#4F81BD'),
			'i18n' => array(
				'infos' => $langs->transnoentitiesnoconv('DolitabTabInfos'),
				'filo' => $langs->transnoentitiesnoconv('DolitabFilo'),
				'newtab' => $langs->transnoentitiesnoconv('DolitabNewTabName'),
				'newtabprompt' => $langs->transnoentitiesnoconv('DolitabNewTabPrompt'),
				'renameprompt' => $langs->transnoentitiesnoconv('DolitabRenamePrompt'),
			),
		);

		$base = dol_buildpath('/dolitab', 1);
		$v = '1.0.0';
		$out = "\n<!-- dolitab -->\n";
		$out .= '<link rel="stylesheet" type="text/css" href="'.$base.'/css/dolitab.css?v='.$v.'">'."\n";
		$out .= '<script>window.DOLITAB_CONFIG='.json_encode($cfg).';</script>'."\n";
		$out .= '<script src="'.$base.'/js/dolitab.js?v='.$v.'"></script>'."\n";

		$this->resprints = $out;
		return 0;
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
		global $langs, $user;

		if (empty($object) || empty($object->element) || $object->element !== 'propal') {
			return 0;
		}

		$line = isset($parameters['line']) ? $parameters['line'] : null;
		if (!is_object($line)) {
			return 0;
		}

		$dolitabType = Dolitab::markerType($line);
		if ($dolitabType === null) {
			return 0;
		}

		$langs->load('dolitab@dolitab');

		$lines = isset($object->lines) && is_array($object->lines) ? $object->lines : array();

		// Position de cette ligne dans le tableau.
		$pos = -1;
		foreach ($lines as $k => $l) {
			if ((int) $l->id === (int) $line->id) {
				$pos = $k;
				break;
			}
		}

		$dolitabColor = Dolitab::lineColor($line);
		$dolitabPageBreak = (bool) Dolitab::opt($line, 'dolitab_page_break');

		// Sous-total du groupe pour un sous-titre : lignes jusqu'au prochain marqueur.
		$dolitabSubtotalHT = 0.0;
		if ($dolitabType === Dolitab::TYPE_SUBTITLE && $pos >= 0) {
			$end = count($lines);
			for ($i = $pos + 1; $i < count($lines); $i++) {
				if (Dolitab::isMarker($lines[$i])) {
					$end = $i;
					break;
				}
			}
			$dolitabSubtotalHT = Dolitab::subtotalHT($lines, $pos + 1, $end);
		}

		$dolitabEditable = (isset($object->statut) && $object->statut == 0) && $user->hasRight('propal', 'creer');

		// Important : le template ecrit directement dans le flux de sortie.
		// L'appelant printObjectLines() n'imprime PAS $hookmanager->resPrint apres
		// un hook printObjectLine non vide (il saute juste le rendu par defaut).
		// C'est aussi la maniere dont procede le module soustotal.
		include dol_buildpath('/dolitab/core/tpl/dolitab_marker.tpl.php');

		return 1;
	}
}
