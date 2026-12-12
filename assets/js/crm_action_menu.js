/**
 * Global three-dot action menu (Customers-style).
 * Capture-phase handler so one open menu works across all modules.
 */
(function () {
    function isActionMenu(el) {
        return !!(el && el.classList && el.classList.contains('crm-action-menu')
            && !el.classList.contains('crm-status-menu')
            && !el.classList.contains('js-crm-status-menu'));
    }

    function resetDropdown(dd) {
        if (!dd) return;
        dd.setAttribute('hidden', 'hidden');
        dd.classList.remove('is-portal');
        dd.style.position = '';
        dd.style.top = '';
        dd.style.left = '';
        dd.style.right = '';
        dd.style.bottom = '';
        dd.style.zIndex = '';
        dd.style.minWidth = '';
    }

    function positionDropdown(btn, dd) {
        if (!btn || !dd) return;
        dd.classList.add('is-portal');
        dd.style.position = 'fixed';
        dd.style.zIndex = '10060';
        dd.style.right = 'auto';
        dd.style.bottom = 'auto';
        dd.removeAttribute('hidden');
        var rect = btn.getBoundingClientRect();
        var w = Math.max(dd.offsetWidth || 168, 168);
        var h = dd.offsetHeight || 160;
        var top = rect.bottom + 6;
        if (top + h > window.innerHeight - 8) {
            top = Math.max(8, rect.top - h - 6);
        }
        var left = rect.right - w;
        if (left < 8) left = 8;
        if (left + w > window.innerWidth - 8) {
            left = Math.max(8, window.innerWidth - w - 8);
        }
        dd.style.top = Math.round(top) + 'px';
        dd.style.left = Math.round(left) + 'px';
        dd.style.minWidth = w + 'px';
    }

    function closeAll(except) {
        document.querySelectorAll('.crm-action-menu.is-open').forEach(function (menu) {
            if (!isActionMenu(menu)) return;
            if (except && menu === except) return;
            menu.classList.remove('is-open');
            resetDropdown(menu.querySelector('.crm-action-dropdown'));
            var btn = menu.querySelector('.crm-action-dots');
            if (btn) btn.setAttribute('aria-expanded', 'false');
        });
    }

    document.addEventListener('click', function (e) {
        var t = e.target;
        if (!t || !t.closest) return;

        var btn = t.closest('.crm-action-dots');
        if (btn) {
            var menu = btn.closest('.crm-action-menu');
            if (!isActionMenu(menu)) return;
            e.preventDefault();
            e.stopPropagation();
            if (typeof e.stopImmediatePropagation === 'function') {
                e.stopImmediatePropagation();
            }
            var wasOpen = menu.classList.contains('is-open');
            closeAll();
            if (!wasOpen) {
                menu.classList.add('is-open');
                positionDropdown(btn, menu.querySelector('.crm-action-dropdown'));
                btn.setAttribute('aria-expanded', 'true');
            }
            return;
        }

        var openMenu = t.closest('.crm-action-menu.is-open');
        if (openMenu && isActionMenu(openMenu)) {
            // Close after choosing an item; allow the item click to continue.
            if (t.closest('.crm-action-item')) {
                closeAll();
            }
            return;
        }
        closeAll();
    }, true);

    window.addEventListener('resize', function () {
        closeAll();
    });
    window.addEventListener('scroll', function () {
        closeAll();
    }, true);

    window.CrmActionMenu = {
        closeAll: closeAll
    };
})();
