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
 * v2.x Menu Manager configuration (same pattern as the survey plugin's
 * e_menu.php): per-menu settings shown in Admin -> Menus when this
 * plugin's menu is selected. feedreader_menu.php reads the values via
 * $parm.
 *
 */

if (!defined('e107_INIT')) { exit; }

class feedreader_menu
{
	function __construct()
	{
		e107::includeLan(e_PLUGIN.'feedreader/languages/'.e_LANGUAGE.'_feedreader.php');
		if (!defined('FRLF_33'))
		{
			e107::includeLan(e_PLUGIN.'feedreader/languages/English_feedreader.php');
		}
	}

	/**
	 * Configuration fields shown in the Menu Manager.
	 * @param string $menu
	 * @return array
	 */
	public function config($menu = '')
	{
		$fields = array();

		// Build feed dropdown options. String keys: menu parms come back
		// from the DB as JSON strings, so '2' (string) is the form of the
		// value the dropdown has to match.
		$feeds = array('0' => FRLF_34);
		$rows = e107::getDb()->createQueryBuilder()
			->select('feedreader_id', 'feedreader_name')
			->from('feedreader')
			->where('feedreader_active', '>', 0)
			->orderBy('feedreader_id')
			->fetchAll();
		if (is_array($rows))
		{
			foreach ($rows as $row)
			{
				$feeds[(string) $row['feedreader_id']] = $row['feedreader_name'];
			}
		}

		$fields['feedreader_id'] = array(
			'title'      => FRLF_33,
			'type'       => 'dropdown',
			'writeParms' => array('optArray' => $feeds),
		);

		return $fields;
	}
}
