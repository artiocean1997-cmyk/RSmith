/**
 * Inquiry add/edit — location cascade + product details rows + Select2
 */
(function () {
    if (!(window.jQuery && document.getElementById('inquiryForm'))) {
        return;
    }

    var $ = window.jQuery;
    var sel = window.INQUIRY_FORM_SELECTED || {};

    function bindAllSelect2() {
        if (!(window.CrmSelect2 && typeof window.CrmSelect2.init === 'function')) return;
        window.CrmSelect2.init($('#inquiryForm'));
    }

    function syncEmptyState() {
        var hasRows = $('#inqReqProductRows .inq-pd-row').length > 0;
        var $empty = $('#inqPdEmpty');
        if (!$empty.length) return;
        if (hasRows) {
            $empty.attr('hidden', true);
        } else {
            $empty.removeAttr('hidden');
        }
    }

    function addProductFromPicker() {
        var $picker = $('#inqProductPicker');
        if (!$picker.length) return;
        var id = String($picker.val() || '');
        if (!id) return;
        var name = $.trim($picker.find('option:selected').text() || '');
        if (!name) return;

        var tpl = document.getElementById('inqReqProductRowTpl');
        var $wrap = $('#inqReqProductRows');
        if (!tpl || !$wrap.length) return;

        var node = tpl.content.cloneNode(true);
        $wrap.append(node);
        var $row = $wrap.find('.inq-pd-row').last();
        $row.find('input[name="product_id[]"]').val(id);
        $row.find('.inq-pd-name').text(name);
        $row.find('input[name="qty[]"]').val('1');
        $row.find('input[name="line_requirements[]"]').val('');

        $picker.val('').trigger('change');
        syncEmptyState();
    }

    $(function () {
        if (window.toastr && window.INQUIRY_FORM_ERROR) {
            toastr.options = { closeButton: true, progressBar: true, positionClass: 'toast-top-right', timeOut: 5000 };
            toastr.error(window.INQUIRY_FORM_ERROR);
        }
        bindAllSelect2();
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

        $('#inqProductPicker').on('change', function () {
            addProductFromPicker();
        });

        $(document).on('click', '#inqReqProductRows .inq-req-remove', function () {
            $(this).closest('.inq-pd-row').remove();
            syncEmptyState();
        });

        // Phone / WhatsApp: numbers + special chars only; respect maxlength from settings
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
            if ($(this).is(':checked')) {
                syncWhatsappFromPhone();
            } else {
                $('#whatsapp').prop('readonly', false).val('');
            }
        });

        $(document).on('input', '#inquiryForm .js-inq-phone', function () {
            var el = this;
            var max = parseInt(el.getAttribute('maxlength') || '40', 10) || 40;
            var cleaned = String(el.value || '').replace(phoneRe, '');
            if (cleaned.length > max) {
                cleaned = cleaned.slice(0, max);
            }
            if (el.value !== cleaned) {
                el.value = cleaned;
            }
            if (el.id === 'phone') {
                syncWhatsappFromPhone();
            }
        });
        $(document).on('keypress', '#inquiryForm .js-inq-phone', function (e) {
            var ch = String.fromCharCode(e.which || e.keyCode || 0);
            if (!ch || e.ctrlKey || e.metaKey) return;
            if (!/[0-9+\-() .\/]/.test(ch)) {
                e.preventDefault();
            }
        });
        $(document).on('paste', '#inquiryForm .js-inq-phone', function (e) {
            var el = this;
            var max = parseInt(el.getAttribute('maxlength') || '40', 10) || 40;
            setTimeout(function () {
                var cleaned = String(el.value || '').replace(phoneRe, '');
                if (cleaned.length > max) cleaned = cleaned.slice(0, max);
                el.value = cleaned;
                if (el.id === 'phone') {
                    syncWhatsappFromPhone();
                }
            }, 0);
        });

        syncWhatsappFromPhone();

        // Name / company fields: text only (no digits) — field-name aware
        var nameDigitRe = /\d/g;
        function nameFieldLabel(el) {
            var custom = el.getAttribute('data-name-label');
            if (custom) return custom;
            var name = String(el.getAttribute('name') || el.id || 'Field').replace(/_/g, ' ');
            return name.replace(/\b\w/g, function (c) { return c.toUpperCase(); });
        }
        function scrubNameText(el) {
            var cleaned = String(el.value || '').replace(nameDigitRe, '');
            if (el.value !== cleaned) {
                el.value = cleaned;
            }
        }
        function isValidNameText(v) {
            v = String(v || '').trim();
            if (!v) return true;
            if (/\d/.test(v)) return false;
            return /[A-Za-z\u00C0-\u024F\u0900-\u097F]/.test(v);
        }
        $(document).on('input', '#inquiryForm .js-name-text', function () {
            scrubNameText(this);
            $(this).removeClass('is-invalid');
        });
        $(document).on('keypress', '#inquiryForm .js-name-text', function (e) {
            var ch = String.fromCharCode(e.which || e.keyCode || 0);
            if (!ch || e.ctrlKey || e.metaKey) return;
            if (/\d/.test(ch)) {
                e.preventDefault();
            }
        });
        $(document).on('paste', '#inquiryForm .js-name-text', function () {
            var el = this;
            setTimeout(function () { scrubNameText(el); }, 0);
        });

        function normalizeWebsiteUrl(raw) {
            var v = String(raw || '').trim();
            if (!v) return '';
            if (!/^[a-z][a-z0-9+.-]*:\/\//i.test(v)) {
                v = 'https://' + v;
            }
            return v;
        }

        function isValidWebsiteUrl(raw) {
            var v = normalizeWebsiteUrl(raw);
            if (!v) return true;
            try {
                var u = new URL(v);
                if (u.protocol !== 'http:' && u.protocol !== 'https:') return false;
                var host = String(u.hostname || '');
                if (!host || host.indexOf('.') === -1) return false;
                return /^[a-z0-9.-]+$/i.test(host);
            } catch (e) {
                return false;
            }
        }

        function markWebsiteInvalid(msg) {
            var $el = $('#website');
            if (!$el.length) return;
            $el.addClass('is-invalid');
            var $help = $el.siblings('.form-help');
            if ($help.length) {
                $help.addClass('is-error').text(msg || 'Please enter a valid Website URL (e.g. https://example.com)');
            }
            if (window.toastr) {
                toastr.error(msg || 'Please enter a valid Website URL (e.g. https://example.com)');
            }
            $el.trigger('focus');
        }

        $(document).on('input blur', '#website', function () {
            var $el = $(this);
            var raw = String($el.val() || '').trim();
            $el.removeClass('is-invalid');
            var $help = $el.siblings('.form-help');
            if ($help.length) {
                $help.removeClass('is-error').text('Valid URL only (e.g. https://example.com)');
            }
            if (!raw) return;
            if (!isValidWebsiteUrl(raw)) {
                $el.addClass('is-invalid');
                if ($help.length) {
                    $help.addClass('is-error').text('Please enter a valid Website URL (e.g. https://example.com)');
                }
            }
        });

        $('#inquiryForm').on('submit', function (e) {
            var nameInvalid = null;
            $('#inquiryForm .js-name-text').each(function () {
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

            var $el = $('#website');
            if (!$el.length) return;
            var raw = String($el.val() || '').trim();
            if (!raw) return;
            if (!isValidWebsiteUrl(raw)) {
                e.preventDefault();
                markWebsiteInvalid('Please enter a valid Website URL (e.g. https://example.com)');
                return false;
            }
            // Save normalized http(s) URL
            $el.val(normalizeWebsiteUrl(raw));
        });

        syncEmptyState();

        initInquiryAttachmentUpload();

        if (typeof window.autosize === 'function') {
            window.autosize($('#inquiryForm .autosize'));
        }
    });

    function initInquiryAttachmentUpload() {
        var wrap = document.getElementById('inqUploadWrap');
        var input = document.getElementById('attachment');
        var drop = document.getElementById('inqUploadDrop');
        var preview = document.getElementById('inqUploadPreview');
        var thumb = document.getElementById('inqUploadThumb');
        var nameEl = document.getElementById('inqUploadName');
        var subEl = document.getElementById('inqUploadSub');
        var viewBtn = document.getElementById('inqUploadViewBtn');
        var removeBtn = document.getElementById('inqUploadRemoveBtn');
        var removeChk = document.getElementById('inqRemoveAttachment');
        if (!wrap || !input || !drop || !preview || !thumb || !nameEl || !subEl || !removeBtn) {
            return;
        }

        var allowed = (Array.isArray(window.INQUIRY_ALLOWED_ATTACHMENT_EXTS) && window.INQUIRY_ALLOWED_ATTACHMENT_EXTS.length)
            ? window.INQUIRY_ALLOWED_ATTACHMENT_EXTS
            : ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
        var imgExts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        var existingName = wrap.getAttribute('data-existing-name') || '';
        var existingUrl = wrap.getAttribute('data-existing-url') || '';
        var existingImg = wrap.getAttribute('data-existing-img') === '1';
        var objectUrl = '';

        function formatSize(bytes) {
            if (!bytes || bytes < 1024) return (bytes || 0) + ' B';
            if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB';
            return (bytes / 1048576).toFixed(2) + ' MB';
        }

        function iconClassForExt(ext) {
            if (ext === 'pdf') return 'fa-solid fa-file-pdf';
            if (ext === 'doc' || ext === 'docx') return 'fa-solid fa-file-word';
            if (ext === 'xls' || ext === 'xlsx' || ext === 'csv') return 'fa-solid fa-file-excel';
            if (ext === 'zip' || ext === 'rar') return 'fa-solid fa-file-zipper';
            if (ext === 'txt') return 'fa-solid fa-file-lines';
            return 'fa-solid fa-paperclip';
        }

        function revokeObjUrl() {
            if (objectUrl && window.URL && typeof window.URL.revokeObjectURL === 'function') {
                window.URL.revokeObjectURL(objectUrl);
                objectUrl = '';
            }
        }

        function showDrop() {
            revokeObjUrl();
            preview.classList.remove('is-marked-remove');
            preview.setAttribute('hidden', '');
            drop.removeAttribute('hidden');
            if (viewBtn) viewBtn.setAttribute('hidden', '');
        }

        function showExisting() {
            revokeObjUrl();
            if (!existingName) {
                showDrop();
                return;
            }
            if (removeChk) removeChk.checked = false;
            preview.classList.remove('is-marked-remove');
            thumb.innerHTML = '';
            if (existingImg && existingUrl) {
                var img = document.createElement('img');
                img.src = existingUrl;
                img.alt = existingName;
                thumb.appendChild(img);
            } else {
                var ext = (existingName.split('.').pop() || '').toLowerCase();
                var ico = document.createElement('i');
                ico.className = iconClassForExt(ext);
                thumb.appendChild(ico);
            }
            nameEl.textContent = existingName;
            nameEl.title = existingName;
            subEl.textContent = 'Saved attachment';
            if (viewBtn && existingUrl) {
                viewBtn.href = existingUrl;
                viewBtn.removeAttribute('hidden');
            }
            removeBtn.innerHTML = '<i class="fa-solid fa-trash"></i>';
            removeBtn.title = 'Remove file';
            drop.setAttribute('hidden', '');
            preview.removeAttribute('hidden');
        }

        function showSelectedFile(file) {
            if (!file) {
                showExisting();
                return;
            }
            var ext = (file.name.split('.').pop() || '').toLowerCase();
            if (allowed.indexOf(ext) === -1) {
                input.value = '';
                if (window.toastr) {
                    toastr.error('Invalid file type. Allowed: ' + allowed.join(', '));
                }
                showExisting();
                return;
            }
            if (removeChk) removeChk.checked = false;
            preview.classList.remove('is-marked-remove');
            revokeObjUrl();
            thumb.innerHTML = '';

            var isImg = imgExts.indexOf(ext) !== -1;
            if (isImg && window.URL && typeof window.URL.createObjectURL === 'function') {
                objectUrl = window.URL.createObjectURL(file);
                var img = document.createElement('img');
                img.src = objectUrl;
                img.alt = file.name;
                thumb.appendChild(img);
            } else {
                var ico = document.createElement('i');
                ico.className = iconClassForExt(ext);
                thumb.appendChild(ico);
            }

            nameEl.textContent = file.name;
            nameEl.title = file.name;
            subEl.textContent = formatSize(file.size);
            if (viewBtn) viewBtn.setAttribute('hidden', '');
            removeBtn.innerHTML = '<i class="fa-solid fa-xmark"></i>';
            removeBtn.title = 'Clear selected file';
            drop.setAttribute('hidden', '');
            preview.removeAttribute('hidden');
        }

        input.addEventListener('change', function () {
            var file = input.files && input.files[0];
            if (file) {
                showSelectedFile(file);
            } else {
                showExisting();
            }
        });

        removeBtn.addEventListener('click', function () {
            if (input.files && input.files.length > 0) {
                input.value = '';
                showExisting();
                return;
            }
            if (existingName && removeChk) {
                removeChk.checked = !removeChk.checked;
                if (removeChk.checked) {
                    preview.classList.add('is-marked-remove');
                    subEl.textContent = 'Will be removed on Update';
                    removeBtn.innerHTML = '<i class="fa-solid fa-rotate-left"></i>';
                    removeBtn.title = 'Undo remove';
                } else {
                    showExisting();
                }
            }
        });

        ['dragenter', 'dragover'].forEach(function (evName) {
            drop.addEventListener(evName, function (e) {
                e.preventDefault();
                e.stopPropagation();
                drop.classList.add('is-dragover');
            });
        });
        ['dragleave', 'drop'].forEach(function (evName) {
            drop.addEventListener(evName, function (e) {
                e.preventDefault();
                e.stopPropagation();
                drop.classList.remove('is-dragover');
            });
        });
        drop.addEventListener('drop', function (e) {
            var files = e.dataTransfer && e.dataTransfer.files;
            if (!files || !files.length) return;
            try {
                var dt = new DataTransfer();
                dt.items.add(files[0]);
                input.files = dt.files;
            } catch (err) {
                // Fallback ignored on older browsers
            }
            showSelectedFile(files[0]);
        });
    }
})();
