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
 * Core class: reads RSS/Atom feeds (via the e107 core magpie_rss handler),
 * stores them in the plugin's own database table, and exports them as JSON
 * for the three pane front end.
 *
 * The database table is the single source of truth - no e107 cache is used
 * for feed data. Only the feed list (excluding the news data) is loaded up
 * front; individual feed bodies are loaded on demand. When a feed is past
 * its update interval, its stored copy is served immediately (so pages stay
 * fast) and marked as "stale": the page then fires a single fire-and-forget
 * request to feedreader_refresh.php, which re-fetches the expired feeds in
 * the background without ever making a visitor wait for a slow feed.
 */

if (!defined('e107_INIT')) { exit; }
if (!e107::isInstalled('feedreader'))
{
	return;
}

define('FEEDREADER_DEBUG', false);


class feedreaderClass
{
	var $validFeedList;					// True once feeds read
	var $feedList = array();			// List of available feeds read from DB (everything except the actual news)
	var $feedIcon = array();			// Pre-calculated link to each feed's icon
	var $newsList = array();			// Actual news element for each feed
	var $lastProcessed;					// Note time when processFeeds() last run
	var $truncateCount;					// Number of characters to show in feeds in menus
	var $truncateMore;					// '...more' string
	var $staleFeeds = array();			// Feed IDs that were served stale this request (need a background refresh)
	var $starredTableReady = FALSE;		// True once the feedreader_starred table is known to exist

	// Colour palette assigned to feeds in the reader (cycled)
	var $palette = array(
		'#e8734a', '#e8a82f', '#4a7ce8', '#2fa37a',
		'#b45ae8', '#e84a7c', '#5a6b7c', '#3aa0a0',
		'#a05a3a', '#7a3aa0', '#3a8aa0', '#8aa03a',
	);

	// Constructor
	function __construct()
	{
		$this->validFeedList = FALSE;
		$this->newsList = array();
		$this->feedList = array();
		$this->feedIcon = array();
		$this->lastProcessed = 0;
		$this->truncateCount = 150;
		$this->truncateMore = '...';
		$this->staleFeeds = array();
	}

	// Ensures the feed list is loaded. One small query per request - the
	// plugin's own table is the single source of truth for feed data, so no
	// cache is involved (and none can go stale).
	function readFeedList($force=FALSE)
	{
		if ($this->validFeedList && !$force)
		{
			return;		// Already got list
		}

		$sql = e107::getDb();

		// Everything except the (potentially large) news data column; feed
		// bodies are loaded on demand by getFeed() via loadFeedData().
		$fieldList = array('feedreader_id', 'feedreader_name', 'feedreader_url', 'feedreader_timestamp', 'feedreader_description', 'feedreader_image', 'feedreader_active', 'feedreader_updateint');

		$rows = array();
		$sql->select('feedreader', implode(',', $fieldList), 'feedreader_active > 0');
		while ($row = $sql->fetch())
		{
			$rows[] = $row;
		}

		if ($rows)
		{
			foreach ($rows as $row)
			{
				$frID = $row['feedreader_id'];

				if (!empty($row['feedreader_data']))
				{
					$this->newsList[$frID]['feedreader_data'] = $row['feedreader_data'];		// Only possible if the data column was selected
					unset($row['feedreader_data']);			// Don't keep this in memory twice!
				}

				$this->newsList[$frID]['feedreader_timestamp'] = $row['feedreader_timestamp'];

				$this->feedList[$frID] = $row;						// Put the rest into the feed data
			}
			$this->validFeedList = TRUE;
		}
	}


