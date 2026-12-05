<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2009 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Plugin - feedreader
 *
*/
if (!defined('e107_INIT')) { exit; }
if (!e107::isInstalled('feedreader'))
{
	return;
}

e107::includeLan(e_PLUGIN.'feedreader/languages/'.e_LANGUAGE.'_admin.php');
if (!defined('FRLA_43'))
{
    e107::includeLan(e_PLUGIN.'feedreader/languages/English_admin.php');
}
$ns->tablerender(FRLA_43, e107::getParser()->toHTML(FRLA_42, true));
