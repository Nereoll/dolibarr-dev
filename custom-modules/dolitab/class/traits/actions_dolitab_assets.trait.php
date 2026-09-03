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
 *  \file       custom/dolitab/class/traits/actions_dolitab_assets.trait.php
 *  \ingroup    dolitab
 *  \brief      Trait ActionsDolitab : injection CSS/JS (hook addHtmlHeader).
 */
trait ActionsDolitabAssets
{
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
		if (strpos($context, 'propalcard') === false && strpos($context, 'ordercard') === false) {
			return 0;
		}

		$langs->load('dolitab@dolitab');

		// Id du devis/commande : globale $object si disponible, sinon parametre d'URL.
		$propalId = 0;
		$currentElement = 'propal';
		if (!empty($GLOBALS['object']) && is_object($GLOBALS['object']) && $this->isSupportedElement($GLOBALS['object'])) {
			$propalId = (int) $GLOBALS['object']->id;
			$currentElement = $GLOBALS['object']->element;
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
		if (!empty($GLOBALS['object']) && is_object($GLOBALS['object']) && $this->isSupportedElement($GLOBALS['object'])
			&& !empty($GLOBALS['object']->lines) && is_array($GLOBALS['object']->lines)) {
			$lines = $GLOBALS['object']->lines;
			$tabs = Dolitab::tabList($lines);
			$membership = Dolitab::resolveMembership($lines);
			$subtotalMembers = Dolitab::screenSubtotalMembers($lines);
		}

		$cfg = array(
			'propalId' => $propalId,
			'element' => $currentElement,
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
}