	// Returns the info for a single feed from the plugin's database table.
	//
	// Fresh feed:  return the stored copy.
	// Stale feed (past its update interval) with a stored copy: return it
	//   immediately and mark the feed as needing a background refresh - the
	//   page fires feedreader_refresh.php once, fire-and-forget, so visitors
	//   never wait for a slow feed (stale-while-revalidate).
	// Stale feed without any stored copy (first load): fetch synchronously,
	//   because there would be nothing to serve otherwise.
	// $force = TRUE: always re-fetch from the source now (blocking). Used by
	//   the refresh endpoint, never while rendering a page.
	function getFeed($feedID, $force = FALSE)
	{
		$feedID = (int) $feedID;

		$this->readFeedList();				// Make sure we've got the feed data.

		if (!isset($this->feedList[$feedID]))
		{
			if (FEEDREADER_DEBUG) echo "Invalid feed number: {$feedID}<br />";
			return FALSE;
		}

		if ($force === TRUE)
		{
			$this->loadFeedData($feedID);	// Keep the stored copy in memory if the fetch fails
			$this->fetchFeed($feedID);
		}
		else
		{
			$this->loadFeedData($feedID);	// Get the stored copy from the DB (once per request)

			if ($this->needsRefresh($feedID))
			{
				if ($this->newsList[$feedID]['feedreader_data'] === '')
				{
					// No stored copy at all (first load, or the last fetch
					// failed before anything was ever saved): fetch now.
					$this->fetchFeed($feedID);
				}
				else
				{
					// Serve the stored (stale) copy right away; the page's
					// background refresh request will update it. Never blocks.
					$this->staleFeeds[$feedID] = TRUE;
				}
			}
		}

		if (empty($this->newsList[$feedID]['feedreader_data']))
		{
			return FALSE;
		}

		return e107::unserialize($this->newsList[$feedID]['feedreader_data']);
	}


	// True when a feed is past its update interval. updateint is in SECONDS
	// (admin field "Update interval in seconds", e.g. 3600 = every hour) -
	// the same unit the pre-1.2 cache code used (updateint/60 = cache age in
	// minutes). Values below 60 fall back to the old 1-minute minimum.
	public function needsRefresh($feedID)
	{
		$feedID = (int) $feedID;

		$this->readFeedList();

		if (!isset($this->feedList[$feedID]))
		{
			return FALSE;
		}

		$seconds = (int) $this->feedList[$feedID]['feedreader_updateint'];
		if ($seconds < 60)
		{
			$seconds = 60;
		}

		$lastFetched = isset($this->newsList[$feedID]['feedreader_timestamp'])
			? (int) $this->newsList[$feedID]['feedreader_timestamp']
			: 0;

		return ($lastFetched + $seconds) < time();
	}


	// Loads the (potentially large) feed body from the DB into memory once.
	private function loadFeedData($feedID)
	{
		if (isset($this->newsList[$feedID]['feedreader_data']))
		{
			return;		// Already loaded (or just set by a fetch)
		}

		$sql = e107::getDb();
		$sql->select('feedreader', 'feedreader_data', 'feedreader_id = '.(int) $feedID);
		$row = $sql->fetch();

		$this->newsList[$feedID]['feedreader_data'] = (is_array($row) && isset($row['feedreader_data'])) ? (string) $row['feedreader_data'] : '';
	}


