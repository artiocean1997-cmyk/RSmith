/**
 * Theme delete confirmation modal
 * - .btn-delete[href] → navigate after confirm
 * - window.ConfirmDelete.ask(message, onConfirm, options)
 */
(function () {
    'use strict';

    function ensureModal() {
        var modal = document.getElementById('confirmDeleteModal');
        if (modal) return modal;

        modal = document.createElement('div');
        modal.id = 'confirmDeleteModal';
        modal.className = 'confirm-modal';
        modal.setAttribute('hidden', '');
        modal.setAttribute('aria-hidden', 'true');
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-labelledby', 'confirmDeleteTitle');
        modal.innerHTML =
            '<div class="confirm-modal-backdrop"></div>' +
            '<div class="confirm-modal-box">' +
            '  <div class="confirm-modal-icon"><i class="fa-solid fa-triangle-exclamation"></i></div>' +
            '  <h3 id="confirmDeleteTitle">Are you sure?</h3>' +
            '  <p class="confirm-modal-msg">Are you sure you want to delete this record?</p>' +
            '  <div class="confirm-modal-actions">' +
            '    <button type="button" class="btn-secondary confirm-cancel">No, cancel please!</button>' +
            '    <button type="button" class="btn-primary confirm-yes"><i class="fa-solid fa-trash-can"></i> Yes, delete it!</button>' +
            '  </div>' +
            '</div>';
        document.body.appendChild(modal);
        return modal;
    }

    var modal = ensureModal();
    var titleEl = modal.querySelector('#confirmDeleteTitle');
    var msgEl = modal.querySelector('.confirm-modal-msg');
    var yesBtn = modal.querySelector('.confirm-yes');
    var cancelBtn = modal.querySelector('.confirm-cancel');
    var backdrop = modal.querySelector('.confirm-modal-backdrop');
    var pendingHref = null;
    var pendingCb = null;
    var defaultTitle = 'Are you sure?';
    var defaultMsg = 'This will soft-delete the record. You can restore it later from Inactive.';
    var defaultCancelLabel = 'No, cancel please!';
    var defaultYesHtml = '<i class="fa-solid fa-trash-can"></i> Yes, delete it!';

    function closeModal() {
        modal.hidden = true;
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('confirm-modal-open');
        pendingHref = null;
        pendingCb = null;
        if (titleEl) titleEl.textContent = defaultTitle;
        if (msgEl) msgEl.textContent = defaultMsg;
        if (cancelBtn) cancelBtn.textContent = defaultCancelLabel;
        if (yesBtn) yesBtn.innerHTML = defaultYesHtml;
        var iconEl = modal.querySelector('.confirm-modal-icon i');
        if (iconEl) iconEl.className = 'fa-solid fa-triangle-exclamation';
        modal.classList.remove('is-brand');
    }

    function openModal(opts) {
        opts = opts || {};
        pendingHref = opts.href || null;
        pendingCb = typeof opts.onConfirm === 'function' ? opts.onConfirm : null;

        if (titleEl) titleEl.textContent = opts.title || defaultTitle;
        if (msgEl) msgEl.textContent = opts.message || defaultMsg;
        if (cancelBtn) cancelBtn.textContent = opts.cancelLabel || defaultCancelLabel;
        if (yesBtn) {
            if (opts.yesHtml) {
                yesBtn.innerHTML = opts.yesHtml;
            } else {
                yesBtn.innerHTML = '<i class="fa-solid fa-trash-can"></i> ' + (opts.yesLabel || 'Yes, delete it!');
            }
        }
        var iconEl = modal.querySelector('.confirm-modal-icon i');
        if (iconEl) {
            iconEl.className = opts.iconClass || 'fa-solid fa-triangle-exclamation';
        }
        modal.classList.toggle('is-brand', opts.tone === 'brand');

        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('confirm-modal-open');
        if (yesBtn) yesBtn.focus();
    }

    window.ConfirmDelete = {
        ask: function (message, onConfirm, options) {
            options = options || {};
            openModal({
                message: message || defaultMsg,
                onConfirm: onConfirm,
                title: options.title || defaultTitle,
                yesLabel: options.yesLabel || 'Yes, delete it!',
                yesHtml: options.yesHtml || null,
                cancelLabel: options.cancelLabel || defaultCancelLabel,
                iconClass: options.iconClass || null,
                tone: options.tone || null,
                href: null
            });
        }
    };

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.btn-delete');
        if (!btn) return;

        // List pages handle their own AJAX delete
        if (btn.getAttribute('data-ajax') === '1') {
            return;
        }

        e.preventDefault();
        e.stopPropagation();

        var name = btn.getAttribute('data-name') || 'this record';
        var href = btn.getAttribute('href');
        if (!href) return;

        openModal({
            href: href,
            title: 'Are you sure?',
            message: 'Delete "' + name + '"? This will soft-delete it. You can restore later from Inactive.',
            yesLabel: 'Yes, delete it!',
            cancelLabel: 'No, cancel please!'
        });
    }, true);

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('a.btn-restore');
        if (!btn) return;

        // List pages handle their own AJAX restore
        if (btn.getAttribute('data-ajax') === '1') {
            return;
        }

        e.preventDefault();
        e.stopPropagation();

        var name = btn.getAttribute('data-name') || 'this record';
        var href = btn.getAttribute('href');
        if (!href) return;

        openModal({
            href: href,
            title: 'Are you sure?',
            message: 'Restore "' + name + '" back to active?',
            yesHtml: '<i class="fa-solid fa-rotate-left"></i> Yes, Restore',
            cancelLabel: 'No, cancel please!',
            iconClass: 'fa-solid fa-rotate-left',
            tone: 'brand'
        });
    }, true);

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('a.logout-btn');
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();

        var href = btn.getAttribute('href');
        if (!href) return;

        openModal({
            href: href,
            title: 'Logout?',
            message: 'Are you sure you want to Logout?',
            yesHtml: '<i class="fa-solid fa-right-from-bracket"></i> Yes, Logout',
            cancelLabel: 'No, cancel please!',
            iconClass: 'fa-solid fa-right-from-bracket',
            tone: 'brand'
        });
    }, true);

    if (yesBtn) {
        yesBtn.addEventListener('click', function () {
            var href = pendingHref;
            var cb = pendingCb;
            closeModal();
            if (href) {
                window.location.href = href;
            } else if (typeof cb === 'function') {
                cb();
            }
        });
    }
    if (cancelBtn) cancelBtn.addEventListener('click', closeModal);
    if (backdrop) backdrop.addEventListener('click', closeModal);

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !modal.hidden) closeModal();
    });
})();
