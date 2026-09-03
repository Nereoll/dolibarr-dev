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
 *  \file       custom/dolitab/core/modules/modDolitab.class.php
 *  \ingroup    dolitab
 *  \brief      Descripteur et activation du module dolitab (onglets de devis)
 */
include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

// The class name must start with a lowercase "mod" for Dolibarr to load it.
// @codingStandardsIgnoreStart
/**
 *  Description et activation du module dolitab
 */
class modDolitab extends DolibarrModules
{
	// @codingStandardsIgnoreEnd
	/**
	 * Constructeur. Definit les noms, constantes, repertoires, permissions.
	 *
	 * @param DoliDB $db Handler de base de donnees
	 */
	public function __construct($db)
	{
		global $conf, $langs;

		$this->db = $db;

		// Id du module (doit etre unique).
		// TODO Reserver un id sur https://wiki.dolibarr.org/index.php/List_of_modules_id
		$this->numero = 500110;
		$this->rights_class = 'dolitab';

		// Famille : 'crm','financial','hr','projects','products','ecm','technic','interface','other'
		$this->family = "crm";
		$this->module_position = 500;

		$this->name = preg_replace('/^mod/i', '', get_class($this));
		$this->description = "Onglets de devis";
		$this->descriptionlong = "Remplace les titres de devis par des onglets filtrants colores, avec un onglet Infos et un affichage inverse.";

		$this->editor_name = '';
		$this->editor_url = '';

		$this->version = '1.3.6';
		$this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);
		$this->picto = 'dolitab@dolitab';

		// Parties du module (triggers, hooks, css, js, ...)
		$this->module_parts = array(
			'triggers' => 0,
			'login' => 0,
			'substitutions' => 0,
			'menus' => 0,
			'theme' => 0,
			'tpl' => 0,
			'barcode' => 0,
			'models' => 0,
			'css' => array(),
			'js' => array(),
			// Contextes de hook geres par le module (chargement JS/CSS via addHtmlHeader dans ce contexte)
			'hooks' => array('propalcard', 'ordercard', 'pdfgeneration'),
		);

		// Repertoires de donnees a creer a l'activation
		$this->dirs = array();

		// Pages de configuration
		$this->config_page_url = array("setup.php@dolitab");

		// Dependances
		$this->hidden = false;
		$this->depends = array('modPropale');
		$this->requiredby = array();
		$this->conflictwith = array();
		$this->phpmin = array(7, 4);
		$this->need_dolibarr_version = array(18, 0);
		$this->langfiles = array("dolitab@dolitab");

		// Constantes de configuration
		// array(nom, type, valeur, note, visible, entite, deleteonunload)
		$this->const = array(
			array('DOLITAB_PALETTE', 'chaine', '#F4B8B8,#F7CBA4,#F5E1A4,#C8E6A0,#A8D8B9,#A8DADC,#A9C9E3,#B8B8E8,#D9B8E8,#E8B8D4', 'Palette de couleurs proposees pour les onglets (pastel, contraste texte noir verifie)', 0, 'current', 1),
			array('DOLITAB_DEFAULT_COLOR', 'chaine', '#A9C9E3', 'Couleur par defaut d un onglet', 0, 'current', 1),
			array('DOLITAB_FILO_DEFAULT', 'chaine', '0', 'Inversion FILO activee par defaut sur un nouveau devis', 0, 'current', 1),
			array('DOLITAB_PAGEBREAK_DEFAULT', 'chaine', '1', 'Saut de page PDF par defaut pour un nouvel onglet', 0, 'current', 1),
			array('DOLITAB_PDF_ENABLED', 'chaine', '1', 'Applique la mise en forme dolitab au PDF genere', 0, 'current', 1),
			array('DOLITAB_PDF_PLAIN', 'chaine', '0', 'Marqueurs PDF en texte brut au lieu de bandeaux HTML colores', 0, 'current', 1),
			array('DOLITAB_PDF_HIDE_VAT_COLUMN', 'chaine', '0', 'Masque la colonne TVA dans le PDF (integration InfraSPack, site-wide)', 0, 'current', 1),
		);

		$this->tabs = array();
		$this->dictionaries = array();
		$this->boxes = array();
		$this->cronjobs = array();

