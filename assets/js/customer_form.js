/**
 * Customer add/edit — location cascade + phone/whatsapp + autosize
 */
(function () {
    if (!(window.jQuery && document.getElementById('customerForm'))) {
        return;
    }
    var $ = window.jQuery;
    var sel = window.CUSTOMER_FORM_SELECTED || {};

    $(function () {
        if (window.toastr && window.CUSTOMER_FORM_ERROR) {
            toastr.options = { closeButton: true, progressBar: true, positionClass: 'toast-top-right', timeOut: 4000 };
            toastr.error(window.CUSTOMER_FORM_ERROR);
        }
        if (window.CrmSelect2 && typeof window.CrmSelect2.init === 'function') {
            window.CrmSelect2.init($('#customerForm'));
        }
        if (window.CrmLocationCascade) {
            window.CrmLocationCascade.bind({
                country: '#country_id',
                state: '#state_id',
                city: '#city_id',
                area: '#area_id',
                selected: sel,
                emptyLabel: 'Select'
            });
        }

        var phoneRe = /[^0-9+\-() .\/]/g;
        function syncWhatsappFromPhone() {
            var $chk = $('#same_as_phone');
            var $wa = $('#whatsapp');
            var $phone = $('#phone');
            if (!$chk.length || !$wa.length || !$phone.length) return;
            if ($chk.is(':checked')) {
                $wa.val($phone.val() || '').prop('readonly', true);
            } else {
                $wa.prop('readonly', false);
            }
        }
        $(document).on('change', '#same_as_phone', function () {
            if ($(this).is(':checked')) syncWhatsappFromPhone();
            else $('#whatsapp').prop('readonly', false).val('');
        });
        $(document).on('input', '#customerForm .js-cust-phone', function () {
            var el = this;
            var max = parseInt(el.getAttribute('maxlength') || '40', 10) || 40;
            var cleaned = String(el.value || '').replace(phoneRe, '');
            if (cleaned.length > max) cleaned = cleaned.slice(0, max);
            if (el.value !== cleaned) el.value = cleaned;
            if (el.id === 'phone') syncWhatsappFromPhone();
        });
        syncWhatsappFromPhone();

        // Name / company: text only (no digits)
        var nameDigitRe = /\d/g;
        function nameFieldLabel(el) {
            var custom = el.getAttribute('data-name-label');
            if (custom) return custom;
            var name = String(el.getAttribute('name') || el.id || 'Field').replace(/_/g, ' ');
            return name.replace(/\b\w/g, function (c) { return c.toUpperCase(); });
        }
        function scrubNameText(el) {
            var cleaned = String(el.value || '').replace(nameDigitRe, '');
            if (el.value !== cleaned) el.value = cleaned;
        }
        function isValidNameText(v) {
            v = String(v || '').trim();
            if (!v) return true;
            if (/\d/.test(v)) return false;
            return /[A-Za-z\u00C0-\u024F\u0900-\u097F]/.test(v);
        }
        $(document).on('input', '#customerForm .js-name-text', function () {
            scrubNameText(this);
            $(this).removeClass('is-invalid');
        });
        $(document).on('keypress', '#customerForm .js-name-text', function (e) {
            var ch = String.fromCharCode(e.which || e.keyCode || 0);
            if (!ch || e.ctrlKey || e.metaKey) return;
            if (/\d/.test(ch)) e.preventDefault();
        });
        $(document).on('paste', '#customerForm .js-name-text', function () {
            var el = this;
            setTimeout(function () { scrubNameText(el); }, 0);
        });
        $('#customerForm').on('submit', function (e) {
            var nameInvalid = null;
            $('#customerForm .js-name-text').each(function () {
                scrubNameText(this);
                var v = String(this.value || '').trim();
                if (v && !isValidNameText(v)) {
                    nameInvalid = this;
                    return false;
                }
            });
            if (nameInvalid) {
                e.preventDefault();
                var msg = nameFieldLabel(nameInvalid) + ' must be text only (numbers are not allowed).';
                $(nameInvalid).addClass('is-invalid').trigger('focus');
                if (window.toastr) toastr.error(msg);
                return false;
            }
        });

        if (typeof window.autosize === 'function') {
            window.autosize($('#customerForm .autosize'));
        }
    });
})();