	// Fetches a single feed from its source and stores the result in the DB
	// (and in memory). Blocking - only ever called for first loads and from
	// the background refresh endpoint, never while a visitor waits for a page.
	private function fetchFeed($feedID)
	{
		$sql = e107::getDb();

		$tp = e107::getParser();

		if (FEEDREADER_DEBUG)
		{
			e107::getLog()->addEvent(10, debug_backtrace(), "DEBUG", "Feedreader update", "Refresh item: ".$feedID, FALSE, LOG_TO_ROLLING);
		}

		$xml = e107::getXml();
		require_once(e_HANDLER.'magpie_rss.php');

		$dbData = array();		// In case we need to update DB

		$rawData = $xml->getRemoteFile($this->feedList[$feedID]['feedreader_url']);
		$rss = $rawData ? new MagpieRSS($rawData) : null;

		if($rss !== null && $rss->feed_type !== null && ($rss->ERROR === '' || $rss->items !== array()))
		{
			list($feedreader_image, $feedreader_showmenu, $feedreader_showmain) = explode("::", $this->feedList[$feedID]['feedreader_image']);

			$temp['channel'] = $rss->channel;

			if (($feedreader_showmenu == 0) || ($feedreader_showmain == 0))
			{
				$temp['items'] = $rss->items;		// Unlimited items
			}
			else
			{
				$temp['items'] = array_slice($rss->items, 0, max($feedreader_showmenu, $feedreader_showmain));		// Limited items
			}

			$feedreader_des = FALSE;

			if($this->feedList[$feedID]['feedreader_description'] == 'default')
			{
				$temp['feedreader_description'] = 'default';		// This prevents db writes if no better data found

				if($rss->channel['description'])
				{
					$feedreader_des = $tp->toDB($rss->channel['description']);
					$temp['feedreader_description'] = $feedreader_des;
				}
				elseif($rss->channel['tagline'])
				{
					$feedreader_des = $tp->toDB($rss->channel['tagline']);
					$temp['feedreader_description'] = $feedreader_des;
				}

				if ($temp['feedreader_description'] != $this->feedList[$feedID]['feedreader_description'])
				{	// Need to write updated feed description to DB
					$this->feedList[$feedID]['feedreader_description'] = $temp['feedreader_description'];
					$dbData['feedreader_description'] = $temp['feedreader_description'];
				}
			}

			$temp['channel_image'] = array(
				'link'  => varset($rss->image['link'], ''),
				'url'   => varset($rss->image['url'], ''),
				'title' => varset($rss->image['title'], ''),
			);

			$serializedArray = e107::serialize($temp, 'json');
			$dbData['feedreader_data'] = $serializedArray;
			unset($rss);
		}
		else
		{
			$reason = ($rss === null) ? $xml->getLastErrorMessage() : $rss->ERROR;
			e107::getDebug()->log("FeedReader Update Failed: Item #".$feedID." ".(($reason === '') ? 'The answer has no RSS or Atom root.' : $reason));
		}

		// Record the fetch attempt - success or failure - so an expired feed
		// is never re-fetched on every single page load. On failure the
		// previously stored copy (if any) is kept and served as stale data
		// until the next interval passes (anti-hammer for dead feeds).
		$now = time();
		$dbData['feedreader_timestamp'] = $now;
		$this->newsList[$feedID]['feedreader_timestamp'] = $now;

		if (isset($dbData['feedreader_data']))
		{
			$this->newsList[$feedID]['feedreader_data'] = $dbData['feedreader_data'];
		}

		if (count($dbData))
		{
			// Classic API - available on e107 2.3.x and 2.4.x alike
			// (QueryBuilder is 2.4-only and must not be used here).
			// NOTE: update()'s third parameter is $debug, NOT a where
			// clause - the condition goes as a 'WHERE' key INSIDE the
			// data array. Without it the update hits EVERY row (this
			// once overwrote all feeds with one feed's data).
			$dbData['WHERE'] = 'feedreader_id = '.(int) $feedID;
			if (false === $sql->update('feedreader', $dbData))
			{
				if (FEEDREADER_DEBUG) echo "Unable to save feed data in database.<br />";
			}
		}
	}


	/**
	 * Export all feeds designated for the reader (active = 2 or 3) as a single
	 * JSON-ready array for the three pane front end.
	 *
	 * Returns: array( 'feeds' => [ ... ], 'now' => time() [ , 'refresh' => array( 'url' => ..., 'stale' => [ids] ) ] )
	 * Each feed: id, title, description, link, color, image, lastbuild, items[]
	 * Each item: id, title, link, summary, body, author, at
	 * 'refresh' is only present when one or more feeds were served stale; the
	 * page JS then fires 'url' once, fire-and-forget, to update them.
	 */
	/**
	 * Make sure the feedreader_starred table exists. Needed because the
	 * plugin may have been installed by manual file copy (no plugin-manager
	 * SQL run). CREATE TABLE IF NOT EXISTS is cheap; we run it at most once
	 * per request ($starredTableReady) and only for logged-in users.
	 */
	private function ensureStarredTable()
	{
		if ($this->starredTableReady === TRUE)
		{
			return TRUE;
		}

		$prefix = defined('MPREFIX') ? MPREFIX : 'e107_';
		$sql = 'CREATE TABLE IF NOT EXISTS `'.$prefix."feedreader_starred` (\n"
			."  `starred_id` int(10) unsigned NOT NULL auto_increment,\n"
			."  `feedreader_user` int(10) unsigned NOT NULL default '0',\n"
			."  `item_id` char(32) NOT NULL default '',\n"
			."  `feed_id` int(10) unsigned NOT NULL default '0',\n"
			."  `title` varchar(255) NOT NULL default '',\n"
			."  `link` varchar(500) NOT NULL default '',\n"
			."  `summary` text NOT NULL,\n"
			."  `body` longtext NOT NULL,\n"
			."  `author` varchar(150) NOT NULL default '',\n"
			."  `at` int(10) unsigned NOT NULL default '0',\n"
			."  `starred_at` int(10) unsigned NOT NULL default '0',\n"
			."  PRIMARY KEY (`starred_id`),\n"
			."  UNIQUE KEY `user_item` (`feedreader_user`, `item_id`),\n"
			."  KEY `user_starred` (`feedreader_user`, `starred_at`)\n"
			.") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

		$db = e107::getDb();
		$this->starredTableReady = ($db->db_Query($sql) !== FALSE);

		return $this->starredTableReady;
	}

