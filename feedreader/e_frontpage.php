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

e107::includeLan(e_PLUGIN.'feedreader/languages/'.e_LANGUAGE.'_frontpage.php');

// v2.x spec.
class feedreader_frontpage // include plugin-folder in the name.
{
	function config()
	{
		$frontPage = array();
		$frontPage['title'] = LAN_PLUGIN_FEEDREADER_NAME;
		$frontPage['page'][] = array('page' => '{e_PLUGIN}feedreader/feedreader.php', 'title' => FRLF_25);

		return $frontPage;
	}
}
