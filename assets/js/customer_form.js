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

        if (typeof window.autosize === 'function') {
            window.autosize($('#customerForm .autosize'));
        }
    });
})();
