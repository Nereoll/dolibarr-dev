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
 *  \file       custom/dolitab/class/traits/actions_dolitab_actions.trait.php
 *  \ingroup    dolitab
 *  \brief      Trait ActionsDolitab : aiguillage des actions POST (hook doActions) et confirmations.
 */
trait ActionsDolitabActions
{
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

		if (!$this->isSupportedElement($object)) {
			return 0;
		}

		$handled = array('dolitab_addtab', 'dolitab_addsubtitle', 'dolitab_addtext', 'dolitab_renamemarker', 'dolitab_edittext', 'dolitab_setpagebreak', 'dolitab_setcolor', 'dolitab_setsubtotal', 'dolitab_setlineexclude', 'dolitab_setcollapsed', 'dolitab_movetab', 'dolitab_delete', 'dolitab_delmarker');
		if (!in_array($action, $handled, true)) {
			return 0;
		}

		$langs->load('dolitab@dolitab');

		if (!$user->hasRight($this->rightsModule($object), 'creer') || (isset($object->statut) && $object->statut != 0)) {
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
				$this->db->query('UPDATE '.MAIN_DB_PREFIX.$this->lineTable($object)." SET description='".$this->db->escape($label)."' WHERE rowid=".((int) $lineid));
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
				$this->setExtraField($object, $lineid, 'dolitab_page_break', $val);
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
				$this->setExtraField($object, $lineid, 'dolitab_collapsed', $val);
			}
			$action = '';
			return 1;
		}

		if ($action === 'dolitab_setsubtotal') {
			$lineid = GETPOSTINT('lineid');
			$val = GETPOSTINT('value') ? 1 : 0;
			$line = $this->findLine($object, $lineid);
			if ($line && Dolitab::isMarker($line)) {
				$this->setExtraField($object, $lineid, 'dolitab_pdf_subtotal', $val);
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
				$this->setExtraField($object, $lineid, 'dolitab_subtotal_exclude', $val);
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
				$this->setExtraField($object, $lineid, 'dolitab_color', $color);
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
				$this->db->query('UPDATE '.MAIN_DB_PREFIX.$this->lineTable($object)." SET description='".$this->db->escape($html)."' WHERE rowid=".((int) $lineid));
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
				$rangA = $this->lineRang($object, $lineid);
				$rangB = $this->lineRang($object, $otherId);
				$this->db->query('UPDATE '.MAIN_DB_PREFIX.$this->lineTable($object).' SET rang='.((int) $rangB).' WHERE rowid='.$lineid);
				$this->db->query('UPDATE '.MAIN_DB_PREFIX.$this->lineTable($object).' SET rang='.((int) $rangA).' WHERE rowid='.$otherId);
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
					$this->setExtraField($object, $id, 'dolitab_fk_tab', $fallback);
				} else {
					// plus aucun onglet : on detache
					$this->setExtraField($object, $id, 'dolitab_fk_tab', '');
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
		if (!$this->isSupportedElement($object)) {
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
}
