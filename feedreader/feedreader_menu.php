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
 * Menu: lists the feeds designated for the menu (active = 1 or 3)
 * as links into the three pane reader.
 *
*/
if (!defined('e107_INIT')) { exit; }
if (!e107::isInstalled('feedreader'))
{
	return '';
}

e107::includeLan(e_PLUGIN.'feedreader/languages/'.e_LANGUAGE.'_feedreader.php');
if (!defined('FRLF_1'))
{
	e107::includeLan(e_PLUGIN.'feedreader/languages/English_feedreader.php');
}

if(!class_exists('feedreaderClass'))
{
	require_once(e_PLUGIN.'feedreader/feedreader_functions.php');
}
global $feedReader;
if (!is_object($feedReader))
{
	$feedReader = new feedreaderClass;
}

$feedReader->readFeedList();

$text = '';
foreach($feedReader->feedList as $frID => $feed)
{
	// Menu shows feeds designated for the menu (1) or both (3)
	if ($feed['feedreader_active'] != 1 && $feed['feedreader_active'] != 3)
	{
		continue;
	}

	$url = e_PLUGIN_ABS.'feedreader/feedreader.php?feed='.(int)$frID;
	$name = htmlspecialchars($feed['feedreader_name'], ENT_QUOTES, 'UTF-8');
	$text .= '<a href="'.$url.'">'.$name.'</a>';
}

if($text)
{
	$ns->tablerender(FRLF_1, $text);
}
