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
 *  \file       custom/dolitab/core/tpl/dolitab_marker.tpl.php
 *  \brief      Rendu d'une ligne-marqueur (onglet ou sous-titre) dans le tableau des lignes.
 *
 *  Variables attendues :
 *   - $line               ligne facon PropalLine
 *   - $langs
 *   - $object
 *   - $dolitabType         'tab' | 'subtitle'
 *   - $dolitabColor        couleur hexa ou ''
 *   - $dolitabPageBreak    bool
 *   - $dolitabSubtotalHT   float (utile pour les sous-titres)
 *   - $dolitabEditable     bool
 */

if (empty($object) || !is_object($object)) {
	print "Error, template page can't be called as URL";
	exit;
}

$dtIsTab = ($dolitabType === 'tab');
$dtId = (int) $line->id;
$dtLabel = trim((string) (isset($line->description) ? $line->description : ''));
$dtStyle = '';
if ($dtIsTab && $dolitabColor !== '') {
	// Variable CSS consommee par dolitab.css (le border sur <tr> ne rend pas).
	$dtStyle = ' style="--dolitab-color:'.dol_escape_htmltag($dolitabColor).';"';
}
?>
<tr id="row-<?php echo $dtId; ?>"
	class="dolitab-marker dolitab-<?php echo $dtIsTab ? 'tab' : 'subtitle'; ?>"
	data-lineid="<?php echo $dtId; ?>"
	data-dolitab-type="<?php echo $dtIsTab ? 'tab' : 'subtitle'; ?>"
	data-color="<?php echo dol_escape_htmltag($dolitabColor); ?>"
	data-pagebreak="<?php echo $dolitabPageBreak ? '1' : '0'; ?>"<?php echo $dtStyle; ?>>
	<td colspan="99" class="dolitab-marker-cell">
		<div class="dolitab-marker-inner">
			<span class="dolitab-marker-title"><?php echo dol_htmlentitiesbr($dtLabel); ?></span>
			<?php if (!$dtIsTab) { ?>
				<span class="dolitab-marker-subtotal"><?php
					echo $dolitabSubtotalHT > 0 ? $langs->trans('DolitabSubtotal').' : <strong>'.price($dolitabSubtotalHT).'</strong>' : '';
				?></span>
			<?php } ?>
			<?php if ($dolitabEditable && !$dtIsTab) { /* Onglet : controles dans la barre. Sous-titre : en ligne. */ ?>
				<span class="dolitab-marker-actions">
					<a href="#" class="dolitab-act" data-act="rename" data-lineid="<?php echo $dtId; ?>"
						title="<?php echo dol_escape_htmltag($langs->trans('DolitabRenameTab')); ?>"><?php echo img_edit(); ?></a>
					<a href="#" class="dolitab-act" data-act="delmarker" data-lineid="<?php echo $dtId; ?>"
						title="<?php echo dol_escape_htmltag($langs->trans('Delete')); ?>"><?php echo img_delete(); ?></a>
				</span>
			<?php } ?>
		</div>
	</td>
</tr>
