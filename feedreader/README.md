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

## Requirements

- e107 CMS **2.3.13** or newer
- PHP **8.x** (tested on PHP 8.3)
- A **Bootstrap 5.3** based theme (required for the
  "Follow the website (Bootstrap 5)" theme mode; any other theme simply keeps
  the reader's default palette)
- Font Awesome (loaded by e107 by default)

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

- **Pane 1 (sources)** — the feeds active in the reader. The button at the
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
   footer with an *Open in reader* link.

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
| `--fr-paper` (app background) | `--bs-tertiary-bg` |
| `--fr-surface` (panes) | `--bs-body-bg` |
| `--fr-surface-2` (hover states) | `--bs-secondary-bg` |
| `--fr-line` (borders) | `--bs-border-color` |
| `--fr-ink` (text) | `--bs-body-color` |
| `--fr-ink-2` (secondary text) | `--bs-secondary-color` |
| `--fr-ink-3` (muted text) | `--bs-tertiary-emphasis-color` |
| `--fr-accent` (links, active items) | `--bs-primary` |
| `--fr-accent-soft` (tinted backgrounds) | `color-mix()` of `--bs-primary` + `--bs-body-bg` |
| `--fr-star` (stars) | `--bs-warning` |
| `--fr-ui` (font) | `--bs-body-font-family` |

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
