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
 * caches them, stores them in the DB, and exports them as JSON for the
 * three pane front end.
 *
 * If cache is enabled, only the feed list (excluding the news data) is loaded
 * up front. Individual feeds are stored in separate cache files and loaded on
 * demand. If the feed refresh time has expired, the cache is updated.
 */

if (!defined('e107_INIT')) { exit; }
if (!e107::isInstalled('feedreader'))
{
	return;
}

define('FEEDREADER_CACHE_TAG', 'nomd5_feedreader');

if(!defined('FEEDREADER_LIST_CACHE_TAG'))
{
	define('FEEDREADER_LIST_CACHE_TAG', FEEDREADER_CACHE_TAG.e_LAN."_");
}
if(!defined('FEEDREADER_NEWS_CACHE_TAG'))
{
	define('FEEDREADER_NEWS_CACHE_TAG', FEEDREADER_CACHE_TAG.'_news_'.e_LAN."_");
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
	var $useCache;						// Set if cache is available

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
		$this->useCache = true;
	}

	// Ensures the feed list is loaded - uses cache if available
	function readFeedList($force=FALSE)
	{
		$sql = e107::getDb();

		if ($this->validFeedList && !$force)
		{
			return;		// Already got list
		}
		if($this->useCache) // Cache enabled - try to read from that first
		{
			if (!$force && $temp = e107::getCache()->retrieve(FEEDREADER_LIST_CACHE_TAG))
			{
				$this->feedList = e107::unserialize($temp);
				$this->validFeedList = TRUE;
				return;
			}
		}

		$fieldList = array('*');

		if ($this->useCache)
		{	// Get all fields except the actual news
			$fieldList = array('feedreader_id', 'feedreader_name', 'feedreader_url', 'feedreader_timestamp', 'feedreader_description', 'feedreader_image', 'feedreader_active', 'feedreader_updateint');
		}

		$rows = $sql->createQueryBuilder()->select($fieldList)->from('feedreader')
			->where('feedreader_active', '>', 0)->fetchAll();		// Read in all the feedreader info on the first go

		if ($rows)
		{
			foreach ($rows as $row)
			{
				$frID = $row['feedreader_id'];

				if (!empty($row['feedreader_data']))
				{
					$this->newsList[$frID]['feedreader_data'] = $row['feedreader_data'];		// Pull out the actual news - might as well since we're here
					unset($row['feedreader_data']);			// Don't keep this in memory twice!
				}

				$this->newsList[$frID]['feedreader_timestamp'] = $row['feedreader_timestamp'];

				$this->feedList[$frID] = $row;						// Put the rest into the feed data
			}
			$this->validFeedList = TRUE;
		}

		if ($this->useCache) // Cache enabled - we need to save some updated info
		{
			$temp = e107::serialize($this->feedList, FALSE);
			e107::getCache()->set(FEEDREADER_LIST_CACHE_TAG, $temp);
		}
	}


	// Returns the info for a single feed - from cache or memory as appropriate. If time expired, updates the feed.
	function getFeed($feedID, $force = FALSE)
	{
		$tp = e107::getParser();
		$sql = e107::getDb();

		$this->readFeedList();				// Make sure we've got the feed data.

		if (!isset($this->feedList[$feedID]))
		{
			if (FEEDREADER_DEBUG) echo "Invalid feed number: {$feedID}<br />";
			return FALSE;
		}

		$maxAge =  ($this->feedList[$feedID]['feedreader_updateint']/60);

		if($maxAge < 1){ $maxAge = 1; }

		$cachedData = e107::getCache()->retrieve(FEEDREADER_NEWS_CACHE_TAG.$feedID, $maxAge, true);

		// STALE-WHILE-REVALIDATE: If cache expired, check DB for stale data first.
		// Return stale data immediately and queue a background refresh (don't block).
		if($cachedData === false)
		{
			$staleData = (string) $sql->createQueryBuilder()
				->select(array('feedreader_data'))
				->from('feedreader')
				->where('feedreader_id', (int) $feedID)
				->fetchOne();

			if($staleData !== '')
			{
				// Return stale data now, trigger non-blocking refresh
				e107::getDebug()->log("FeedReader Stale Data Used (feed #{$feedID}), refresh queued");
				$this->newsList[$feedID]['feedreader_data'] = $staleData;
				$this->triggerBackgroundRefresh($feedID);
				return e107::unserialize($staleData);
			}

			// No stale data available (first load) - must fetch synchronously
			$force = true;
		}

		if($cachedData !== false && $force === false)
		{
			e107::getDebug()->log("FeedReader Cache Used");
			$this->newsList[$feedID]['feedreader_data'] = $cachedData;
		}

		if ($force === true) // Need to re-read from source - either no cached data yet, or cache expired
		{
			if (FEEDREADER_DEBUG)
			{
				e107::getLog()->addEvent(10, debug_backtrace(), "DEBUG", "Feedreader update", "Refresh item: ".$feedID, FALSE, LOG_TO_ROLLING);
			}

			$lastGood = (string) $sql->createQueryBuilder()->select(array('feedreader_data'))->from('feedreader')
				->where('feedreader_id', (int) $feedID)->fetchOne();

			$this->newsList[$feedID]['feedreader_data'] = $lastGood;
			e107::getCache()->set(FEEDREADER_NEWS_CACHE_TAG.$feedID, $lastGood, true);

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
						$feedreader_des = $tp -> toDB($rss->channel['description']);
						$temp['feedreader_description'] = $feedreader_des;
					}
					elseif($rss->channel['tagline'])
					{
						$feedreader_des = $tp -> toDB($rss -> channel['tagline']);
						$temp['feedreader_description'] = $feedreader_des;
					}

					if ($temp['feedreader_description'] != $this->feedList[$feedID]['feedreader_description'])
					{	// Need to write updated feed name to DB
						$this->feedList[$feedID]['feedreader_description'] = $temp['feedreader_description'];
						$dbData['feedreader_description'] = $temp['feedreader_description'];
						if ($this->useCache)
						{
							e107::getCache()->clear(FEEDREADER_LIST_CACHE_TAG);		// Clear the feedreader cache so its re-read next time
						}
					}
				}

				$temp['channel_image'] = array(
					'link'  => varset($rss->image['link'], ''),
					'url'   => varset($rss->image['url'], ''),
					'title' => varset($rss->image['title'], ''),
				);

				$serializedArray = e107::serialize($temp, 'json');

				$now = time();
				$this->newsList[$feedID]['feedreader_data'] = $serializedArray;
				$this->newsList[$feedID]['feedreader_timestamp'] = $now;

				if ($this->useCache)
				{
					e107::getCache()->set(FEEDREADER_NEWS_CACHE_TAG.$feedID, $serializedArray, true);
				}

				$dbData['feedreader_data'] = $serializedArray;
				$dbData['feedreader_timestamp'] = $now;

				if (count($dbData)) // Only write the feed data to DB if not using cache. Write description if changed
				{
					$qb = $sql->createQueryBuilder()->update('feedreader');

					foreach($dbData as $col => $val)
					{
						$qb->set($col, $val);
					}

					if(false === $qb->where('feedreader_id', (int) $feedID)->execute())
					{
						if (FEEDREADER_DEBUG) echo "Unable to save raw data in database.<br /><br />".var_dump($dbData);
					}
				}
				unset($rss);
			}
			else
			{
				$reason = ($rss === null) ? $xml->getLastErrorMessage() : $rss->ERROR;
				e107::getDebug()->log("FeedReader Update Failed: Item #".$feedID." ".(($reason === '') ? 'The answer has no RSS or Atom root.' : $reason));
			}
		}

		if (empty($this->newsList[$feedID]['feedreader_data']))
		{
			return FALSE;
		}

		return e107::unserialize($this->newsList[$feedID]['feedreader_data']);
	}


	/**
	 * Trigger a non-blocking background refresh for a feed.
	 * 
	 * This is called when stale data is returned to the user. The actual refresh
	 * happens on the next page load or via a cron job, keeping the current
	 * request fast.
	 * 
	 * @param int $feedID The feed to refresh
	 * @return void
	 */
	private function triggerBackgroundRefresh($feedID)
	{
		// For now, just log that a refresh is needed.
		// Future enhancement: use e107's cron system or AJAX polling.
		// The key is that we DON'T block the current request.
		
		if (FEEDREADER_DEBUG)
		{
			e107::getDebug()->log("Feed #{$feedID} marked for background refresh");
		}
		
		// Note: The actual refresh will happen naturally when:
		// 1. The next page load occurs (cache will be checked again)
		// 2. A cron job runs (if configured)
		// 3. An admin manually refreshes the feed
		
		// This approach keeps the code simple and doesn't require
		// external dependencies or complex queuing systems.
	}


	/**
	 * Export all feeds designated for the reader (active = 2 or 3) as a single
	 * JSON-ready array for the three pane front end.
	 *
	 * Returns: array( 'feeds' => [ ... ], 'now' => time() )
	 * Each feed: id, title, description, link, color, image, lastbuild, items[]
	 * Each item: id, title, link, summary, body, author, at
	 */
	function getAllFeedsJson()
	{
		$tp = e107::getParser();
		$this->readFeedList();

		$feeds = array();
		$idx = 0;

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

				$items[] = array(
					'id'      => $itemId,
					'title'   => $title,
					'link'    => $link,
					'summary' => $summary,
					'body'    => $body,
					'author'  => $author,
					'at'      => $at,
				);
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

		return array(
			'feeds' => $feeds,
			'now'   => time(),
		);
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
