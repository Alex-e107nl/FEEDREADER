# Feed Reader — e107 plugin

A **three pane RSS feed reader** for [e107](https://e107.org) 2.3.13+, styled with
Bootstrap 5.3. It fetches your favourite news feeds server-side (with caching),
and renders them in a modern three pane reading experience:

**feed sources | article list | full article** — responsive down to a single
column on phones.

---

## Features

- **Three pane reader** — sources, article list and full article text, side by
  side. On narrow screens the panes switch like mobile tabs.
- **Multiple feeds** — add as many RSS/Atom feeds as you like, each with its
  own name, image, description, update interval and visibility.
- **Fast, self-refreshing feeds** — feeds are fetched on the server and kept fresh per the
  configured update interval (per-feed, e.g. every hour), so the front page
  stays fast. Feed data lives in the plugin's own database table - there is
  no separate cache to go stale, and expired feeds are refreshed in the
  background by a tiny fire-and-forget request.
- **Search & filters** — full text search plus All / Unread / Starred filters
  and a "mark all as read" button.
- **Read & starred per visitor** — reading and star state is stored in the
  visitor's browser (`localStorage`), no database writes, nothing shared
  between visitors.
- **Starred articles saved in the database ("read later")** — for logged-in
  users, stars are additionally stored server-side with a snapshot of the
  article (title, link, body). A *Saved articles* section at the top of
  pane 1 lists **all** starred articles — also while they are still in
  their feed — and keeps them readable even after the feed has rotated
  them out (from the stored snapshot). Unstarring removes the saved copy;
  the article simply stays in its feed. Anonymous visitors keep the
  browser-local stars.
- **Save as news article** — admins with the news create/edit permission
  can turn a starred article into a real, immediately published e107 news
  item (cleaned content + source link, original date, your account as
  author) with one click.
- **Dates** — the article list is sorted newest first and every article shows
  its publication date (list + article view, with a friendly "x hours ago"
  style).
- **Light/dark mode** — the reader follows the website's light/dark mode
  automatically; the button in pane 1 lets individual users override it
  (auto / light / dark).
- **Theme colors** — admin setting to keep the reader's own palette **or**
  follow the colors of the site's Bootstrap 5 theme (see
  [Theme colors](#theme-colors)).
- **Menu placement** — show any feed as a classic menu in an e107 menu slot,
  and select **per menu** which feed it shows (Menu Manager → parameters).
- **Deep links** — menu items can open the reader directly on a specific
  article.
- **Sanitized feed content** — remote feed HTML is cleaned (scripts, iframes,
  forms, `on*` handlers and executable URL schemes removed) and relative
  images/links are re-based to the source website.
- **Languages** — English + Dutch (flat language files with English fallback,
  easy to extend).
- **Zero icon dependencies** — all icons are inline SVG (Lucide-style strokes)
  baked into the markup: no Font Awesome or icon-font loading, they render
  identically on every theme and inherit the reader's colors.

## Requirements

- e107 CMS **2.3.13** or newer
- PHP **8.x** (tested on PHP 8.3)
- A **Bootstrap 5.3** based theme (required for the
  "Follow the website (Bootstrap 5)" theme mode; any other theme simply keeps
  the reader's default palette)

## Installation

1. Upload the `feedreader` folder to `e107_plugins/`.
2. **Admin → Plugins → Plugin Manager** → install *Feed Reader*.
3. **Admin → Feed Reader → Manage** → *Create* your feeds.

A front page link (*Feed Reader*) is registered automatically.

## Administration

### Feeds (Manage / Create / Edit)

| Field | Meaning |
| --- | --- |
| **Title** | A name to identify the feed. |
| **URL** | The address of the RSS/Atom feed. |
| **Path to image** | `default` uses the image the feed defines; otherwise a path to your own image (or leave empty for none). |
| **Description** | `default` uses the feed's own description; otherwise your own short text. |
| **Update interval (seconds)** | How often the server re-fetches the feed (3600 = every hour, 86400 = every day). |
| **Activation** | Where the feed is shown: **Nowhere (inactive)**, **In menu only**, **In reader only**, or **In both menu and reader**. |
| **Number of items to show in menu** | Limits the items in the menu placement (0/blank = all). |
| **Number of items to show in reader** | Limits the items in the three pane reader (0/blank = all). |

### Settings (Theme colors)

| Option | Behaviour |
| --- | --- |
| **Feed Reader palette (default)** | The reader keeps its own, carefully designed light + dark palette. |
| **Follow the website (Bootstrap 5)** | The reader picks up the colors of your site theme (see below). |

## Using the reader

- **Pane 1 (sources)** — the feeds active in the reader; for logged-in
  users a *Saved articles* entry at the top lists all their starred
  articles. The button at the
  top-right cycles the theme: *auto (follow the website) → light → dark*.
- **Pane 2 (articles)** — all articles from the selected feed (or all feeds),
  sorted newest first, with publication date. Search box + All / Unread /
  Starred filters + a *mark all as read* button. The refresh button asks the
  server to update any feed that is past its update interval, then reloads.
- **Pane 3 (article)** — the full article text, with source and publication
  date. The round button toggles the read state, the star toggles the star.

Read and star state is per browser (`localStorage` key `fr_state_v1`) — every
visitor keeps their own place.

Deep links: `feedreader.php?feed=ID` opens a specific feed, and
`feedreader.php?feed=ID&item=<id>` opens a specific article (used by the menu).

## Menu placement

1. **Admin → Menus → Menu Manager** → activate the *Feed Reader* menu and
   place it in a menu slot.
2. (Optional) In the menu's **parameters**, use **Select feed** to choose one
   feed for that menu instance (default: all feeds active in the menu).
3. The menu shows the channel image, the channel title (linking to the
   source), the feed items (up to the configured number) and a *Last updated:*
   footer with an *Open in reader* link. The channel image is displayed as a
   fixed 48×48 icon next to the title, so any feed image size renders
   cleanly and the title wraps (instead of stacking) on narrow screens.

Feeds set to *In reader only* do not appear in "all feeds" menus, but can be
selected explicitly through the per-menu parameter and link deep into the
reader.

## Theme colors

The reader is fully themed with CSS custom properties (`--fr-*`). The default
palette ships in `css/feedreader.css` (light + dark).

The *Follow the website (Bootstrap 5)* option inlines one extra, small
stylesheet (`css/feedreader_bootstrap.css`) after the default one. It simply
re-points the reader's variables at the standard Bootstrap 5 theme variables:

| Reader variable | Bootstrap 5 variable |
| --- | --- |
| `--fr-paper` (article list background) | `color-mix()` of `--bs-body-bg` + `--bs-body-color` (a subtle variation of the site background) |
| `--fr-surface` (article pane) | `--bs-body-bg` |
| `--fr-surface-2` (sources pane, hover states) | `color-mix()` of `--bs-body-bg` + `--bs-body-color` (a slightly stronger variation) |
| `--fr-line` (borders) | `--bs-border-color` |
| `--fr-ink` (text) | `--bs-body-color` |
| `--fr-ink-2` (secondary text) | `--bs-secondary-color` |
| `--fr-ink-3` (muted text) | `--bs-tertiary-emphasis-color` |
| `--fr-accent` (links, active items) | `--bs-primary` |
| `--fr-accent-soft` (tinted backgrounds) | `color-mix()` of `--bs-primary` + `--bs-body-bg` |
| `--fr-star` (stars) | `--bs-warning` |
| `--fr-ui` (font) | `--bs-body-font-family` |

The two pane backgrounds are deliberately mixed from the site's own
background instead of `--bs-secondary-bg`/`--bs-tertiary-bg`: some themes
(such as Cetabler's slate) leave those two at neutral grey defaults, which
would show up as grey/brown panes on an otherwise coloured site. Mixing
with `--bs-body-color` keeps the theme's hue in both light and dark mode,
and browsers without `color-mix()` fall back to the plain variables.

Because all reader states (light and dark) map to the same variables, the
reader **automatically follows the site theme**, including its light/dark
switching (`data-bs-theme` on `<html>`, e.g. via the stock Bootstrap
`colormode.js` many e107 themes load) — no JavaScript involved. Every mapping
carries the original palette color as a `var()` fallback, so themes that are
not built on Bootstrap 5 degrade gracefully. In this mode the manual
light/dark button still exists, but the site theme takes precedence.

## Credits

- The three pane reader design is based on the
  **"Three Pane Feed Reader"** CodePen by **Cliff Pyles** —
  <https://codepen.io/editor/cliffpyles/embed/01a0a40f-84eb-759c-82a6-a3a8e4cf3f61>
- The RSS backend (feed fetching, caching, admin CRUD) is modelled on the e107
  **newsfeed** plugin.
- Built on [e107](https://e107.org), the open source CMS by e107 Inc.

## License

Copyright alex. Licensed under the GPL
(<http://www.gnu.org/licenses/gpl.txt>).

## Changelog

### 1.4.11 (2026-12-26)

- **WAF hardening: `$` is now escaped in star/save payloads.** Third-party
  server firewalls (e.g. Comodo WAF on DirectAdmin hosts, rule 211230
  "PHP Injection Attack") reject POST data containing `$_GET`/`$_POST`/
  `$_SESSION` - and articles *about* security releases literally contain
  those strings. With no literal `$` left in the payload, no `$_...`
  pattern can match; `json_decode` restores the content byte-for-byte.
  Note: bare function-name tokens (e.g. `call_user_func` without
  parentheses) are not covered by escaping - on strict host WAFs the
  plugin endpoints may still need a rule exclusion:
  `SecRule REQUEST_URI "@beginsWith /e107_plugins/feedreader/" "id:900512,phase:1,pass,nolog,ctl:ruleRemoveTargetById=<id>;ARGS:item"`.

### 1.4.10 (2026-12-22)

- **Fixed: a freshly starred article showed up without its star in
  "Saved articles"** until the next page load. The saved copy was created
  after the optimistic star patch, so it inherited the old (unstarred)
  state; it now carries the new star immediately.

### 1.4.9 (2026-12-22)

- **Fixed: starred articles showed up twice in "All items".** Since 1.4.8 a
  starred article exists twice in the data (its feed's copy + the *Saved
  articles* copy). "All items" (and its unread counter) now de-duplicates
  by article id and shows the live copy; the saved copy remains visible
  when you are in the *Saved articles* view, where the duplicate is the
  whole point.

### 1.4.8 (2026-12-22)

- **"Saved articles" now lists ALL starred articles**, not just the ones
  that already rotated out of their feed. Starring an article puts it in
  the *Saved articles* section immediately (it also stays in its own feed -
  duplicates are intentional: it is a "read later" list). Starring no
  longer requires a page reload; unstar removes only the saved copy, the
  article stays in its feed. The sidebar entry got a tooltip explaining
  what it is (new language key FRLF_40, English + Dutch).

### 1.4.7 (2026-12-22)

- **Fixed: "Saved articles" showed "Nothing here".** The archived items
  carried their *original* feed id in a `feedId` field which overrode the
  pseudo-feed's id (0) while the reader flattened the feeds, so selecting
  "Saved articles" in pane 1 matched no items. The attribution now lives in
  a separate `srcFeedId` field, the containing feed's id always wins, and
  the item cards/reader still label archived articles with their original
  feed. Re-starring an archived article keeps its original feed
  attribution. New regression harness `test_savedfeed.js`.

### 1.4.6 (2026-12-22)

- **Theme mode ("Follow the website") colour fix.** Panes 1 and 2 used
  Bootstrap's `--bs-secondary-bg` / `--bs-tertiary-bg`, which many themes
  leave at their neutral grey defaults - on the Cetabler "slate" theme this
  showed up as a muddy dark-brown background next to the slate-blue page.
  Both panes are now derived from the site's own background colour
  (`color-mix()` of `--bs-body-bg` with `--bs-body-color`), so they are
  always true variations of pane 3 in any theme, light or dark. The warm
  brown-tinted shadow was replaced with a neutral one. Browsers without
  `color-mix()` keep the previous behaviour.

### 1.4.5 (2026-12-14)

- **Critical hotfix on 1.4.4:** classic `update()` takes its condition as a
  `'WHERE'` key **inside** the data array; its third parameter is `$debug`,
  not a where clause. The first 1.4.4 port passed the condition as a third
  argument, so every feed refresh updated ALL feed rows with the same data.
  All update calls now use the `'WHERE'` key, and the test mock mirrors the
  real signature so a regression fails the harness.

### 1.4.4 (2026-12-14)

- **e107 v2.3.14 compatibility.** Two v2.4-only constructs are gone:
  - All database access now uses the classic `select()`/`fetch()`/`insert()`/
    `update()`/`delete()` API instead of `createQueryBuilder()` (which does
    not exist before 2.4). Verified against the 2.3.14 source: every core
    entry point the plugin uses exists there.
  - All language files use the classic `define()` style instead of
    `return [...]` — the 2.3.x language loader ignores array-returning
    files, which would have left every `FRLF_*` constant undefined. Both
    styles work on 2.4, the classic one works everywhere.
- Unstar is now idempotent at the database level (removing a star that is
  not stored is a success, not an error).

### 1.4.3 (2026-12-11)

- **All icons are now inline SVG** (Lucide-style strokes) — the plugin no
  longer depends on Font Awesome. On themes without it (or with an older
  version) the icons used to disappear or look broken; they now render
  identically everywhere, inherit the reader's colors automatically
  (`currentColor`) and scale with the surrounding text size. Starred items
  show a filled star, unstarred an outlined one. The complete set (16 icons:
  navigation, refresh, search, mark-read/unread, star, theme cycle,
  newspaper, source link, empty states) ships inside the plugin.

### 1.4.2 (2026-12-11)

- **Fixed: long articles could not be starred or saved as news** (silently -
  the star just flipped back). Cause: e107's core request filter scans every
  POST value and rejects content containing patterns like `exec(`, `fopen(`
  or `document.location` with a bare HTTP 400. Articles whose HTML mentions
  such functions (e.g. the e107 2.3.14 release notes) tripped it before the
  plugin code ran. The reader now sends the item snapshot with those
  characters JSON-escaped (`\u0028` etc.) - the server decodes them
  byte-for-byte, so the data is unchanged but the filter never sees a
  pattern. Verified against the live core filter and the real article.
- **No more silent failures**: if a star cannot be saved, a red toast now
  says so (new `FRLF_39`, EN + NL) instead of only reverting in the console.

### 1.4.1 (2026-12-11)

- **Menu widget: feed header layout fixed** — the channel image is now a
  fixed 48×48 icon (aspect ratio preserved, never stretched) with the feed
  title beside it in one flex row, for every feed regardless of image size.
  Large feed images no longer break the layout; on narrow screens the title
  simply wraps next to the icon instead of stacking.
- **Fixed: "save as news article" items invisible on the news front page.**
  Saved news items now get `news_class = '0'` (Everybody) and
  `news_render_type = '0'`. Empty values were skipped by the news plugin's
  front-page filters, so items appeared on the category list page but not on
  `/news`. (Items saved by 1.4.0 with an image did show up; imageless ones
  did not.)
- **Fixed: double border on the pane-2 search field.** Clicking the search
  input drew both the wrapper's focus ring and the global keyboard-focus
  outline around the input itself; now only the wrapper's single ring shows.

### 1.4.0 (2026-12-11)

- **"Save as news article"** — turn a **starred** article into a real e107
  news item with one click (newspaper icon in the article toolbar). The
  article is created **published immediately** through e107's own
  `news::submit_item()` (SEF url, dupe check, admin log, events and cache
  clearing all behave like the news admin), with the cleaned feed content,
  a source link appended to the body, the original publication date, and
  your account as author. It lands in the site's first news category.
- **Permission gated**: the button is only shown — and the endpoint only
  accepts requests — for logged-in users with the news admin permissions
  (`H|H0|H1`, i.e. create/edit news, exactly the codes the news admin area
  uses). Everyone else never sees the option. CSRF-protected like the star
  endpoint; title/body/summary are re-sanitised and length-capped
  server-side.
- Languages: new `FRLF_36`–`FRLF_38` (button / success / failure), EN + NL.

### 1.3.0 (2026-12-11)

- **Starred articles kept in the database (read later)** — for logged-in users
  only. Starring an article stores a sanitised content snapshot (title, link,
  summary, body, author) in the new `feedreader_starred` table, so starred
  articles stay available under a *Saved articles* section (pseudo-feed, shown
  first) even after the source feed has rotated them out. Unstarring deletes
  the snapshot.
- The table is created automatically on first use (`CREATE TABLE IF NOT EXISTS`)
  — no manual SQL needed, also for manual file-copy installs. The installer
  creates it via the updated `feedreader_sql.php` for fresh installs.
- Star/unstar is posted to a new `feedreader_star.php` endpoint: **logged-in
  users only** (`USERID` gate) and **CSRF-protected** (`getFormToken()` /
  `checkFormToken()`). The server re-sanitises and length-caps every field —
  the client is not trusted.
- The reader shows the database star state for logged-in users (server flag
  wins); read state stays browser-local for everyone. Anonymous visitors are
  completely unchanged (browser `localStorage` stars, no server writes).
- Languages: new `FRLF_35` ("Saved articles" / "Bewaarde artikelen").

### 1.2.1 (2026-12-10)

- Fixed: feeds were never re-fetched after the first successful fetch. The
  1.2.0 stale-while-revalidate change queued a refresh that never actually
  ran, so feeds stayed frozen at their first fetch until an admin edited them.
- Rework: the plugin's database table is now the single source of truth for
  feed data - the e107 cache is no longer used for feeds, which removes the
  two-copies-of-the-data problem entirely.
- New: `feedreader_refresh.php` background refresh endpoint. When the reader
  page or a feed menu serves a stale feed, it fires one fire-and-forget
  request that re-fetches every feed past its update interval - visitors
  never wait for a slow feed, and the next page view is up to date.
- Failed fetches now record the attempt, so a dead feed is retried at most
  once per update interval instead of on every page load.
- Fixed: the update interval is interpreted in seconds again ("Update
  interval in seconds", e.g. 3600 = every hour), matching the admin field and
  the pre-1.2 behaviour. The first 1.2.1 build wrongly read it as minutes.
- The reader's JS is now loaded with a version query (`?v=<filemtime>`) so
  browsers pick up script updates instead of running a stale cached copy.
- Icon-only buttons (refresh, theme, star, mark read/unread, pane
  navigation) now show a localised tooltip on hover, next to their existing
  screen-reader labels.

### 1.2.0 (2026-12-10)

- Performance: stale-while-revalidate feed loading. When a feed's cache has
  expired, the reader now serves the stored (slightly older) data instantly
  instead of blocking the page while the feed is re-fetched. Pages that used
  to take 2-10 seconds now load in under a second; feeds refresh on a later
  page load. Only the very first load of a feed (no cached data at all) still
  fetches synchronously.
- Compatibility requirement raised to e107 **2.3.13+**.

### 1.1.0 (2026-12-06)

- New: admin setting *Theme colors* — keep the default reader palette or
  follow the website's Bootstrap 5 theme (colors, font, light/dark mode).
- New: article list sorted by date (newest first), publication date shown in
  the list and in the article.
- New: reader follows the website's light/dark mode; per-user override button
  kept in pane 1.
- New: per-menu feed selection — Menu Manager parameter *Select feed*
  (`e_menu.php`), so one menu can show one specific feed.
- New: page caption + breadcrumb (single `tablerender` call).
- New: relative images/links in remote feed items are re-based to the source
  website (images no longer load from your own domain).
- Fixed: `varset()` by-reference compatibility (PHP 8).
- Fixed: stray quote in menu item links.

### 1.0.0 (2026-12-05)

- Initial release: complete e107 2.x plugin (`plugin.xml` installer), admin
  CRUD for feeds, three pane front-end reader (Bootstrap 5.3, vanilla JS),
  server-side feed caching, search + unread/starred filters (browser
  `localStorage`), HTML sanitization of feed content, menu placement, English
  + Dutch languages.
