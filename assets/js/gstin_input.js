/**
 * GSTIN input format + client validation (Indian 15-char format)
 * Bind inputs with class .js-gstin
 */
(function (window, $) {
    if (!$) return;

    var GSTIN_RE = /^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/;

    function normalizeGstin(val) {
        return String(val || '')
            .toUpperCase()
            .replace(/[^A-Z0-9]/g, '')
            .slice(0, 15);
    }

    function isValidGstin(val, allowEmpty) {
        var g = normalizeGstin(val);
        if (g === '') return allowEmpty !== false;
        return GSTIN_RE.test(g);
    }

    function validationMessage(val) {
        var g = normalizeGstin(val);
        if (g === '') return '';
        if (g.length !== 15) {
            return 'GSTIN must be exactly 15 characters (e.g. 24ABCDE1234F1Z5).';
        }
        if (!GSTIN_RE.test(g)) {
            return 'Invalid GSTIN format. Use: 22AAAAA0000A1Z5';
        }
        return '';
    }

    function setFieldError($el, msg) {
        var $group = $el.closest('.form-group');
        $group.find('.js-gstin-error').remove();
        $el.toggleClass('is-invalid', !!msg);
        if (msg) {
            $group.append(
                $('<small class="form-help is-error js-gstin-error"/>').text(msg)
            );
        }
    }

    function bind($root) {
        var $scope = $root && $root.length ? $root : $(document);
        $scope.find('input.js-gstin').each(function () {
            var $el = $(this);
            if ($el.data('gstinBound')) return;
            $el.data('gstinBound', 1);
            $el.attr('maxlength', 15);
            $el.attr('autocomplete', 'off');
            $el.attr('spellcheck', 'false');
            if (!$el.attr('placeholder')) {
                $el.attr('placeholder', 'e.g. 24ABCDE1234F1Z5');
            }

            $el.on('input', function () {
                var cleaned = normalizeGstin(this.value);
                if (this.value !== cleaned) this.value = cleaned;
                if (cleaned.length === 0 || cleaned.length === 15) {
                    setFieldError($el, validationMessage(cleaned));
                } else {
                    setFieldError($el, '');
                }
            });

            $el.on('blur', function () {
                var cleaned = normalizeGstin(this.value);
                this.value = cleaned;
                setFieldError($el, validationMessage(cleaned));
            });
        });
    }

    function validateForm($form) {
        var ok = true;
        var firstMsg = '';
        $form.find('input.js-gstin').each(function () {
            var $el = $(this);
            var cleaned = normalizeGstin(this.value);
            this.value = cleaned;
            var msg = validationMessage(cleaned);
            setFieldError($el, msg);
            if (msg) {
                ok = false;
                if (!firstMsg) firstMsg = msg;
            }
        });
        return { ok: ok, message: firstMsg };
    }

    $(function () {
        bind($(document));
        $(document).on('submit', 'form', function (e) {
            var $form = $(this);
            if (!$form.find('input.js-gstin').length) return;
            var res = validateForm($form);
            if (!res.ok) {
                e.preventDefault();
                if (window.toastr) {
                    toastr.error(res.message || 'Invalid GSTIN.');
                } else {
                    window.alert(res.message || 'Invalid GSTIN.');
                }
                $form.find('input.js-gstin.is-invalid').first().trigger('focus');
            }
        });
    });

    window.CrmGstin = {
        normalize: normalizeGstin,
        isValid: isValidGstin,
        message: validationMessage,
        bind: bind,
        validateForm: validateForm
    };
})(window, window.jQuery);
