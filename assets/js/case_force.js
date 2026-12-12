/**
 * Force field casing on Team Person / staff forms:
 * - email → lowercase
 * - username, address → lowercase
 * - full_name → Title Case (first letter of each word upper)
 * - other detail fields → UPPERCASE
 * Skips password, numbers, dates, selects, files.
 */
(function () {
    'use strict';

    function isEmailField(el) {
        if (!el) return false;
        var t = String(el.type || '').toLowerCase();
        var n = String(el.name || '');
        var id = String(el.id || '');
        if (t === 'email') return true;
        return /email/i.test(n) || /email/i.test(id);
    }

    function fieldKey(el) {
        return (String(el.name || '') + ' ' + String(el.id || '')).toLowerCase();
    }

    function isUsernameField(el) {
        var k = fieldKey(el);
        return /(^|\s|_)username(\s|$|_)/i.test(k);
    }

    function isAddressField(el) {
        var k = fieldKey(el);
        return /(^|\s|_)address(\s|$|_)/i.test(k);
    }

    function isFullNameField(el) {
        var k = fieldKey(el);
        return /full_name|fullname|fullName/i.test(k);
    }

    function toTitleCase(str) {
        return String(str || '').replace(/\S+/g, function (word) {
            if (!word.length) return word;
            return word.charAt(0).toUpperCase() + word.slice(1).toLowerCase();
        });
    }

    function shouldSkip(el) {
        if (!el || el.disabled) return true;
        var tag = String(el.tagName || '').toUpperCase();
        if (tag === 'SELECT' || tag === 'BUTTON') return true;
        var t = String(el.type || '').toLowerCase();
        if (['password', 'number', 'hidden', 'file', 'checkbox', 'radio', 'date', 'time', 'range', 'color', 'submit', 'button'].indexOf(t) !== -1) {
            return true;
        }
        if (el.classList && (el.classList.contains('js-date') || el.classList.contains('no-case-force'))) {
            return true;
        }
        var n = String(el.name || '');
        if (/password/i.test(n)) return true;
        return false;
    }

    function caseMode(el) {
        if (isEmailField(el) || isUsernameField(el) || isAddressField(el)) {
            return 'lower';
        }
        if (isFullNameField(el)) {
            return 'title';
        }
        return 'upper';
    }

    function applyCase(el) {
        if (shouldSkip(el)) return;
        var v = el.value;
        if (typeof v !== 'string' || v === '') return;
        var mode = caseMode(el);
        var next = v;
        if (mode === 'lower') {
            next = v.toLowerCase();
        } else if (mode === 'title') {
            next = toTitleCase(v);
        } else {
            next = v.toUpperCase();
        }
        if (next !== v) {
            var start = el.selectionStart;
            var end = el.selectionEnd;
            el.value = next;
            if (typeof start === 'number' && typeof end === 'number' && el.setSelectionRange && el.type !== 'email') {
                try {
                    el.setSelectionRange(start, end);
                } catch (e) { /* ignore */ }
            }
        }
    }

    function markClasses(el) {
        var mode = caseMode(el);
        el.classList.remove('force-upper', 'force-lower', 'force-title');
        if (mode === 'lower') {
            el.classList.add('force-lower');
        } else if (mode === 'title') {
            el.classList.add('force-title');
        } else {
            el.classList.add('force-upper');
        }
    }

    function bindRoot(root) {
        if (!root) return;
        root.querySelectorAll('input, textarea').forEach(function (el) {
            if (shouldSkip(el)) return;
            markClasses(el);
            applyCase(el);
            el.addEventListener('input', function () { applyCase(el); });
            el.addEventListener('blur', function () { applyCase(el); });
            el.addEventListener('change', function () { applyCase(el); });
        });

        var form = root.tagName === 'FORM' ? root : root.querySelector('form');
        if (form && !form.dataset.caseForceBound) {
            form.dataset.caseForceBound = '1';
            form.addEventListener('submit', function () {
                form.querySelectorAll('input, textarea').forEach(applyCase);
            });
        }
    }

    function boot() {
        document.querySelectorAll(
            'form.employee-form, #roleAssignForm, #staffUserForm'
        ).forEach(bindRoot);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }

    document.addEventListener('focusin', function (e) {
        var el = e.target;
        if (!el || shouldSkip(el)) return;
        if (!(el.closest && (el.closest('form.employee-form') || el.closest('#roleAssignForm') || el.closest('#staffUserForm')))) {
            return;
        }
        if (!el.classList.contains('force-upper') && !el.classList.contains('force-lower') && !el.classList.contains('force-title')) {
            markClasses(el);
            el.addEventListener('input', function () { applyCase(el); });
            el.addEventListener('blur', function () { applyCase(el); });
        }
        applyCase(el);
    });

    window.CrmCaseForce = { apply: applyCase, bind: bindRoot };
})();
