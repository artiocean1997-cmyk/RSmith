/**
 * Vendor add/edit — location cascade + phone/whatsapp
 */
(function () {
    if (!(window.jQuery && document.getElementById('vendorForm'))) {
        return;
    }
    var $ = window.jQuery;
    var sel = window.VENDOR_FORM_SELECTED || {};

    $(function () {
        if (window.toastr && window.VENDOR_FORM_ERROR) {
            toastr.options = { closeButton: true, progressBar: true, positionClass: 'toast-top-right', timeOut: 4000 };
            toastr.error(window.VENDOR_FORM_ERROR);
        }
        if (window.CrmSelect2 && typeof window.CrmSelect2.init === 'function') {
            window.CrmSelect2.init($('#vendorForm'));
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

        var indiaCountryId = parseInt($('#vendorForm').attr('data-india-country-id'), 10) || 0;
        function syncVendorGstByCountry() {
            var cid = parseInt($('#country_id').val(), 10) || 0;
            var show = true;
            if (cid > 0 && indiaCountryId > 0) {
                show = cid === indiaCountryId;
            }
            $('.js-vendor-gst-block').toggleClass('is-gst-off', !show);
            if (!show) {
                $('#gstin').val('');
            }
        }
        $('#country_id').on('change', syncVendorGstByCountry);
        $(document).on('select2:select select2:clear', '#country_id', syncVendorGstByCountry);
        syncVendorGstByCountry();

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
        $(document).on('input', '#vendorForm .js-vendor-phone', function () {
            var el = this;
            var max = parseInt(el.getAttribute('maxlength') || '40', 10) || 40;
            var cleaned = String(el.value || '').replace(phoneRe, '');
            if (cleaned.length > max) cleaned = cleaned.slice(0, max);
            if (el.value !== cleaned) el.value = cleaned;
            if (el.id === 'phone') syncWhatsappFromPhone();
        });
        syncWhatsappFromPhone();

        if (typeof window.autosize === 'function') {
            window.autosize($('#vendorForm .autosize'));
        }
    });
})();
