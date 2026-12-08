/**
 * Header user profile dropdown (<ul><li> menu) — My Profile Details + Logout
 */
(function () {
    'use strict';

    var wrap = document.getElementById('headerProfile');
    var btn = document.getElementById('headerProfileBtn');
    var panel = document.getElementById('headerProfileMenu');
    if (!wrap || !btn || !panel) {
        return;
    }

    function setOpen(open) {
        if (open) {
            // Close notification dropdown if open so panels do not overlap
            var notifyWrap = document.getElementById('headerNotify');
            var notifyBtn = document.getElementById('headerBellBtn');
            var notifyPanel = document.getElementById('headerNotifyPanel');
            if (notifyWrap && notifyWrap.classList.contains('is-open')) {
                notifyWrap.classList.remove('is-open');
                if (notifyPanel) notifyPanel.hidden = true;
                if (notifyBtn) notifyBtn.setAttribute('aria-expanded', 'false');
            }
            panel.hidden = false;
            wrap.classList.add('is-open');
            btn.setAttribute('aria-expanded', 'true');
        } else {
            panel.hidden = true;
            wrap.classList.remove('is-open');
            btn.setAttribute('aria-expanded', 'false');
        }
    }

    btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        setOpen(panel.hidden);
    });

    document.addEventListener('click', function (e) {
        if (!wrap.classList.contains('is-open')) {
            return;
        }
        if (wrap.contains(e.target)) {
            return;
        }
        setOpen(false);
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && wrap.classList.contains('is-open')) {
            setOpen(false);
            btn.focus();
        }
    });
})();

