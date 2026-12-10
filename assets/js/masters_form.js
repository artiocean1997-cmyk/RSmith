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
        var $child = jQuery('#fld_product_subcategory_id');
        if (!$child.length) return;
        var parentVal = jQuery('#fld_product_category_id').val() || '';
        var sel = keepSelected ? (selected.product_subcategory_id || $child.val() || '') : '';
        fillChildSelect(
            $child,
            cascade.product_subcategories || [],
            parentVal,
            'product_category_id',
            sel
        );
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