	/**
	 * Starred items for a logged-in user, keyed by item id (used to flag
	 * items in the regular feeds). Ordered newest-star first.
	 *
	 * @param int $uid
	 * @return array item_id => row
	 */
	public function getStarredForUser($uid)
	{
		$uid = (int) $uid;
		$out = array();
		if ($uid < 1 || !$this->ensureStarredTable())
		{
			return $out;
		}

		// NOTE: classic select()/fetch() API - works on e107 2.3.x AND 2.4.x
		// (the 2.4-only QueryBuilder silently returned no rows with the
		// qualified 'feedreader_starred.*' form).
		$sql = e107::getDb();
		$sql->select('feedreader_starred', '*', 'feedreader_user = ' . (int) $uid);

		while ($row = $sql->fetch())
		{
			$itemId = isset($row['item_id']) ? (string) $row['item_id'] : '';
			if (preg_match('/^[a-f0-9]{32}$/', $itemId))
			{
				$out[$itemId] = $row;
			}
		}

		return $out;
	}

	/**
	 * Star / unstar an item for a logged-in user.
	 *
	 * The client is untrusted: every field is re-sanitised and length-capped
	 * server-side before it touches the database. A "star" deletes any
	 * existing row first and inserts a fresh one (which also bumps the
	 * star timestamp so "read later" stays newest-first).
	 *
	 * @param int    $uid     logged-in user id (>= 1)
	 * @param string $itemId  32-char hex item id
	 * @param string $action  'star' or 'unstar'
	 * @param array  $item    client-supplied snapshot: title, link, summary, body, author, at, feedId
	 * @return bool TRUE on success
	 */
	public function setStarred($uid, $itemId, $action, $item)
	{
		$uid = (int) $uid;
		$itemId = (string) $itemId;
		$action = (string) $action;

		if ($uid < 1 || !preg_match('/^[a-f0-9]{32}$/', $itemId))
		{
			return FALSE;
		}
		if ($action !== 'star' && $action !== 'unstar')
		{
			return FALSE;
		}
		if (!is_array($item))
		{
			$item = array();
		}

		if (!$this->ensureStarredTable())
		{
			return FALSE;
		}

		$sql = e107::getDb();

		// $itemId is validated 32-char hex above - safe to inline.
		$delWhere = 'feedreader_user = ' . (int) $uid." AND item_id = '".$itemId."'";

		if ($action === 'unstar')
		{
			// Deleting zero rows is a success: unstar is idempotent.
			return ($sql->delete('feedreader_starred', $delWhere) !== FALSE);
		}

		// --- star: build a sanitised snapshot ---------------------------------
		$title   = mb_substr(trim(strip_tags((string) varset($item['title'], ''))), 0, 255);
		$link    = mb_substr(trim(strip_tags((string) varset($item['link'], ''))), 0, 500);
		$summary = mb_substr(trim(strip_tags((string) varset($item['summary'], ''))), 0, 600);
		$author  = mb_substr(trim(strip_tags((string) varset($item['author'], ''))), 0, 150);
		$at      = (isset($item['at']) && (int) $item['at'] > 0) ? (int) $item['at'] : 0;
		$feedId  = (isset($item['feedId']) && (int) $item['feedId'] > 0) ? (int) $item['feedId'] : 0;

		$body = $this->sanitizeHtml((string) varset($item['body'], ''));
		if (strlen($body) > 100000)
		{
			$body = substr($body, 0, 100000);
		}

		// delete-then-insert: re-starring bumps starred_at (read-later order)
		$sql->delete('feedreader_starred', $delWhere);

		return (bool) $sql->insert('feedreader_starred', array(
			'feedreader_user' => $uid,
			'item_id'         => $itemId,
			'feed_id'         => $feedId,
			'title'           => $title,
			'link'            => $link,
			'summary'         => $summary,
			'body'            => $body,
			'author'          => $author,
			'at'              => $at,
			'starred_at'      => time(),
		));
	}

