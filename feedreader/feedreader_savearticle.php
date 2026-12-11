<?php
/*
 * e107 CMS - Feed Reader plugin
 *
 * "Save as news article" endpoint (POST only).
 *
 * Takes a STARRED feed article snapshot from the reader and creates a real
 * e107 news item (published immediately) through e107's own news::submit_item().
 *
 * Access: logged-in users ONLY, and only those with the news admin
 * permissions (create/edit news = H|H0|H1). Everyone else gets a 403.
 * CSRF-protected like the star endpoint.
 *
 * Echoes the new news_id on success, '0' on failure.
 */

if(!defined('e107_INIT'))
{
	require_once(__DIR__.'/../../class2.php');
}

if (!e107::isInstalled('feedreader'))
{
	exit;
}

// Logged-in users only
$frUid = (defined('USERID') && (int) USERID > 0) ? (int) USERID : 0;
if ($frUid < 1)
{
	header('HTTP/1.0 403 Forbidden');
	exit('0');
}

// News permission: create or edit news items (same codes the news admin
// area uses). checkAdminPerms() is the front-end-safe alternative to
// getperms() (which requires the admin area).
if (!e107::getUser()->checkAdminPerms('H|H0|H1'))
{
	header('HTTP/1.0 403 Forbidden');
	exit('0');
}

// POST only
if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] !== 'POST')
{
	header('HTTP/1.0 403 Forbidden');
	exit('0');
}

// CSRF check
$token = isset($_POST['csrf']) ? (string) $_POST['csrf'] : '';
if ($token === '' || !e107::getSession()->checkFormToken($token))
{
	header('HTTP/1.0 403 Forbidden');
	exit('0');
}

if(!class_exists('feedreaderClass'))
{
	require_once(e_PLUGIN.'feedreader/feedreader_functions.php');
}

$feedReader = new feedreaderClass;

$item = array();
if (isset($_POST['item']) && is_string($_POST['item']) && $_POST['item'] !== '')
{
	$decoded = json_decode($_POST['item'], TRUE);
	if (is_array($decoded))
	{
		$item = $decoded;
	}
}

$newsId = $feedReader->saveItemAsNews($item);

echo ($newsId !== FALSE) ? (string) $newsId : '0';