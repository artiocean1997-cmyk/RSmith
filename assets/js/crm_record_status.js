/**
 * Common Active/Inactive status toggle for list grids.
 * Works with .js-crm-status-menu cells from crmRecordStatusToggleHtml().
 */
(function () {
    function closestMenu(el) {
        return el && el.closest ? el.closest('.js-crm-status-menu') : null;
    }

    function resetDropdown(dd) {
        if (!dd) return;
        dd.setAttribute('hidden', 'hidden');
        dd.classList.remove('is-portal');
        dd.style.position = '';
        dd.style.top = '';
        dd.style.left = '';
        dd.style.bottom = '';
        dd.style.minWidth = '';
        dd.style.zIndex = '';
    }

    function positionDropdown(btn, dd) {
        if (!btn || !dd) return;
        dd.classList.add('is-portal');
        dd.style.position = 'fixed';
        dd.style.bottom = 'auto';
        dd.removeAttribute('hidden');
        var rect = btn.getBoundingClientRect();
        var w = Math.max(dd.offsetWidth || 148, 148);
        var h = dd.offsetHeight || 96;
        var top = rect.bottom + 6;
        if (top + h > window.innerHeight - 8) {
            top = Math.max(8, rect.top - h - 6);
        }
        var left = rect.left;
        if (left + w > window.innerWidth - 8) {
            left = Math.max(8, rect.right - w);
        }
        if (left < 8) left = 8;
        dd.style.top = Math.round(top) + 'px';
        dd.style.left = Math.round(left) + 'px';
        dd.style.minWidth = w + 'px';
        dd.style.zIndex = '10060';
    }

    function closeAll(except) {
        document.querySelectorAll('.js-crm-status-menu.is-open').forEach(function (menu) {
            if (except && menu === except) return;
            menu.classList.remove('is-open');
            resetDropdown(menu.querySelector('.crm-status-dropdown'));
            var btn = menu.querySelector('.js-crm-status-trigger');
            if (btn) btn.setAttribute('aria-expanded', 'false');
        });
    }

    function reloadNearestTable(menu) {
        if (!(window.jQuery && jQuery.fn && jQuery.fn.DataTable)) return;
        var tableEl = menu.closest('table');
        if (tableEl && jQuery.fn.DataTable.isDataTable(tableEl)) {
            jQuery(tableEl).DataTable().ajax.reload(null, false);
            return;
        }
        // Fallback: reload first DataTable on page
        jQuery.fn.dataTable.tables({ visible: true, api: true }).ajax.reload(null, false);
    }

    function toast(type, msg) {
        if (window.toastr) {
            toastr[type === 'error' ? 'error' : 'success'](msg);
        }
    }

    function postStatus(url, id, status) {
        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            },
            body: 'id=' + encodeURIComponent(String(id)) + '&status=' + encodeURIComponent(String(status))
        }).then(function (r) { return r.json(); });
    }

    function getAction(url) {
        var sep = url.indexOf('?') >= 0 ? '&' : '?';
        return fetch(url + sep + 'ajax=1', {
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            }
        }).then(function (r) { return r.json(); });
    }

    document.addEventListener('click', function (e) {
        var trigger = e.target.closest ? e.target.closest('.js-crm-status-trigger') : null;
        if (trigger) {
            e.preventDefault();
            e.stopPropagation();
            var menu = closestMenu(trigger);
            if (!menu) return;
            var wasOpen = menu.classList.contains('is-open');
            closeAll();
            if (!wasOpen) {
                menu.classList.add('is-open');
                positionDropdown(trigger, menu.querySelector('.crm-status-dropdown'));
                trigger.setAttribute('aria-expanded', 'true');
            }
            return;
        }

        var opt = e.target.closest ? e.target.closest('.js-crm-status-opt') : null;
        if (opt) {
            e.preventDefault();
            e.stopPropagation();
            var menu2 = closestMenu(opt);
            if (!menu2) return;
            var id = parseInt(menu2.getAttribute('data-id') || '0', 10);
            var prev = String(menu2.getAttribute('data-status') || 'active');
            var next = String(opt.getAttribute('data-status') || '');
            var statusUrl = String(menu2.getAttribute('data-status-url') || '');
            var activateUrl = String(menu2.getAttribute('data-activate-url') || '');
            var deactivateUrl = String(menu2.getAttribute('data-deactivate-url') || '');
            var btn = menu2.querySelector('.js-crm-status-trigger');

            closeAll();
            if (!id || !next || next === prev) return;

            var req;
            if (statusUrl) {
                req = postStatus(statusUrl, id, next);
            } else if (next === 'active' && activateUrl) {
                req = getAction(activateUrl);
            } else if (next === 'inactive' && deactivateUrl) {
                req = getAction(deactivateUrl);
            } else {
                toast('error', 'Status endpoint missing.');
                return;
            }

            if (btn) btn.disabled = true;
            req.then(function (d) {
                if (d && d.ok) {
                    toast('success', d.message || 'Status updated.');
                    reloadNearestTable(menu2);
                } else {
                    toast('error', (d && d.message) || 'Failed to update status.');
                }
            }).catch(function () {
                toast('error', 'Failed to update status.');
            }).finally(function () {
                if (btn) btn.disabled = false;
            });
            return;
        }

        if (!closestMenu(e.target)) {
            closeAll();
        }
    }, true);

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeAll();
    });
    window.addEventListener('resize', function () { closeAll(); });
    window.addEventListener('scroll', function () { closeAll(); }, true);
})();
