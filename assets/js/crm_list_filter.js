/**
 * Shared list filter toggle (Customers-style):
 * button[data-crm-filter-toggle][aria-controls="...FilterCard"]
 *
 * Reset: clears all filter fields except Status (flt_record_status), including dropdowns/Select2.
 */
(function () {
    function setVisible(btn, card, show) {
        if (!btn || !card) return;
        if (show) {
            card.removeAttribute('hidden');
            btn.classList.add('is-active');
            btn.setAttribute('aria-expanded', 'true');
        } else {
            card.setAttribute('hidden', 'hidden');
            btn.classList.remove('is-active');
            btn.setAttribute('aria-expanded', 'false');
        }
    }

    function bindPair(toggleId, cardId) {
        var btn = document.getElementById(toggleId);
        var card = document.getElementById(cardId);
        if (!btn || !card) return;
        // Keep open if server rendered card without [hidden] (active filters)
        setVisible(btn, card, !card.hasAttribute('hidden'));
        if (btn.getAttribute('data-crm-filter-bound') === '1') return;
        btn.setAttribute('data-crm-filter-bound', '1');
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            var open = !card.hasAttribute('hidden');
            setVisible(btn, card, !open);
        });
    }

    function isStatusField(el) {
        if (!el) return false;
        var id = (el.id || '').toLowerCase();
        var name = (el.name || '').toLowerCase();
        return id === 'flt_record_status' || name === 'record_status';
    }

    function selectDefaultValue(el) {
        if (!el || !el.options || !el.options.length) return;
        var hasEmpty = false;
        var hasZero = false;
        var i;
        for (i = 0; i < el.options.length; i++) {
            if (el.options[i].value === '') hasEmpty = true;
            if (el.options[i].value === '0') hasZero = true;
        }
        if (hasEmpty) el.value = '';
        else if (hasZero) el.value = '0';
        else el.selectedIndex = 0;
    }

    /**
     * Reset filter form fields except Status.
     * @param {string|HTMLElement|jQuery} form
     * @param {{statusDefault?: string, keepStatus?: boolean}} [opts]
     */
    function resetFormFields(form, opts) {
        opts = opts || {};
        var keepStatus = opts.keepStatus !== false;
        var statusDefault = opts.statusDefault != null ? String(opts.statusDefault) : 'active';
        var formEl = form;
        if (window.jQuery && form && form.jquery) {
            formEl = form.get(0);
        } else if (typeof form === 'string') {
            formEl = document.querySelector(form);
        }
        if (!formEl) return;

        var defaultFrom = formEl.getAttribute('data-default-from') || '';
        var defaultTo = formEl.getAttribute('data-default-to') || '';
        var fields = formEl.querySelectorAll('input, select, textarea');
        var $ = window.jQuery;

        Array.prototype.forEach.call(fields, function (el) {
            if (!el || el.disabled) return;
            if (el.type === 'hidden' || el.type === 'submit' || el.type === 'button') return;

            // Status (Active/Inactive) — leave as-is on Reset
            if (isStatusField(el) && keepStatus) {
                return;
            }
            if (isStatusField(el) && !keepStatus) {
                el.value = statusDefault;
                if ($) $(el).val(statusDefault).trigger('change');
                return;
            }

            if (el.type === 'checkbox' || el.type === 'radio') {
                el.checked = false;
                return;
            }

            var id = (el.id || '').toLowerCase();
            var name = (el.name || '').toLowerCase();
            if (el.type === 'date' || id.indexOf('date_') === 0 || name.indexOf('date_') === 0 || (el.classList && el.classList.contains('js-date'))) {
                var nextVal = '';
                if (id.indexOf('from') >= 0 || name.indexOf('from') >= 0) {
                    nextVal = defaultFrom;
                } else if (id.indexOf('to') >= 0 || name.indexOf('to') >= 0) {
                    nextVal = defaultTo;
                }
                // data-default-* may be Y-m-d; flatpickr UI uses d-m-Y
                if (/^\d{4}-\d{2}-\d{2}$/.test(nextVal)) {
                    var p = nextVal.split('-');
                    nextVal = p[2] + '-' + p[1] + '-' + p[0];
                }
                el.value = nextVal;
                if (el._flatpickr) {
                    try {
                        if (nextVal) el._flatpickr.setDate(nextVal, false);
                        else el._flatpickr.clear();
                    } catch (err) { /* ignore */ }
                }
                return;
            }

            if (el.tagName === 'SELECT') {
                var resetVal = el.getAttribute('data-reset-value');
                if (resetVal != null) {
                    el.value = resetVal;
                } else {
                    selectDefaultValue(el);
                }
                if ($) {
                    $(el).trigger('change');
                }
                return;
            }

            el.value = '';
        });

        if ($ && window.CrmSelect2 && typeof window.CrmSelect2.rebind === 'function') {
            try {
                window.CrmSelect2.rebind($(formEl).find('select.js-select2'));
            } catch (e) { /* ignore */ }
        }
    }

    window.CrmListFilter = {
        bind: bindPair,
        setVisible: setVisible,
        resetFormFields: resetFormFields,
        /** Auto-bind every [data-crm-filter-toggle] on the page */
        auto: function () {
            var nodes = document.querySelectorAll('[data-crm-filter-toggle]');
            Array.prototype.forEach.call(nodes, function (btn) {
                var cardId = btn.getAttribute('aria-controls') || btn.getAttribute('data-crm-filter-toggle');
                if (!cardId) return;
                bindPair(btn.id || '', cardId);
                // When button has no id, bind manually
                if (!btn.id) {
                    var card = document.getElementById(cardId);
                    if (!card) return;
                    setVisible(btn, card, !card.hasAttribute('hidden'));
                    if (btn.getAttribute('data-crm-filter-bound') === '1') return;
                    btn.setAttribute('data-crm-filter-bound', '1');
                    btn.addEventListener('click', function (e) {
                        e.preventDefault();
                        var open = !card.hasAttribute('hidden');
                        setVisible(btn, card, !open);
                    });
                }
            });
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            window.CrmListFilter.auto();
        });
    } else {
        window.CrmListFilter.auto();
    }
})();
