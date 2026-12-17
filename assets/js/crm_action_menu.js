/**
 * Global three-dot action menu + shared row-hover Action float.
 * Used across all modules (masters, inquiry, customers, sales, etc.).
 */
(function () {
    var GAP_X = 12;
    var GAP_Y = 8;
    var RESUME_PX = 28;
    var IDLE_MS = 180;

    var hoverFloat = null;
    var hoverMenu = null;
    var hoverSourceItems = null;
    var hoverCloseTimer = null;
    var hoverIdleTimer = null;
    var hoverPinned = false;
    var hoverOnMenu = false;
    var pinX = 0;
    var pinY = 0;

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
        if (dd._crmHomeParent) {
            var parent = dd._crmHomeParent;
            var next = dd._crmHomeNext;
            if (next && next.parentNode === parent) {
                parent.insertBefore(dd, next);
            } else {
                parent.appendChild(dd);
            }
            dd._crmHomeParent = null;
            dd._crmHomeNext = null;
        }
    }

    function parkDropdown(dd) {
        if (!dd || dd.parentNode === document.body) return;
        dd._crmHomeParent = dd.parentNode;
        dd._crmHomeNext = dd.nextSibling;
        document.body.appendChild(dd);
    }

    function positionDropdown(btn, dd) {
        if (!btn || !dd) return;
        parkDropdown(dd);
        dd.classList.add('is-portal');
        dd.style.position = 'fixed';
        dd.style.zIndex = '10060';
        dd.style.right = 'auto';
        dd.style.bottom = 'auto';
        dd.removeAttribute('hidden');
        var rect = btn.getBoundingClientRect();
        var w = Math.max(dd.offsetWidth || 168, 168);
        var h = dd.offsetHeight || 120;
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
            if (menu.classList.contains('is-hover-open')) return;
            menu.classList.remove('is-open');
            var dd = menu.querySelector('.crm-action-dropdown') || menu._crmPortalDd;
            resetDropdown(dd);
            menu._crmPortalDd = null;
            var btn = menu.querySelector('.crm-action-dots');
            if (btn) btn.setAttribute('aria-expanded', 'false');
        });
        document.querySelectorAll('body > .crm-action-dropdown.is-portal:not(.is-row-hover-float)').forEach(function (dd) {
            if (except && (except._crmPortalDd === dd || except.querySelector('.crm-action-dropdown') === dd)) {
                return;
            }
            resetDropdown(dd);
        });
    }

    /* ---------- Shared row-hover Action float ---------- */

    function clearHoverClose() {
        if (hoverCloseTimer) {
            clearTimeout(hoverCloseTimer);
            hoverCloseTimer = null;
        }
    }

    function clearHoverIdle() {
        if (hoverIdleTimer) {
            clearTimeout(hoverIdleTimer);
            hoverIdleTimer = null;
        }
    }

    function ensureHoverFloat() {
        if (hoverFloat && hoverFloat.parentNode) return hoverFloat;
        hoverFloat = document.createElement('div');
        hoverFloat.className = 'crm-action-dropdown is-row-hover-float';
        hoverFloat.setAttribute('role', 'menu');
        hoverFloat.setAttribute('hidden', 'hidden');
        hoverFloat.addEventListener('mouseenter', function () {
            clearHoverClose();
            clearHoverIdle();
            hoverOnMenu = true;
            pinForClick();
        });
        hoverFloat.addEventListener('mouseleave', function () {
            hoverOnMenu = false;
            clearHoverClose();
            hoverCloseTimer = setTimeout(hideRowHoverActions, 200);
        });
        document.body.appendChild(hoverFloat);
        return hoverFloat;
    }

    function hideRowHoverActions() {
        clearHoverClose();
        clearHoverIdle();
        hoverPinned = false;
        hoverOnMenu = false;
        hoverSourceItems = null;
        if (hoverMenu) {
            hoverMenu.classList.remove('is-open', 'is-hover-open');
            hoverMenu = null;
        }
        if (!hoverFloat) return;
        hoverFloat.setAttribute('hidden', 'hidden');
        hoverFloat.classList.remove('is-clickable');
        hoverFloat.style.pointerEvents = 'none';
        hoverFloat.innerHTML = '';
    }

    function pinForClick(x, y) {
        if (!hoverFloat || hoverFloat.hasAttribute('hidden')) return;
        hoverPinned = true;
        if (typeof x === 'number') pinX = x;
        if (typeof y === 'number') pinY = y;
        hoverFloat.style.pointerEvents = 'auto';
        hoverFloat.classList.add('is-clickable');
    }

    function unpinForFollow() {
        hoverPinned = false;
        hoverOnMenu = false;
        if (!hoverFloat) return;
        hoverFloat.style.pointerEvents = 'none';
        hoverFloat.classList.remove('is-clickable');
    }

    function rowActionMenu(tr) {
        if (!tr) return null;
        var menus = tr.querySelectorAll('.crm-action-menu');
        for (var i = 0; i < menus.length; i++) {
            if (isActionMenu(menus[i])) return menus[i];
        }
        return null;
    }

    function isStatusTarget(el) {
        return !!(el && el.closest && el.closest(
            '.crm-status-menu, .js-crm-status-menu, .crm-status-pill, .js-crm-status-trigger, .crm-status-dropdown'
        ));
    }

    function isSrDragTarget(el) {
        return !!(el && el.closest && el.closest('td.crm-col-sr, .crm-sr-cell, .crm-drag-handle'));
    }

    function isRowDragging() {
        return !!document.querySelector('tr.crm-row-chosen, tr.crm-row-drag, tr.sortable-chosen');
    }

    function moveRowHoverActions(menu, clientX, clientY) {
        if (!menu) return;
        var sourceDd = menu.querySelector('.crm-action-dropdown');
        if (!sourceDd) return;

        var float = ensureHoverFloat();
        if (hoverMenu && hoverMenu !== menu) {
            hoverMenu.classList.remove('is-open', 'is-hover-open');
        }

        hoverMenu = menu;
        hoverSourceItems = Array.prototype.slice.call(
            sourceDd.querySelectorAll('a, button, .crm-action-item')
        );
        float.innerHTML = sourceDd.innerHTML;
        menu.classList.add('is-open', 'is-hover-open');

        float.classList.remove('is-clickable');
        float.style.position = 'fixed';
        float.style.zIndex = '10060';
        float.style.right = 'auto';
        float.style.bottom = 'auto';
        float.style.pointerEvents = 'none';
        float.removeAttribute('hidden');

        var w = Math.max(float.offsetWidth || 148, 148);
        var h = float.offsetHeight || 90;
        var left = clientX + GAP_X;
        var top = clientY + GAP_Y;
        if (left + w > window.innerWidth - 8) {
            left = Math.max(8, clientX - w - GAP_X);
        }
        if (top + h > window.innerHeight - 8) {
            top = Math.max(8, clientY - h - GAP_Y);
        }
        if (left < 0) left = 0;
        if (top < 0) top = 0;
        float.style.left = Math.round(left) + 'px';
        float.style.top = Math.round(top) + 'px';
        float.style.minWidth = w + 'px';
    }

    function enableHoverTables() {
        document.querySelectorAll('table.crm-dt-table').forEach(function (t) {
            t.setAttribute('data-row-hover-actions', '1');
        });
    }

    function bindRowHover() {
        document.addEventListener('mousemove', function (e) {
            var tr = e.target && e.target.closest ? e.target.closest('table[data-row-hover-actions="1"] tbody tr') : null;
            if (!tr) return;
            if (isStatusTarget(e.target) || isSrDragTarget(e.target) || isRowDragging()) {
                hideRowHoverActions();
                return;
            }
            if (hoverOnMenu) return;

            clearHoverClose();

            if (hoverPinned) {
                var dx = e.clientX - pinX;
                var dy = e.clientY - pinY;
                if ((dx * dx) + (dy * dy) < (RESUME_PX * RESUME_PX)) {
                    return;
                }
                unpinForFollow();
            }

            clearHoverIdle();
            var menu = rowActionMenu(tr);
            if (!menu) return;
            var cx = e.clientX;
            var cy = e.clientY;
            moveRowHoverActions(menu, cx, cy);
            hoverIdleTimer = setTimeout(function () {
                pinForClick(cx, cy);
            }, IDLE_MS);
        }, true);

        document.addEventListener('mouseover', function (e) {
            var tr = e.target && e.target.closest ? e.target.closest('table[data-row-hover-actions="1"] tbody tr') : null;
            if (!tr) return;
            // entering a new row clears stale close timer
            clearHoverClose();
        }, true);

        document.addEventListener('mouseout', function (e) {
            var tr = e.target && e.target.closest ? e.target.closest('table[data-row-hover-actions="1"] tbody tr') : null;
            if (!tr) return;
            var related = e.relatedTarget;
            if (related && related.closest) {
                if (related.closest('body > .crm-action-dropdown.is-row-hover-float')) {
                    clearHoverClose();
                    hoverOnMenu = true;
                    pinForClick(e.clientX, e.clientY);
                    return;
                }
                if (related.closest('table[data-row-hover-actions="1"] tbody tr') === tr) {
                    return;
                }
            }
            clearHoverIdle();
            clearHoverClose();
            hoverCloseTimer = setTimeout(hideRowHoverActions, 200);
        }, true);

        document.addEventListener('click', function (e) {
            var float = e.target && e.target.closest
                ? e.target.closest('body > .crm-action-dropdown.is-row-hover-float')
                : null;
            if (!float) return;
            var item = e.target.closest('a, button, .crm-action-item');
            if (!item || !float.contains(item)) return;

            e.preventDefault();
            e.stopPropagation();
            if (typeof e.stopImmediatePropagation === 'function') {
                e.stopImmediatePropagation();
            }

            var floatItems = float.querySelectorAll('a, button, .crm-action-item');
            var idx = Array.prototype.indexOf.call(floatItems, item);
            var orig = (hoverSourceItems && idx >= 0) ? hoverSourceItems[idx] : null;
            hideRowHoverActions();
            if (orig && typeof orig.click === 'function') {
                orig.click();
            }
        }, true);
    }

    document.addEventListener('click', function (e) {
        var t = e.target;
        if (!t || !t.closest) return;

        if (t.closest('body > .crm-action-dropdown.is-row-hover-float')) {
            return;
        }

        if (t.closest('table[data-row-hover-actions="1"]')) {
            if (t.closest('.crm-action-item')) {
                return;
            }
        }

        var btn = t.closest('.crm-action-dots');
        if (btn) {
            var menu = btn.closest('.crm-action-menu');
            if (!isActionMenu(menu)) return;
            e.preventDefault();
            e.stopPropagation();
            if (typeof e.stopImmediatePropagation === 'function') {
                e.stopImmediatePropagation();
            }
            hideRowHoverActions();
            var wasOpen = menu.classList.contains('is-open') && !menu.classList.contains('is-hover-open');
            closeAll();
            if (!wasOpen) {
                var dd = menu.querySelector('.crm-action-dropdown') || menu._crmPortalDd;
                if (!dd) return;
                menu.classList.add('is-open');
                menu._crmPortalDd = dd;
                positionDropdown(btn, dd);
                btn.setAttribute('aria-expanded', 'true');
            }
            return;
        }

        if (t.closest('.crm-action-dropdown.is-portal') || t.closest('.crm-action-menu.is-open')) {
            if (t.closest('.crm-action-item')) {
                closeAll();
            }
            return;
        }
        closeAll();
        hideRowHoverActions();
    }, true);

    window.addEventListener('resize', function () {
        closeAll();
        hideRowHoverActions();
    });
    window.addEventListener('scroll', function () {
        closeAll();
        hideRowHoverActions();
    }, true);

    function boot() {
        enableHoverTables();
        bindRowHover();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }

    // DataTables may inject later — re-tag tables on draw if jQuery present
    if (window.jQuery) {
        jQuery(document).on('init.dt draw.dt', function () {
            enableHoverTables();
        });
    }

    window.CrmActionMenu = {
        closeAll: closeAll,
        hideRowHover: hideRowHoverActions,
        enableHoverTables: enableHoverTables
    };
})();
