(function () {
    if (!(window.jQuery && jQuery.fn.DataTable && document.getElementById('stockTable'))) {
        return;
    }
    var filterState = {
        warehouse_id: 0,
        product_category_id: 0,
        product_subcategory_id: 0,
        q: ''
    };
    var subCascade = window.STOCK_SUB_CASCADE || [];

    function fillSubCategories() {
        var $sub = jQuery('#flt_product_subcategory_id');
        if (!$sub.length) return;
        var catId = String(jQuery('#flt_product_category_id').val() || '0');
        var current = String($sub.val() || '0');
        $sub.empty().append('<option value="0">All</option>');
        (subCascade || []).forEach(function (it) {
            if (catId !== '0' && String(it.product_category_id) !== catId) {
                return;
            }
            $sub.append(
                jQuery('<option></option>').attr('value', it.id).text(it.name || '')
            );
        });
        if (current !== '0' && $sub.find('option[value="' + current + '"]').length) {
            $sub.val(current);
        } else {
            $sub.val('0');
        }
    }

    fillSubCategories();
    jQuery('#flt_product_category_id').on('change', function () {
        fillSubCategories();
    });

    function readFilters() {
        filterState.warehouse_id = parseInt(jQuery('#flt_warehouse_id').val(), 10) || 0;
        filterState.product_category_id = parseInt(jQuery('#flt_product_category_id').val(), 10) || 0;
        filterState.product_subcategory_id = parseInt(jQuery('#flt_product_subcategory_id').val(), 10) || 0;
        filterState.q = (jQuery('#flt_q').val() || '').trim();
    }

    var dtInit = (window.CrmDt && CrmDt.init) ? CrmDt.init.bind(CrmDt) : function (s, o) { return jQuery(s).DataTable(o); };
    var table = dtInit('#stockTable', {
        processing: true,
        serverSide: true,
        pageLength: 10,
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        order: [[3, 'asc']],
        ajax: {
            url: window.STOCK_AJAX_URL,
            type: 'POST',
            data: function (d) {
                d.warehouse_id = filterState.warehouse_id || 0;
                d.product_category_id = filterState.product_category_id || 0;
                d.product_subcategory_id = filterState.product_subcategory_id || 0;
                d.q = filterState.q || '';
            },
            dataSrc: 'data'
        },
        autoWidth: true,
        scrollX: false,
        columnDefs: [
            { orderable: false, targets: [] },
            { className: 'text-center', targets: [5, 6, 7] },
            { width: '14%', targets: 0 },
            { width: '13%', targets: 1 },
            { width: '12%', targets: 2 },
            { width: '28%', targets: 3 },
            { width: '10%', targets: 4 },
            { width: '11%', targets: 5 },
            { width: '6%', targets: 6 },
            { width: '6%', targets: 7 }
        ],
        language: {
            search: '',
            searchPlaceholder: 'Search...',
            lengthMenu: '_MENU_ per page',
            emptyTable: 'No stock records yet',
            zeroRecords: 'No matching stock rows'
        }
    });

    jQuery('#stockFilterForm').on('submit', function (e) {
        e.preventDefault();
        readFilters();
        table.ajax.reload();
    });
    jQuery('#stockFilterReset').on('click', function () {
        if (window.CrmListFilter) CrmListFilter.resetFormFields('#stockFilterForm');
        fillSubCategories();
        readFilters();
        table.ajax.reload();
    });
})();
