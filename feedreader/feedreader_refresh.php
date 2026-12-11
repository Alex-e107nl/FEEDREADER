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
 * Background refresh endpoint.
 *
 * The reader page and the feed menu fire a single fire-and-forget request
 * here (via a tiny JS beacon) when the server reported that one or more
 * feeds were served stale (past their update interval). This endpoint
 * re-fetches every active feed whose interval has passed.
 *
 * It runs as an ordinary, short e107 request, so all e107 resources (DB,
 * parser, XML reader) are fully available and no visitor ever waits for a
 * slow feed: the page that started the beacon has already been served.
 *
 * There is deliberately no "force" mode: feeds are only re-fetched when
 * their update interval has actually passed, so repeated hits - by anyone -
 * can never be used to hammer the feed sources. A failed fetch also records
 * the attempt, so a dead feed is retried at most once per interval.
 */
if(!defined('e107_INIT'))
{
    require_once(__DIR__.'/../../class2.php');
}

if (!e107::isInstalled('feedreader'))
{
    exit;
}

if(!class_exists('feedreaderClass'))
{
    require_once(e_PLUGIN.'feedreader/feedreader_functions.php');
}

$feedReader = new feedreaderClass;
$feedReader->readFeedList();

foreach ($feedReader->feedList as $frID => $feed)
{
    if ($feedReader->needsRefresh($frID))
    {
        // Blocking fetch on purpose - nobody is waiting on this request.
        $feedReader->getFeed($frID, TRUE);
    }
}

// Minimal acknowledgement; the beacon ignores the body.
echo '1';