		// Permissions
		$this->rights = array();
		$r = 0;
		$this->rights[$r][0] = 5001101;
		$this->rights[$r][1] = 'Gerer les onglets et sous-titres de devis';
		$this->rights[$r][2] = 'w';
		$this->rights[$r][3] = 0;
		$this->rights[$r][4] = 'creer';
		$this->rights[$r][5] = '';

		// Menus
		$this->menu = array();
	}

	/**
	 * Fonction appelee a l'activation du module.
	 * Cree les extrafields dolitab_* utilises pour marquer les lignes.
	 *
	 * @param  string $options Options d'activation ('', 'noboxes')
	 * @return int             1 si OK, 0 si KO
	 */
	public function init($options = '')
	{
		$sql = array();

		$this->_load_tables('/dolitab/sql/'); // no-op tant que sql/ est vide

		include_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
		$extrafields = new ExtraFields($this->db);

		// addExtraField($attrname, $label, $type, $pos, $size, $elementtype, $unique, $required,
		//               $default_value, $param, $alwayseditable, $perms, $list)
		// $list = 0 : le champ n'apparait jamais dans les colonnes de listes.
		$extrafields->addExtraField('dolitab_type', 'Dolitab - type de marqueur', 'varchar', 100, 10, 'propaldet', 0, 0, '', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_color', 'Dolitab - couleur onglet', 'varchar', 101, 7, 'propaldet', 0, 0, '', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_collapsed', 'Dolitab - replie', 'boolean', 102, 1, 'propaldet', 0, 0, '', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_page_break', 'Dolitab - saut de page PDF', 'boolean', 103, 1, 'propaldet', 0, 0, '1', '', 1, '', 0);
		// Appartenance explicite d'une ligne a un onglet (rowid de la ligne-marqueur 'tab').
		$extrafields->addExtraField('dolitab_fk_tab', 'Dolitab - onglet de rattachement', 'int', 104, 11, 'propaldet', 0, 0, '', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_pdf_subtotal', 'Dolitab - afficher le sous-total PDF', 'boolean', 105, 1, 'propaldet', 0, 0, '1', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_subtotal_exclude', 'Dolitab - exclure du sous-total', 'boolean', 106, 1, 'propaldet', 0, 0, '0', '', 1, '', 0);

		// Memes extrafields sur commandedet -- actif uniquement si le module
		// Commande est lui-meme deja actif chez le client (depends volontairement
		// inchange, voir le spec de ce chantier : ne jamais forcer l'activation
		// d'un module metier comme effet de bord de dolitab).
		$extrafields->addExtraField('dolitab_type', 'Dolitab - type de marqueur', 'varchar', 100, 10, 'commandedet', 0, 0, '', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_color', 'Dolitab - couleur onglet', 'varchar', 101, 7, 'commandedet', 0, 0, '', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_collapsed', 'Dolitab - replie', 'boolean', 102, 1, 'commandedet', 0, 0, '', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_page_break', 'Dolitab - saut de page PDF', 'boolean', 103, 1, 'commandedet', 0, 0, '1', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_fk_tab', 'Dolitab - onglet de rattachement', 'int', 104, 11, 'commandedet', 0, 0, '', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_pdf_subtotal', 'Dolitab - afficher le sous-total PDF', 'boolean', 105, 1, 'commandedet', 0, 0, '1', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_subtotal_exclude', 'Dolitab - exclure du sous-total', 'boolean', 106, 1, 'commandedet', 0, 0, '0', '', 1, '', 0);
		// Pas d'extrafield dolitab_filo : c'est un reglage d'affichage pur, utile
		// uniquement au redacteur pendant la saisie, sans aucun impact sur le devis
		// lui-meme (PDF ou donnees) -> stocke en localStorage cote client (js/dolitab.js),
		// jamais en base. Evite qu'il fuite dans les rendus qui listent les extrafields
		// (ex. notes PDF InfraSPack), comme c'etait le cas avant la 1.2.1.
		// Migration : supprime l'extrafield dolitab_filo cree par les versions < 1.2.1
		// sur les installs deja actives (idempotent, sans effet si deja absent).
		$extrafields->delete('dolitab_filo', 'propal');

		return $this->_init($sql, $options);
	}

	/**
	 * Fonction appelee a la desactivation du module.
	 * Supprime les extrafields dolitab_*.
	 *
	 * @param  string $options Options ('', 'noboxes')
	 * @return int             1 si OK, 0 si KO
	 */
	public function remove($options = '')
	{
		$sql = array();
		return $this->_remove($sql, $options);
	}
}
