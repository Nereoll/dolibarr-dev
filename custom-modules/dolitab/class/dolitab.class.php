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

require_once __DIR__.'/traits/dolitab_core.trait.php';
require_once __DIR__.'/traits/dolitab_color.trait.php';
require_once __DIR__.'/traits/dolitab_structure.trait.php';
require_once __DIR__.'/traits/dolitab_pdf.trait.php';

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
	use DolitabCore, DolitabColor, DolitabStructure, DolitabPdf;

	const TYPE_TAB = 'tab';
	const TYPE_SUBTITLE = 'subtitle';
	const TYPE_TEXT = 'text';

	/** Couleur d'onglet par defaut (repli commun hook PDF / marqueur). */
	const DEFAULT_COLOR = '#A9C9E3';
}