	/**
	 * Save a (starred) feed article as a real e107 news item, published
	 * immediately. Only callers that passed the news permission check
	 * (Admin permissions H|H0|H1) should reach this - the endpoint
	 * feedreader_savearticle.php enforces that.
	 *
	 * The client is untrusted: title/body/summary are re-sanitised and
	 * length-capped here. The write itself goes through e107's own
	 * news::submit_item() so SEF urls, dupe checks, admin logging,
	 * events and cache clearing all behave exactly like the news admin.
	 *
	 * @param array $item title, link, summary, body, at
	 * @return int|FALSE new news_id or FALSE on failure
	 */
	public function saveItemAsNews($item)
	{
		if (!is_array($item))
		{
			return FALSE;
		}

		$title   = mb_substr(trim(strip_tags((string) varset($item['title'], ''))), 0, 255);
		$link    = mb_substr(trim(strip_tags((string) varset($item['link'], ''))), 0, 500);
		$summary = mb_substr(trim(strip_tags((string) varset($item['summary'], ''))), 0, 500);
		$body    = $this->sanitizeHtml((string) varset($item['body'], ''));
		if (strlen($body) > 100000)
		{
			$body = substr($body, 0, 100000);
		}

		if ($title === '' || $link === '')
		{
			return FALSE;
		}

		// First news category (lowest id). If the site has no categories
		// there is nowhere to put the article - fail cleanly. Classic API
		// (QueryBuilder is 2.4-only); the minimum is taken in PHP so no
		// ORDER BY clause is needed.
		$sql = e107::getDb();
		$catId = 0;
		$sql->select('news_category', 'category_id', '');
		while ($row = $sql->fetch())
		{
			$cid = (int) $row['category_id'];
			if ($cid > 0 && ($catId === 0 || $cid < $catId))
			{
				$catId = $cid;
			}
		}
		if ($catId < 1)
		{
			return FALSE;
		}

		// Always credit the source in the article body.
		$safeLink = htmlspecialchars($link, ENT_QUOTES, 'UTF-8');
		if ($body !== '')
		{
			$body .= "\n";
		}
		$body .= '<p><em>Source: </em><a href="' . $safeLink . '" rel="nofollow noopener">' . $safeLink . '</a></p>';

		// Keep the original publication date for chronology; publish now.
		$at = (isset($item['at']) && (int) $item['at'] > 0) ? (int) $item['at'] : time();

		if (!class_exists('news'))
		{
			require_once(e_HANDLER . 'news_class.php');
		}
		$model = new news;

		$news = array(
			'news_id'               => 0,
			'news_title'            => $title,
			'news_sef'              => '',						// submit_item generates it
			'news_body'             => $body,
			'news_extended'         => '',
			'news_meta_keywords'    => '',
			'news_meta_description' => $summary,
			'news_datestamp'        => $at,
			'news_author'           => 0,						// submit_item falls back to USERID
			'news_category'         => $catId,
			'news_allow_comments'   => 1,
			'news_start'            => time(),					// published immediately
			'news_end'              => 0,
			// '0' = e107 user class "Everybody" - the same value the news
			// admin form writes. An EMPTY string would make the front page
			// membership filter skip the item (it shows in the category
			// list, but not on the news front page).
			'news_class'            => '0',
			// '0' = default render type. The news front page only lists
			// items whose render type contains '0' or '1'
			// (FIND_IN_SET), so an empty string here would HIDE the item
			// from the news front page entirely.
			'news_render_type'      => '0',
			'news_summary'          => $summary,
			'news_thumbnail'        => '',
			'news_sticky'           => 0,
		);

		$result = $model->submit_item($news);

		if (is_array($result) && empty($result['error']) && !empty($result['news_id']))
		{
			return (int) $result['news_id'];
		}

		return FALSE;
	}

