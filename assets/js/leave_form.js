(function () {
    var form = document.getElementById('leaveForm');
    var fromEl = document.getElementById('leave_from_date');
    var toEl = document.getElementById('leave_to_date');
    var typeEl = document.getElementById('leave_type_id');
    var typeHint = document.getElementById('leave_type_hint');
    var halfFullEl = document.getElementById('leave_halfday_fullday');
    var firstSecondEl = document.getElementById('leave_firsthalf_secondhalf');
    var firstSecondWrap = document.getElementById('leave_first_second_wrap');
    var toWrap = document.getElementById('leave_to_wrap');
    var statusEl = document.getElementById('leave_status');
    var rejectWrap = document.getElementById('leave_reject_wrap');
    if (!form || !fromEl || !toEl || !typeEl) {
        return;
    }

    if (typeof flatpickr !== 'undefined') {
        form.querySelectorAll('.js-leave-datetime').forEach(function (el) {
            flatpickr(el, {
                enableTime: true,
                time_24hr: true,
                dateFormat: 'd-m-Y H:i',
                allowInput: true,
                disableMobile: true,
                appendTo: document.body
            });
        });
    }

    function isHalfDay() {
        return !!halfFullEl && halfFullEl.value === 'halfday';
    }

    function setVisible(el, visible) {
        if (!el) {
            return;
        }
        el.hidden = !visible;
        el.style.display = visible ? '' : 'none';
    }

    function syncDayFields() {
        var half = isHalfDay();
        setVisible(firstSecondWrap, half);
        if (firstSecondEl) {
            firstSecondEl.required = half;
        }
        setVisible(toWrap, !half);
        toEl.required = !half;
    }

    function syncStatus() {
        if (statusEl) {
            setVisible(rejectWrap, statusEl.value === 'Rejected');
        }
    }

    // "DD-MM-YYYY HH:MM" (or date only) -> Date at midnight of that day
    function parseDay(v) {
        var m = String(v || '').trim().match(/^(\d{2})-(\d{2})-(\d{4})/);
        if (!m) {
            return null;
        }
        return new Date(parseInt(m[3], 10), parseInt(m[2], 10) - 1, parseInt(m[1], 10));
    }

    function parseDateTime(v) {
        var m = String(v || '').trim().match(/^(\d{2})-(\d{2})-(\d{4})(?:\s+(\d{1,2}):(\d{2}))?$/);
        if (!m) {
            return null;
        }
        return new Date(parseInt(m[3], 10), parseInt(m[2], 10) - 1, parseInt(m[1], 10),
            parseInt(m[4] || '0', 10), parseInt(m[5] || '0', 10));
    }

    function formatDays(n) {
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
        typeHint.textContent = maxDays > 0 ? ('Allowed: ' + formatDays(maxDays) + ' day(s)') : '';
    }

    function showError(msg) {
        if (window.toastr && typeof window.toastr.error === 'function') {
            window.toastr.error(msg);
        } else {
            alert(msg);
        }
    }

    form.addEventListener('submit', function (e) {
        function fail(msg) {
            e.preventDefault();
            showError(msg);
        }
        if (!typeEl.value) {
            return fail('Leave type is required.');
        }
        if (isHalfDay() && firstSecondEl && !firstSecondEl.value) {
            return fail('First half / second half is required for half day leave.');
        }
        var fromDt = parseDateTime(fromEl.value);
        if (!fromDt) {
            return fail('Valid from date is required.');
        }
        var days = 0.5;
        if (!isHalfDay()) {
            var toDt = parseDateTime(toEl.value);
            if (!toDt) {
                return fail('Valid to date is required.');
            }
            if (toDt < fromDt) {
                return fail('To date must be on or after from date.');
            }
            days = Math.floor((parseDay(toEl.value) - parseDay(fromEl.value)) / 86400000) + 1;
        }
        var maxDays = selectedMaxDays();
        if (maxDays <= 0) {
            return fail('Days allowed is not configured for this leave type.');
        }
        if (days > maxDays) {
            return fail('Maximum ' + formatDays(maxDays) + ' day(s) allowed for this leave type. You selected ' + formatDays(days) + ' days.');
        }
    });

    if (halfFullEl) {
        halfFullEl.addEventListener('change', syncDayFields);
    }
    if (statusEl) {
        statusEl.addEventListener('change', syncStatus);
    }
    if (window.jQuery) {
        if (halfFullEl) {
            jQuery(halfFullEl).on('change select2:select', syncDayFields);
        }
        if (statusEl) {
            jQuery(statusEl).on('change select2:select', syncStatus);
        }
    }
    syncDayFields();
    syncStatus();

    typeEl.addEventListener('change', updateTypeHint);
    if (window.jQuery) {
        jQuery(typeEl).on('change select2:select select2:clear', updateTypeHint);
    }
    updateTypeHint();
})();
