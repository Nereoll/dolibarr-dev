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
 *  \file       custom/dolitab/class/traits/actions_dolitab_lineops.trait.php
 *  \ingroup    dolitab
 *  \brief      Trait ActionsDolitab : helpers bas niveau de creation/suppression/lecture de ligne.
 */
trait ActionsDolitabLineOps
{
	/* ------------------------------------------------------------------ *
	 * Helpers internes                                                    *
	 * ------------------------------------------------------------------ */

	/**
	 * Cree une ligne dolitab (onglet, sous-titre ou texte libre) : une ligne
	 * texte Dolibarr (prix 0) portant l'extrafield dolitab_type.
	 *
	 * @param  Propal $object
	 * @param  string $type   Dolitab::TYPE_TAB | TYPE_SUBTITLE | TYPE_TEXT
	 * @param  string $label
	 * @param  int    $fkTab  rowid de l'onglet de rattachement (0 pour un onglet)
	 * @return int            rowid de la ligne creee, ou <= 0 si echec
	 */
	private function createMarker(&$object, $type, $label, $fkTab = 0)
	{
		$arrayOptions = array('options_dolitab_type' => $type);
		if ($type === Dolitab::TYPE_TAB) {
			$arrayOptions['options_dolitab_color'] = getDolGlobalString('DOLITAB_DEFAULT_COLOR', '#A9C9E3');
			$arrayOptions['options_dolitab_page_break'] = getDolGlobalInt('DOLITAB_PAGEBREAK_DEFAULT', 1) ? 1 : 0;
			$arrayOptions['options_dolitab_pdf_subtotal'] = 1;
		} else {
			if ($type === Dolitab::TYPE_SUBTITLE) {
				$arrayOptions['options_dolitab_pdf_subtotal'] = 1;
			}
			if ($fkTab > 0) {
				$arrayOptions['options_dolitab_fk_tab'] = (int) $fkTab;
			}
		}

		// Ligne texte : product_type 0, pas de produit, qty 1, prix 0 -> total 0.
		// Arguments nommes : Propal::addline() et Commande::addline() ont un
		// ordre positionnel different mais partagent les memes noms pour tous
		// les parametres utilises ici -- un seul appel fonctionne pour les
		// deux types, extrafields inclus directement (plus besoin de
		// recharger la ligne apres coup).
		$res = $object->addline(
			desc: $label,
			pu_ht: 0,
			qty: 1,
			txtva: 0,
			fk_product: 0,
			price_base_type: 'HT',
			type: 0,
			rang: -1,
			array_options: $arrayOptions
		);

		if ($res <= 0) {
			$this->error = $object->error;
			$this->errors = $object->errors;
			return 0;
		}

		$this->reloadLines($object);
		return (int) $res;
	}

	/**
	 * Recharge $object->lines apres modification directe en base.
	 *
	 * @param  Propal $object
	 * @return void
	 */
	private function reloadLines(&$object)
	{
		if (method_exists($object, 'fetch_lines')) {
			$object->fetch_lines();
		} elseif (method_exists($object, 'fetchLines')) {
			$object->fetchLines();
		}
	}

	/**
	 * @param  Propal $object
	 * @param  int    $lineid
	 * @return object|null
	 */
	private function findLine($object, $lineid)
	{
		if (empty($object->lines) || !is_array($object->lines)) {
			return null;
		}
		foreach ($object->lines as $l) {
			if ((int) $l->id === (int) $lineid) {
				return $l;
			}
		}
		return null;
	}

	/**
	 * Rattache a l'onglet $tabLineId toutes les lignes non-marqueur de la propale
	 * qui n'ont pas encore de dolitab_fk_tab.
	 *
	 * @param  Propal $object
	 * @param  int    $tabLineId
	 * @return void
	 */
	private function assignOrphanLinesToTab(&$object, $tabLineId)
	{
		$this->reloadLines($object);
		foreach ((isset($object->lines) ? $object->lines : array()) as $l) {
			if (Dolitab::isMarker($l)) {
				continue;
			}
			$cur = (int) Dolitab::opt($l, 'dolitab_fk_tab');
			if ($cur <= 0) {
				$this->setExtraField($object, (int) $l->id, 'dolitab_fk_tab', (int) $tabLineId);
			}
		}
		$this->reloadLines($object);
	}

	/**
	 * @param  CommonObject $object
	 * @param  int          $lineid
	 * @return int rang de la ligne (0 si introuvable)
	 */
	private function lineRang($object, $lineid)
	{
		$r = $this->db->query('SELECT rang FROM '.MAIN_DB_PREFIX.$this->lineTable($object).' WHERE rowid='.((int) $lineid));
		$o = $r ? $this->db->fetch_object($r) : null;
		return $o ? (int) $o->rang : 0;
	}

	/**
	 * Supprime une ligne de propale (nom de methode variable selon version).
	 *
	 * @param  Propal $object
	 * @param  int    $lineid
	 * @return void
	 */
	private function deleteLine(&$object, $lineid)
	{
		global $user;
		if ($object->element === 'commande' && method_exists($object, 'deleteLine')) {
			$object->deleteLine($user, (int) $lineid);
		} elseif (method_exists($object, 'deleteLine')) {
			$object->deleteLine((int) $lineid);
		} elseif (method_exists($object, 'deleteline')) {
			$object->deleteline((int) $lineid, $user);
		} else {
			$this->db->query('DELETE FROM '.MAIN_DB_PREFIX.$this->lineTable($object).' WHERE rowid='.((int) $lineid));
			$this->db->query('DELETE FROM '.MAIN_DB_PREFIX.$this->lineTable($object).'_extrafields WHERE fk_object='.((int) $lineid));
		}
	}

	/**
	 * Met a jour un extrafield d'une ligne (devis ou commande) via l'API native.
	 *
	 * @param  CommonObject $object
	 * @param  int          $lineid
	 * @param  string       $key    Nom d'extrafield sans prefixe 'options_'
	 * @param  mixed        $value
	 * @return void
	 */
	private function setExtraField($object, $lineid, $key, $value)
	{
		$pline = $this->lineObject($object);
		if ($pline->fetch((int) $lineid) > 0) {
			$pline->array_options['options_'.$key] = $value;
			$pline->insertExtraFields();
		}
	}
}
