/**
 * Header bell — load / mark notifications
 * + page toast + OS/browser notification when NEW item arrives (not on refresh)
 * Bell icon always stays; badge / toast clear on mark as read.
 */
(function () {
    'use strict';

    var wrap = document.getElementById('headerNotify');
    var btn = document.getElementById('headerBellBtn');
    var panel = document.getElementById('headerNotifyPanel');
    var body = document.getElementById('headerNotifyBody');
    var badge = document.getElementById('headerBellBadge');
    var markAllBtn = document.getElementById('headerNotifyMarkAll');
    if (!wrap || !btn || !panel || !body) {
        return;
    }

    var ajaxUrl = wrap.getAttribute('data-ajax-url') || '';
    var iconUrl = wrap.getAttribute('data-icon-url') || '';
    var swUrl = wrap.getAttribute('data-sw-url') || '';
    var enableLink = document.getElementById('headerNotifyEnableBrowser');
    var knownIds = {};
    var dismissedOnPage = {};
    var bootstrapped = false;
    var permInFlight = false;
    var swReg = null;

    function canUseBrowserNotify() {
        return typeof window.Notification !== 'undefined';
    }

    function syncEnableLink() {
        if (!enableLink) return;
        if (!canUseBrowserNotify() || Notification.permission === 'granted') {
            enableLink.hidden = true;
            return;
        }
        enableLink.hidden = false;
        enableLink.textContent = Notification.permission === 'denied'
            ? 'Alerts blocked'
            : 'Enable alerts';
        enableLink.title = Notification.permission === 'denied'
            ? 'Browser notifications are blocked in site settings'
            : 'Click to allow browser notifications';
    }

    function ensureNotifyPermission(fromGesture) {
        if (!canUseBrowserNotify()) return Promise.resolve('denied');
        syncEnableLink();
        if (Notification.permission === 'granted' || Notification.permission === 'denied') {
            return Promise.resolve(Notification.permission);
        }
        if (!fromGesture || permInFlight) {
            return Promise.resolve(Notification.permission);
        }
        permInFlight = true;
        try {
            var p = Notification.requestPermission();
            if (p && typeof p.then === 'function') {
                return p.then(function (res) {
                    permInFlight = false;
                    syncEnableLink();
                    return res;
                }, function () {
                    permInFlight = false;
                    syncEnableLink();
                    return Notification.permission;
                });
            }
            permInFlight = false;
            syncEnableLink();
            return Promise.resolve(Notification.permission);
        } catch (e) {
            permInFlight = false;
            return Promise.resolve('denied');
        }
    }

    function ensureServiceWorker() {
        if (!('serviceWorker' in navigator) || !swUrl) {
            return Promise.resolve(null);
        }
        if (swReg && swReg.active) return Promise.resolve(swReg);
        return navigator.serviceWorker.register(swUrl).then(function (reg) {
            swReg = reg;
            return reg;
        }).catch(function () {
            return null;
        });
    }

    function openNativeNotification(title, opts, link) {
        try {
            var note = new Notification(title, opts);
            note.onclick = function () {
                try { window.focus(); } catch (e1) { /* ignore */ }
                if (link) {
                    window.location.href = link;
                }
                try { note.close(); } catch (e2) { /* ignore */ }
            };
            setTimeout(function () {
                try { note.close(); } catch (e3) { /* ignore */ }
            }, 10000);
        } catch (e) { /* ignore */ }
    }

    function showBrowserNotification(n) {
        if (!canUseBrowserNotify() || Notification.permission !== 'granted') {
            return;
        }

        var title = n.title || 'Ocean CRM';
        var bodyText = n.message || '';
        var link = resolveNotifyHref(n);
        if (link === '#') link = '';
        var tag = 'crm-notify-' + String(n.id || Date.now());
        var opts = {
            body: bodyText,
            icon: iconUrl || undefined,
            badge: iconUrl || undefined,
            tag: tag,
            renotify: true,
            requireInteraction: false,
            data: { url: link, id: n.id || 0 }
        };

        // Prefer active SW showNotification (works in background), fallback to window.Notification
        if (swReg && swReg.active && typeof swReg.showNotification === 'function') {
            swReg.showNotification(title, opts).catch(function () {
                openNativeNotification(title, opts, link);
            });
            return;
        }

        openNativeNotification(title, opts, link);
    }

    function ensureToastHost() {
        var host = document.getElementById('crmNotifyToastHost');
        if (host) return host;
        host = document.createElement('div');
        host.id = 'crmNotifyToastHost';
        host.className = 'crm-notify-toast-host';
        host.setAttribute('aria-live', 'polite');
        document.body.appendChild(host);
        return host;
    }

    function dismissToastById(id) {
        id = String(id || '');
        var host = document.getElementById('crmNotifyToastHost');
        if (!host || !id) return;
        Array.prototype.slice.call(host.querySelectorAll('.crm-notify-toast[data-id="' + id + '"]')).forEach(function (el) {
            el.classList.remove('is-in');
            el.classList.add('is-out');
            setTimeout(function () {
                if (el.parentNode) el.parentNode.removeChild(el);
            }, 280);
        });
    }

    function dismissAllToasts() {
        var host = document.getElementById('crmNotifyToastHost');
        if (!host) return;
        Array.prototype.slice.call(host.querySelectorAll('.crm-notify-toast')).forEach(function (el) {
            el.classList.remove('is-in');
            el.classList.add('is-out');
            setTimeout(function () {
                if (el.parentNode) el.parentNode.removeChild(el);
            }, 280);
        });
    }

    function closePanel() {
        panel.hidden = true;
        btn.setAttribute('aria-expanded', 'false');
        wrap.classList.remove('is-open');
    }

    function openPanel() {
        panel.hidden = false;
        btn.setAttribute('aria-expanded', 'true');
        wrap.classList.add('is-open');
        refreshList({ forceRender: true });
    }

    function setBadge(unread) {
        if (!badge) return;
        unread = parseInt(unread, 10) || 0;
        if (unread > 0) {
            badge.hidden = false;
            badge.textContent = unread > 99 ? '99+' : String(unread);
        } else {
            badge.hidden = true;
            badge.textContent = '0';
        }
    }

    function escapeHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function appBase() {
        return wrap.getAttribute('data-app-base') || '';
    }

    function resolveNotifyHref(n) {
        n = n || {};
        var link = String(n.link || '').trim();
        var type = String(n.type || '');
        var refType = String(n.ref_type || '');
        var refId = parseInt(n.ref_id, 10) || 0;
        var toFollowUp = (type === 'follow_up_added' || type === 'follow_up_reminder');

        if (toFollowUp) {
            return appBase() + '/inquiry/followups.php';
        }

        if (!link || link === '#') {
            if (refType === 'inquiry' && refId > 0) {
                return appBase() + '/inquiry/view.php?id=' + refId;
            }
            return '#';
        }

        return link;
    }

    function goToNotifyLink(href) {
        if (!href || href === '#') {
            return;
        }
        try {
            var a = document.createElement('a');
            a.href = href;
            var targetPath = decodeURIComponent(a.pathname || '') + (a.search || '');
            var curPath = decodeURIComponent(window.location.pathname || '') + (window.location.search || '');
            if (targetPath === curPath) {
                if (a.hash) {
                    var id = a.hash.replace(/^#/, '');
                    var el = id ? document.getElementById(id) : null;
                    if (window.location.hash !== a.hash) {
                        window.location.hash = a.hash;
                    }
                    if (el) {
                        el.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                } else {
                    window.location.reload();
                }
                return;
            }
        } catch (err) { /* fall through */ }
        window.location.href = href;
    }

    function renderItems(items) {
        if (!items || !items.length) {
            body.innerHTML = '<div class="header-notify-empty">No new notifications</div>';
            return;
        }
        var html = '';
        items.forEach(function (n) {
            var link = resolveNotifyHref(n);
            var ico = notifyIcon(n.type);
            var unreadCls = n.is_read ? '' : ' is-unread';
            html += '<a class="header-notify-item' + unreadCls + '" href="' + escapeHtml(link) + '"'
                + ' data-id="' + (n.id || 0) + '"'
                + ' data-type="' + escapeHtml(n.type || '') + '"'
                + ' data-ref-type="' + escapeHtml(n.ref_type || '') + '"'
                + ' data-ref-id="' + (n.ref_id || 0) + '">'
                + '<span class="header-notify-ico"><i class="fa-solid ' + ico + '"></i></span>'
                + '<span class="header-notify-meta">'
                + '<strong>' + escapeHtml(n.title) + '</strong>'
                + '<small>' + escapeHtml(n.message) + '</small>'
                + '<small class="header-notify-time">' + escapeHtml(n.time_ago || '') + '</small>'
                + '</span></a>';
        });
        body.innerHTML = html;
    }

    function notifyIcon(type) {
        if (type === 'inquiry_added') return 'fa-clipboard-question';
        if (type === 'inquiry_assigned') return 'fa-user-check';
        if (type === 'follow_up_added' || type === 'follow_up_reminder') return 'fa-clock-rotate-left';
        return 'fa-bell';
    }

    function showCornerToast(n) {
        var id = parseInt(n.id, 10) || 0;
        if (id <= 0) return;

        var host = ensureToastHost();
        if (host.querySelector('.crm-notify-toast[data-id="' + id + '"]')) {
            return;
        }

        var el = document.createElement('div');
        el.className = 'crm-notify-toast';
        el.setAttribute('data-id', String(id));
        var ico = notifyIcon(n.type);
        var link = resolveNotifyHref(n);
        if (link && link !== '#') {
            el.classList.add('is-clickable');
            el.setAttribute('role', 'link');
            el.setAttribute('tabindex', '0');
        }
        el.innerHTML =
            '<button type="button" class="crm-notify-toast-close" aria-label="Close">&times;</button>'
            + '<div class="crm-notify-toast-ico"><i class="fa-solid ' + ico + '"></i></div>'
            + '<div class="crm-notify-toast-copy">'
            + '<strong>' + escapeHtml(n.title || 'Notification') + '</strong>'
            + '<small>' + escapeHtml(n.message || '') + '</small>'
            + '<div class="crm-notify-toast-actions">'
            + (link && link !== '#' ? '<a class="crm-notify-toast-link" href="' + escapeHtml(link) + '">Open</a>' : '')
            + '<button type="button" class="crm-notify-toast-read">Mark as read</button>'
            + '</div>'
            + '</div>';

        host.appendChild(el);
        requestAnimationFrame(function () {
            el.classList.add('is-in');
        });

        var close = function (temporaryHide) {
            if (temporaryHide) {
                dismissedOnPage[String(id)] = true;
            }
            el.classList.remove('is-in');
            el.classList.add('is-out');
            setTimeout(function () {
                if (el.parentNode) el.parentNode.removeChild(el);
            }, 220);
        };

        var openFromToast = function () {
            if (!link || link === '#') return;
            dismissToastById(id);
            postAction('mark_read', { id: id }).then(function (data) {
                if (data && data.ok) {
                    setBadge(data.unread);
                    if (!panel.hidden) {
                        renderItems(data.items || []);
                    }
                }
            }).catch(function () { /* silent */ }).then(function () {
                goToNotifyLink(link);
            });
        };

        el.querySelector('.crm-notify-toast-close').addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            close(true);
        });

        var openLink = el.querySelector('.crm-notify-toast-link');
        if (openLink) {
            openLink.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                openFromToast();
            });
        }

        el.addEventListener('click', function (e) {
            if (e.target.closest('.crm-notify-toast-close') || e.target.closest('.crm-notify-toast-read')) {
                return;
            }
            if (!link || link === '#') return;
            e.preventDefault();
            openFromToast();
        });

        var readBtn = el.querySelector('.crm-notify-toast-read');
        if (readBtn) {
            readBtn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                readBtn.disabled = true;
                postAction('mark_read', { id: id }).then(function (data) {
                    if (data && data.ok) {
                        setBadge(data.unread);
                        if (!panel.hidden) {
                            renderItems(data.items || []);
                        }
                    }
                    close(false);
                }).catch(function () {
                    readBtn.disabled = false;
                });
            });
        }
    }

    function syncPersistentToasts(items) {
        items = items || [];
        var unreadList = [];
        var activeIds = {};
        items.forEach(function (n) {
            var id = parseInt(n.id, 10) || 0;
            if (id <= 0 || n.is_read || dismissedOnPage[String(id)]) {
                return;
            }
            unreadList.push(n);
        });

        // Show newest unread notifications (up to 6) persistently until marked as read
        var visible = unreadList.slice(0, 6);
        visible.forEach(function (n) {
            activeIds[String(n.id)] = true;
        });

        var host = document.getElementById('crmNotifyToastHost');
        if (host) {
            Array.prototype.slice.call(host.querySelectorAll('.crm-notify-toast')).forEach(function (el) {
                var tid = el.getAttribute('data-id') || '';
                if (!activeIds[tid] && el.parentNode) {
                    el.parentNode.removeChild(el);
                }
            });
        }

        visible.slice().reverse().forEach(showCornerToast);
    }

    function rememberAndToast(items, allowOsNotify) {
        items = items || [];
        syncPersistentToasts(items);

        var fresh = [];
        items.forEach(function (n) {
            var id = parseInt(n.id, 10) || 0;
            if (id <= 0) return;
            if (!knownIds[id]) {
                knownIds[id] = true;
                if (!n.is_read) {
                    fresh.push(n);
                }
            }
        });

        // First sync after page load/refresh — do NOT re-fire OS browser popups on refresh
        if (!bootstrapped) {
            bootstrapped = true;
            return;
        }

        if (allowOsNotify && fresh.length) {
            fresh.sort(function (a, b) { return (b.id || 0) - (a.id || 0); });
            ensureServiceWorker().then(function () {
                fresh.slice(0, 8).reverse().forEach(showBrowserNotification);
            });
        }
    }

    function postAction(action, extra) {
        if (!ajaxUrl) {
            return Promise.reject();
        }
        var fd = new FormData();
        fd.append('action', action);
        if (extra && extra.id) {
            fd.append('id', String(extra.id));
        }
        return fetch(ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            },
            body: fd
        }).then(function (res) {
            return res.json();
        });
    }

    function refreshList(opts) {
        opts = opts || {};
        postAction('list').then(function (data) {
            if (!data || !data.ok) return;
            setBadge(data.unread);
            var items = data.items || [];
            rememberAndToast(items, !!opts.toast);
            if (!panel.hidden || opts.forceRender) {
                renderItems(items);
            }
        }).catch(function () { /* silent */ });
    }

    document.addEventListener('click', function () {
        ensureNotifyPermission(true);
        ensureServiceWorker();
    }, { capture: true });

    if (enableLink) {
        enableLink.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            ensureNotifyPermission(true).then(function (perm) {
                if (perm === 'granted') {
                    showBrowserNotification({
                        id: 'enabled-' + Date.now(),
                        title: 'Ocean CRM',
                        message: 'Browser notifications enabled.',
                        link: ''
                    });
                }
            });
        });
    }

    btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        ensureNotifyPermission(true);
        ensureServiceWorker();
        if (panel.hidden) {
            openPanel();
        } else {
            closePanel();
        }
    });

    document.addEventListener('click', function (e) {
        if (!wrap.contains(e.target)) {
            closePanel();
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closePanel();
        }
    });

    if (markAllBtn) {
        markAllBtn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            postAction('mark_all').then(function (data) {
                if (!data || !data.ok) return;
                setBadge(data.unread);
                renderItems(data.items || []);
                dismissAllToasts();
            }).catch(function () { /* silent */ });
        });
    }

    body.addEventListener('click', function (e) {
        var item = e.target.closest('.header-notify-item');
        if (!item) return;
        e.preventDefault();
        e.stopPropagation();

        var id = parseInt(item.getAttribute('data-id') || '0', 10);
        var href = resolveNotifyHref({
            link: item.getAttribute('href') || '',
            type: item.getAttribute('data-type') || '',
            ref_type: item.getAttribute('data-ref-type') || '',
            ref_id: item.getAttribute('data-ref-id') || 0
        });

        closePanel();
        dismissToastById(id);

        var finish = function () {
            goToNotifyLink(href);
        };

        if (id > 0) {
            postAction('mark_read', { id: id }).then(function (data) {
                if (data && data.ok) {
                    setBadge(data.unread);
                }
            }).catch(function () { /* silent */ }).then(finish);
        } else {
            finish();
        }
    });

    syncEnableLink();
    ensureServiceWorker();
    refreshList({ forceRender: false, toast: false });

    window.CrmHeaderNotify = {
        refresh: function () {
            refreshList({ toast: true });
        }
    };

    // Fast poll — other browser/user adds inquiry → toast + OS notify ~1s
    setInterval(function () {
        refreshList({ toast: true });
    }, 1000);

    // Tab/browser switch back → check immediately (no wait for next tick)
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            refreshList({ toast: true });
        }
    });
    window.addEventListener('focus', function () {
        refreshList({ toast: true });
    });
})();
