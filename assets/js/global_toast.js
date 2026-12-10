/**
 * Global flash toast for ?msg= redirects (add/update/delete/restore) across all modules.
 * Prefers page-specific window.*_TOAST_MSG, then URL ?msg=, then cleans query inplace.
 * Dedupes so the same flash never shows twice on one navigation.
 */
(function (window, document) {
    if (window.__crmToastBound) return;
    window.__crmToastBound = true;

    var DEFAULT_MAP = {
        added: 'Added successfully.',
        updated: 'Updated successfully.',
        deleted: 'Deleted successfully.',
        restored: 'Restored successfully.',
        saved: 'Saved successfully.',
        created: 'Created successfully.',
        converted: 'Converted successfully.',
        already_customer: 'Already converted to customer.',
        perms: 'Permissions saved successfully.',
        app_perms: 'App rights saved successfully.',
        denied: 'Access denied.',
        error: 'Something went wrong.'
    };

    function configureToastr() {
        if (!window.toastr) return false;
        toastr.options = toastr.options || {};
        toastr.options.closeButton = true;
        toastr.options.progressBar = true;
        toastr.options.positionClass = 'toast-top-right';
        toastr.options.timeOut = 3500;
        toastr.options.extendedTimeOut = 1500;
        toastr.options.newestOnTop = true;
        toastr.options.preventDuplicates = true;
        return true;
    }

    function resolveToast() {
        var msg = '';
        var type = 'success';

        if (window.CRM_TOAST_MSG) {
            msg = String(window.CRM_TOAST_MSG || '');
            type = window.CRM_TOAST_TYPE === 'error' ? 'error' : 'success';
        } else if (window.INQUIRY_TOAST_MSG) {
            msg = String(window.INQUIRY_TOAST_MSG || '');
        } else if (window.CUSTOMER_TOAST_MSG) {
            msg = String(window.CUSTOMER_TOAST_MSG || '');
        } else if (window.MASTER_TOAST_MSG) {
            msg = String(window.MASTER_TOAST_MSG || '');
            type = window.MASTER_TOAST_TYPE === 'error' ? 'error' : 'success';
        }

        var params = null;
        try {
            params = new URLSearchParams(window.location.search || '');
        } catch (e) {
            params = null;
        }

        if (!msg && params && params.get('msg')) {
            var key = String(params.get('msg') || '');
            var map = Object.assign({}, DEFAULT_MAP, window.CRM_TOAST_MAP || {});
            if (key === 'error') {
                type = 'error';
                msg = String(params.get('err') || map.error || 'Something went wrong.');
            } else {
                msg = map[key] || '';
            }
        }

        return { msg: msg, type: type, params: params };
    }

    function cleanUrl(params) {
        if (!params || !window.history || !window.history.replaceState) return;
        if (!params.has('msg') && !params.has('err')) return;
        params.delete('msg');
        params.delete('err');
        var q = params.toString();
        var next = window.location.pathname + (q ? '?' + q : '') + (window.location.hash || '');
        window.history.replaceState({}, document.title, next);
    }

    function dedupeKey(msg, type) {
        return 'crm_toast:' + type + ':' + String(msg) + ':' + (window.location.pathname || '');
    }

    function alreadyShown(msg, type) {
        try {
            var key = dedupeKey(msg, type);
            var raw = window.sessionStorage.getItem(key);
            if (!raw) return false;
            var ts = parseInt(raw, 10) || 0;
            // Same flash within 4s (form toast + list redirect) = skip
            if (Date.now() - ts < 4000) return true;
            window.sessionStorage.removeItem(key);
            return false;
        } catch (e) {
            return false;
        }
    }

    function markShown(msg, type) {
        try {
            window.sessionStorage.setItem(dedupeKey(msg, type), String(Date.now()));
        } catch (e) { /* ignore */ }
    }

    function show() {
        if (window.__crmToastShown) return;
        if (!configureToastr()) return;
        var pack = resolveToast();
        if (!pack.msg) {
            if (pack.params && pack.params.has('msg')) cleanUrl(pack.params);
            return;
        }
        if (alreadyShown(pack.msg, pack.type)) {
            cleanUrl(pack.params);
            window.__crmToastShown = true;
            return;
        }
        markShown(pack.msg, pack.type);
        window.__crmToastShown = true;
        if (pack.type === 'error') toastr.error(pack.msg);
        else toastr.success(pack.msg);
        cleanUrl(pack.params);
    }

    function run() {
        setTimeout(show, 50);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', run);
    } else {
        run();
    }

    window.CrmToast = {
        show: function (msg, type) {
            if (!configureToastr() || !msg) return;
            type = type === 'error' ? 'error' : 'success';
            if (alreadyShown(msg, type)) return;
            markShown(msg, type);
            if (type === 'error') toastr.error(String(msg));
            else toastr.success(String(msg));
        },
        flashFromUrl: show
    };
})(window, document);
