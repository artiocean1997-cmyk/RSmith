/**
 * Global CRM Form Guard
 * 1) Prevent accidental form submission when pressing Enter inside inputs.
 * 2) Validate [required] fields with Toastr error notifications instead of native browser tooltips.
 */
(function () {
    'use strict';

    function showRequiredToast(msg) {
        if (window.toastr) {
            toastr.options = {
                closeButton: true,
                progressBar: true,
                positionClass: 'toast-top-right',
                timeOut: 4000
            };
            toastr.error(msg);
        } else {
            alert(msg);
        }
    }

    function getFieldLabel(form, el) {
        var labelText = '';
        if (el.id) {
            var lbl = form.querySelector('label[for="' + el.id.replace(/"/g, '\\"') + '"]');
            if (lbl) {
                var clone = lbl.cloneNode(true);
                clone.querySelectorAll('small, .req').forEach(function (n) { n.remove(); });
                labelText = (clone.textContent || '').trim();
            }
        }
        if (!labelText) {
            var grp = el.closest ? el.closest('.form-group') : null;
            var grpLbl = grp ? grp.querySelector('label') : null;
            if (grpLbl) {
                var gClone = grpLbl.cloneNode(true);
                gClone.querySelectorAll('small, .req').forEach(function (n) { n.remove(); });
                labelText = (gClone.textContent || '').trim();
            }
        }
        if (!labelText) {
            labelText = (el.getAttribute('data-label') || el.getAttribute('placeholder') || el.getAttribute('name') || 'This field')
                .replace(/_/g, ' ');
        }
        labelText = labelText.replace(/\s*\*\s*$/, '').trim();
        return labelText || 'This field';
    }

    function focusField(el) {
        try {
            if (el.classList && el.classList.contains('select2-hidden-accessible') && el.parentNode) {
                var s2Sel = el.parentNode.querySelector('.select2-selection');
                if (s2Sel) {
                    s2Sel.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    s2Sel.focus();
                    return;
                }
            }
            el.scrollIntoView({ behavior: 'smooth', block: 'center' });
            el.focus();
        } catch (err) {
            // ignore focus errors on hidden inputs
        }
    }

    function validateForm(form) {
        if (!form) return true;
        var fields = form.querySelectorAll('input[required], select[required], textarea[required]');
        var checkedRadioGroups = {};

        for (var i = 0; i < fields.length; i++) {
            var el = fields[i];
            if (el.disabled) continue;
            // Skip fields inside hidden sections (except Select2 hidden <select>)
            var hiddenParent = el.closest ? el.closest('[hidden]') : null;
            if (hiddenParent) continue;

            var tag = (el.tagName || '').toLowerCase();
            var type = (el.getAttribute('type') || '').toLowerCase();
            var invalid = false;

            if (tag === 'input' && type === 'radio') {
                var rName = el.getAttribute('name') || '';
                if (rName && checkedRadioGroups[rName]) continue;
                if (rName) {
                    checkedRadioGroups[rName] = true;
                    var anyChecked = !!form.querySelector('input[type="radio"][name="' + rName.replace(/"/g, '\\"') + '"]:checked');
                    if (!anyChecked) invalid = true;
                } else if (!el.checked) {
                    invalid = true;
                }
            } else if (tag === 'input' && type === 'checkbox') {
                if (!el.checked) invalid = true;
            } else {
                var val = String(el.value || '').trim();
                if (val === '') invalid = true;
            }

            if (invalid) {
                var label = getFieldLabel(form, el);
                showRequiredToast(label + ' is required.');
                focusField(el);
                return false;
            }
        }
        return true;
    }

    function initForms() {
        var forms = document.querySelectorAll('form');
        for (var i = 0; i < forms.length; i++) {
            var f = forms[i];
            if (f.classList.contains('crm-filter-bar') || f.classList.contains('register-filters')) {
                continue;
            }
            f.setAttribute('novalidate', 'novalidate');
        }
    }

    // 1) Block Enter key submission across all forms
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' && e.keyCode !== 13) return;
        var target = e.target;
        if (!target || !target.closest) return;
        var form = target.closest('form');
        if (!form) return;

        var tag = (target.tagName || '').toLowerCase();
        var type = (target.getAttribute('type') || '').toLowerCase();

        // Allow newlines in textarea, explicit button activation, and Select2 option selection
        if (tag === 'textarea' || tag === 'button' || (tag === 'input' && (type === 'submit' || type === 'button'))) {
            return;
        }
        if (target.classList && target.classList.contains('select2-search__field')) {
            return;
        }

        e.preventDefault();
        return false;
    }, true);

    // 2) Capture-phase submit validation with Toastr
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || !form.tagName || form.tagName.toLowerCase() !== 'form') return;
        if (form.classList.contains('crm-filter-bar') || form.classList.contains('register-filters')) {
            return;
        }
        if (!validateForm(form)) {
            e.preventDefault();
            e.stopImmediatePropagation();
            return false;
        }
    }, true);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initForms);
    } else {
        initForms();
    }

    window.CrmFormGuard = {
        validate: validateForm,
        init: initForms
    };
})();

