/**
 * Inward form — PO lines + vendor info + CKEditor
 */
(function () {
    if (!(window.jQuery && document.getElementById('inwardForm'))) {
        return;
    }
    var $ = window.jQuery;
    var $body = $('#inwItemsBody');
    var fromPo = !!window.INW_FROM_PO;
    var ckEditors = {};

    function money(n) {
        var v = Math.round((parseFloat(n) || 0) * 100) / 100;
        return v.toFixed(2);
    }

    function syncEmpty() {
        var has = $body.find('.inw-item-row').length > 0;
        var $empty = $('#inwItemsEmptyRow');
        if ($empty.length) {
            $empty.prop('hidden', has);
            if (has) $empty.remove();
        } else if (!has) {
            $body.html('<tr class="quo-empty-row" id="inwItemsEmptyRow"><td colspan="7" class="quo-empty-row">Select an approved purchase order to load items.</td></tr>');
        }
    }

    function appendPoLine(it) {
        var name = it.product_name || '';
        var html = ''
            + '<tr class="inw-item-row">'
            + '<td class="inw-td-product">'
            + '<input type="hidden" name="product_id[]" value="0">'
            + '<input type="hidden" name="purchase_order_item_id[]" class="inw-po-item-id" value="0">'
            + '<input type="hidden" name="product_name[]" class="inw-prod-name" value="">'
            + '<div class="inw-prod-label-wrap"></div>'
            + '</td>'
            + '<td><input type="text" name="product_description[]" class="form-control" value=""></td>'
            + '<td><input type="text" name="unit[]" class="form-control inw-unit" value=""></td>'
            + '<td><input type="text" class="form-control is-readonly-soft inw-remain" value="0.00" readonly></td>'
            + '<td><input type="text" class="form-control is-readonly-soft inw-avail" value="0.00" readonly></td>'
            + '<td><input type="number" step="0.01" min="0.01" name="qty[]" class="form-control inw-qty" value="1"></td>'
            + '<td class="text-center"><button type="button" class="btn-sm btn-danger btn-remove-inw-row" title="Remove"><i class="fa-solid fa-xmark"></i></button></td>'
            + '</tr>';
        $body.append(html);
        var $row = $body.find('.inw-item-row').last();
        $row.find('input[name="product_id[]"]').val(it.product_id || 0);
        $row.find('.inw-po-item-id').val(it.purchase_order_item_id || 0);
        $row.find('.inw-prod-name').val(name);
        $row.find('.inw-prod-label-wrap').attr('title', name).text(name);
        $row.find('input[name="product_description[]"]').val(it.product_description || '');
        $row.find('.inw-unit').val(it.unit || '');
        $row.find('.inw-remain').val(money(it.remaining_qty != null ? it.remaining_qty : it.qty));
        $row.find('.inw-avail').val(money(it.available_qty != null ? it.available_qty : 0));
        $row.find('.inw-qty').val(money(it.qty != null ? it.qty : (it.remaining_qty || 1)));
        $('#inwItemsEmptyRow').remove();
    }

    function setVendorInfo(d) {
        if (d.company_name) $('#inwInfoCompany').text(d.company_name);
        $('#inwInfoVendor').text(d.vendor_name || '—');
        $('#inwInfoPhone').text(d.phone || '—');
        $('#inwInfoAddress').text(d.address || '—');
        $('#inwInfoState').text(d.state || '—');
        $('#inwVendorId').val(d.vendor_id || 0);
        $('#inwVendorName').val(d.vendor_name || '');
        if (d.warehouse_id > 0) {
            $('#inwWh').val(String(d.warehouse_id)).trigger('change.select2');
        }
    }

    function fillFromPo(poId) {
        if (!poId || !window.INW_PO_ITEMS_URL) return;
        fetch(window.INW_PO_ITEMS_URL + '?po_id=' + encodeURIComponent(poId), {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.ok) {
                    if (window.toastr) toastr.error(d.message || 'Failed to load PO items.');
                    return;
                }
                setVendorInfo(d);
                $body.empty();
                (d.items || []).forEach(function (it) { appendPoLine(it); });
                syncEmpty();
            });
    }

    function initCkEditor() {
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
        $('#inwardForm .js-ckeditor').each(function () {
            var el = this;
            var id = el.id || ('ck_' + Math.random().toString(36).slice(2));
            CKE.ClassicEditor.create(el, {
                licenseKey: 'GPL',
                plugins: plugins,
                toolbar: { items: toolbar, shouldNotGroupWhenFull: true },
                placeholder: el.getAttribute('placeholder') || 'Start typing...'
            }).then(function (editor) {
                ckEditors[id] = editor;
            }).catch(function (err) {
                console.error('CKEditor init failed', err);
            });
        });
    }

    function syncEditorsBeforeSubmit() {
        Object.keys(ckEditors).forEach(function (id) {
            var editor = ckEditors[id];
            if (!editor || typeof editor.updateSourceElement !== 'function') return;
            editor.updateSourceElement();
        });
    }

    if (!fromPo) {
        $('#inwPo').on('change', function () {
            fillFromPo(parseInt($(this).val(), 10) || 0);
        });
        $(document).on('select2:select', '#inwPo', function () {
            fillFromPo(parseInt($(this).val(), 10) || 0);
        });
    }

    $body.on('click', '.btn-remove-inw-row', function () {
        $(this).closest('tr').remove();
        syncEmpty();
    });

    $('#inwardForm').on('submit', function () {
        syncEditorsBeforeSubmit();
    });

    if (window.CrmSelect2 && typeof window.CrmSelect2.init === 'function') {
        window.CrmSelect2.init($('#inwardForm'));
    }
    if (typeof window.autosize === 'function') {
        window.autosize($('#inwardForm .autosize'));
    }
    initCkEditor();
    syncEmpty();
})();
