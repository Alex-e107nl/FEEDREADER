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
 * Menu (menu manager): lists the feeds designated for the menu
 * (active = 1 or 3) with their latest headlines, newsfeed style.
 * Feeds that are also shown in the reader (active = 3) deep link their
 * items into the three pane reader (?feed=ID&item=<id>); menu-only feeds
 * link their items directly to the source article.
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

$tp = e107::getParser();
$text = '';

/* Feed header styling (emitted once, before the first feed header).
 * The image is a fixed small icon so ANY feed image size (logo, banner,
 * square, tall) renders identically; the title sits beside it and wraps
 * on narrow screens - no stacking needed. feedreader.css is not loaded
 * in menu context, hence the scoped inline styles. */
$frHeadCss = "<style>"
	. ".fr-menu-head{display:flex;align-items:center;gap:10px;text-align:left;margin-bottom:10px}"
	. ".fr-menu-head img{width:48px;height:48px;max-width:48px;max-height:48px;flex:0 0 auto;object-fit:contain;border-radius:4px}"
	. ".fr-menu-head .fr-menu-head-title{min-width:0;overflow-wrap:break-word}"
	. "</style>";
$frHeadCssDone = false;

/* Per-menu config from the Menu Manager (e_menu.php). $parm is an array
 * when rendered by the menu system, a query string for legacy menu parms /
 * {PLUGIN=feedreader/feedreader_menu|feedreader_id=2} shortcodes.
 * NOTE: do NOT varset() $parm itself - it may be an array. */
$parms = array();
if (isset($parm) && is_array($parm))
{
	$parms = $parm;
}
elseif (isset($parm) && is_string($parm) && $parm !== '')
{
	parse_str($parm, $parms);
}
$selFeed = (int) (isset($parms['feedreader_id']) ? $parms['feedreader_id'] : 0);

