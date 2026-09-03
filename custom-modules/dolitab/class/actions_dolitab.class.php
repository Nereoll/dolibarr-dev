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
}
