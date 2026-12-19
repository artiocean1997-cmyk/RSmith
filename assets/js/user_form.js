/**
 * Staff user add/edit — location + department/designation cascade
 */
(function () {
    if (!(window.jQuery && document.querySelector('form.employee-form'))) {
        return;
    }
    var $ = window.jQuery;
    var data = window.USER_FORM_CASCADE || {};
    var sel = window.USER_FORM_SELECTED || {};

    function fillSelect($el, items, parentKey, parentVal, selectedId) {
        if (!$el.length) return;
        if (window.CrmSelect2 && typeof window.CrmSelect2.destroy === 'function') {
            window.CrmSelect2.destroy($el);
        }
        var html = '<option value="0">Select</option>';
        (items || []).forEach(function (it) {
            if (parentKey && String(it[parentKey]) !== String(parentVal)) return;
            var s = String(it.id) === String(selectedId) ? ' selected' : '';
            html += '<option value="' + it.id + '"' + s + '>' + $('<div/>').text(it.name).html() + '</option>';
        });
        $el.html(html);
        if (window.CrmSelect2 && typeof window.CrmSelect2.rebind === 'function') {
            window.CrmSelect2.rebind($el);
        }
    }

    function refreshDesignation(from) {
        var dept = $('#department_id').val() || '';
        fillSelect(
            $('#designation_id'),
            data.designations,
            'department_id',
            dept,
            from === 'init' ? sel.designation_id : 0
        );
    }

    $(function () {
        if (window.CrmSelect2 && typeof window.CrmSelect2.init === 'function') {
            window.CrmSelect2.init($('form.employee-form'));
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
        refreshDesignation('init');
        $(document).on('change', '#department_id', function () { refreshDesignation('dept'); });

        if (typeof window.autosize === 'function') {
            window.autosize($('#address'));
        }

        // Phone: digits only
        $(document).on('input', 'form.employee-form .js-phone-digits, form.employee-form #phone', function () {
            var el = this;
            var cleaned = String(el.value || '').replace(/\D+/g, '');
            if (cleaned !== el.value) {
                var pos = el.selectionStart;
                el.value = cleaned;
                if (typeof pos === 'number' && el.setSelectionRange) {
                    try {
                        var next = Math.max(0, pos - 1);
                        el.setSelectionRange(next, next);
                    } catch (e) { /* ignore */ }
                }
            }
        });

        $(document).on('click', '#pwdShowToggle', function () {
            var $inp = $('#password');
            var $icon = $(this).find('i');
            if (!$inp.length) return;
            if ($inp.attr('type') === 'text') {
                $inp.attr('type', 'password');
                $icon.removeClass('fa-eye-slash').addClass('fa-eye');
            } else {
                $inp.attr('type', 'text');
                $icon.removeClass('fa-eye').addClass('fa-eye-slash');
            }
        });

        var $photoPreview = $('#profileImagePreview');
        var photoOriginalHtml = $photoPreview.html();
        $(document).on('change', '#profileImage', function () {
            var file = this.files && this.files[0];
            if (!file) {
                $photoPreview.html(photoOriginalHtml);
                return;
            }
            if (!/^image\/(jpeg|png|webp)$/.test(file.type)) {
                if (window.toastr) toastr.error('Profile image must be jpg, jpeg, png or webp.');
                this.value = '';
                $photoPreview.html(photoOriginalHtml);
                return;
            }
            if (file.size > 2 * 1024 * 1024) {
                if (window.toastr) toastr.error('Profile image is too large (max 2 MB).');
                this.value = '';
                $photoPreview.html(photoOriginalHtml);
                return;
            }
            var reader = new FileReader();
            reader.onload = function (e) {
                $photoPreview.empty().append($('<img alt="Profile image">').attr('src', e.target.result));
            };
            reader.readAsDataURL(file);
            $('#removeProfileImage').prop('checked', false);
        });
    });
})();
