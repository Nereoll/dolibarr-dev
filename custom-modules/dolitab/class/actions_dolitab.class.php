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
dol_include_once('/dolitab/class/traits/actions_dolitab_assets.trait.php');
dol_include_once('/dolitab/class/traits/actions_dolitab_pdf.trait.php');
dol_include_once('/dolitab/class/traits/actions_dolitab_render.trait.php');
dol_include_once('/dolitab/class/traits/actions_dolitab_actions.trait.php');
dol_include_once('/dolitab/class/traits/actions_dolitab_lineops.trait.php');

/**
 *  Classe de hooks du module dolitab.
 */
class ActionsDolitab
{
	use ActionsDolitabAssets, ActionsDolitabPdf, ActionsDolitabRender, ActionsDolitabActions, ActionsDolitabLineOps;

	/** Types d'objet supportes par dolitab. */
	const SUPPORTED_ELEMENTS = array('propal', 'commande');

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

	/** @param CommonObject $object @return bool */
	private function isSupportedElement($object)
	{
		return is_object($object) && isset($object->element)
			&& in_array($object->element, self::SUPPORTED_ELEMENTS, true);
	}

	/** @param CommonObject $object @return string module de droits Dolibarr ('propal'|'commande') */
	private function rightsModule($object)
	{
		return $object->element === 'commande' ? 'commande' : 'propal';
	}

	/** @param CommonObject $object @return string nom de table des lignes ('propaldet'|'commandedet') */
	private function lineTable($object)
	{
		return $object->element === 'commande' ? 'commandedet' : 'propaldet';
	}

	/**
	 * Instancie l'objet-ligne natif adapte au type de $object, pour lire/ecrire
	 * un extrafield sur une ligne EXISTANTE (setExtraField()) -- createMarker()
	 * n'utilise plus cette instanciation, voir ActionsDolitabLineOps.
	 *
	 * @param  CommonObject $object
	 * @return PropaleLigne|OrderLine
	 */
	private function lineObject($object)
	{
		if ($object->element === 'commande') {
			require_once DOL_DOCUMENT_ROOT.'/commande/class/orderline.class.php';
			return new OrderLine($this->db);
		}
		require_once DOL_DOCUMENT_ROOT.'/comm/propal/class/propal.class.php';
		return new PropaleLigne($this->db);
	}
}
