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
 * Front page: the three pane RSS reader.
 * Gathers all active feeds (server side, with caching) and hands them to a
 * small vanilla JS app which renders the three panes.
 *
*/
if(!defined('e107_INIT'))
{
    require_once(__DIR__.'/../../class2.php');
}

if (!e107::isInstalled('feedreader'))
{
    e107::redirect();
    exit;
}

e107::includeLan(e_PLUGIN.'feedreader/languages/'.e_LANGUAGE.'_feedreader.php');
e107::includeLan(e_PLUGIN.'feedreader/languages/'.e_LANGUAGE.'_global.php');
// English fallback for site languages this plugin does not ship.
if (!defined('FRLF_1'))
{
    e107::includeLan(e_PLUGIN.'feedreader/languages/English_feedreader.php');
}
if (!defined('LAN_PLUGIN_FEEDREADER_NAME'))
{
    e107::includeLan(e_PLUGIN.'feedreader/languages/English_global.php');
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

/* ------------------------------------------------------------------ *
 *  Gather the feed data (server side) and the UI strings (localised)  *
 * ------------------------------------------------------------------ */
$data = $feedReader->getAllFeedsJson();

/* Web (browser) path to this plugin's assets. e_PLUGIN is a file-system
 * path, so it must not be used in an HTML src attribute.
 * The filemtime version query busts browser caches after an update - without
 * it a browser can keep running an old cached feedreader.js indefinitely. */
$frJsFile = e_PLUGIN.'feedreader/js/feedreader.js';
$frJsVer  = file_exists($frJsFile) ? '?v='.(int) filemtime($frJsFile) : '';
$frJsUrl  = (defined('e_PLUGIN_DIR_ABS') && e_PLUGIN_DIR_ABS !== '')
    ? e_PLUGIN_DIR_ABS.'js/feedreader.js'.$frJsVer
    : e_PLUGIN_ABS.'feedreader/js/feedreader.js'.$frJsVer;

$strings = array(
    'brand'          => LAN_PLUGIN_FEEDREADER_NAME,
    'allItems'       => FRLF_1,
    'article'        => FRLF_2,
    'articles'       => FRLF_26,
    'unread'         => FRLF_3,
    'filterUnread'   => FRLF_4,
    'filterStarred'  => FRLF_5,
    'filterAll'      => FRLF_6,
    'search'         => FRLF_7,
    'markRead'       => FRLF_8,
    'refresh'        => FRLF_9,
    'noArticle'      => FRLF_10,
    'noArticleSub'   => FRLF_11,
    'nothingHere'    => FRLF_12,
    'nothingSub'     => FRLF_13,
    'readOn'         => FRLF_14,
    'toggleTheme'    => FRLF_15,
    'backToArticles' => FRLF_16,
    'backToSources'  => FRLF_17,
    'source'         => FRLF_18,
    'sources'        => FRLF_27,
    'minRead'        => FRLF_19,
    'starOn'         => FRLF_20,
    'starOff'        => FRLF_21,
    'markReadAl'     => FRLF_22,
    'markUnreadAl'   => FRLF_23,
    'ago'            => FRLF_24,
    'saveNews'       => FRLF_36,
    'newsSaved'      => FRLF_37,
    'newsSaveFailed' => FRLF_38,
    'starFailed'     => FRLF_39,
    'savedFeedTip'   => FRLF_40,
    'savedFeedTitle' => FRLF_35,
);

$data['strings'] = $strings;

/* Logged-in users: CSRF token for the star/unstar endpoint
 * (getAllFeedsJson() only sets 'user' > 0 for logged-in users). */
if (isset($data['user']) && (int) $data['user'] > 0)
{
    $data['csrf'] = e107::getSession()->getFormToken();

    /* "Save as news article": only for admins with the news
     * create/edit permission (same H|H0|H1 codes as the news admin).
     * The endpoint feedreader_savearticle.php checks again. */
    if (e107::getUser()->checkAdminPerms('H|H0|H1'))
    {
        $data['canPostNews']   = true;
        $data['saveArticleUrl'] = e_PLUGIN_ABS.'feedreader/feedreader_savearticle.php';
    }
}

/* Preselect a feed and/or item if the page was opened from the menu
 * (?feed=ID&item=<id>). Item ids are hex md5 hashes, strip anything else. */
$data['preselect'] = isset($_GET['feed']) ? (int) $_GET['feed'] : null;
$preselectItem = preg_replace('/[^a-f0-9]/', '', varset($_GET['item'], ''));
$data['preselectItem'] = ($preselectItem !== '') ? $preselectItem : null;

$json = json_encode($data, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);

/* Inline the reader CSS so it is guaranteed to be in the <head> */
$cssFile = e_PLUGIN.'feedreader/css/feedreader.css';
if (file_exists($cssFile))
{
    e107::css('inline', file_get_contents($cssFile));
}

/* Admin setting "Theme colors" = "Follow the website (Bootstrap 5)":
 * inline the palette override so the reader picks up the site's
 * Bootstrap 5 theme colors (light/dark follow the site automatically). */
if (e107::getPlugConfig('feedreader')->get('feedreader_theme') == 'bootstrap')
{
    $bsCssFile = e_PLUGIN.'feedreader/css/feedreader_bootstrap.css';
    if (file_exists($bsCssFile))
    {
        e107::css('inline', file_get_contents($bsCssFile));
    }
}

require_once(HEADERF);

/* Inline SVG icons (Lucide-style strokes; same look as the icon set in
 * js/feedreader.js). No Font Awesome dependency - they render on any
 * theme, inherit currentColor and scale with font-size (.fr-ic CSS). */
$frIcons = array(
    'arrow-left'        => '<path d="M19 12H5"/><path d="m12 19-7-7 7-7"/>',
    'rotate-right'      => '<path d="M21 12a9 9 0 1 1-2.64-6.36L21 8"/><path d="M21 3v5h-5"/>',
    'magnifying-glass'  => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.35-4.35"/>',
    'check-double'      => '<path d="M18 6 7 17l-5-5"/><path d="m22 10-7.5 7.5L13 16"/>',
);
$frIcon = function ($name) use ($frIcons)
{
    return '<svg class="fr-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'.$frIcons[$name].'</svg>';
};

ob_start();
?>

<div class="fr-app" id="frApp" data-view="list">

    <!-- Pane 1: feed sources -->
    <aside class="fr-pane fr-sidebar" id="frSidebar" aria-label="Feed sources"></aside>

    <!-- Pane 2: article list -->
    <section class="fr-pane fr-list" aria-label="Articles">
        <header class="fr-list-head">
            <div class="fr-list-head-top">
                <button class="fr-icon-btn fr-only-narrow" id="frToFeeds" title="<?php echo htmlspecialchars($strings['backToSources'], ENT_QUOTES, 'UTF-8'); ?>" aria-label="<?php echo htmlspecialchars($strings['backToSources'], ENT_QUOTES, 'UTF-8'); ?>">
                    <?php echo $frIcon('arrow-left'); ?>
                </button>
                <div class="fr-list-title-wrap">
                    <h1 class="fr-list-title" id="frListTitle"><?php echo htmlspecialchars($strings['allItems'], ENT_QUOTES, 'UTF-8'); ?></h1>
                    <p class="fr-list-sub" id="frListSub"></p>
                </div>
                <button class="fr-icon-btn" id="frRefresh" title="<?php echo htmlspecialchars($strings['refresh'], ENT_QUOTES, 'UTF-8'); ?>" aria-label="<?php echo htmlspecialchars($strings['refresh'], ENT_QUOTES, 'UTF-8'); ?>">
                    <?php echo $frIcon('rotate-right'); ?>
                </button>
            </div>

            <div class="fr-search">
                <?php echo $frIcon('magnifying-glass'); ?>
                <input id="frSearch" type="search"
                       placeholder="<?php echo htmlspecialchars($strings['search'], ENT_QUOTES, 'UTF-8'); ?>"
                       aria-label="<?php echo htmlspecialchars($strings['search'], ENT_QUOTES, 'UTF-8'); ?>"
                       autocomplete="off" />
            </div>

            <div class="fr-filters" role="tablist" aria-label="Filter articles">
                <button class="fr-pill is-active" role="tab" aria-selected="true"  data-filter="all"><?php echo htmlspecialchars($strings['filterAll'], ENT_QUOTES, 'UTF-8'); ?></button>
                <button class="fr-pill" role="tab" aria-selected="false" data-filter="unread"><?php echo htmlspecialchars($strings['filterUnread'], ENT_QUOTES, 'UTF-8'); ?></button>
                <button class="fr-pill" role="tab" aria-selected="false" data-filter="starred"><?php echo htmlspecialchars($strings['filterStarred'], ENT_QUOTES, 'UTF-8'); ?></button>
                <button class="fr-pill fr-pill-ghost" id="frMarkAll" title="<?php echo htmlspecialchars($strings['markRead'], ENT_QUOTES, 'UTF-8'); ?>">
                    <?php echo $frIcon('check-double'); ?>
                </button>
            </div>
        </header>

        <ol class="fr-items" id="frItems"></ol>
    </section>

    <!-- Pane 3: article reader -->
    <main class="fr-pane fr-reader" id="frReader" aria-label="Article reader" tabindex="-1"></main>

</div>

<!-- Data handed to the JS app (application/json keeps it out of the global scope) -->
<script id="fr-data" type="application/json"><?php echo $json; ?></script>

<!-- Reader app -->
<script src="<?php echo $frJsUrl; ?>" defer></script>

<?php
/* One tablerender call (the newsfeed pattern): the theme uses its caption
 * for the page heading + breadcrumb, and renders the content as-is. */
e107::getRender()->tablerender(LAN_PLUGIN_FEEDREADER_NAME, ob_get_clean());

require_once(FOOTERF);
