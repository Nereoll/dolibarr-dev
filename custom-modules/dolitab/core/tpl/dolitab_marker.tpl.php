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
 *  \brief      Rendu d'une ligne dolitab dans le tableau : onglet, sous-titre ou texte libre.
 *
 *  Variables attendues :
 *   - $line, $langs, $object
 *   - $dolitabType      'tab' | 'subtitle' | 'text'
 *   - $dolitabColor     couleur hexa ou ''
 *   - $dolitabPageBreak bool
 *   - $dolitabEditable  bool
 */

if (empty($object) || !is_object($object)) {
	print "Error, template page can't be called as URL";
	exit;
}

$dtId = (int) $line->id;
$dtLabel = (string) (isset($line->description) ? $line->description : '');
$dtSelf = $_SERVER['PHP_SELF'].'?id='.((int) $object->id);
$dtStyle = ($dolitabColor !== '') ? ' style="--dolitab-color:'.dol_escape_htmltag($dolitabColor).';"' : '';
?>
<?php $dtDraggable = ($dolitabType === 'subtitle' || $dolitabType === 'text'); ?>
<tr id="row-<?php echo $dtId; ?>"
	class="dolitab-marker dolitab-<?php echo dol_escape_htmltag($dolitabType); ?><?php echo $dtDraggable ? ' drag drop' : ''; ?><?php echo ($dolitabType === 'subtitle' && $dolitabCollapsed) ? ' dolitab-collapsed' : ''; ?>"
	data-lineid="<?php echo $dtId; ?>"
	data-dolitab-type="<?php echo dol_escape_htmltag($dolitabType); ?>"
	data-color="<?php echo dol_escape_htmltag($dolitabColor); ?>"
	data-pagebreak="<?php echo $dolitabPageBreak ? '1' : '0'; ?>"
	data-collapsed="<?php echo ($dolitabType === 'subtitle' && $dolitabCollapsed) ? '1' : '0'; ?>"<?php echo $dtStyle; ?>>
	<td colspan="99" class="dolitab-marker-cell">
		<div class="dolitab-marker-inner">
			<?php if ($dolitabType === 'text') { ?>
				<span class="dolitab-text-content" data-raw="<?php echo dol_escape_htmltag($dtLabel); ?>"><?php echo dol_htmlentitiesbr($dtLabel); ?></span>
			<?php } else { ?>
				<span class="dolitab-marker-title">
					<?php if ($dolitabType === 'subtitle') { ?><span class="dolitab-collapse-indicator">&#9662;</span> <?php } ?><?php echo dol_htmlentitiesbr(trim($dtLabel)); ?><?php if ($dolitabType === 'subtitle' && !empty($dolitabAmountFmt)) { ?> — <span class="dolitab-marker-amount"><?php echo dol_escape_htmltag($dolitabAmountFmt); ?></span><?php } ?>
				</span>
			<?php } ?>

			<?php if ($dolitabEditable && $dolitabType === 'subtitle') { ?>
				<span class="dolitab-marker-actions">
					<a href="#" class="dolitab-act" data-act="rename" data-lineid="<?php echo $dtId; ?>"
						title="<?php echo dol_escape_htmltag($langs->trans('DolitabRenameTab')); ?>"><?php echo img_edit(); ?></a>
					<a href="#" class="dolitab-act" data-act="color" data-lineid="<?php echo $dtId; ?>"
						title="<?php echo dol_escape_htmltag($langs->trans('DolitabTabColor')); ?>">&#127912;</a>
					<a href="#" class="dolitab-act dolitab-subtotal-toggle<?php echo $dolitabSubtotal ? ' on' : ''; ?>" data-act="subtotal" data-lineid="<?php echo $dtId; ?>"
						title="<?php echo dol_escape_htmltag($langs->trans($dolitabSubtotal ? 'DolitabHideSubtotal' : 'DolitabShowSubtotal')); ?>">&#129518;</a>
					<a href="#" class="dolitab-act" data-act="delmarker" data-lineid="<?php echo $dtId; ?>"
						title="<?php echo dol_escape_htmltag($langs->trans('Delete')); ?>"><?php echo img_delete(); ?></a>
				</span>
			<?php } elseif ($dolitabEditable && $dolitabType === 'text') { ?>
				<span class="dolitab-marker-actions">
					<a href="#" class="dolitab-act" data-act="edittext" data-lineid="<?php echo $dtId; ?>"
						title="<?php echo dol_escape_htmltag($langs->trans('Modify')); ?>"><?php echo img_edit(); ?></a>
					<a href="#" class="dolitab-act" data-act="delmarker" data-lineid="<?php echo $dtId; ?>"
						title="<?php echo dol_escape_htmltag($langs->trans('Delete')); ?>"><?php echo img_delete(); ?></a>
				</span>
			<?php } ?>
		</div>
	</td>
	<?php if ($dtDraggable) { ?>
		<td class="linecolmove tdlineupdown center"></td>
	<?php } ?>
</tr>
