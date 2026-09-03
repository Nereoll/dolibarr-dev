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
 *  \file       custom/dolitab/class/traits/dolitab_core.trait.php
 *  \ingroup    dolitab
 *  \brief      Trait Dolitab : accesseurs de base sur une ligne/marqueur.
 */
trait DolitabCore
{
	/**
	 * Lit un extrafield d'une ligne (array_options['options_<name>']).
	 *
	 * @param  object $line Ligne facon PropalLine
	 * @param  string $name Nom de l'extrafield sans prefixe 'options_'
	 * @return mixed        Valeur ou null
	 */
	public static function opt($line, $name)
	{
		if (isset($line->array_options) && is_array($line->array_options)
			&& array_key_exists('options_'.$name, $line->array_options)) {
			return $line->array_options['options_'.$name];
		}
		return null;
	}

	/**
	 * @param  object $line
	 * @return string|null 'tab', 'subtitle' ou null
	 */
	/** @return string|null 'tab' | 'subtitle' | 'text' | null */
	public static function dolitabType($line)
	{
		$t = self::opt($line, 'dolitab_type');
		return in_array($t, array(self::TYPE_TAB, self::TYPE_SUBTITLE, self::TYPE_TEXT), true) ? $t : null;
	}

	/** @deprecated alias historique de dolitabType() */
	public static function markerType($line)
	{
		return self::dolitabType($line);
	}

	/** Marqueur structurel (onglet ou sous-titre) — pas une ligne de contenu. */
	public static function isMarker($line)
	{
		$t = self::dolitabType($line);
		return $t === self::TYPE_TAB || $t === self::TYPE_SUBTITLE;
	}

	/** @param object $line @return bool */
	public static function isText($line)
	{
		return self::dolitabType($line) === self::TYPE_TEXT;
	}

	/** @param object $line @return bool */
	public static function isTab($line)
	{
		return self::markerType($line) === self::TYPE_TAB;
	}

	/** @param object $line @return bool */
	public static function isSubtitle($line)
	{
		return self::markerType($line) === self::TYPE_SUBTITLE;
	}

	/**
	 * @param  object $line
	 * @return string Couleur hexa valide, ou '' sinon
	 */
	public static function lineColor($line)
	{
		$c = self::opt($line, 'dolitab_color');
		return self::isValidHexColor($c) ? $c : '';
	}

	/**
	 * Libelle d'un marqueur (description de la ligne).
	 *
	 * @param  object $line
	 * @return string
	 */
	public static function label($line)
	{
		$d = isset($line->description) ? $line->description : (isset($line->desc) ? $line->desc : '');
		return trim((string) $d);
	}

	/**
	 * true si le sous-total PDF de ce marqueur (tab ou subtitle) doit s'afficher.
	 * Une valeur absente (marqueur cree avant v2b) est traitee comme active.
	 *
	 * @param  object $line
	 * @return bool
	 */
	public static function subtotalEnabled($line)
	{
		$v = self::opt($line, 'dolitab_pdf_subtotal');
		if ($v === null || $v === '') {
			return true;
		}
		return (int) $v !== 0;
	}

	/**
	 * true si cette ligne (produit/service) est explicitement exclue du
	 * sous-total de son sous-titre parent. Une valeur absente/vide (ligne
	 * creee avant v2c, ou tout autre marqueur) est traitee comme incluse.
	 *
	 * @param  object $line
	 * @return bool
	 */
	public static function subtotalExcluded($line)
	{
		$v = self::opt($line, 'dolitab_subtotal_exclude');
		return $v !== null && $v !== '' && (int) $v !== 0;
	}

	/** @param object $line @return bool Sous-titre replie a l'ecran (etat partage, persiste en base). */
	public static function isCollapsed($line)
	{
		$v = self::opt($line, 'dolitab_collapsed');
		return $v !== null && $v !== '' && (int) $v !== 0;
	}
}
