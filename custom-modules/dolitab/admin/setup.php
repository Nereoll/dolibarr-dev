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
 *  \file       custom/dolitab/admin/setup.php
 *  \ingroup    dolitab
 *  \brief      Page de configuration du module dolitab
 */

$res = @include "../../main.inc.php";                  // Depuis la racine
if (!$res) {
	$res = @include "../../../main.inc.php";           // Depuis le repertoire "custom"
}
if (!$res) {
	die("Include of main fails");
}

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';

$langs->loadLangs(array("admin", "dolitab@dolitab"));

if (empty($user->admin)) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');

$fields = array(
	'DOLITAB_PALETTE'             => 'text',
	'DOLITAB_DEFAULT_COLOR'       => 'color',
	'DOLITAB_FILO_DEFAULT'        => 'bool',
	'DOLITAB_PAGEBREAK_DEFAULT'   => 'bool',
	'DOLITAB_PDF_ENABLED'         => 'bool',
	'DOLITAB_PDF_PLAIN'           => 'bool',
	'DOLITAB_PDF_HIDE_VAT_COLUMN' => 'bool',
);

/*
 * Actions
 */
if ($action == 'update') {
	$error = 0;
	foreach ($fields as $code => $type) {
		if ($type == 'bool') {
			$value = GETPOST($code, 'int') ? '1' : '0';
		} else {
			$value = GETPOST($code, 'alphanohtml');
		}
		if (dolibarr_set_const($db, $code, $value, 'chaine', 0, '', $conf->entity) <= 0) {
			$error++;
		}
	}
	// Integration InfraSPack (optionnelle) : repercute le choix sur la constante du modele tiers.
	$hideVat = GETPOST('DOLITAB_PDF_HIDE_VAT_COLUMN', 'int') ? '1' : '0';
	if (dolibarr_set_const($db, 'INFRASPLUS_PDF_WITHOUT_VAT_COLUMN', $hideVat, 'chaine', 0, '', $conf->entity) <= 0) {
		$error++;
	}
	if (!$error) {
		setEventMessages($langs->trans("SetupSaved"), null, 'mesgs');
	} else {
		setEventMessages($langs->trans("Error"), null, 'errors');
	}
}

/*
 * View
 */
$page_name = "DolitabSetup";

llxHeader('', $langs->trans($page_name));

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans("BackToModuleList").'</a>';
print load_fiche_titre($langs->trans($page_name), $linkback, 'title_setup');

print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="update">';

print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans("Parameter").'</td><td>'.$langs->trans("Value").'</td></tr>';

// Palette
print '<tr class="oddeven"><td>'.$langs->trans("DolitabPalette").'</td><td>';
print '<input type="text" class="minwidth500" name="DOLITAB_PALETTE" value="'.dol_escape_htmltag(getDolGlobalString('DOLITAB_PALETTE')).'">';
print '</td></tr>';

// Couleur par defaut
print '<tr class="oddeven"><td>'.$langs->trans("DolitabDefaultColor").'</td><td>';
print '<input type="color" name="DOLITAB_DEFAULT_COLOR" value="'.dol_escape_htmltag(getDolGlobalString('DOLITAB_DEFAULT_COLOR', '#A9C9E3')).'">';
print '</td></tr>';

// FILO par defaut
print '<tr class="oddeven"><td>'.$langs->trans("DolitabFiloDefault").'</td><td>';
print '<input type="checkbox" name="DOLITAB_FILO_DEFAULT" value="1"'.(getDolGlobalInt('DOLITAB_FILO_DEFAULT') ? ' checked' : '').'>';
print '</td></tr>';

// Saut de page par defaut
print '<tr class="oddeven"><td>'.$langs->trans("DolitabPagebreakDefault").'</td><td>';
print '<input type="checkbox" name="DOLITAB_PAGEBREAK_DEFAULT" value="1"'.(getDolGlobalInt('DOLITAB_PAGEBREAK_DEFAULT', 1) ? ' checked' : '').'>';
print '</td></tr>';

// Traitement PDF
print '<tr class="oddeven"><td>'.$langs->trans("DolitabPdfEnabled").'</td><td>';
print '<input type="checkbox" name="DOLITAB_PDF_ENABLED" value="1"'.(getDolGlobalInt('DOLITAB_PDF_ENABLED', 1) ? ' checked' : '').'>';
print '</td></tr>';

print '<tr class="oddeven"><td>'.$langs->trans("DolitabPdfPlain").'</td><td>';
print '<input type="checkbox" name="DOLITAB_PDF_PLAIN" value="1"'.(getDolGlobalInt('DOLITAB_PDF_PLAIN', 0) ? ' checked' : '').'>';
print '</td></tr>';

// Integration InfraSPack (optionnelle)
print '<tr class="liste_titre"><td colspan="2">'.$langs->trans("DolitabInfraSPackSection").'</td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans("DolitabPdfHideVatColumn").'</td><td>';
print '<input type="checkbox" name="DOLITAB_PDF_HIDE_VAT_COLUMN" value="1"'.(getDolGlobalInt('DOLITAB_PDF_HIDE_VAT_COLUMN') ? ' checked' : '').'>';
print '<br><span class="opacitymedium">'.$langs->trans("DolitabPdfHideVatColumnHelp").'</span>';
print '</td></tr>';

print '</table>';

print '<div class="center"><input type="submit" class="button" value="'.$langs->trans("Save").'"></div>';
print '</form>';

llxFooter();
$db->close();
