/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 *
 * Reorganizes the site selector dropdown so sites are grouped under
 * collapsible headers, sorted alphabetically by group then by name.
 *
 * IMPORTANT: Vue's <li v-for :key="index"> patches by element identity,
 * not DOM position. Anything that REORDERS Vue's <li> nodes inside the
 * <ul> creates a window where the rendered list looks wrong (search
 * doesn't seem to filter, clearing the search doesn't bring the list
 * back). To stay out of Vue's way:
 *
 *   - We never move Vue's <li> nodes in the DOM.
 *   - We never insert <li>s between Vue's <li>s — that would shift their
 *     positions and force Vue to fight us with insertBefore.
 *   - The <ul> is set to `display: flex; flex-direction: column` and we
 *     control visual order via the `order` CSS property on each <li>.
 *   - Group headers are real <li>s we append to the <ul>; Vue ignores
 *     them because they are not in its vnode tree.
 *   - When Vue patches the list (search, clear, refresh), its mutations
 *     trigger our MutationObserver and we re-run decorate() to reassign
 *     orders and refresh the header set. No DOM reshuffle, no flash.
 */
(function () {
    'use strict';

    var UNGROUPED_KEY    = '__sitegroups_ungrouped__';
    var HEADER_CLASS     = 'sitegroup-header';
    var DATALIST_ID      = 'sitegroups-suggestions';
    // Above this threshold, groups start collapsed by default. Counted
    // against total accessible sites (groupCache), not what Vue currently
    // shows — Vue caps initial loads at autocomplete page size.
    var COLLAPSE_DEFAULT_THRESHOLD = 10;

    var EXPANDED_STORAGE_KEY = 'SiteGroups.expandedGroups';
    var FAVICONS_CLASS       = 'sitegroup-favicons';
    var FAVICON_PROPERTY     = '--sitegroup-favicon';
    var SITE_IDS_CLASS       = 'sitegroup-ids';

    function readExpandedGroups() {
        try {
            var value = JSON.parse(window.localStorage.getItem(EXPANDED_STORAGE_KEY) || '{}');
            return value && typeof value === 'object' ? value : {};
        } catch (e) {
            return {};
        }
    }

    function writeExpandedGroups(groups) {
        try {
            window.localStorage.setItem(EXPANDED_STORAGE_KEY, JSON.stringify(groups));
        } catch (e) {
            // private browsing or storage disabled: the choice lasts until the next page load
        }
    }

    // true = expanded, false = collapsed, keyed by group key
    var expandedGroups   = readExpandedGroups();
    var groupCache       = null;
    var groupPromise     = null;
    var refreshAttempted = {};

    function translate(key, fallback) {
        var args = Array.prototype.slice.call(arguments, 2);
        if (typeof window._pk_translate === 'function') {
            var translated = window._pk_translate(key, args);
            if (translated && translated !== key) {
                return translated;
            }
        }
        return fallback;
    }

    // Groups are kept as stored (HTML encoded by the API input sanitizing), which is what the
    // core site selector prefixes names with. They are decoded only when displayed.
    function decodeGroup(group) {
        if (window.piwikHelper && typeof window.piwikHelper.htmlDecode === 'function') {
            return window.piwikHelper.htmlDecode(group);
        }
        return group;
    }

    function buildMap(sites) {
        var map = {};
        if (Array.isArray(sites)) {
            for (var i = 0; i < sites.length; i++) {
                var site = sites[i];
                if (site && typeof site.idsite !== 'undefined') {
                    map[String(site.idsite)] = (site.group || '').toString();
                }
            }
        }
        return map;
    }

    function callApi() {
        var coreHome = window.CoreHome;
        if (coreHome && coreHome.AjaxHelper && typeof coreHome.AjaxHelper.fetch === 'function') {
            return coreHome.AjaxHelper.fetch({
                method:       'SiteGroups.getSiteGroups',
                filter_limit: '-1'
            });
        }
        return fetch(
            '?module=API&method=SiteGroups.getSiteGroups&filter_limit=-1&format=JSON',
            { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } }
        ).then(function (r) { return r.json(); });
    }

    function fetchGroupMap() {
        if (groupCache) {
            return Promise.resolve(groupCache);
        }
        if (groupPromise) {
            return groupPromise;
        }
        groupPromise = callApi().then(function (sites) {
            groupCache = buildMap(sites);
            return groupCache;
        }, function () {
            groupCache = {};
            return groupCache;
        });
        return groupPromise;
    }

    function refreshGroupMap() {
        groupCache   = null;
        groupPromise = null;
        return fetchGroupMap();
    }

    function totalAccessibleSites() {
        return groupCache ? Object.keys(groupCache).length : 0;
    }

    function extractIdSiteFromHref(href) {
        if (!href) { return null; }
        var match = href.match(/[?&#]idSite=(\d+)/i);
        return match ? match[1] : null;
    }

    function compareStrings(a, b) {
        a = (a || '').toLowerCase();
        b = (b || '').toLowerCase();
        if (a < b) { return -1; }
        if (a > b) { return  1; }
        return 0;
    }

    function isHeader(el) {
        return el && el.getAttribute && el.getAttribute('data-sitegroup-header') === '1';
    }

    function getDropdown(ul) {
        return ul && ul.closest ? ul.closest('.dropdown') : null;
    }

    function getSearchInput(ul) {
        var dd = getDropdown(ul);
        return dd ? dd.querySelector('.custom_select_search input') : null;
    }

    function isSearchActive(ul) {
        var input = getSearchInput(ul);
        return !!(input && input.value && input.value.trim());
    }

    // The core site selector prefixes names with "[group] " when a website has a group. The
    // headers already show it, so the prefix is removed from the link text, keeping the search
    // highlight markup.
    function stripGroupPrefix(anchor, group) {
        if (!group || anchor.__sitegroupsStripped === anchor.innerHTML) {
            return;
        }

        // case insensitive: the search highlight shows the matched part with the casing typed
        var prefix       = '[' + group + '] ';
        var prefixLength = prefix.length;
        var text         = anchor.textContent || '';
        if (text.substring(0, prefixLength).toLowerCase() === prefix.toLowerCase()) {
            var walker = document.createTreeWalker(anchor, NodeFilter.SHOW_TEXT, null, false);
            while (prefixLength > 0 && walker.nextNode()) {
                var node    = walker.currentNode;
                var removed = Math.min(prefixLength, node.data.length);
                node.deleteData(0, removed);
                prefixLength -= removed;
            }
        }

        var title = anchor.getAttribute('title');
        if (title && title.indexOf(prefix) === 0) {
            anchor.setAttribute('title', title.substring(prefix.length));
        }

        anchor.__sitegroupsStripped = anchor.innerHTML;
    }

    function areFaviconsDisplayed() {
        return !!(window.piwik && window.piwik.siteGroupsFavicons);
    }

    function areSiteIdsDisplayed() {
        return !!(window.piwik && window.piwik.siteGroupsSiteIds);
    }

    // neutral globe for the websites without a reachable favicon, readable on light and dark themes
    var PLACEHOLDER_FAVICON = 'data:image/svg+xml,' + encodeURIComponent(
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="#8a8f99" stroke-width="1.2">'
        + '<circle cx="8" cy="8" r="6.4"/><path d="M1.6 8h12.8M8 1.6c1.8 1.9 2.6 4 2.6 6.4S9.8 12.5 8 14.4'
        + 'M8 1.6C6.2 3.5 5.4 5.6 5.4 8s.8 4.5 2.6 6.4"/></svg>'
    );

    // Favicons of the websites shown so far, as data URIs (null: the website has none). They are
    // requested in one API call for all the rows on screen, never one request per website.
    var favicons       = {};
    var faviconRequest = null;

    // Set as a CSS variable read by the row ::before, so no node is added inside Vue's <li>.
    function setFavicon(li, favicon) {
        var value = 'url("' + (favicon || PLACEHOLDER_FAVICON) + '")';
        if (li.style.getPropertyValue(FAVICON_PROPERTY) !== value) {
            li.style.setProperty(FAVICON_PROPERTY, value);
        }
    }

    // resolves true when new favicons are known, a single request runs at a time
    function loadFavicons(idSites) {
        if (faviconRequest) {
            return faviconRequest.then(function () { return false; });
        }

        var missing = [];
        idSites.forEach(function (idSite) {
            if (!Object.prototype.hasOwnProperty.call(favicons, idSite) && missing.indexOf(idSite) === -1) {
                missing.push(idSite);
            }
        });
        if (!missing.length) {
            return Promise.resolve(false);
        }

        var request = window.CoreHome && window.CoreHome.AjaxHelper && typeof window.CoreHome.AjaxHelper.fetch === 'function'
            ? window.CoreHome.AjaxHelper.fetch({ method: 'SiteGroups.getFavicons', idSites: missing.join(','), filter_limit: '-1' })
            : Promise.reject(new Error('AjaxHelper unavailable'));

        faviconRequest = Promise.resolve(request).then(function (response) {
            // a queued favicon is fetched in the background, it shows from the next page load
            missing.forEach(function (idSite) { favicons[idSite] = null; });
            (Array.isArray(response) ? response : []).forEach(function (site) {
                favicons[String(site.idsite)] = site.favicon || null;
            });
            return true;
        }, function () {
            // websites without an answer keep the globe until the next page load
            missing.forEach(function (idSite) { favicons[idSite] = null; });
            return true;
        }).then(function (loaded) {
            faviconRequest = null;
            return loaded;
        });

        return faviconRequest;
    }

    function buildHeader(label, groupKey) {
        var li = document.createElement('li');
        li.className = HEADER_CLASS;
        li.setAttribute('data-sitegroup-header', '1');
        li.setAttribute('data-sitegroup-key', groupKey);
        li.setAttribute('role', 'button');
        li.setAttribute('tabindex', '4');

        var caret = document.createElement('span');
        caret.className = 'sitegroup-header-caret';
        caret.setAttribute('aria-hidden', 'true');

        var labelSpan = document.createElement('span');
        labelSpan.className = 'sitegroup-header-label';
        labelSpan.textContent = label;
        li.setAttribute('aria-label', translate('SiteGroups_ToggleGroup', label, label));

        var countSpan = document.createElement('span');
        countSpan.className = 'sitegroup-header-count';

        li.appendChild(caret);
        li.appendChild(labelSpan);
        li.appendChild(countSpan);

        var onActivate = function (event) {
            event.preventDefault();
            event.stopPropagation();
            if (typeof event.stopImmediatePropagation === 'function') {
                event.stopImmediatePropagation();
            }
            var parentUl = li.parentElement;
            if (!parentUl) { return; }
            expandedGroups[groupKey] = li.hasAttribute('data-collapsed');
            writeExpandedGroups(expandedGroups);
            if (typeof parentUl.__sitegroupsApply === 'function') {
                parentUl.__sitegroupsApply();
            }
        };
        li.addEventListener('click', onActivate);
        li.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' || event.key === ' ') {
                onActivate(event);
            }
        });

        return li;
    }

    /**
     * Decorate the <ul> in place, without ever moving Vue's <li> nodes:
     *   - Stamp each Vue <li> with data-sitegroup-id, data-sitegroup-key.
     *   - Assign style.order so that visually <li>s are sorted by group
     *     then by name (flexbox column).
     *   - Maintain one header <li> per visible group, also positioned by
     *     style.order. Headers are extra DOM siblings that Vue's vnode
     *     tree ignores.
     *   - Apply collapse attributes; CSS hides collapsed rows.
     *
     * Re-runs idempotently every time Vue mutates the list — no DOM
     * reshuffle of Vue-owned elements, so search filtering and clearing
     * stay perfectly in sync with Vue's reactive updates.
     */
    function decorate(ul, groupMap) {
        ul.classList.add('sitegroup-flex-host');
        var displayFavicons = areFaviconsDisplayed();
        ul.classList.toggle(FAVICONS_CLASS, displayFavicons);
        ul.classList.toggle(SITE_IDS_CLASS, areSiteIdsDisplayed());
        var missingFavicons = [];

        var children = Array.prototype.slice.call(ul.children);
        var items    = [];
        var existingHeaders = {};

        for (var i = 0; i < children.length; i++) {
            var li = children[i];
            if (isHeader(li)) {
                var hKey = li.getAttribute('data-sitegroup-key');
                if (hKey && !(hKey in existingHeaders)) {
                    existingHeaders[hKey] = li;
                } else {
                    // Duplicate or keyless header — drop it.
                    ul.removeChild(li);
                }
                continue;
            }

            var anchor = li.querySelector ? li.querySelector('a[href]') : null;
            var idSite = anchor ? extractIdSiteFromHref(anchor.getAttribute('href')) : null;
            if (idSite === null) {
                // Not a site row (e.g. "no result"). Leave it alone with
                // no order so it falls back to default flow.
                li.style.order = '';
                continue;
            }

            var group      = groupMap[idSite] || '';
            var groupLabel = group ? decodeGroup(group) : translate('SiteGroups_Ungrouped', 'Ungrouped');
            var groupKey   = group ? groupLabel.toLowerCase() : UNGROUPED_KEY;

            stripGroupPrefix(anchor, group);

            li.setAttribute('data-sitegroup-id', idSite);
            li.setAttribute('data-sitegroup-key', groupKey);

            items.push({
                li:         li,
                groupKey:   groupKey,
                groupLabel: groupLabel,
                name:       (anchor.textContent || '').trim()
            });
        }

        // Sort items: group asc (Ungrouped pinned last), then name asc.
        items.sort(function (a, b) {
            var byGroup = compareStrings(
                a.groupKey === UNGROUPED_KEY ? '￿' : a.groupKey,
                b.groupKey === UNGROUPED_KEY ? '￿' : b.groupKey
            );
            if (byGroup !== 0) { return byGroup; }
            return compareStrings(a.name, b.name);
        });

        // Bucket by group, preserving sort order.
        var groups   = [];
        var groupIdx = {};
        for (var k = 0; k < items.length; k++) {
            var key = items[k].groupKey;
            if (!(key in groupIdx)) {
                groupIdx[key] = groups.length;
                groups.push({
                    key:    key,
                    label:  items[k].groupLabel,
                    items:  []
                });
            }
            groups[groupIdx[key]].items.push(items[k]);
        }

        var searchActive     = isSearchActive(ul);
        var totalSites       = totalAccessibleSites();
        var defaultCollapsed = !searchActive && totalSites >= COLLAPSE_DEFAULT_THRESHOLD;
        var currentIdSite    = window.piwik && window.piwik.idSite ? String(window.piwik.idSite) : '';
        var activeGroup      = currentIdSite ? (groupMap[currentIdSite] || '') : null;
        var activeGroupKey   = activeGroup === null ? null : (activeGroup ? decodeGroup(activeGroup).toLowerCase() : UNGROUPED_KEY);

        // headers are only worth it when at least one website has a group:
        // without any group, no "Uncategorized" header and nothing to collapse
        var showHeaders = groups.some(function (group) { return group.key !== UNGROUPED_KEY; });

        // Walk groups in display order, assigning a contiguous order range
        // so each header sits just above its rows.
        var orderCounter = 1;
        var seenKeys     = {};

        for (var g = 0; g < groups.length; g++) {
            var grp  = groups[g];
            seenKeys[grp.key] = true;

            var pref = expandedGroups[grp.key];
            var collapsed;
            if (searchActive || !showHeaders) {
                collapsed = false;
            } else if (typeof pref === 'boolean') {
                collapsed = !pref;
            } else {
                // the group of the current website stays open
                collapsed = defaultCollapsed && grp.key !== activeGroupKey;
            }

            if (showHeaders) {
                var header = existingHeaders[grp.key];
                if (!header) {
                    header = buildHeader(grp.label, grp.key);
                    ul.appendChild(header);
                } else {
                    // Refresh label in case the canonical casing changed.
                    var labelEl = header.querySelector('.sitegroup-header-label');
                    if (labelEl && labelEl.textContent !== grp.label) {
                        labelEl.textContent = grp.label;
                        header.setAttribute('aria-label', translate('SiteGroups_ToggleGroup', grp.label, grp.label));
                    }
                }
                var countEl = header.querySelector('.sitegroup-header-count');
                if (countEl) {
                    countEl.textContent = String(grp.items.length);
                }
                if (collapsed) {
                    header.setAttribute('data-collapsed', '1');
                } else {
                    header.removeAttribute('data-collapsed');
                }
                header.style.order = String(orderCounter++);
                delete existingHeaders[grp.key]; // mark as kept
            }

            for (var m = 0; m < grp.items.length; m++) {
                var node = grp.items[m].li;
                node.style.order = String(orderCounter++);
                if (collapsed) {
                    node.setAttribute('data-sitegroup-hidden', '1');
                } else {
                    node.removeAttribute('data-sitegroup-hidden');
                }

                // favicons are only loaded for the rows on screen (v-show hides the current website)
                if (displayFavicons && !collapsed && node.style.display !== 'none') {
                    var rowId = node.getAttribute('data-sitegroup-id');
                    if (Object.prototype.hasOwnProperty.call(favicons, rowId)) {
                        setFavicon(node, favicons[rowId]);
                    } else {
                        missingFavicons.push(rowId);
                    }
                }
            }
        }

        // Drop headers for groups that no longer have any rows.
        for (var leftover in existingHeaders) {
            if (Object.prototype.hasOwnProperty.call(existingHeaders, leftover)) {
                var stale = existingHeaders[leftover];
                if (stale.parentNode === ul) {
                    ul.removeChild(stale);
                }
            }
        }

        if (missingFavicons.length) {
            loadFavicons(missingFavicons).then(function (loaded) {
                if (loaded && typeof ul.__sitegroupsApply === 'function') {
                    ul.__sitegroupsApply();
                }
            });
        }

        return true;
    }

    function enhance(ul) {
        if (!ul || ul.__sitegroupsObserved) { return; }
        ul.__sitegroupsObserved = true;

        var isUpdating = false;

        var apply = function () {
            if (isUpdating) { return; }
            fetchGroupMap().then(function (map) {
                isUpdating = true;
                try {
                    decorate(ul, map);
                } finally {
                    setTimeout(function () { isUpdating = false; }, 0);
                }
            });
        };
        ul.__sitegroupsApply = apply;

        var observer = new MutationObserver(function () {
            if (isUpdating) { return; }
            apply();
        });
        // childList: Vue inserts/removes <li>s on search/clear.
        // attributes(href, style): Vue patches the <a> href and toggles
        // <li> v-show via inline style. Either signals a re-decoration.
        observer.observe(ul, {
            childList:       true,
            subtree:         true,
            attributes:      true,
            attributeFilter: ['href', 'style', 'title']
        });

        apply();
    }

    function scanSelectors(root) {
        var lists = (root || document).querySelectorAll('.siteSelector .custom_select_ul_list');
        for (var i = 0; i < lists.length; i++) {
            enhance(lists[i]);
        }
    }

    function decorateCard(card, groupMap) {
        var idSite = card ? card.getAttribute('idsite') : null;
        if (!idSite) {
            return false;
        }
        var key = String(idSite);

        if (!Object.prototype.hasOwnProperty.call(groupMap, key)) {
            return 'unknown';
        }

        var firstUl = card.querySelector('.card-content .row .col ul');
        if (!firstUl) {
            return false; // edit mode
        }

        var info  = firstUl.querySelector('.sitegroup-card-info');
        var group = groupMap[key];
        if (!group) {
            if (info) {
                info.parentNode.removeChild(info);
            }
            return false;
        }

        var labelText = translate('SiteGroups_Group', 'Group') + ':';
        var groupText = ' ' + decodeGroup(group);
        // writing only on changes, the observer would otherwise render the card again and again
        if (info && info.textContent === labelText + groupText) {
            return true;
        }

        if (!info) {
            info = document.createElement('li');
            info.className = 'sitegroup-card-info';
            firstUl.appendChild(info);
        }

        var label = document.createElement('span');
        label.className = 'title';
        label.textContent = labelText;

        while (info.firstChild) {
            info.removeChild(info.firstChild);
        }
        info.appendChild(label);
        info.appendChild(document.createTextNode(groupText));
        return true;
    }

    function collectCards(root) {
        var matched = [];
        if (!root || !root.querySelectorAll) {
            return matched;
        }
        var direct = root.querySelectorAll('.site.card[idsite]');
        for (var i = 0; i < direct.length; i++) {
            matched.push(direct[i]);
        }
        if (root.matches && root.matches('.site.card[idsite]')) {
            matched.push(root);
        }
        return matched;
    }

    function scanCards(root, reload) {
        var cards = Array.isArray(root) ? root : collectCards(root || document);
        if (!cards.length) {
            return;
        }
        (reload ? refreshGroupMap() : fetchGroupMap()).then(function (map) {
            var needsRefresh = false;
            for (var i = 0; i < cards.length; i++) {
                var result = decorateCard(cards[i], map);
                if (result === 'unknown') {
                    var id = cards[i].getAttribute('idsite');
                    if (id && !refreshAttempted[id]) {
                        refreshAttempted[id] = true;
                        needsRefresh = true;
                    }
                }
            }
            if (!needsRefresh) {
                return;
            }
            refreshGroupMap().then(function (freshMap) {
                for (var k = 0; k < cards.length; k++) {
                    decorateCard(cards[k], freshMap);
                }
            });
        });
    }

    // Suggests the existing groups in the website "Group" field, so a group is picked rather than
    // typed again with a different spelling. The field points to this datalist (MeasurableSettings).
    function fillDatalist() {
        fetchGroupMap().then(function (map) {
            var names = {};
            Object.keys(map).forEach(function (idSite) {
                var group = decodeGroup(map[idSite]);
                var key   = group.toLowerCase();
                if (group && !Object.prototype.hasOwnProperty.call(names, key)) {
                    names[key] = group;
                }
            });

            var datalist = document.getElementById(DATALIST_ID);
            if (!datalist) {
                datalist = document.createElement('datalist');
                datalist.id = DATALIST_ID;
                document.body.appendChild(datalist);
            }
            while (datalist.firstChild) {
                datalist.removeChild(datalist.firstChild);
            }

            Object.keys(names).map(function (key) { return names[key]; }).sort(compareStrings).forEach(function (group) {
                var option = document.createElement('option');
                option.value = group;
                datalist.appendChild(option);
            });
        });
    }

    function init() {
        if (!window.MutationObserver) {
            return;
        }

        document.addEventListener('focusin', function (event) {
            var target = event.target;
            if (target && target.tagName === 'INPUT' && target.getAttribute('list') === DATALIST_ID) {
                fillDatalist();
            }
        });

        scanSelectors(document);
        scanCards(document);

        var topObserver = new MutationObserver(function (mutations) {
            var leftEditMode = [];
            for (var i = 0; i < mutations.length; i++) {
                var mutation = mutations[i];
                var target   = mutation.target;

                // a card leaving edit mode may have a new group
                if (mutation.type === 'attributes') {
                    if (target.matches && target.matches('.site.card[idsite]')
                        && (mutation.oldValue || '').indexOf('editingSite') !== -1
                        && !target.classList.contains('editingSite')) {
                        leftEditMode.push(target);
                    }
                    continue;
                }

                if (target.closest && target.closest('.sitegroup-card-info')) {
                    continue;
                }

                var added = mutation.addedNodes;
                for (var j = 0; j < added.length; j++) {
                    var n = added[j];
                    if (n.nodeType !== 1 || n.classList.contains('sitegroup-card-info')) { continue; }
                    if (n.matches && n.matches('.custom_select_ul_list')) {
                        enhance(n);
                    } else if (n.querySelectorAll) {
                        var nested = n.querySelectorAll('.siteSelector .custom_select_ul_list');
                        for (var k = 0; k < nested.length; k++) {
                            enhance(nested[k]);
                        }
                    }
                    var card = n.closest ? n.closest('.site.card[idsite]') : null;
                    if (card) {
                        scanCards([card]);
                    } else if (collectCards(n).length) {
                        scanCards(n);
                    }
                }
            }
            if (leftEditMode.length) {
                scanCards(leftEditMode, true);
            }
        });
        topObserver.observe(document.body, {
            childList:         true,
            subtree:           true,
            attributes:        true,
            attributeFilter:   ['class'],
            attributeOldValue: true
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