	function getAllFeedsJson()
	{
		$tp = e107::getParser();
		$this->readFeedList();

		// Starred-in-database is a logged-in-user feature. Anonymous visitors
		// keep their browser-local stars, so NO 'starred' key is sent for
		// them (the JS treats a missing key as "keep localStorage state";
		// sending false would wipe their local stars).
		$uid = (defined('USERID') && (int) USERID > 0) ? (int) USERID : 0;
		$starredMap = array();
		if ($uid > 0)
		{
			$starredMap = $this->getStarredForUser($uid);
		}

		$feeds = array();
		$idx = 0;
		$liveItems = array();	// every item served in a real feed this request, by id

		foreach($this->feedList as $frID => $feed)
		{
			// Reader shows feeds designated for the main page (2) or both (3)
			if ($feed['feedreader_active'] != 2 && $feed['feedreader_active'] != 3)
			{
				continue;
			}

			if (!($rss = $this->getFeed($frID)))
			{
				continue;
			}

			// Items to show (reuse the 'showmain' config stored in feedreader_image)
			$showmain = 10;
			if (!empty($feed['feedreader_image']))
			{
				$parts = explode("::", $feed['feedreader_image']);
				if (isset($parts[2]) && (int)$parts[2] > 0)
				{
					$showmain = (int)$parts[2];
				}
			}

			$color = $this->palette[$idx % count($this->palette)];
			$idx++;

			$channel = varset($rss['channel'], array());

			// varset() takes its first argument BY REFERENCE: a "?? ''" expression
			// cannot be passed by reference (fatal in PHP 8), and a plain
			// $channel['key'] would warn when the key is missing.
			// null (not '') so varset() applies its default when the key is missing.
			$chanTitle = isset($channel['title']) ? $channel['title'] : null;
			$chanDesc  = isset($channel['description']) ? $channel['description'] : null;
			$chanLink  = isset($channel['link']) ? $channel['link'] : null;

			$feedTitle = html_entity_decode(varset($chanTitle, $feed['feedreader_name']), ENT_QUOTES, 'UTF-8');
			$feedDesc  = html_entity_decode(varset($chanDesc, $feed['feedreader_description']), ENT_QUOTES, 'UTF-8');
			$feedLink  = html_entity_decode(varset($chanLink, $feed['feedreader_url']), ENT_QUOTES, 'UTF-8');
			if (empty($feedLink) || $feedLink === '/')
			{
				$feedLink = $feed['feedreader_url'];
			}

			$feedImage = $this->getFeedImageUrl($feed, varset($rss['channel_image'], array()));

			$items = array();
			$maxItems = min($showmain, count($rss['items']));

			for ($i = 0; $i < $maxItems; $i++)
			{
				$item = $rss['items'][$i];

				$title  = html_entity_decode(varset($item['title'], ''), ENT_QUOTES, 'UTF-8');
				$link   = html_entity_decode(varset($item['link'], ''), ENT_QUOTES, 'UTF-8');
				$author = html_entity_decode(varset($item['author'], ''), ENT_QUOTES, 'UTF-8');

				$rawDesc = varset($item['description'], '');

				// Remote feed bodies often contain relative links (e.g.
				// /media/img/x.jpg) which would resolve against OUR site.
				// Re-base them onto the feed's own host below.
				$base = ($link !== '') ? $link : $feedLink;
				$body    = $this->absolutizeUrls($this->sanitizeHtml($rawDesc), $base);

				$plain = preg_replace("#\[[a-z0-9=]+\]|\[\/[a-z]+\]|\{[A-Z_]+\}#si", "", strip_tags($rawDesc));
				$summary = trim($tp->text_truncate(html_entity_decode($plain, ENT_QUOTES, 'UTF-8'), 160, '…'));

				// Publish timestamp. e107's magpie handler normalises RSS
				// (pubDate / dc:date) and Atom (published/updated/...) item dates
				// into a pre-parsed unix timestamp 'date_timestamp'; fall back to
				// the raw date fields for older cached data.
				$at = 0;
				if (!empty($item['date_timestamp']) && (int)$item['date_timestamp'] > 0)
				{
					$at = (int)$item['date_timestamp'];
				}
				else
				{
					$srcDate = '';
					if (!empty($item['pubdate']))
					{
						$srcDate = $item['pubdate'];
					}
					elseif (!empty($item['pubDate']))
					{
						$srcDate = $item['pubDate'];
					}
					elseif (!empty($item['dc']['date']))
					{
						$srcDate = $item['dc']['date'];
					}
					if ($srcDate && ($ts = strtotime((string)$srcDate)) !== false)
					{
						$at = (int)$ts;
					}
				}

				$itemId = $this->itemId($frID, $item);

				$out = array(
					'id'      => $itemId,
					'title'   => $title,
					'link'    => $link,
					'summary' => $summary,
					'body'    => $body,
					'author'  => $author,
					'at'      => $at,
				);
				if ($uid > 0)
				{
					$out['starred'] = isset($starredMap[$itemId]);
				}
				$items[] = $out;
				$liveItems[$itemId] = $out;
			}

			$feeds[] = array(
				'id'          => (int)$frID,
				'title'       => $feedTitle,
				'description' => $feedDesc,
				'link'        => $feedLink,
				'color'       => $color,
				'image'       => $feedImage,
				'lastbuild'   => varset($rss['channel']['lastbuilddate'], ''),
				'items'       => $items,
			);
		}

		// Logged-in users: the pseudo-feed with id 0 ("Saved articles") lists
		// ALL of the user's starred items - the ones that are still in a live
		// feed (reusing the live data, duplicates accepted by design) AND the
		// ones that rotated out (from their stored snapshot, so "read later"
		// keeps working after the feed moved on).
		if ($uid > 0)
		{
			$saved = array();
			foreach ($starredMap as $itemId => $row)
			{
				if (is_array(varset($liveItems[$itemId], null)))
				{
					// Still in a live feed: list the live item here too. No
					// 'read' key - read state stays browser-local, same as the
					// copy in its own feed.
					$it = $liveItems[$itemId];
					$it['srcFeedId'] = (int) varset($row['feed_id'], 0);
					$saved[] = $it;
					continue;
				}
				$saved[] = array(
					'id'      => $itemId,
					'title'   => (string) varset($row['title'], ''),
					'link'    => (string) varset($row['link'], ''),
					'summary' => (string) varset($row['summary'], ''),
					'body'    => (string) varset($row['body'], ''),
					'author'  => (string) varset($row['author'], ''),
					'at'      => (int) varset($row['at'], 0),
					// Source attribution ONLY (which feed the article came
					// from). Deliberately NOT called 'feedId': the JS
					// flattening assigns feedId = the CONTAINING feed's id
					// (0 = this pseudo-feed) and an item-level 'feedId'
					// would override it - that made the "Saved articles"
					// list render empty (feedId filter matched nothing).
					'srcFeedId' => (int) varset($row['feed_id'], 0),
					'starred' => TRUE,
					'saved'   => TRUE,
					'read'    => TRUE,	// archive always counts as read
				);
			}

			if ($saved)
			{
				// newest-star first
				usort($saved, function($a, $b) use ($starredMap)
				{
					$atA = isset($starredMap[$a['id']]['starred_at']) ? (int) $starredMap[$a['id']]['starred_at'] : 0;
					$atB = isset($starredMap[$b['id']]['starred_at']) ? (int) $starredMap[$b['id']]['starred_at'] : 0;
					return $atB <=> $atA;
				});

				$savedLabel = defined('FRLF_35') ? FRLF_35 : 'Saved articles';
				array_unshift($feeds, array(
					'id'          => 0,
					'title'       => $savedLabel,
					'description' => '',
					'link'        => '',
					'color'       => '#b45ae8',
					'image'       => '',
					'lastbuild'   => '',
					'saved'       => TRUE,
					'items'       => $saved,
				));
			}
		}

		$result = array(
			'feeds' => $feeds,
			'now'   => time(),
		);

		if ($uid > 0)
		{
			$result['user'] = $uid;
			$result['starUrl'] = e_PLUGIN_ABS.'feedreader/feedreader_star.php';
		}

		// One or more feeds were served stale (past their update interval):
		// tell the page's JS to fire a single fire-and-forget request that
		// refreshes them in the background. The next page view is then fresh.
		if (!empty($this->staleFeeds))
		{
			$result['refresh'] = array(
				'url'   => e_PLUGIN_ABS.'feedreader/feedreader_refresh.php',
				'stale' => array_values(array_map('intval', array_keys($this->staleFeeds))),
			);
		}

		return $result;
	}


