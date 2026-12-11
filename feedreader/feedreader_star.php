<?php
/*
 * e107 CMS - Feed Reader plugin
 *
 * Star / unstar endpoint for logged-in users (POST only).
 * The reader's JS posts the item snapshot here; the class re-sanitises
 * and stores it in the feedreader_starred table so "read later" survives
 * the feed rotating the article out.
 *
 * Echoes '1' on success, '0' on failure. Anonymous visitors never reach
 * this endpoint (the JS only calls it when logged in); guests also keep
 * their stars in the browser's localStorage as before.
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

$action = isset($_POST['action']) ? (string) $_POST['action'] : '';
$itemId = isset($_POST['id']) ? (string) $_POST['id'] : '';

$item = array();
if (isset($_POST['item']) && is_string($_POST['item']) && $_POST['item'] !== '')
{
	$decoded = json_decode($_POST['item'], TRUE);
	if (is_array($decoded))
	{
		$item = $decoded;
	}
}

$ok = $feedReader->setStarred($frUid, $itemId, $action, $item);

echo $ok ? '1' : '0';