/**
 * CRM Masters — DataTable + filters + AJAX delete
 * Cities/areas use serverSide paging (large tables).
 */
(function () {
    // Toast handled globally by assets/js/global_toast.js (?msg= / MASTER_TOAST_MSG)

    if (!(window.jQuery && jQuery.fn.DataTable && document.getElementById('mastersTable'))) {
        return;
    }

    var actionCol = typeof window.MASTER_ACTION_COL === 'number' ? window.MASTER_ACTION_COL : 0;
    var label = window.MASTER_LABEL || 'record';
    var colKeys = Array.isArray(window.MASTER_COL_KEYS) ? window.MASTER_COL_KEYS : null;
    var cascade = window.MASTER_FILTER_CASCADE || { states: [], cities: [], product_subcategories: [], products: [] };
    var filterState = {
        country_id: '',
        state_id: '',
        city_id: '',
        department_id: '',
        category_id: '',
        product_category_id: '',
        product_subcategory_id: '',
        product_id: '',
        record_status: 'active',
        q: ''
    };

    function buildColumnDefs() {
        var statusCol = -1;
        var videoViewCol = -1;
        if (colKeys) {
            statusCol = colKeys.indexOf('status');
            videoViewCol = colKeys.indexOf('_video_view');
        } else if (actionCol > 0) {
            statusCol = actionCol - 1;
        }
        var noOrder = [0, actionCol];
        if (statusCol >= 0) noOrder.push(statusCol);
        if (videoViewCol >= 0) noOrder.push(videoViewCol);
        var defs = [
            { orderable: false, searchable: false, targets: noOrder },
            { className: 'crm-col-sr text-center', targets: 0 },
            { className: 'crm-col-action text-center', targets: actionCol }
        ];
        if (statusCol >= 0) {
            defs.push({ className: 'crm-col-status text-center', targets: statusCol });
        }
        if (videoViewCol >= 0) {
            defs.push({ className: 'text-center crm-col-video-view', orderable: false, searchable: false, targets: videoViewCol });
        }

        if (!colKeys) {
            return defs;
        }

        colKeys.forEach(function (key, idx) {
            if (idx === 0 || idx === actionCol) return;
            if (key === 'code') {
                defs.push({ className: 'crm-col-code', targets: idx });
            } else if (key === 'name') {
                defs.push({ className: 'crm-col-name', targets: idx });
            } else if (key === '_variants') {
                defs.push({ className: 'crm-col-variants', orderable: false, targets: idx });
            } else if (key === '_video_view') {
                defs.push({ className: 'text-center crm-col-video-view', orderable: false, searchable: false, targets: idx });
            } else if (key === 'gst_rate' || key === 'hsn' || key === 'unit') {
                defs.push({ className: 'text-center crm-col-meta', targets: idx });
            } else if (key === 'product_category_id' || key === 'product_subcategory_id') {
                defs.push({ className: 'crm-col-fk', targets: idx });
            } else if (key === 'country_id' || key === 'state_id' || key === 'city_id' || key === 'department_id') {
                defs.push({ className: 'text-center', targets: idx });
            }
        });

        return defs;
    }

    function readFilters() {
        filterState.country_id = (jQuery('#flt_country_id').val() || '').toString();
        filterState.state_id = (jQuery('#flt_state_id').val() || '').toString();
        filterState.city_id = (jQuery('#flt_city_id').val() || '').toString();
        filterState.department_id = (jQuery('#flt_department_id').val() || '').toString();
        filterState.category_id = (jQuery('#flt_category_id').val() || '').toString();
        filterState.product_category_id = (jQuery('#flt_product_category_id').val() || '').toString();
        filterState.product_subcategory_id = (jQuery('#flt_product_subcategory_id').val() || '').toString();
        filterState.product_id = (jQuery('#flt_product_id').val() || '').toString();
        filterState.record_status = (jQuery('#flt_record_status').val() || 'active').toString();
        filterState.q = (jQuery('#flt_q').val() || '').toString().trim();
    }

    function fillSelect($sel, items, parentVal, parentKey) {
        if (!$sel.length) return;
        var current = $sel.val();
        if (window.CrmSelect2 && typeof window.CrmSelect2.destroy === 'function') {
            window.CrmSelect2.destroy($sel);
        }
        $sel.empty().append('<option value="">All</option>');
        (items || []).forEach(function (it) {
            if (parentVal && parentKey && String(it[parentKey]) !== String(parentVal)) {
                return;
            }
            $sel.append(
                jQuery('<option></option>').attr('value', it.id).text(it.name)
            );
        });
        if (current && $sel.find('option[value="' + current + '"]').length) {
            $sel.val(current);
        } else {
            $sel.val('');
        }
        if (window.CrmSelect2 && typeof window.CrmSelect2.rebind === 'function') {
            window.CrmSelect2.rebind($sel);
        }
    }

    function refreshProductCascade(changed) {
        var catId = jQuery('#flt_product_category_id').val() || '';
        if (changed === 'product_category_id' || changed === 'init') {
            fillSelect(
                jQuery('#flt_product_subcategory_id'),
                cascade.product_subcategories || [],
                catId,
                'product_category_id'
            );
            fillSelect(
                jQuery('#flt_product_id'),
                cascade.products || [],
                catId,
                'product_category_id'
            );
        }
    }

    if (window.CrmLocationCascade && (jQuery('#flt_state_id').length || jQuery('#flt_city_id').length)) {
        window.CrmLocationCascade.bind({
            country: '#flt_country_id',
            state: '#flt_state_id',
            city: '#flt_city_id',
            selected: {},
            emptyLabel: 'All'
        });
    }
    if (jQuery('#flt_product_subcategory_id').length || jQuery('#flt_product_id').length) {
        refreshProductCascade('init');
    }
    jQuery(document).on('change', '#flt_product_category_id', function () {
        refreshProductCascade('product_category_id');
    });

    var isSortable = !!window.MASTER_SORTABLE;
    var sortableClient = isSortable && !!window.MASTER_SORTABLE_CLIENT;
    var masterSortable = null;
    var reorderBusy = false;
    // Large masters: server-side paging. Small sortable masters (expo category/slider): client-side for drag-reorder.
    var useServerSide = !sortableClient;
    readFilters();

    var $table = jQuery('#mastersTable');
    $table.addClass('crm-dt-table');
    if (isSortable) {
        $table.addClass('crm-dt-sortable');
    }

    var table = $table.DataTable({
        processing: true,
        serverSide: useServerSide,
        autoWidth: true,
        scrollX: false,
        pageLength: isSortable ? 50 : 10,
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        // Keep server order (id DESC / sort_order) — newest first
        order: [],
        ordering: false,
        deferRender: true,
        rowReorder: false,
        ajax: {
            url: window.MASTER_AJAX_URL,
            type: 'POST',
            data: function (d) {
                d.country_id = filterState.country_id || '';
                d.state_id = filterState.state_id || '';
                d.city_id = filterState.city_id || '';
                d.department_id = filterState.department_id || '';
                d.category_id = filterState.category_id || '';
                d.product_category_id = filterState.product_category_id || '';
                d.product_subcategory_id = filterState.product_subcategory_id || '';
                d.product_id = filterState.product_id || '';
                d.record_status = filterState.record_status || 'active';
                d.q = filterState.q || '';
                if (sortableClient) {
                    d.client_side = '1';
                }
            },
            dataSrc: 'data',
            error: function () {
                if (window.toastr) {
                    toastr.error('Failed to load table data.');
                }
            }
        },
        columnDefs: buildColumnDefs(),
        createdRow: function (row, data) {
            jQuery(row).addClass('crm-dt-row');
            var html = data && data[0] ? String(data[0]) : '';
            var m = html.match(/data-id=["'](\d+)["']/);
            if (m) {
                row.setAttribute('data-id', m[1]);
            }
        },
        language: {
            search: '',
            searchPlaceholder: 'Search...',
            lengthMenu: '_MENU_ per page',
            info: 'Showing _START_–_END_ of _TOTAL_',
            infoEmpty: 'No records to show',
            infoFiltered: '(filtered from _MAX_)',
            zeroRecords: 'No matching records found',
            emptyTable: 'No data available',
            paginate: {
                previous: '<i class="fa-solid fa-chevron-left"></i>',
                next: '<i class="fa-solid fa-chevron-right"></i>'
            }
        },
        dom: '<"crm-dt-toolbar"<"crm-dt-left"l><"crm-dt-right"f>>rt<"crm-dt-footer"<"crm-dt-info"i><"crm-dt-pager"p>>',
        drawCallback: function () {
            var api = this.api();
            var info = api.page.info();
            api.column(0, { page: 'current' }).nodes().each(function (cell, i) {
                var $cell = jQuery(cell);
                var $wrap = $cell.find('.crm-sr-cell');
                var id = $wrap.attr('data-id') || $cell.closest('tr').attr('data-id') || '';
                var n = info.start + i + 1;
                if (isSortable && id) {
                    $cell.html(
                        '<span class="crm-sr-cell" data-id="' + id + '">' +
                        '<i class="fa-solid fa-arrows-up-down-left-right crm-drag-handle" title="Drag to reorder" aria-hidden="true"></i>' +
                        '<span class="crm-sr">' + n + '</span></span>'
                    );
                    $cell.closest('tr').attr('data-id', id);
                } else {
                    $cell.html(
                        '<span class="crm-sr-cell"' + (id ? ' data-id="' + id + '"' : '') + '>' +
                        '<span class="crm-sr">' + n + '</span></span>'
                    );
                }
            });
            jQuery(api.table().container()).find('.dataTables_filter input')
                .attr('placeholder', 'Search ' + (label || 'records') + '...')
                .addClass('crm-dt-search');
            initMasterRowSortable();
        }
    });

    window.MASTER_DT = table;

    function canDragReorder() {
        // Server-side pages only hold the current page — full-list reorder would corrupt sort_order
        if (useServerSide) return false;
        if (!isSortable || typeof Sortable === 'undefined') return false;
        if ((filterState.record_status || 'active') !== 'active') return false;
        if ((filterState.q || '').trim() !== '') return false;
        // Avoid partial-list reorder corrupting global sort_order
        var blocked = [
            'country_id', 'state_id', 'city_id', 'department_id',
            'product_category_id', 'product_subcategory_id', 'product_id',
            'expo_category_id', 'expo_id'
        ];
        for (var i = 0; i < blocked.length; i++) {
            if ((filterState[blocked[i]] || '') !== '') return false;
        }
        if ((jQuery('#flt_category_id').val() || '') !== '') return false;
        if ((jQuery('#flt_expo_category_id').val() || '') !== '') return false;
        if ((jQuery('#flt_transport_by_id').val() || '') !== '') return false;
        return true;
    }

    function collectOrderedIds() {
        var ids = [];
        table.rows({ order: 'current', page: 'all' }).every(function () {
            var node = this.node();
            var id = node ? node.getAttribute('data-id') : '';
            if (!id) {
                var d = this.data() || [];
                var m = String(d[0] || '').match(/data-id=["'](\d+)["']/);
                id = m ? m[1] : '';
            }
            if (id) ids.push(String(id));
        });
        return ids;
    }

    function saveMasterOrder(ids) {
        if (!window.MASTER_REORDER_URL || !window.MASTER_KEY || reorderBusy) return;
        reorderBusy = true;
        var body = new URLSearchParams();
        body.set('master_key', window.MASTER_KEY);
        ids.forEach(function (id) { body.append('ids[]', id); });
        fetch(window.MASTER_REORDER_URL, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
            },
            body: body.toString()
        })
            .then(function (res) {
                return res.json().then(function (data) {
                    return { okHttp: res.ok, data: data };
                });
            })
            .then(function (pack) {
                var data = pack.data || {};
                if (data.ok) {
                    if (window.toastr) toastr.success(data.message || 'Order updated.');
                    table.ajax.reload(null, false);
                } else {
                    if (window.toastr) toastr.error(data.message || 'Reorder failed.');
                    table.ajax.reload(null, false);
                }
            })
            .catch(function () {
                if (window.toastr) toastr.error('Network error while saving order.');
                table.ajax.reload(null, false);
            })
            .finally(function () {
                reorderBusy = false;
            });
    }

    function initMasterRowSortable() {
        if (masterSortable) {
            masterSortable.destroy();
            masterSortable = null;
        }
        var tbody = $table.find('tbody').get(0);
        if (!tbody || !canDragReorder()) {
            $table.removeClass('is-drag-enabled');
            return;
        }
        $table.addClass('is-drag-enabled');
        $table.off('click.srBlock mousedown.srBlock').on('click.srBlock mousedown.srBlock', 'td:first-child, .crm-sr-cell, .crm-drag-handle', function (e) {
            e.stopPropagation();
        });
        masterSortable = Sortable.create(tbody, {
            animation: 150,
            handle: '.crm-drag-handle',
            draggable: 'tr',
            ghostClass: 'crm-row-ghost',
            chosenClass: 'crm-row-chosen',
            dragClass: 'crm-row-drag',
            onChoose: function () {
                if (window.CrmActionMenu && typeof window.CrmActionMenu.hideRowHover === 'function') {
                    window.CrmActionMenu.hideRowHover();
                }
            },
            onEnd: function () {
                var info = table.page.info();
                var pageIds = [];
                $table.find('tbody tr').each(function () {
                    var id = this.getAttribute('data-id') || jQuery(this).find('.crm-sr-cell').attr('data-id');
                    if (id) pageIds.push(String(id));
                });
                var allIds = collectOrderedIds();
                var start = info.start;
                var merged = allIds.slice(0, start).concat(pageIds).concat(allIds.slice(start + pageIds.length));
                $table.find('tbody tr').each(function (i) {
                    jQuery(this).find('.crm-sr').text(String(info.start + i + 1));
                });
                saveMasterOrder(merged);
            }
        });
    }

    jQuery('#masterFilterForm').on('submit', function (e) {
        e.preventDefault();
        readFilters();
        table.ajax.reload();
    });

    jQuery('#masterFilterReset').on('click', function () {
        if (window.CrmListFilter) CrmListFilter.resetFormFields('#masterFilterForm');
        if (window.CrmLocationCascade && (jQuery('#flt_state_id').length || jQuery('#flt_city_id').length)) {
            window.CrmLocationCascade.clearCache();
            window.CrmLocationCascade.bind({
                country: '#flt_country_id',
                state: '#flt_state_id',
                city: '#flt_city_id',
                selected: {},
                emptyLabel: 'All'
            });
        }
        refreshProductCascade('init');
        readFilters();
        table.ajax.reload();
    });

    // Filter toggle
    function setFilterVisible(show) {
        var card = document.getElementById('masterFilterCard');
        var btn = document.getElementById('masterFilterToggle');
        if (!card || !btn) return;
        if (show) {
            card.removeAttribute('hidden');
            btn.classList.add('is-active');
            btn.setAttribute('aria-expanded', 'true');
        } else {
            card.setAttribute('hidden', 'hidden');
            btn.classList.remove('is-active');
            btn.setAttribute('aria-expanded', 'false');
        }
    }
    setFilterVisible(false);
    jQuery('#masterFilterToggle').on('click', function () {
        var card = document.getElementById('masterFilterCard');
        setFilterVisible(!(card && !card.hasAttribute('hidden')));
    });

    // Settings menu (gear)
    function closeSettingsMenu() {
        var wrap = document.getElementById('masterSettingsMenu');
        if (!wrap) return;
        var menu = wrap.querySelector('.crm-tool-menu');
        var btn = document.getElementById('masterSettingsBtn');
        if (menu) menu.setAttribute('hidden', 'hidden');
        if (btn) btn.setAttribute('aria-expanded', 'false');
        wrap.classList.remove('is-open');
    }
    function toggleSettingsMenu() {
        var wrap = document.getElementById('masterSettingsMenu');
        if (!wrap) return;
        var menu = wrap.querySelector('.crm-tool-menu');
        var btn = document.getElementById('masterSettingsBtn');
        if (!menu || !btn) return;
        if (!menu.hasAttribute('hidden')) {
            closeSettingsMenu();
        } else {
            menu.removeAttribute('hidden');
            btn.setAttribute('aria-expanded', 'true');
            wrap.classList.add('is-open');
        }
    }

    function cellPlainText(html) {
        var tmp = document.createElement('div');
        tmp.innerHTML = html == null ? '' : String(html);
        tmp.querySelectorAll('.crm-action-dropdown, [hidden]').forEach(function (el) { el.remove(); });
        return String(tmp.textContent || '').replace(/\s+/g, ' ').trim();
    }

    function exportMasterExcel() {
        closeSettingsMenu();
        var colKeys = window.MASTER_COL_KEYS || [];
        var thEls = jQuery('#mastersTable thead th');
        var headers = [];
        var dataCols = [];
        for (var ci = 0; ci < thEls.length; ci++) {
            var key = colKeys[ci] || '';
            if (key === 'action') continue;
            headers.push(jQuery(thEls[ci]).text().trim());
            dataCols.push(ci);
        }
        var rows = [];
        table.rows({ search: 'applied' }).every(function (rowIdx) {
            var d = this.data() || [];
            var line = [];
            for (var i = 0; i < dataCols.length; i++) {
                line.push(cellPlainText(d[dataCols[i]]));
            }
            line[0] = String(rowIdx + 1);
            rows.push(line);
        });
        function csvEscape(v) {
            var s = String(v == null ? '' : v);
            if (/[",\n\r]/.test(s)) return '"' + s.replace(/"/g, '""') + '"';
            return s;
        }
        var lines = [headers.map(csvEscape).join(',')];
        rows.forEach(function (r) { lines.push(r.map(csvEscape).join(',')); });
        var blob = new Blob(['﻿' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
        var a = document.createElement('a');
        var d = new Date();
        a.href = URL.createObjectURL(blob);
        a.download = (label || 'master').toLowerCase().replace(/\s+/g, '-') + '-export-' + d.getFullYear() + String(d.getMonth() + 1).padStart(2, '0') + String(d.getDate()).padStart(2, '0') + '.csv';
        document.body.appendChild(a);
        a.click();
        setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 0);
        if (window.toastr) toastr.success('Excel export downloaded.');
    }

    function printMasterList() {
        closeSettingsMenu();
        var colKeys = window.MASTER_COL_KEYS || [];
        var thEls = jQuery('#mastersTable thead th');
        var headers = [];
        var dataCols = [];
        for (var ci = 0; ci < thEls.length; ci++) {
            var key = colKeys[ci] || '';
            if (key === 'action') continue;
            headers.push(jQuery(thEls[ci]).text().trim());
            dataCols.push(ci);
        }
        var bodyRows = [];
        table.rows({ search: 'applied' }).every(function (rowIdx) {
            var d = this.data() || [];
            var tds = '';
            for (var i = 0; i < dataCols.length; i++) {
                var txt = i === 0 ? String(rowIdx + 1) : cellPlainText(d[dataCols[i]]);
                tds += '<td>' + jQuery('<div/>').text(txt).html() + '</td>';
            }
            bodyRows.push('<tr>' + tds + '</tr>');
        });
        var win = window.open('', '_blank');
        if (!win) {
            if (window.toastr) toastr.error('Please allow pop-ups to print.');
            return;
        }
        win.document.write(
            '<!DOCTYPE html><html><head><title>' + (label || 'Master') + ' List</title>' +
            '<style>body{font-family:Calibri,Arial,sans-serif;padding:16px;color:#0f172a}' +
            'h1{font-size:18px;margin:0 0 12px}' +
            'table{width:100%;border-collapse:collapse;font-size:12px}' +
            'th,td{border:1px solid #cbd5e1;padding:6px 8px;text-align:left}' +
            'th{background:#f1f5f9}' +
            '@media print{body{padding:0}}</style></head><body>' +
            '<h1>' + jQuery('<div/>').text(label || 'Master').html() + ' List</h1>' +
            '<table><thead><tr>' +
            headers.map(function (h) { return '<th>' + h + '</th>'; }).join('') +
            '</tr></thead><tbody>' + bodyRows.join('') + '</tbody></table>' +
            '</body></html>'
        );
        win.document.close();
        win.focus();
        setTimeout(function () { win.print(); }, 250);
    }

    jQuery('#masterSettingsBtn').on('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        toggleSettingsMenu();
    });
    jQuery('#masterExportExcel').on('click', function (e) {
        e.preventDefault();
        exportMasterExcel();
    });
    jQuery('#masterPrintBtn').on('click', function (e) {
        e.preventDefault();
        printMasterList();
    });

    // Enter on search also applies
    jQuery('#flt_q').on('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            jQuery('#masterFilterForm').trigger('submit');
        }
    });

    function toast(type, msg) {
        if (window.toastr) {
            if (type === 'error') toastr.error(msg);
            else toastr.success(msg);
            return;
        }
        alert(msg);
    }

    function ajaxMasterAction(url, fallbackMsg) {
        var sep = url.indexOf('?') >= 0 ? '&' : '?';
        fetch(url + sep + 'ajax=1', {
            method: 'GET',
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
                    toast('success', data.message || fallbackMsg);
                    table.ajax.reload(null, false);
                } else {
                    toast('error', data.message || 'Action failed.');
                }
            })
            .catch(function () {
                toast('error', 'Network error. Please try again.');
            });
    }

    document.addEventListener('click', function (e) {
        var settingsWrap = document.getElementById('masterSettingsMenu');
        if (settingsWrap && !settingsWrap.contains(e.target)) {
            closeSettingsMenu();
        }

        var delBtn = e.target.closest('#mastersTable .btn-delete[data-ajax="1"], body > .crm-action-dropdown.is-row-hover-float .btn-delete[data-ajax="1"]');
        if (delBtn) {
            e.preventDefault();
            e.stopPropagation();
            e.stopImmediatePropagation();

            var delHref = delBtn.getAttribute('href');
            if (!delHref) return;
            var delName = delBtn.getAttribute('data-name') || label;

            if (window.ConfirmDelete && typeof ConfirmDelete.ask === 'function') {
                ConfirmDelete.ask(
                    'Delete "' + delName + '"? This will soft-delete it. You can restore later from Inactive.',
                    function () { ajaxMasterAction(delHref, label + ' deleted.'); },
                    { title: 'Are you sure?', yesLabel: 'Yes, delete it!', cancelLabel: 'No, cancel please!' }
                );
            }
            return;
        }

        var restoreBtn = e.target.closest('#mastersTable .btn-restore[data-ajax="1"], body > .crm-action-dropdown.is-row-hover-float .btn-restore[data-ajax="1"]');
        if (!restoreBtn) return;
        e.preventDefault();
        e.stopPropagation();
        e.stopImmediatePropagation();

        var restoreHref = restoreBtn.getAttribute('href');
        if (!restoreHref) return;
        var restoreName = restoreBtn.getAttribute('data-name') || label;

        if (window.ConfirmDelete && typeof ConfirmDelete.ask === 'function') {
            ConfirmDelete.ask(
                'Restore "' + restoreName + '" back to active?',
                function () { ajaxMasterAction(restoreHref, label + ' restored.'); },
                {
                    title: 'Are you sure?',
                    yesHtml: '<i class="fa-solid fa-rotate-left"></i> Yes, Restore',
                    cancelLabel: 'No, cancel please!',
                    iconClass: 'fa-solid fa-rotate-left'
                }
            );
        }
    }, true);

})();