foreach($feedReader->feedList as $frID => $feed)
{
	// A feed picked in the menu parameters overrides the visibility filter
	// (so reader-only feeds can be listed in a menu too).
	if ($selFeed > 0)
	{
		if ((int)$frID !== $selFeed)
		{
			continue;
		}
	}
	else	// Menu shows feeds designated for the menu (1) or both (3)
	{
		if ($feed['feedreader_active'] != 1 && $feed['feedreader_active'] != 3)
		{
			continue;
		}
	}

	if (!($rss = $feedReader->getFeed($frID)))	// Ensures the feed is loaded and fresh if necessary
	{
		continue;
	}

	// How many headlines to list (the 'showmenu' count, stored in feedreader_image)
	list($imagePart, $showmenu) = array_pad(explode("::", varset($feed['feedreader_image'], '')), 2, '');
	$numToShow = (int)$showmenu;
	if ($numToShow <= 0)
	{
		$numToShow = 10;
	}
	$numToShow = min($numToShow, count($rss['items']));

	$readerUrl = e_PLUGIN_ABS.'feedreader/feedreader.php?feed='.(int)$frID;
	$inReader  = ($feed['feedreader_active'] == 2 || $feed['feedreader_active'] == 3);

	$channel      = varset($rss['channel'], array());
	$feedImage    = $feedReader->getFeedImageUrl($feed, varset($rss['channel_image'], array()));
	// varset() takes its first argument BY REFERENCE - use isset() temp vars.
	// null (not '') so varset() applies its default when the key is missing.
	$chanTitle    = isset($channel['title']) ? $channel['title'] : null;
	$chanLink     = isset($channel['link']) ? $channel['link'] : null;
	$channelTitle = htmlspecialchars(html_entity_decode(varset($chanTitle, $feed['feedreader_name']), ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');
	$channelLink  = html_entity_decode(varset($chanLink, $feed['feedreader_url']), ENT_QUOTES, 'UTF-8');
	if (empty($channelLink) || $channelLink === '/')
	{
		$channelLink = $feed['feedreader_url'];
	}

	$rows = '';
	for ($i = 0; $i < $numToShow; $i++)
	{
		$item = $rss['items'][$i];

		$itemTitle = htmlspecialchars(html_entity_decode(varset($item['title'], ''), ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');

		$plain    = preg_replace("#\[[a-z0-9=]+\]|\[\/[a-z]+\]|\{[A-Z_]+\}#si", "", strip_tags(varset($item['description'], '')));
		$itemText = htmlspecialchars($tp->text_truncate(trim(html_entity_decode($plain, ENT_QUOTES, 'UTF-8')), $feedReader->truncateCount, $feedReader->truncateMore), ENT_QUOTES, 'UTF-8');

		if ($inReader)
		{
			// Attribute-safe by construction (e_PLUGIN_ABS path + hex md5 id)
			$itemUrl = $readerUrl.'&amp;item='.$feedReader->itemId($frID, $item);
			$rel     = '';
		}
		else
		{
			// toUrlAttribute() already returns an attribute-safe URL
			$itemUrl = $tp->toUrlAttribute(html_entity_decode(varset($item['link'], ''), ENT_QUOTES, 'UTF-8'));
			$rel     = " rel='external'";
		}

		$rows .= "<tr><td style='vertical-align:top;width:5%'><b>&raquo;</b></td>"
			. "<td class='feedreader_menu_cell'><a href='".$itemUrl."'".$rel.">".$itemTitle."</a>"
			. ($itemText !== '' ? "<br /><span class='smalltext'>".$itemText."</span>" : '')
			. "</td></tr>";
	}

	$foot = '';
	$lastBuild = isset($channel['lastbuilddate']) ? $channel['lastbuilddate'] : '';
	if ($lastBuild && ($ts = strtotime($lastBuild)) !== false)
	{
		$foot .= FRLF_30.$tp->toDate($ts, 'long').'<br />';
	}
	if ($inReader)
	{
		$foot .= "<a href='".htmlspecialchars($readerUrl, ENT_QUOTES, 'UTF-8')."'>".FRLF_31."</a>";
	}

	// Feed header: fixed-size image + title side by side in one flex row.
	// Fixed icon (not Bootstrap cols) so big or small images never break
	// the layout; on narrow screens the title simply wraps next to the icon.
	if (!$frHeadCssDone)
	{
		$text .= $frHeadCss;
		$frHeadCssDone = true;
	}
	$head = "<div class='fr-menu-head'>";
	if ($feedImage !== '')
	{
		$head .= "<img src='".htmlspecialchars($feedImage, ENT_QUOTES, 'UTF-8')."' alt='' />";
	}
	$head .= "<div class='fr-menu-head-title'><b><a href='".$tp->toUrlAttribute($channelLink)."' rel='external'>".$channelTitle."</a></b></div>"
		. "</div>";

	$text .= "<div style='text-align:left'>".$head
		. "<table class='feedreader_menu_table' style='width:100%'>".$rows."</table></div>";

	if ($foot !== '')
	{
		$text .= "<div class='mb-3' style='text-align:center'><hr /><span class='smalltext small'>".$foot."</span><hr /></div>";
	}
}

// Some feeds were served stale (past their update interval): fire a single
// fire-and-forget request so they are refreshed for the next page view. The
// endpoint only re-fetches feeds whose interval has passed, and this request
// never blocks or changes the current page.
if (!empty($feedReader->staleFeeds))
{
	$frRefreshUrl = e_PLUGIN_ABS.'feedreader/feedreader_refresh.php';
	$text .= "<script>(function(){try{window.fetch('".$frRefreshUrl."', {cache:'no-store'}).catch(function(){});}catch(e){}})();</script>";
}

if($text)
{
	global $ns;
	// Caption: the feed's own name when a single feed is selected.
	$caption = FRLF_32;
	if ($selFeed > 0 && isset($feedReader->feedList[$selFeed]))
	{
		$caption = $feedReader->feedList[$selFeed]['feedreader_name'];
	}
	$ns->tablerender($caption, $text);
}
