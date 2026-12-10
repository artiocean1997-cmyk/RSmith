(function () {
    var form = document.getElementById('leaveForm');
    var fromEl = document.getElementById('leave_from_date');
    var toEl = document.getElementById('leave_to_date');
    var typeEl = document.getElementById('leave_type_id');
    var typeHint = document.getElementById('leave_type_hint');
    if (!form || !fromEl || !toEl || !typeEl) {
        return;
    }

    function parseDate(v) {
        v = (v || '').toString().trim();
        if (!v) {
            return null;
        }
        if (/^\d{4}-\d{2}-\d{2}$/.test(v)) {
            var y = v.split('-');
            return new Date(parseInt(y[0], 10), parseInt(y[1], 10) - 1, parseInt(y[2], 10));
        }
        if (/^\d{2}-\d{2}-\d{4}$/.test(v)) {
            var d = v.split('-');
            return new Date(parseInt(d[2], 10), parseInt(d[1], 10) - 1, parseInt(d[0], 10));
        }
        return null;
    }

    function calcDays(fromVal, toVal) {
        var a = parseDate(fromVal);
        var b = parseDate(toVal);
        if (!a || !b || isNaN(a.getTime()) || isNaN(b.getTime()) || b < a) {
            return 0;
        }
        return Math.floor((b.getTime() - a.getTime()) / 86400000) + 1;
    }

    function formatDays(n) {
        if (!n && n !== 0) {
            return '0';
        }
        if (Math.floor(n) === n) {
            return String(n);
        }
        return String(Math.round(n * 100) / 100);
    }

    function selectedMaxDays() {
        var opt = typeEl.options[typeEl.selectedIndex];
        if (!opt || !opt.value) {
            return 0;
        }
        return parseFloat(opt.getAttribute('data-days-allowed') || '0') || 0;
    }

    function updateTypeHint() {
        if (!typeHint) {
            return;
        }
        var maxDays = selectedMaxDays();
        typeHint.textContent = maxDays > 0
            ? ('Allowed: ' + formatDays(maxDays) + ' day(s)')
            : '';
    }

    function showError(msg) {
        if (window.toastr && typeof window.toastr.error === 'function') {
            window.toastr.error(msg);
        } else {
            alert(msg);
        }
    }

    form.addEventListener('submit', function (e) {
        var fromVal = fromEl.value || '';
        var toVal = toEl.value || '';
        if (!typeEl.value) {
            e.preventDefault();
            showError('Leave type is required.');
            return;
        }
        if (!fromVal || !toVal) {
            e.preventDefault();
            showError('Valid from / to dates are required.');
            return;
        }
        var days = calcDays(fromVal, toVal);
        if (days <= 0) {
            e.preventDefault();
            showError('To date must be on or after from date.');
            return;
        }
        var maxDays = selectedMaxDays();
        if (maxDays <= 0) {
            e.preventDefault();
            showError('Days allowed is not configured for this leave type.');
            return;
        }
        if (days > maxDays) {
            e.preventDefault();
            showError('Maximum ' + formatDays(maxDays) + ' day(s) allowed for this leave type. You selected ' + days + ' days.');
        }
    });

    typeEl.addEventListener('change', updateTypeHint);
    if (window.jQuery) {
        jQuery(typeEl).on('change select2:select select2:clear', updateTypeHint);
    }
    updateTypeHint();
})();
