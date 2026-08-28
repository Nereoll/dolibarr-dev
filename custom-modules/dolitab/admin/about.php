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
 *  \file       custom/dolitab/admin/about.php
 *  \ingroup    dolitab
 *  \brief      Page "A propos" du module dolitab
 */

$res = @include "../../main.inc.php";
if (!$res) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';

$langs->loadLangs(array("admin", "dolitab@dolitab"));

if (empty($user->admin)) {
	accessforbidden();
}

llxHeader('', $langs->trans("DolitabSetup"));

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans("BackToModuleList").'</a>';
print load_fiche_titre($langs->trans("DolitabSetup"), $linkback, 'title_setup');

$readme = dol_buildpath('/dolitab/README.md');
if (dol_is_file($readme)) {
	$content = file_get_contents($readme);
	print '<div class="opacitymedium">';
	if (function_exists('dolMd2Html')) {
		print dolMd2Html($content, 'parsedown');
	} else {
		print '<pre>'.dol_escape_htmltag($content).'</pre>';
	}
	print '</div>';
}

llxFooter();
$db->close();