	/**
	 * Stable unique id for a feed item (md5 of feed id + guid/link/title) so
	 * read/star state and menu deep links stay valid across feed refreshes.
	 */
	public function itemId($frID, $item)
	{
		$idSrc = $frID . '|' . (varset($item['guid'], '') ?: varset($item['link'], '') ?: varset($item['title'], ''));
		return md5($idSrc);
	}


	/**
	 * Resolve the image URL for a feed: a custom path if set, otherwise the
	 * image the feed itself supplied, otherwise empty.
	 */
	public function getFeedImageUrl($feed, $channelImage)
	{
		$imagePart = '';
		if (!empty($feed['feedreader_image']))
		{
			$imagePart = explode("::", $feed['feedreader_image'])[0];
		}

		$tp = e107::getParser();

		if ($imagePart !== '' && $imagePart !== 'default')
		{
			return $tp->toUrlAttribute($imagePart);
		}

		// 'default' or empty -> use the feed's own image if present
		if (!empty($channelImage['url']))
		{
			return $tp->toUrlAttribute($channelImage['url']);
		}

		return '';
	}


	/**
	 * Re-base relative src/href values (e.g. /media/img/x.jpg) onto the
	 * feed's own host, so images and links in remote feed bodies load from
	 * the source website instead of from this one. Absolute (http/https),
	 * protocol-relative (//), data:, mailto: and anchor values are left
	 * untouched.
	 */
	private function absolutizeUrls($html, $base)
	{
		if ($html === '' || $base === '')
		{
			return $html;
		}

		if (!preg_match('#^(https?://[^/]+)#i', $base, $m))
		{
			return $html;
		}

		$host = $m[1];

		return preg_replace_callback(
			'#(src|href)\s*=\s*(["\'])((?!(?:https?:|data:|mailto:|javascript:|//|\#))[^\s"\']*)\2#i',
			function ($match) use ($host)
			{
				return $match[1].'='.$match[2].$host.$match[3].$match[2];
			},
			$html
		);
	}


	/**
	 * Basic sanitiser for remote feed HTML: strip script/style/iframe/object/
	 * embed/form, inline event handlers and javascript: URLs. Feed content is
	 * external, so we keep only presentational markup.
	 */
	private function sanitizeHtml($html)
	{
		// Remove whole blocks
		$html = preg_replace('#<\s*(script|style|iframe|object|embed|form|link|meta)[^>]*>.*?<\s*/\s*\1\s*>#is', '', $html);
		// Remove self-closing / stray tags
		$html = preg_replace('#<\s*(script|style|iframe|object|embed|form|link|meta)[^>]*?/?>#is', '', $html);
		// Remove inline event handlers
		$html = preg_replace('#\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html);
		// Neutralise javascript: / data: in href & src
		$html = preg_replace('#(href|src)\s*=\s*(["\']?)\s*(javascript|data)\s*:[^"\'>\s]*\2#i', '$1=$2', $html);

		return trim($html);
	}
}
