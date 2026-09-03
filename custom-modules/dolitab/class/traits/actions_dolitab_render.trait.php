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
 *  \file       custom/dolitab/class/traits/actions_dolitab_render.trait.php
 *  \ingroup    dolitab
 *  \brief      Trait ActionsDolitab : rendu ecran d'une ligne (hook printObjectLine).
 */
trait ActionsDolitabRender
{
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
}
