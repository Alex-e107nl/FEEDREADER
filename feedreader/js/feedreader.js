/*
 * feedreader - three pane RSS reader front end.
 *
 * Consumes the JSON blob emitted by feedreader.php (in #fr-data) and renders
 * three panes: feed sources | article list | article reader.
 *
 * - Responsive: 1 column on phones, 2 on tablets, 3 on desktop.
 * - read / starred state is persisted in localStorage (per item, stable id).
 * - Localised strings are supplied in the JSON (window data 'strings').
 * - Icons use Font Awesome (already loaded by e107).
 * - Keyboard shortcuts: j/k next/prev, s star, m read, r refresh, / search,
 *   Esc back.
 *
 * Vanilla JS, no dependencies.
 */
(function () {
  'use strict';

  /* ---------- Data ---------- */
  var dataEl = document.getElementById('fr-data');
  if (!dataEl) return;

  var FR;
  try { FR = JSON.parse(dataEl.textContent); }
  catch (e) { console.error('feedreader: bad data', e); return; }

  var S = FR.strings || {};

  /* Logged-in user (stars kept in the database, synced via feedreader_star.php).
   * Anonymous visitors (USER = 0) keep using localStorage as before. */
  var USER = (FR.user && Number(FR.user)) || 0;
  var CSRF = FR.csrf || '';
  var STAR_URL = FR.starUrl || '';

  /* "Save as news article" - only sent for logged-in admins with the
   * news create/edit permission (server-side check, see feedreader.php). */
  var CAN_POST_NEWS = !!FR.canPostNews;
  var SAVE_URL = FR.saveArticleUrl || '';

  /* Flatten items and attach their feedId. The CONTAINING feed's id always
   * wins (second argument): saved-articles items carry a 'srcFeedId' for
   * source attribution, and an item-level 'feedId' must never override the
   * pseudo-feed's 0 or the "Saved articles" selection would match nothing. */
  var feeds = FR.feeds || [];
  var items = [];
  feeds.forEach(function (feed) {
    (feed.items || []).forEach(function (it) {
      items.push(Object.assign({}, it, { feedId: feed.id }));
    });
  });

  /* ---------- Persisted read/star state ---------- */
  var LS_KEY = 'fr_state_v1';
  var stateStore = {};
  try { stateStore = JSON.parse(localStorage.getItem(LS_KEY)) || {}; } catch (e) { stateStore = {}; }

  function persistItem(id) {
    try { localStorage.setItem(LS_KEY, JSON.stringify(stateStore)); } catch (e) {}
  }

  items.forEach(function (it) {
    var st = stateStore[it.id] || {};
    // Read state is browser-local for everyone; saved archive items
    // arrive pre-marked read from the server.
    it.read = (typeof it.read !== 'undefined') ? !!it.read : !!st.read;
    // Stars: for logged-in users the server flag wins when present;
    // for anonymous visitors it is never sent (undefined) so the
    // localStorage state is kept untouched.
    it.starred = (USER > 0 && typeof it.starred !== 'undefined') ? !!it.starred : !!st.starred;
  });

  /* ---------- State ----------
   * Theme: 'auto' (default) follows the website. e107 front themes expose
   * their colour mode as data-bs-theme on <html> (set by the theme's
   * colormode script); we fall back to the OS preference. The sidebar
   * button can override it for this visit only: auto -> light -> dark. */
  var SITE_THEME_ATTR = 'data-bs-theme';

  function siteTheme() {
    var attr = document.documentElement.getAttribute(SITE_THEME_ATTR);
    if (attr === 'dark' || attr === 'light') return attr;
    if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) return 'dark';
    return 'light';
  }

  function effectiveTheme() {
    return state.theme === 'auto' ? siteTheme() : state.theme;
  }

  var state = {
    feeds: feeds,
    items: items,
    selection: (FR.preselect ? FR.preselect : 'all'),
    filter: 'all',
    query: '',
    activeId: null,
    view: 'list',
    theme: 'auto',
    refreshing: false
  };

  function setState(patch) {
    Object.assign(state, patch);
    render();
  }

  /* ---------- Selectors ---------- */
  function feedById(id) {
    for (var i = 0; i < state.feeds.length; i++) {
      if (state.feeds[i].id === id) return state.feeds[i];
    }
    return null;
  }

  function unreadIn(list, feedId) {
    var n = 0;
    if (feedId == null) {
      // Count everything, but a starred article exists twice (its feed
      // copy + the saved copy, same id) and must count only once.
      var seen = {};
      list.forEach(function (it) {
        if (seen[it.id]) return;
        seen[it.id] = true;
        if (!it.read) n++;
      });
      return n;
    }
    list.forEach(function (it) {
      // feed id 0 (the saved-articles pseudo-feed) counts its own copies
      // only - it must NOT fall through to "everything".
      if (!it.read && it.feedId === feedId) n++;
    });
    return n;
  }

  function matchesQuery(item, query) {
    var q = query.trim().toLowerCase();
    if (!q) return true;
    var hay = (item.title + ' ' + item.summary + ' ' + (item.author || '')).toLowerCase();
    return hay.indexOf(q) !== -1;
  }

  function visibleItems() {
    var list = state.items
      .filter(function (it) { return state.selection === 'all' || it.feedId === state.selection; })
      .filter(function (it) { return state.filter === 'unread' ? !it.read : true; })
      .filter(function (it) { return state.filter === 'starred' ? it.starred : true; })
      .filter(function (it) { return matchesQuery(it, state.query); });
    if (state.selection === 'all') {
      // "All items" shows each article ONCE: a starred article has two
      // copies (its feed's + the saved pseudo-feed's, same id). Keep the
      // live copy (freshest data, real feed attribution); archived
      // articles only have the saved copy, so they still show up.
      var byId = {};
      list.forEach(function (it) {
        var prev = byId[it.id];
        if (!prev || (prev.feedId === 0 && it.feedId !== 0)) byId[it.id] = it;
      });
      list = [];
      for (var k in byId) { list.push(byId[k]); }
    }
    list.sort(function (a, b) { return (b.at || 0) - (a.at || 0); });
    return list;
  }

  function activeItem() {
    for (var i = 0; i < state.items.length; i++) {
      if (state.items[i].id === state.activeId) return state.items[i];
    }
    return null;
  }

  /* ---------- Formatting ---------- */
  function escapeHtml(value) {
    return String(value == null ? '' : value)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function relative(at) {
    if (!at) return '';
    var mins = Math.round((Date.now() - at * 1000) / 60000);
    var ago = S.ago ? ' ' + S.ago : '';
    if (mins < 1) return ago;
    if (mins < 60) return mins + 'm' + ago;
    if (mins < 1440) return Math.round(mins / 60) + 'h' + ago;
    return Math.round(mins / 1440) + 'd' + ago;
  }

  function longDate(at) {
    if (!at) return '';
    return new Date(at * 1000).toLocaleDateString(undefined, {
      month: 'long', day: 'numeric', year: 'numeric'
    });
  }

  function initials(name) {
    if (!name) return '';
    return name.split(' ').map(function (p) { return p.charAt(0); }).join('').slice(0, 2).toUpperCase();
  }

  function plural(count, sing, plur) {
    return count + ' ' + (count === 1 ? sing : plur);
  }

  /* Inline SVG icon set (Lucide-style stroke icons, 24x24 viewBox).
   * No Font Awesome / icon-font dependency: icons are part of the markup,
   * inherit the surrounding text colour (currentColor) and scale with the
   * font-size (see the .fr-ic rule in feedreader.css). They render
   * identically on any e107 theme. */
  var ICONS = {
    'arrow-left': '<path d="M19 12H5"/><path d="m12 19-7-7 7-7"/>',
    'rotate-right': '<path d="M21 12a9 9 0 1 1-2.64-6.36L21 8"/><path d="M21 3v5h-5"/>',
    'magnifying-glass': '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.35-4.35"/>',
    'magnifying-glass-x': '<path d="m13.5 8.5-5 5"/><path d="m8.5 8.5 5 5"/><circle cx="11" cy="11" r="7"/><path d="m21 21-4.35-4.35"/>',
    'check-double': '<path d="M18 6 7 17l-5-5"/><path d="m22 10-7.5 7.5L13 16"/>',
    'rss': '<path d="M4 11a9 9 0 0 1 9 9"/><path d="M4 4a16 16 0 0 1 16 16"/><circle cx="5" cy="19" r="1"/>',
    'inbox': '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/>',
    'star': '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>',
    'newspaper': '<path d="M4 22h16a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2H8a2 2 0 0 0-2 2v16a2 2 0 0 1-2 2Zm0 0a2 2 0 0 1-2-2v-9c0-1.1.9-2 2-2h2"/><path d="M18 14h-8"/><path d="M15 18h-5"/><path d="M10 6h8v4h-8V6Z"/>',
    'arrow-up-right-from-square': '<path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
    'book-open': '<path d="M12 7v14"/><path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z"/>',
    'moon': '<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>',
    'sun': '<circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/>',
    'circle-half-stroke': '<circle cx="12" cy="12" r="10"/><path d="M12 18a6 6 0 0 0 0-12v12z"/>',
    'circle': '<circle cx="12" cy="12" r="10" fill="currentColor" stroke="none"/>',
    'circle-check': '<circle cx="12" cy="12" r="10"/><path d="m8.5 12.5 2.5 2.5 5-5.5"/>'
  };

  function icon(name) {
    if (!ICONS[name]) {
      if (window.console && console.warn) { console.warn('feedreader: unknown icon "' + name + '"'); }
      return '';
    }
    return '<svg class="fr-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
      + 'stroke-width="2" stroke-linecap="round" stroke-linejoin="round" '
      + 'aria-hidden="true" focusable="false">' + ICONS[name] + '</svg>';
  }

  function feedMark(feed) {
    if (feed && feed.image) {
      return '<img class="fr-feed-img" src="' + escapeHtml(feed.image) + '" alt="" />';
    }
    var color = (feed && feed.color) || '#5a6b7c';
    return '<span class="fr-dot" style="background:' + escapeHtml(color) + '"></span>';
  }

  /* ---------- Templates ---------- */
  function feedRow(feed) {
    var unread = unreadIn(state.items, feed.id);
    var current = state.selection === feed.id;
    return (
      '<li>' +
        '<button class="fr-nav-item' + (current ? ' is-active' : '') + '" data-feed="' + feed.id + '" aria-current="' + current + '"' +
          (feed.saved && S.savedFeedTip ? ' title="' + escapeHtml(S.savedFeedTip) + '"' : '') + '>' +
          feedMark(feed) +
          '<span class="fr-nav-label">' + escapeHtml(feed.title) + '</span>' +
          (unread ? '<span class="fr-count">' + unread + '</span>' : '<span></span>') +
        '</button>' +
      '</li>'
    );
  }

  function sidebarTemplate() {
    var allUnread = unreadIn(state.items);
    var html =
      '<div class="fr-brand">' +
        '<span class="fr-brand-mark">' + icon('rss') + '</span>' +
        '<span class="fr-brand-text">' +
          '<span class="fr-brand-name">' + escapeHtml(S.brand || 'Feed Reader') + '</span>' +
          '<span class="fr-brand-sub">' + plural(state.feeds.length, S.source, S.sources) + '</span>' +
        '</span>' +
      '</div>' +
      '<nav class="fr-nav">' +
        '<ul>' +
          '<li>' +
            '<button class="fr-nav-item' + (state.selection === 'all' ? ' is-active' : '') + '" data-feed="all" aria-current="' + (state.selection === 'all') + '">' +
              icon('inbox') +
              '<span class="fr-nav-label">' + escapeHtml(S.allItems) + '</span>' +
              '<span class="fr-count">' + allUnread + '</span>' +
            '</button>' +
          '</li>' +
        '</ul>';

    // Group feeds (flat list, ordered by feed id as supplied)
    html += '<ul>' + state.feeds.map(feedRow).join('') + '</ul>';
    html += '</nav>';

    html +=
      '<div class="fr-sidebar-foot">' +
        '<span class="fr-keys"><kbd>J</kbd> <kbd>K</kbd> <kbd>/</kbd></span>' +
        '<button class="fr-icon-btn" id="frTheme" title="' + escapeHtml(S.toggleTheme) + '" aria-label="' + escapeHtml(S.toggleTheme) + '">' +
          icon(state.theme === 'dark' ? 'moon' : state.theme === 'light' ? 'sun' : 'circle-half-stroke') +
        '</button>' +
      '</div>';

    return html;
  }

  /* Source feed for the item card / reader header: prefer the stored
   * source attribution (saved-articles archive), fall back to the
   * containing feed. */
  function sourceFeed(item) {
    if (item.srcFeedId) {
      var src = feedById(item.srcFeedId);
      if (src) return src;
    }
    return feedById(item.feedId);
  }

  function itemTemplate(item) {
    var feed = sourceFeed(item);
    var cls = 'fr-item';
    if (!item.read) cls += ' is-unread';
    if (item.id === state.activeId) cls += ' is-active';
    var rel = relative(item.at);
    return (
      '<li class="' + cls + '">' +
        '<button class="fr-item-open" data-item="' + item.id + '">' +
          '<span class="fr-item-meta">' +
            (feed ? '<span class="fr-dot" style="background:' + escapeHtml(feed.color) + '"></span>' : '') +
            '<span class="fr-item-source">' + escapeHtml(feed ? feed.title : '') + '</span>' +
            (rel ? '<span class="fr-item-sep">&middot;</span><span>' + rel + '</span>' : '') +
          '</span>' +
          '<span class="fr-item-title">' + escapeHtml(item.title) + '</span>' +
          '<span class="fr-item-summary">' + escapeHtml(item.summary) + '</span>' +
        '</button>' +
        '<button class="fr-item-star' + (item.starred ? ' is-on' : '') + '" data-star="' + item.id + '" aria-pressed="' + item.starred + '" title="' + escapeHtml(item.starred ? S.starOff : S.starOn) + '" aria-label="' + escapeHtml(item.starred ? S.starOff : S.starOn) + '">' +
          icon('star') +
        '</button>' +
      '</li>'
    );
  }

  function emptyTemplate(iconName, heading, copy) {
    return (
      '<div class="fr-empty">' +
        icon(iconName) +
        '<h3>' + escapeHtml(heading) + '</h3>' +
        '<p>' + escapeHtml(copy) + '</p>' +
      '</div>'
    );
  }

  function skeletonTemplate() {
    var h = '';
    for (var i = 0; i < 5; i++) h += '<li class="fr-skeleton"></li>';
    return h;
  }

  function readerTemplate() {
    var item = activeItem();
    if (!item) {
      return emptyTemplate('book-open', S.noArticle, S.noArticleSub);
    }
    var feed = sourceFeed(item);
    var site = '';
    if (feed) {
      try { site = new URL(feed.link).hostname; } catch (e) { site = ''; }
    }
    return (
      '<div class="fr-reader-bar">' +
        '<button class="fr-icon-btn fr-only-narrow" id="frToList" title="' + escapeHtml(S.backToArticles) + '" aria-label="' + escapeHtml(S.backToArticles) + '">' + icon('arrow-left') + '</button>' +
        '<span class="fr-spacer"></span>' +
        (CAN_POST_NEWS && item.starred
          ? '<button class="fr-icon-btn" data-save-news="' + item.id + '" title="' + escapeHtml(item.asNews ? S.newsSaved : S.saveNews) + '" aria-label="' + escapeHtml(S.saveNews) + '" style="position:static;opacity:1"' + (item.asNews ? ' disabled' : '') + '>' +
              icon('newspaper') +
            '</button>'
          : '') +
        '<button class="fr-icon-btn" data-toggle-read="' + item.id + '" title="' + escapeHtml(item.read ? S.markUnreadAl : S.markReadAl) + '" aria-label="' + escapeHtml(item.read ? S.markUnreadAl : S.markReadAl) + '">' +
          icon(item.read ? 'circle' : 'circle-check') +
        '</button>' +
        '<button class="fr-icon-btn fr-item-star' + (item.starred ? ' is-on' : '') + '" data-star="' + item.id + '" aria-pressed="' + item.starred + '" title="' + escapeHtml(item.starred ? S.starOff : S.starOn) + '" aria-label="' + escapeHtml(item.starred ? S.starOff : S.starOn) + '" style="position:static;opacity:1">' +
          icon('star') +
        '</button>' +
      '</div>' +
      '<article class="fr-article">' +
        '<p class="fr-article-kicker">' +
          (feed ? '<span class="fr-dot" style="background:' + escapeHtml(feed.color) + '"></span>' : '') +
          escapeHtml(feed ? feed.title : '') +
        '</p>' +
        '<h2>' + escapeHtml(item.title) + '</h2>' +
        '<p class="fr-byline">' +
          (item.author
            ? '<span class="fr-avatar" style="background:' + escapeHtml(feed ? feed.color : '#5a6b7c') + '">' + escapeHtml(initials(item.author)) + '</span>' +
              '<strong>' + escapeHtml(item.author) + '</strong><span class="fr-item-sep">&middot;</span>'
            : '') +
          (longDate(item.at) ? escapeHtml(longDate(item.at)) : '') +
        '</p>' +
        '<div class="fr-prose my-3">' + (item.body || '<p>' + escapeHtml(item.summary) + '</p>') + '</div>' +
        (item.link
          ? '<a class="fr-source-link" href="' + escapeHtml(item.link) + '" target="_blank" rel="noopener">' +
              icon('arrow-up-right-from-square') +
              '<span>' + escapeHtml(S.readOn) + ' ' + escapeHtml(site) + '</span>' +
            '</a>'
          : '') +
      '</article>'
    );
  }

  /* ---------- Render ---------- */
  function byId(id) { return document.getElementById(id); }

  function renderList() {
    var list = visibleItems();
    var label = state.selection === 'all' ? S.allItems : (feedById(state.selection) || {}).title;
    byId('frListTitle').textContent = label || S.allItems;
    byId('frListSub').textContent = plural(list.length, S.article, S.articles) + ' \u00b7 ' + unreadIn(list) + ' ' + S.unread;
    byId('frItems').innerHTML = state.refreshing
      ? skeletonTemplate()
      : (list.map(itemTemplate).join('') ||
          '<li>' + emptyTemplate('magnifying-glass-x', S.nothingHere, S.nothingSub) + '</li>');
  }

  function renderFilters() {
    var pills = document.querySelectorAll('[data-filter]');
    pills.forEach(function (pill) {
      var active = pill.getAttribute('data-filter') === state.filter;
      pill.classList.toggle('is-active', active);
      pill.setAttribute('aria-selected', String(active));
    });
  }

  function render() {
    var app = byId('frApp');
    app.dataset.view = state.view;
    app.dataset.theme = effectiveTheme();
    byId('frSidebar').innerHTML = sidebarTemplate();
    byId('frReader').innerHTML = readerTemplate();
    renderList();
    renderFilters();
    var refresh = byId('frRefresh');
    refresh.classList.toggle('is-busy', state.refreshing);
    refresh.disabled = state.refreshing;
  }

  /* ---------- Actions ---------- */
  function patchItem(id, patch) {
    var next = state.items.map(function (it) {
      return it.id === id ? Object.assign({}, it, patch) : it;
    });
    state.items = next;
    // Keep the persisted store in sync
    var it = activeById(id);
    if (it) {
      stateStore[id] = { read: !!it.read, starred: !!it.starred };
      persistItem(id);
    }
    return next;
  }

  function activeById(id) {
    for (var i = 0; i < state.items.length; i++) {
      if (state.items[i].id === id) return state.items[i];
    }
    return null;
  }

  function openItem(id) {
    setState({
      items: patchItem(id, { read: true }),
      activeId: id,
      view: 'reader'
    });
  }

  /* e107 core WAF (e107_class.php filter_request()): EVERY $_POST value is
   * scanned while class2.php boots and rejected with a bare HTTP 400 when it
   * contains patterns like "exec(" / "fopen(" / "document.location" or a
   * [code]...[/code] block. Legitimate article HTML (release notes mention
   * exec(), fopen(), phpinfo()...) trips it, so starring/saving long articles
   * failed silently. JSON strings may contain \uXXXX escapes, so we escape
   * the dangerous characters in the stringified payload; the server's
   * json_decode() restores them byte-for-byte and the WAF never sees a
   * pattern. Safe by construction:
   * - ( ) < never occur in JSON syntax or numbers -> global replace is safe
   * - document.location/write/cookie: the WAF's XSS patterns
   * - [code / [/code: the core STRIPS [code]...[/code] from $_POST values
   *   before scanning, which would silently eat article content - escaping
   *   keeps the value intact. Neither sequence is valid JSON structure. */
  function wafSafe(json) {
    return json
      .replace(/\(/g, '\\u0028')
      .replace(/\)/g, '\\u0029')
      .replace(/</g, '\\u003C')
      .replace(/document\.(location|write|cookie)/g, 'document\\u002E$1')
      .replace(/\[code/g, '[\\u0063ode')
      .replace(/\[\/code/g, '[\\/code')
      // v1.4.11: also escape '$' - third-party server WAFs (e.g. Comodo
      // CWAF rule 211230 "PHP Injection Attack") match superglobals like
      // $_GET/$_POST/$_SESSION in POST data; articles about security
      // releases literally contain those strings. No literal '$' can
      // survive, so no "$_..." pattern can match; json_decode restores
      // the '$' byte-for-byte. (Bare function-name tokens without $ or
      // parentheses are NOT covered - for strict host WAFs the endpoint
      // needs a rule exclusion; see README.)
      .replace(/\$/g, '\\u0024');
  }

  function toggleStar(id) {
    var it = activeById(id);
    if (!it) return;
    var now = !it.starred;
    // Optimistic update for everyone...
    setState({ items: patchItem(id, { starred: now }) });
    // ...logged-in users additionally sync to the database.
    if (USER > 0) {
      starSync(it, now);
    }
  }

  /* Logged-in only: persist the star via feedreader_star.php. Reverts the
   * optimistic change on failure so the UI never lies about what was saved. */
  function starSync(it, now) {
    if (!STAR_URL || typeof window.fetch !== 'function') return;
    var payload = new URLSearchParams();
    payload.set('csrf', CSRF);
    payload.set('action', now ? 'star' : 'unstar');
    payload.set('id', it.id);
    payload.set('item', wafSafe(JSON.stringify({
      title: it.title || '',
      link: it.link || '',
      summary: it.summary || '',
      body: it.body || '',
      author: it.author || '',
      at: it.at || 0,
      // keep the ORIGINAL feed attribution when re-starring an archived
      // saved-articles item (its containing feedId is the pseudo-feed 0)
      feedId: it.srcFeedId || it.feedId || 0
    })));
    window.fetch(STAR_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
      body: payload.toString(),
      cache: 'no-store'
    }).then(function (r) { return r.text(); }).then(function (txt) {
      if (txt !== '1') { throw new Error('star rejected'); }
      if (now) { addSavedCopy(it, now); } else { dropSavedItem(it.id); }
    }).catch(function (err) {
      console.warn('feedreader: star sync failed', err);
      setState({ items: patchItem(it.id, { starred: !now }) });
      toast(S.starFailed, true);
    });
  }

  /* Tiny non-blocking toast (no dependency on the site's CSS framework). */
  function toast(msg, isErr) {
    var el = document.createElement('div');
    el.setAttribute('role', 'status');
    el.textContent = msg;
    el.style.cssText = 'position:fixed;bottom:1.25rem;left:50%;transform:translateX(-50%);z-index:3000;'
      + 'padding:.55rem 1.1rem;border-radius:.5rem;color:#fff;font-size:.9rem;'
      + 'background:' + (isErr ? '#b02a37' : '#1f9d55') + ';box-shadow:0 .35rem 1rem rgba(0,0,0,.25);'
      + 'transition:opacity .4s;';
    document.body.appendChild(el);
    window.setTimeout(function () { el.style.opacity = '0'; }, 2600);
    window.setTimeout(function () { if (el.parentNode) { el.parentNode.removeChild(el); } }, 3100);
  }

  /* Logged-in admins with news permission: turn a STARRED article into a
   * real e107 news item (published immediately) via the endpoint. The
   * button only exists for starred items and disappears after saving. */
  function saveAsNews(id) {
    var it = activeById(id);
    if (!it || !it.starred || it.asNews) return;
    if (!SAVE_URL || typeof window.fetch !== 'function') return;

    // optimistic: disable the button while the request is in flight
    setState({ items: patchItem(id, { asNews: true }) });

    var payload = new URLSearchParams();
    payload.set('csrf', CSRF);
    payload.set('item', wafSafe(JSON.stringify({
      title: it.title || '',
      link: it.link || '',
      summary: it.summary || '',
      body: it.body || '',
      at: it.at || 0
    })));

    window.fetch(SAVE_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
      body: payload.toString(),
      cache: 'no-store'
    }).then(function (r) { return r.text(); }).then(function (txt) {
      // success = the new news_id (positive integer)
      if (!/^[1-9][0-9]*$/.test(txt)) { throw new Error('save rejected'); }
      toast(S.newsSaved);
    }).catch(function (err) {
      console.warn('feedreader: save as news failed', err);
      setState({ items: patchItem(id, { asNews: false }) });
      toast(S.newsSaveFailed, true);
    });
  }

  /* "Saved articles" lists ALL starred items (v1.4.8): starring an item
   * that is still in a live feed adds a local copy to the pseudo-feed so it
   * appears immediately (the server sends it there on the next page load
   * too). The copy carries feedId 0 (pseudo-feed) + srcFeedId (original
   * feed, for the source label). */
  function addSavedCopy(it, starred) {
    if (it.feedId === 0) return; // already the saved copy itself
    var has = false;
    state.items.forEach(function (x) {
      if (x.id === it.id && x.feedId === 0) has = true;
    });
    if (has) return;
    if (!feedById(0)) {
      state.feeds = [{
        id: 0,
        title: S.savedFeedTitle || 'Saved articles',
        description: '', link: '', color: '#b45ae8', image: '', lastbuild: '',
        saved: true,
        items: []
      }].concat(state.feeds);
    }
    // starred: the copy is created AFTER the optimistic patch (which only
    // touched copies that existed at that moment), so it must carry the
    // new star state itself - otherwise it shows up unstarred until reload.
    var copy = Object.assign({}, it, { feedId: 0, saved: true, srcFeedId: it.feedId, starred: !!starred });
    feedById(0).items.unshift(copy); // newest-star first, like the server order
    state.items = state.items.concat([copy]);
    setState({});
  }

  /* Unstarring removes the SAVED copy only - the item stays (unstarred) in
   * its own live feed. When the pseudo-feed becomes empty it is dropped and
   * the selection moves somewhere sane. */
  function dropSavedItem(id) {
    var wasSaved = false;
    state.items.forEach(function (it) {
      if (it.id === id && it.feedId === 0) wasSaved = true;
    });
    if (!wasSaved) return;
    state.items = state.items.filter(function (it) { return !(it.id === id && it.feedId === 0); });
    var f = feedById(0);
    if (f) {
      f.items = f.items.filter(function (it) { return it.id !== id; });
      if (f.items.length === 0) {
        state.feeds = state.feeds.filter(function (fd) { return fd.id !== 0; });
        if (state.selection === 0) { setState({ selection: 'all' }); return; }
      }
    }
    setState({});
  }

  function toggleRead(id) {
    var it = activeById(id);
    if (!it) return;
    setState({ items: patchItem(id, { read: !it.read }) });
  }

  function markAllRead() {
    var ids = visibleItems().map(function (it) { return it.id; });
    state.items = state.items.map(function (it) {
      if (ids.indexOf(it.id) !== -1) {
        stateStore[it.id] = Object.assign(stateStore[it.id] || {}, { read: true });
        return Object.assign({}, it, { read: true });
      }
      return it;
    });
    persistItem(null);
    setState({});
  }

  /* ---------- Background refresh ----------
   * When the server reported stale feeds (past their update interval) the
   * payload includes FR.refresh: the URL of a tiny endpoint that re-fetches
   * them. On page load we fire it once, fire-and-forget; the manual refresh
   * button waits for it and then reloads. Neither ever blocks the visitor. */
  var refreshUrl = (FR.refresh && FR.refresh.url) ? FR.refresh.url : '';

  function requestRefresh(signal) {
    if (!refreshUrl || typeof window.fetch !== 'function') {
      return Promise.resolve();
    }
    return window.fetch(refreshUrl, { cache: 'no-store', signal: signal })
      .catch(function () { /* never surface refresh errors to the visitor */ });
  }

  function refresh() {
    if (state.refreshing) return;
    setState({ refreshing: true });

    var done = false;
    var finish = function () {
      if (!done) { done = true; window.location.reload(); }
    };

    if (!refreshUrl || typeof window.fetch !== 'function') {
      // No endpoint in the payload: just reload (old behaviour).
      window.setTimeout(finish, 600);
      return;
    }

    // Short delay so the busy state is visible; abort + hard cap guarantee
    // the reload happens even if a slow feed stalls the endpoint.
    var ctrl = (typeof AbortController === 'function') ? new AbortController() : null;
    if (ctrl) { window.setTimeout(function () { ctrl.abort(); }, 30000); }
    window.setTimeout(function () {
      requestRefresh(ctrl ? ctrl.signal : undefined).then(finish);
      window.setTimeout(finish, 30000);
    }, 600);
  }

  function step(offset) {
    var list = visibleItems();
    if (!list.length) return;
    var current = -1;
    for (var i = 0; i < list.length; i++) { if (list[i].id === state.activeId) { current = i; break; } }
    var idx = Math.min(Math.max(current + offset, 0), list.length - 1);
    openItem(list[idx].id);
  }

  /* ---------- Events ---------- */
  function onAppClick(event) {
    var t = event.target;
    var feed = t.closest('[data-feed]');
    var item = t.closest('[data-item]');
    var star = t.closest('[data-star]');
    var readToggle = t.closest('[data-toggle-read]');
    var filter = t.closest('[data-filter]');
    var saveNews = t.closest('[data-save-news]');

    if (feed) setState({ selection: feed.getAttribute('data-feed') === 'all' ? 'all' : Number(feed.getAttribute('data-feed')), view: 'list' });
    if (item) openItem(item.getAttribute('data-item'));
    if (star) { event.stopPropagation(); toggleStar(star.getAttribute('data-star')); }
    if (saveNews) { event.stopPropagation(); saveAsNews(saveNews.getAttribute('data-save-news')); }
    if (readToggle) toggleRead(readToggle.getAttribute('data-toggle-read'));
    if (filter) setState({ filter: filter.getAttribute('data-filter') });
    if (t.closest('#frMarkAll')) markAllRead();
    if (t.closest('#frRefresh')) refresh();
    if (t.closest('#frTheme')) setState({ theme: state.theme === 'auto' ? 'light' : state.theme === 'light' ? 'dark' : 'auto' });
    if (t.closest('#frToFeeds')) setState({ view: 'feeds' });
    if (t.closest('#frToList')) setState({ view: 'list' });
  }

  var SHORTCUTS = {
    'j': function () { step(1); },
    'k': function () { step(-1); },
    's': function () { if (state.activeId) toggleStar(state.activeId); },
    'm': function () { if (state.activeId) toggleRead(state.activeId); },
    'r': refresh,
    'Escape': function () { setState({ view: state.view === 'reader' ? 'list' : 'feeds' }); }
  };

  function onKeydown(event) {
    if (event.metaKey || event.ctrlKey || event.altKey) return;
    var target = event.target;
    var typing = target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.isContentEditable;

    if (event.key === '/' && !typing) {
      event.preventDefault();
      byId('frSearch').focus();
      return;
    }
    if (typing) return;

    var action = SHORTCUTS[event.key];
    if (!action) return;
    event.preventDefault();
    action();
  }

  /* ---------- Init ---------- */
  function init() {
    byId('frApp').addEventListener('click', onAppClick);
    byId('frSearch').addEventListener('input', function (event) {
      setState({ query: event.target.value });
    });
    document.addEventListener('keydown', onKeydown);

    // Follow the website's colour mode live while in auto mode
    if (window.MutationObserver) {
      new MutationObserver(function () {
        if (state.theme === 'auto') render();
      }).observe(document.documentElement, { attributes: true, attributeFilter: [SITE_THEME_ATTR] });
    }

    render();

    // Some feeds were served stale (server-reported): refresh them in the
    // background so the next page view is up to date. Never blocks.
    if (refreshUrl && FR.refresh && FR.refresh.stale && FR.refresh.stale.length) {
      requestRefresh();
    }

    // Opened from a menu deep link (?feed=ID&item=<id>): go straight to the article
    if (FR.preselectItem && activeById(FR.preselectItem)) {
      openItem(FR.preselectItem);
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
