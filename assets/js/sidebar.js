/**
 * Sidebar toggle + accordion submenus + menu search
 */
(function () {
    if (window.__crmSidebarInit) {
        return;
    }
    window.__crmSidebarInit = true;

    var shell = document.getElementById('appShell');
    if (!shell) return;

    var KEY = 'crm_sidebar_collapsed';
    var ACC_KEY = 'crm_sidebar_acc';
    var toggleBtn = document.getElementById('sidebarToggle');
    var fabBtn = document.getElementById('sidebarFab');
    var headerBtn = document.getElementById('headerSidebarBtn');

    function isCollapsed() {
        return shell.classList.contains('sidebar-collapsed');
    }

    function setCollapsed(collapsed) {
        shell.classList.toggle('sidebar-collapsed', !!collapsed);
        document.body.classList.toggle('sidebar-is-collapsed', !!collapsed);
        try {
            localStorage.setItem(KEY, collapsed ? '1' : '0');
        } catch (e) {}

        var icon = toggleBtn ? toggleBtn.querySelector('i') : null;
        if (icon) {
            icon.className = collapsed ? 'fa-solid fa-angles-right' : 'fa-solid fa-angles-left';
        }
        if (toggleBtn) {
            toggleBtn.title = collapsed ? 'Expand menu' : 'Collapse menu';
            toggleBtn.setAttribute('aria-label', collapsed ? 'Expand menu' : 'Collapse menu to icons');
        }
    }

    function toggle() {
        setCollapsed(!isCollapsed());
    }

    try {
        if (localStorage.getItem(KEY) === '1') {
            setCollapsed(true);
        }
    } catch (e) {}

    if (toggleBtn) toggleBtn.addEventListener('click', toggle);
    if (fabBtn) fabBtn.addEventListener('click', function () { setCollapsed(false); });
    if (headerBtn) headerBtn.addEventListener('click', toggle);

    shell.addEventListener('click', function (e) {
        if (e.target === shell && !isCollapsed() && window.matchMedia('(max-width: 900px)').matches) {
            setCollapsed(true);
        }
    });

    try {
        if (localStorage.getItem(KEY) === null && window.matchMedia('(max-width: 900px)').matches) {
            setCollapsed(true);
        }
    } catch (e) {}

    // Accordion submenus — only one group open at a time
    var accState = {};
    try {
        accState = JSON.parse(localStorage.getItem(ACC_KEY) || '{}') || {};
    } catch (e) {
        accState = {};
    }

    function accordionList() {
        return document.querySelectorAll('.sidebar-accordion');
    }

    function setAccordionOpen(acc, open) {
        if (!acc) return;
        var btn = acc.querySelector('.sidebar-acc-btn');
        var name = acc.getAttribute('data-accordion') || '';
        acc.classList.toggle('is-open', !!open);
        if (btn) {
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            btn.classList.toggle('is-active', !!open);
        }
        if (name) accState[name] = !!open;
    }

    function closeOtherAccordions(keep) {
        accordionList().forEach(function (other) {
            if (other !== keep) setAccordionOpen(other, false);
        });
    }

    function persistAccordions() {
        try {
            localStorage.setItem(ACC_KEY, JSON.stringify(accState));
        } catch (err) {}
    }

    function openOnlyAccordion(acc) {
        closeOtherAccordions(acc);
        setAccordionOpen(acc, true);
        persistAccordions();
    }

    accordionList().forEach(function (acc) {
        var name = acc.getAttribute('data-accordion') || '';
        var btn = acc.querySelector('.sidebar-acc-btn');
        if (!btn) return;

        var forcedOpen = acc.classList.contains('is-open') || acc.getAttribute('data-default-open') === '1';
        if (!forcedOpen && Object.prototype.hasOwnProperty.call(accState, name)) {
            setAccordionOpen(acc, !!accState[name]);
        }

        btn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            if (document.body.classList.contains('sidebar-is-searching')) {
                return;
            }

            if (isCollapsed()) {
                setCollapsed(false);
                openOnlyAccordion(acc);
                return;
            }

            if (acc.classList.contains('is-open')) {
                setAccordionOpen(acc, false);
                persistAccordions();
                return;
            }

            openOnlyAccordion(acc);
        });
    });

    (function keepSingleAccordionOpen() {
        var preferred = null;
        accordionList().forEach(function (acc) {
            if (!preferred && acc.querySelector('a.sidebar-link.active')) preferred = acc;
        });
        if (!preferred) {
            accordionList().forEach(function (acc) {
                if (!preferred && (acc.classList.contains('is-open') || acc.getAttribute('data-default-open') === '1')) {
                    preferred = acc;
                }
            });
        }
        if (!preferred) return;
        openOnlyAccordion(preferred);
    })();

    // Header search: expand sidebar if collapsed so results are visible
    function ensureSidebarVisibleForSearch() {
        if (isCollapsed()) {
            setCollapsed(false);
        }
    }

    // Menu search
    var searchInput = document.getElementById('sidebarMenuSearch');
    var searchClear = document.getElementById('sidebarMenuSearchClear');
    var searchEmpty = document.getElementById('sidebarSearchEmpty');
    var sidebarScroll = document.getElementById('sidebarScroll');

    function linkLabel(el) {
        var t = (el.getAttribute('title') || '').trim();
        var spans = el.querySelectorAll('span');
        var texts = [];
        spans.forEach(function (s) {
            if (s.classList.contains('sidebar-dot')) return;
            var v = (s.textContent || '').trim();
            if (v) texts.push(v);
        });
        return (t + ' ' + texts.join(' ')).toLowerCase().replace(/\s+/g, ' ').trim();
    }

    function filterSidebarMenu(raw) {
        var q = (raw || '').trim().toLowerCase().replace(/\s+/g, ' ');
        var searching = q.length > 0;
        document.body.classList.toggle('sidebar-is-searching', searching);
        if (searchClear) searchClear.hidden = !searching;

        if (!sidebarScroll) return;

        var links = sidebarScroll.querySelectorAll('a.sidebar-link');
        var matchCount = 0;

        links.forEach(function (link) {
            if (!searching) {
                link.classList.remove('sidebar-search-hide');
                matchCount++;
                return;
            }
            var ok = linkLabel(link).indexOf(q) !== -1;
            link.classList.toggle('sidebar-search-hide', !ok);
            if (ok) matchCount++;
        });

        sidebarScroll.querySelectorAll('.sidebar-accordion').forEach(function (acc) {
            var btn = acc.querySelector('.sidebar-acc-btn');
            var visibleLinks = acc.querySelectorAll('a.sidebar-link:not(.sidebar-search-hide)');
            var hasMatch = visibleLinks.length > 0;
            if (searching) {
                if (btn) {
                    var btnText = ((btn.textContent || '') + ' ' + (btn.getAttribute('title') || '')).toLowerCase();
                    var btnMatch = btnText.indexOf(q) !== -1;
                    // If accordion title matches, show all its links
                    if (btnMatch) {
                        acc.querySelectorAll('a.sidebar-link').forEach(function (link) {
                            if (link.classList.contains('sidebar-search-hide')) {
                                link.classList.remove('sidebar-search-hide');
                                matchCount++;
                            }
                        });
                        hasMatch = true;
                    }
                    btn.classList.toggle('sidebar-search-hide', !hasMatch && !btnMatch);
                }
                acc.classList.toggle('is-open', hasMatch);
                if (btn) btn.setAttribute('aria-expanded', hasMatch ? 'true' : 'false');
            } else if (btn) {
                btn.classList.remove('sidebar-search-hide');
            }
        });

        sidebarScroll.querySelectorAll('.sidebar-section').forEach(function (section) {
            if (!searching) {
                section.classList.remove('sidebar-search-hide');
                var card = section.querySelector('.sidebar-dept-card');
                if (card) card.classList.remove('sidebar-search-hide');
                return;
            }
            var any = section.querySelectorAll('a.sidebar-link:not(.sidebar-search-hide)').length > 0;
            var card = section.querySelector('.sidebar-dept-card');
            if (card) {
                var cardText = (card.textContent || '').toLowerCase();
                var cardOk = cardText.indexOf(q) !== -1;
                card.classList.toggle('sidebar-search-hide', !cardOk);
                if (cardOk) any = true;
            }
            section.classList.toggle('sidebar-search-hide', !any);
        });

        if (!searching) {
            var restore = null;
            sidebarScroll.querySelectorAll('.sidebar-accordion').forEach(function (acc) {
                var name = acc.getAttribute('data-accordion') || '';
                var open = Object.prototype.hasOwnProperty.call(accState, name)
                    ? !!accState[name]
                    : (acc.getAttribute('data-default-open') === '1');
                if (open && !restore) restore = acc;
            });
            if (restore) {
                openOnlyAccordion(restore);
            } else {
                closeOtherAccordions(null);
                persistAccordions();
            }
        }

        if (searchEmpty) {
            var visible = sidebarScroll.querySelectorAll('a.sidebar-link:not(.sidebar-search-hide)').length;
            searchEmpty.hidden = !searching || visible > 0;
        }
    }

    if (searchInput) {
        searchInput.addEventListener('input', function () {
            if ((searchInput.value || '').trim() !== '') {
                ensureSidebarVisibleForSearch();
            }
            filterSidebarMenu(searchInput.value);
        });
        searchInput.addEventListener('focus', function () {
            ensureSidebarVisibleForSearch();
        });
        searchInput.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                searchInput.value = '';
                filterSidebarMenu('');
                searchInput.blur();
            }
        });
    }
    if (searchClear) {
        searchClear.addEventListener('click', function () {
            if (searchInput) {
                searchInput.value = '';
                filterSidebarMenu('');
                searchInput.focus();
            }
        });
    }

    // Keep sidebar scroll position after menu click / page reload
    var SCROLL_KEY = 'crm_sidebar_scroll_top';
    var scrollSaveTimer = null;

    function saveSidebarScroll() {
        if (!sidebarScroll) return;
        try {
            sessionStorage.setItem(SCROLL_KEY, String(sidebarScroll.scrollTop || 0));
        } catch (e) {}
    }

    function restoreSidebarScroll() {
        if (!sidebarScroll) return;
        var y = 0;
        try {
            y = parseInt(sessionStorage.getItem(SCROLL_KEY) || '0', 10) || 0;
        } catch (e) {
            y = 0;
        }

        if (y > 0) {
            sidebarScroll.scrollTop = y;
            return;
        }

        // First visit / no saved scroll: keep active item in view without forcing top
        var active = sidebarScroll.querySelector('a.sidebar-link.active');
        if (active && typeof active.scrollIntoView === 'function') {
            try {
                active.scrollIntoView({ block: 'nearest', inline: 'nearest' });
            } catch (e) {
                active.scrollIntoView(false);
            }
        }
    }

    if (sidebarScroll) {
        sidebarScroll.addEventListener('scroll', function () {
            if (scrollSaveTimer) clearTimeout(scrollSaveTimer);
            scrollSaveTimer = setTimeout(saveSidebarScroll, 80);
        }, { passive: true });

        sidebarScroll.querySelectorAll('a.sidebar-link[href]').forEach(function (link) {
            link.addEventListener('click', function () {
                saveSidebarScroll();
            });
        });

        // Restore after layout paints (fonts/icons can shift height)
        requestAnimationFrame(function () {
            restoreSidebarScroll();
            setTimeout(restoreSidebarScroll, 60);
            setTimeout(restoreSidebarScroll, 200);
        });
    }
})();
