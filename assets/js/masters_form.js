/**
 * Masters add/edit — AJAX save + parent/child selects + CKEditor
 */
(function () {
    var form = document.getElementById('masterAjaxForm');
    if (!form) return;

    var submitBtn = document.getElementById('masterAjaxSubmit');
    var busy = false;
    var cascade = window.MASTER_FORM_CASCADE || {};
    var selected = window.MASTER_FORM_SELECTED || {};
    var ckEditors = {};

    function initCkEditors() {
        var CKE = window.CKEDITOR;
        if (!CKE || !CKE.ClassicEditor) return;

        var plugins = [
            CKE.Essentials,
            CKE.Paragraph,
            CKE.Bold,
            CKE.Italic,
            CKE.Underline,
            CKE.Strikethrough,
            CKE.Heading,
            CKE.Link,
            CKE.List,
            CKE.BlockQuote,
            CKE.Table,
            CKE.TableToolbar,
            CKE.Alignment,
            CKE.Font,
            CKE.Indent,
            CKE.IndentBlock,
            CKE.Undo,
            CKE.RemoveFormat,
            CKE.SourceEditing
        ].filter(Boolean);

        var toolbar = [
            'undo', 'redo', '|',
            'heading', '|',
            'bold', 'italic', 'underline', 'strikethrough', '|',
            'fontSize', 'fontColor', 'fontBackgroundColor', '|',
            'alignment', '|',
            'bulletedList', 'numberedList', 'outdent', 'indent', '|',
            'link', 'blockQuote', 'insertTable', '|',
            'removeFormat', 'sourceEditing'
        ];

        var nodes = form.querySelectorAll('.js-ckeditor');
        Array.prototype.forEach.call(nodes, function (el) {
            var id = el.id || ('ck_' + Math.random().toString(36).slice(2));
            CKE.ClassicEditor.create(el, {
                licenseKey: 'GPL',
                plugins: plugins,
                toolbar: { items: toolbar, shouldNotGroupWhenFull: true },
                placeholder: el.getAttribute('placeholder') || ''
            }).then(function (editor) {
                ckEditors[id] = editor;
            }).catch(function (err) {
                console.error('CKEditor init failed', err);
            });
        });
    }

    function syncCkEditors() {
        Object.keys(ckEditors).forEach(function (key) {
            var editor = ckEditors[key];
            if (editor && editor.sourceElement) {
                editor.sourceElement.value = editor.getData();
            }
        });
    }

    initCkEditors();

    function renderFilePreview(box, opts) {
        if (!box) return;
        var src = opts && opts.src ? String(opts.src) : '';
        var name = opts && opts.name ? String(opts.name) : '';
        var url = opts && opts.url ? String(opts.url) : '';
        var isImage = !!(opts && opts.isImage);
        box.innerHTML = '';
        if (!src && !name && !url) {
            box.classList.add('is-empty');
            return;
        }
        box.classList.remove('is-empty');
        if (isImage && src) {
            var link = document.createElement('a');
            link.href = url || src;
            link.target = '_blank';
            link.rel = 'noopener';
            link.className = 'master-file-preview-link';
            var img = document.createElement('img');
            img.src = src;
            img.alt = name || 'Selected file preview';
            img.className = 'master-file-preview-img';
            link.appendChild(img);
            box.appendChild(link);
        }
        if (name) {
            var meta = document.createElement('small');
            meta.className = 'form-help master-file-preview-name';
            if (url && !isImage) {
                meta.appendChild(document.createTextNode('Selected: '));
                var a = document.createElement('a');
                a.href = url;
                a.target = '_blank';
                a.rel = 'noopener';
                a.textContent = name;
                meta.appendChild(a);
            } else {
                meta.textContent = (isImage ? 'Preview: ' : 'Selected: ') + name;
            }
            box.appendChild(meta);
        }
    }

    function initFilePreviews() {
        var inputs = form.querySelectorAll('.js-master-file-preview');
        Array.prototype.forEach.call(inputs, function (inp) {
            var sel = inp.getAttribute('data-preview') || '';
            var box = sel ? form.querySelector(sel) : null;
            if (!box) return;

            inp.addEventListener('change', function () {
                var file = inp.files && inp.files[0] ? inp.files[0] : null;
                if (!file) {
                    renderFilePreview(box, {
                        src: box.getAttribute('data-existing-src') || '',
                        name: box.getAttribute('data-existing-name') || '',
                        url: box.getAttribute('data-existing-url') || '',
                        isImage: box.getAttribute('data-existing-is-image') === '1'
                    });
                    return;
                }
                var isImage = /^image\//i.test(file.type || '')
                    || /\.(jpe?g|png|webp|gif)$/i.test(file.name || '');
                if (isImage) {
                    var reader = new FileReader();
                    reader.onload = function (ev) {
                        renderFilePreview(box, {
                            src: String((ev.target && ev.target.result) || ''),
                            name: file.name || 'image',
                            url: '',
                            isImage: true
                        });
                    };
                    reader.readAsDataURL(file);
                    return;
                }
                renderFilePreview(box, {
                    src: '',
                    name: file.name || 'file',
                    url: '',
                    isImage: false
                });
            });
        });
    }

    initFilePreviews();

    function fillChildSelect($el, items, parentVal, parentKey, selectedId) {
        if (!$el.length) return;
        if (window.CrmSelect2 && typeof window.CrmSelect2.destroy === 'function') {
            window.CrmSelect2.destroy($el);
        }
        var label = $el.find('option:first').text() || 'Select';
        $el.empty().append(jQuery('<option></option>').attr('value', '').text(label));
        (items || []).forEach(function (it) {
            if (parentVal && parentKey && String(it[parentKey]) !== String(parentVal)) {
                return;
            }
            var opt = jQuery('<option></option>').attr('value', it.id).text(it.name);
            if (String(it.id) === String(selectedId)) {
                opt.prop('selected', true);
            }
            $el.append(opt);
        });
        if (window.CrmSelect2 && typeof window.CrmSelect2.rebind === 'function') {
            window.CrmSelect2.rebind($el);
        } else if (window.CrmSelect2 && typeof window.CrmSelect2.init === 'function') {
            window.CrmSelect2.init($el);
        }
    }

    function refreshFormCascade(keepSelected) {
        // Products: category → subcategory
        var $sub = jQuery('#fld_product_subcategory_id');
        if ($sub.length) {
            var catVal = jQuery('#fld_product_category_id').val() || '';
            var subSel = keepSelected ? (selected.product_subcategory_id || $sub.val() || '') : '';
            fillChildSelect(
                $sub,
                cascade.product_subcategories || [],
                catVal,
                'product_category_id',
                subSel
            );
        }

        // Generic parent→child selects (e.g. City: country → state)
        jQuery('select.js-master-parent-child').each(function () {
            var $child = jQuery(this);
            if ($child.attr('id') === 'fld_product_subcategory_id') {
                return; // handled above
            }
            var parentName = String($child.data('parent') || '');
            var parentKey = String($child.data('parent-key') || parentName);
            var cascadeKey = String($child.data('cascade') || '');
            if (!parentName || !cascadeKey) return;
            var $parent = jQuery('#fld_' + parentName);
            if (!$parent.length) return;
            var parentVal = $parent.val() || '';
            var fieldName = ($child.attr('name') || '').replace(/\[\]$/, '');
            var sel = keepSelected
                ? (selected[fieldName] || $child.val() || '')
                : '';
            fillChildSelect(
                $child,
                cascade[cascadeKey] || [],
                parentVal,
                parentKey,
                sel
            );
        });
    }

    function parseWhenAttr(raw) {
        if (!raw) return null;
        try {
            return JSON.parse(raw);
        } catch (e) {
            return null;
        }
    }

    function whenMatches(rules) {
        if (!rules || typeof rules !== 'object') return true;
        var keys = Object.keys(rules);
        for (var i = 0; i < keys.length; i++) {
            var dep = keys[i];
            var want = rules[dep];
            var $dep = jQuery('#fld_' + dep);
            var got = $dep.length ? String($dep.val() || '') : '';
            if (Array.isArray(want)) {
                if (want.map(String).indexOf(got) < 0) return false;
            } else if (got !== String(want)) {
                return false;
            }
        }
        return true;
    }

    function applyShowWhen() {
        if (!window.jQuery) return;
        jQuery(form).find('.form-group[data-show-when]').each(function () {
            var $wrap = jQuery(this);
            var rules = parseWhenAttr($wrap.attr('data-show-when'));
            var show = whenMatches(rules);
            $wrap.toggle(show);
            $wrap.find('input, select, textarea').each(function () {
                var el = this;
                if (el.type === 'hidden' && el.name && !el.classList.contains('js-select2')) {
                    // keep hidden companions (checkbox 0) enabled only when shown
                }
                el.disabled = !show;
                if (!show) {
                    el.removeAttribute('required');
                }
            });
            if (show) {
                var reqRules = parseWhenAttr($wrap.attr('data-required-when'));
                if (reqRules && whenMatches(reqRules)) {
                    $wrap.find('input:not([type="hidden"]):not([type="checkbox"]), select, textarea').attr('required', 'required');
                }
            }
        });
    }

    if (window.jQuery) {
        jQuery(function () {
            refreshFormCascade(true);
            jQuery('#fld_product_category_id').on('change', function () {
                refreshFormCascade(false);
            });
            jQuery(form).on('change', 'select', function () {
                var id = this.id || '';
                // When a parent of a cascaded child changes, refresh children
                if (jQuery('select.js-master-parent-child[data-parent="' + id.replace(/^fld_/, '') + '"]').length
                    || id === 'fld_product_category_id'
                    || id === 'fld_country_id') {
                    refreshFormCascade(false);
                }
            });
            applyShowWhen();
            jQuery(form).on('change', 'select, input', function () {
                if (this.id === 'fld_expense_type' || jQuery(this).closest('.form-group[data-show-when]').length) {
                    applyShowWhen();
                }
            });
            jQuery('#fld_expense_type').on('change', applyShowWhen);
        });
    }

    function toast(type, msg) {
        if (window.toastr) {
            toastr.options = toastr.options || {};
            toastr.options.closeButton = true;
            toastr.options.progressBar = true;
            toastr.options.positionClass = 'toast-top-right';
            toastr.options.timeOut = 3500;
            if (type === 'error') toastr.error(msg);
            else toastr.success(msg);
            return;
        }
        alert(msg);
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (busy) return;

        syncCkEditors();

        var ckMissing = false;
        Array.prototype.forEach.call(form.querySelectorAll('.js-ckeditor[data-required="1"]'), function (el) {
            var plain = (el.value || '').replace(/<[^>]+>/g, ' ').replace(/&nbsp;/gi, ' ').trim();
            if (!plain) {
                ckMissing = true;
                toast('error', (el.getAttribute('placeholder') || 'Content') + ' is required.');
            }
        });
        if (ckMissing) return;

        applyShowWhen();
        if (typeof form.reportValidity === 'function' && !form.reportValidity()) {
            return;
        }

        var urlInvalid = false;
        Array.prototype.forEach.call(form.querySelectorAll('[data-validate="url"]'), function (el) {
            if (urlInvalid) return;
            var raw = String(el.value || '').trim();
            if (!raw) return;
            var check = raw;
            if (!/^[a-z][a-z0-9+.-]*:\/\//i.test(check)) {
                check = 'https://' + check;
            }
            var ok = false;
            try {
                var u = new URL(check);
                var host = String(u.hostname || '');
                ok = (u.protocol === 'http:' || u.protocol === 'https:')
                    && host.indexOf('.') !== -1
                    && /^[a-z0-9.-]+$/i.test(host);
            } catch (err) {
                ok = false;
            }
            if (!ok) {
                urlInvalid = true;
                var label = el.getAttribute('data-url-label') || 'URL';
                toast('error', label + ' must be a valid URL (e.g. https://example.com).');
                try { el.focus(); } catch (e2) { /* ignore */ }
            }
        });
        if (urlInvalid) return;

        busy = true;
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.classList.add('is-loading');
        }

        var fd = new FormData(form);
        fd.set('ajax', '1');

        fetch(form.action, {
            method: 'POST',
            body: fd,
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            }
        })
            .then(function (res) {
                return res.json().then(function (data) {
                    return { okHttp: res.ok, data: data };
                });
            })
            .then(function (pack) {
                var data = pack.data || {};
                if (data.ok) {
                    // One toast only — list page global_toast.js shows via ?msg=
                    var go = data.redirect || form.getAttribute('data-list-url');
                    window.location.href = go || document.referrer || './';
                    return;
                }
                toast('error', data.message || 'Save failed.');
            })
            .catch(function () {
                toast('error', 'Network error. Please try again.');
            })
            .finally(function () {
                busy = false;
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.classList.remove('is-loading');
                }
            });
    });
})();
