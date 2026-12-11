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

  // Flatten items and attach their feedId
  var feeds = FR.feeds || [];
  var items = [];
  feeds.forEach(function (feed) {
    (feed.items || []).forEach(function (it) {
      items.push(Object.assign({ feedId: feed.id }, it));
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
    it.read = !!st.read;
    it.starred = !!st.starred;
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
    list.forEach(function (it) {
      if (!it.read && (!feedId || it.feedId === feedId)) n++;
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

  function icon(name) {
    return '<i class="fa-solid fa-' + name + '" aria-hidden="true"></i>';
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
        '<button class="fr-nav-item' + (current ? ' is-active' : '') + '" data-feed="' + feed.id + '" aria-current="' + current + '">' +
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

  function itemTemplate(item) {
    var feed = feedById(item.feedId);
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
    var feed = feedById(item.feedId);
    var site = '';
    if (feed) {
      try { site = new URL(feed.link).hostname; } catch (e) { site = ''; }
    }
    return (
      '<div class="fr-reader-bar">' +
        '<button class="fr-icon-btn fr-only-narrow" id="frToList" title="' + escapeHtml(S.backToArticles) + '" aria-label="' + escapeHtml(S.backToArticles) + '">' + icon('arrow-left') + '</button>' +
        '<span class="fr-spacer"></span>' +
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

  function toggleStar(id) {
    var it = activeById(id);
    if (!it) return;
    setState({ items: patchItem(id, { starred: !it.starred }) });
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

    if (feed) setState({ selection: feed.getAttribute('data-feed') === 'all' ? 'all' : Number(feed.getAttribute('data-feed')), view: 'list' });
    if (item) openItem(item.getAttribute('data-item'));
    if (star) { event.stopPropagation(); toggleStar(star.getAttribute('data-star')); }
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
