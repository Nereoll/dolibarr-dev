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
 *  \file       custom/dolitab/class/traits/dolitab_color.trait.php
 *  \ingroup    dolitab
 *  \brief      Trait Dolitab : couleurs et contraste.
 */
trait DolitabColor
{
	/**
	 * @param  mixed $c
	 * @return bool  true si $c est une couleur hexa #RRGGBB
	 */
	public static function isValidHexColor($c)
	{
		return is_string($c) && preg_match('/^#[0-9a-fA-F]{6}$/', $c) === 1;
	}

	/**
	 * Melange une couleur hexa avec du blanc.
	 *
	 * @param  string $hex   #RRGGBB (suppose deja valide par l'appelant)
	 * @param  float  $ratio 0 = couleur d'origine, 1 = blanc
	 * @return string #RRGGBB
	 */
	private static function lighten($hex, $ratio)
	{
		$mix = function ($c) use ($ratio) {
			return (int) round($c + (255 - $c) * $ratio);
		};
		$r = $mix(hexdec(substr($hex, 1, 2)));
		$g = $mix(hexdec(substr($hex, 3, 2)));
		$b = $mix(hexdec(substr($hex, 5, 2)));
		return sprintf('#%02X%02X%02X', $r, $g, $b);
	}

	/**
	 * Assombrit une couleur hexa (vers le noir).
	 *
	 * @param  string $hex   #RRGGBB (suppose deja valide par l'appelant)
	 * @param  float  $ratio 0 = couleur d'origine, 1 = noir
	 * @return string #RRGGBB
	 */
	private static function darken($hex, $ratio)
	{
		$mix = function ($c) use ($ratio) {
			return (int) round($c * (1 - $ratio));
		};
		$r = $mix(hexdec(substr($hex, 1, 2)));
		$g = $mix(hexdec(substr($hex, 3, 2)));
		$b = $mix(hexdec(substr($hex, 5, 2)));
		return sprintf('#%02X%02X%02X', $r, $g, $b);
	}

	/**
	 * Luminance relative (WCAG) d'une couleur hexa, dans [0, 1].
	 *
	 * @param  string $hex #RRGGBB (suppose deja valide par l'appelant)
	 * @return float
	 */
	private static function relativeLuminance($hex)
	{
		$lin = function ($c) {
			$c = $c / 255;
			return ($c <= 0.03928) ? ($c / 12.92) : pow(($c + 0.055) / 1.055, 2.4);
		};
		$r = $lin(hexdec(substr($hex, 1, 2)));
		$g = $lin(hexdec(substr($hex, 3, 2)));
		$b = $lin(hexdec(substr($hex, 5, 2)));
		return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
	}

	/**
	 * Ratio de contraste WCAG entre deux couleurs hexa (>= 1, plus haut = plus contraste).
	 *
	 * @param  string $hex1 #RRGGBB
	 * @param  string $hex2 #RRGGBB
	 * @return float
	 */
	private static function contrastRatio($hex1, $hex2)
	{
		$l1 = self::relativeLuminance($hex1);
		$l2 = self::relativeLuminance($hex2);
		if ($l1 < $l2) {
			$tmp = $l1;
			$l1 = $l2;
			$l2 = $tmp;
		}
		return ($l1 + 0.05) / ($l2 + 0.05);
	}

	/**
	 * Choisit du texte noir ou blanc selon le contraste le plus favorable sur $hex
	 * utilise en fond. Toujours l'un des deux (jamais une teinte intermediaire) :
	 * usage prevu pour du texte sur un bandeau plein.
	 *
	 * @param  string $hex couleur de fond, #RRGGBB
	 * @return string '#000000' ou '#FFFFFF'
	 */
	public static function readableTextColor($hex)
	{
		if (!self::isValidHexColor($hex)) {
			$hex = self::DEFAULT_COLOR;
		}
		$onWhite = self::contrastRatio($hex, '#FFFFFF');
		$onBlack = self::contrastRatio($hex, '#000000');
		return ($onWhite >= $onBlack) ? '#FFFFFF' : '#000000';
	}

	/**
	 * Assombrit $hex juste assez pour rester lisible utilise comme couleur de TEXTE
	 * sur un fond blanc (page PDF) : une couleur pastel resterait sinon quasi
	 * invisible. Conserve la teinte choisie, ne change que sa clarte.
	 *
	 * @param  string $hex     couleur d'origine, #RRGGBB
	 * @param  float  $minimum ratio de contraste WCAG minimal vise contre blanc
	 * @return string #RRGGBB
	 */
	public static function darkenForContrastOnWhite($hex, $minimum = 4.5)
	{
		if (!self::isValidHexColor($hex)) {
			$hex = self::DEFAULT_COLOR;
		}
		$c = $hex;
		for ($i = 0; $i < 20 && self::contrastRatio($c, '#FFFFFF') < $minimum; $i++) {
			$c = self::darken($c, 0.12);
		}
		return $c;
	}

	/**
	 * Convertit une couleur hexa #RRGGBB en triplet RGB entier -- TCPDF attend
	 * un tableau [r,g,b], pas une chaine hexa.
	 *
	 * @param  string $hex #RRGGBB (suppose deja valide par l'appelant)
	 * @return int[]       [r, g, b]
	 */
	public static function hexToRgb($hex)
	{
		return array(
			hexdec(substr($hex, 1, 2)),
			hexdec(substr($hex, 3, 2)),
			hexdec(substr($hex, 5, 2)),
		);
	}
}
