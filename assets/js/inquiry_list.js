/**
 * CRM Inquiry — client-side DataTable + filters + AJAX delete/restore
 */
(function () {
    // Toast handled globally by assets/js/global_toast.js (?msg= / INQUIRY_TOAST_MSG)

    if (!(window.jQuery && jQuery.fn.DataTable && document.getElementById('inquiryTable'))) {
        return;
    }

    var urlParams = new URLSearchParams(window.location.search || '');
    var filterState = {
        country_id: '',
        state_id: '',
        city_id: '',
        inquiry_source_id: '',
        inquiry_status_id: (urlParams.get('inquiry_status_id') || '').toString(),
        follow_up_status_id: (urlParams.get('follow_up_status_id') || '').toString(),
        assign_to: (urlParams.get('assign_to') || '').toString(),
        created_by: (urlParams.get('created_by') || '').toString(),
        record_status: 'active',
        filter: (urlParams.get('filter') || '').toString(),
        q: ''
    };

    if (window.CrmSelect2 && typeof window.CrmSelect2.init === 'function') {
        window.CrmSelect2.init(jQuery('#inquiryFilterForm'));
    }
    if (window.CrmLocationCascade && jQuery('#flt_state_id').length) {
        window.CrmLocationCascade.bind({
            country: '#flt_country_id',
            state: '#flt_state_id',
            city: '#flt_city_id',
            selected: {},
            emptyLabel: 'All'
        });
    }

    function readFilters() {
        filterState.country_id = (jQuery('#flt_country_id').val() || '').toString();
        filterState.state_id = (jQuery('#flt_state_id').val() || '').toString();
        filterState.city_id = (jQuery('#flt_city_id').val() || '').toString();
        filterState.inquiry_source_id = (jQuery('#flt_inquiry_source_id').val() || '').toString();
        filterState.inquiry_status_id = (jQuery('#flt_inquiry_status_id').val() || '').toString();
        filterState.follow_up_status_id = (jQuery('#flt_follow_up_status_id').val() || '').toString();
        filterState.assign_to = (jQuery('#flt_assign_to').val() || '').toString();
        filterState.created_by = (jQuery('#flt_created_by').val() || '').toString();
        filterState.record_status = (jQuery('#flt_record_status').val() || 'active').toString();
        filterState.q = (jQuery('#flt_q').val() || '').toString().trim();
        // Keep dashboard quick-filter until user resets / changes filters
        if (!filterState.filter) {
            filterState.filter = '';
        }
    }

    // Prefill filter UI from dashboard / URL shortcuts
    if (filterState.inquiry_status_id && jQuery('#flt_inquiry_status_id').length) {
        jQuery('#flt_inquiry_status_id').val(filterState.inquiry_status_id);
    }
    if (filterState.follow_up_status_id && jQuery('#flt_follow_up_status_id').length) {
        jQuery('#flt_follow_up_status_id').val(filterState.follow_up_status_id);
    }
    if (filterState.assign_to && jQuery('#flt_assign_to').length) {
        jQuery('#flt_assign_to').val(filterState.assign_to);
    }
    if (filterState.created_by && jQuery('#flt_created_by').length) {
        jQuery('#flt_created_by').val(filterState.created_by);
    }

    var $table = jQuery('#inquiryTable');
    $table.addClass('crm-dt-table');

    var canTransfer = !!window.INQUIRY_CAN_TRANSFER;
    var colOffset = canTransfer ? 1 : 0;
    var selectedIds = {};
    var srCol = colOffset + 0;
    var dateCol = colOffset + 2;
    var statusCols = [colOffset + 6, colOffset + 7];
    var actionCol = colOffset + 10;

    var columnDefs = [
        { orderable: false, searchable: false, targets: [srCol].concat(statusCols).concat([actionCol]) },
        { className: 'crm-col-sr text-center', targets: srCol },
        { className: 'crm-col-inqno', targets: colOffset + 1 },
        {
            className: 'crm-col-date',
            targets: dateCol,
            render: function (data, type) {
                if (type === 'sort' || type === 'type') {
                    var m = String(data || '').match(/data-sort="([^"]*)"/);
                    return m ? m[1] : '';
                }
                return data;
            }
        },
        { className: 'crm-col-customer-company', targets: colOffset + 3 },
        { className: 'crm-col-phone-loc', targets: colOffset + 4 },
        { className: 'crm-col-source', targets: colOffset + 5 },
        { className: 'crm-col-status', targets: statusCols },
        { className: 'crm-col-user', targets: [colOffset + 8, colOffset + 9] },
        { className: 'crm-col-action text-center', targets: actionCol },
        { width: '38px', targets: srCol },
        { width: '96px', targets: dateCol },
        { width: '88px', targets: colOffset + 5 },
        { width: '132px', targets: colOffset + 6 },
        { width: '108px', targets: colOffset + 7 },
        { width: '62px', targets: actionCol }
    ];
    if (canTransfer) {
        columnDefs.push(
            { orderable: false, searchable: false, targets: 0 },
            { className: 'crm-col-check text-center', targets: 0 },
            { width: '36px', targets: 0 }
        );
    }

    function selectedCount() {
        return Object.keys(selectedIds).length;
    }

    function syncTransferBtn() {
        var n = selectedCount();
        var $btn = jQuery('#inquiryTransferSelectedBtn');
        var $count = $btn.find('.js-inq-sel-count');
        if (!$btn.length) return;
        $btn.prop('disabled', n <= 0);
        if (n > 0) {
            $count.text('(' + n + ')').prop('hidden', false);
        } else {
            $count.text('(0)').prop('hidden', true);
        }
    }

    function clearSelection() {
        selectedIds = {};
        jQuery('#inquirySelectAll').prop('checked', false).prop('indeterminate', false);
        jQuery('#inquiryTable .js-inq-select').prop('checked', false);
        syncTransferBtn();
    }

    function restoreRowChecks() {
        if (!canTransfer) return;
        var pageChecks = jQuery('#inquiryTable tbody .js-inq-select');
        var checkedOnPage = 0;
        pageChecks.each(function () {
            var id = String(this.value || '');
            var on = !!selectedIds[id];
            this.checked = on;
            if (on) checkedOnPage++;
        });
        var $all = jQuery('#inquirySelectAll');
        if (!$all.length) return;
        var total = pageChecks.length;
        $all.prop('checked', total > 0 && checkedOnPage === total);
        $all.prop('indeterminate', checkedOnPage > 0 && checkedOnPage < total);
        syncTransferBtn();
    }

    var table = $table.DataTable({
        processing: false,
        serverSide: false,
        autoWidth: false,
        scrollX: false,
        pageLength: 10,
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        order: [],
        deferRender: true,
        ajax: {
            url: window.INQUIRY_AJAX_URL,
            type: 'POST',
            data: function (d) {
                d.country_id = filterState.country_id || '';
                d.state_id = filterState.state_id || '';
                d.city_id = filterState.city_id || '';
                d.inquiry_source_id = filterState.inquiry_source_id || '';
                d.inquiry_status_id = filterState.inquiry_status_id || '';
                d.follow_up_status_id = filterState.follow_up_status_id || '';
                d.assign_to = filterState.assign_to || '';
                d.created_by = filterState.created_by || '';
                d.record_status = filterState.record_status || 'active';
                d.filter = filterState.filter || '';
                d.q = filterState.q || '';
            },
            dataSrc: 'data',
            error: function () {
                if (window.toastr) {
                    toastr.error('Failed to load inquiry data.');
                }
            }
        },
        columnDefs: columnDefs,
        createdRow: function (row) {
            jQuery(row).addClass('crm-dt-row');
        },
        language: {
            search: '',
            searchPlaceholder: 'Search...',
            lengthMenu: '_MENU_ per page',
            info: 'Showing _START_–_END_ of _TOTAL_',
            infoEmpty: 'No records to show',
            infoFiltered: '(filtered from _MAX_)',
            zeroRecords: 'No matching inquiries found',
            emptyTable: 'No inquiries yet',
            paginate: {
                previous: '<i class="fa-solid fa-chevron-left"></i>',
                next: '<i class="fa-solid fa-chevron-right"></i>'
            }
        },
        dom: '<"crm-dt-toolbar"<"crm-dt-left"l><"crm-dt-right"f>>rt<"crm-dt-footer"<"crm-dt-info"i><"crm-dt-pager"p>>',
        drawCallback: function () {
            var api = this.api();
            var info = api.page.info();
            api.column(srCol, { page: 'current' }).nodes().each(function (cell, i) {
                cell.innerHTML = '<span class="crm-sr">' + (info.start + i + 1) + '</span>';
            });
            jQuery(api.table().container()).find('.dataTables_filter input')
                .attr('placeholder', 'Search inquiries...')
                .addClass('crm-dt-search');
            restoreRowChecks();
        }
    });

    window.INQUIRY_DT = table;

    jQuery('#inquiryFilterForm').on('submit', function (e) {
        e.preventDefault();
        readFilters();
        table.ajax.reload();
    });

    jQuery('#inquiryFilterReset').on('click', function () {
        var form = document.getElementById('inquiryFilterForm');
        if (form) form.reset();
        if (window.CrmLocationCascade && jQuery('#flt_state_id').length) {
            window.CrmLocationCascade.clearCache();
            window.CrmLocationCascade.bind({
                country: '#flt_country_id',
                state: '#flt_state_id',
                city: '#flt_city_id',
                selected: {},
                emptyLabel: 'All'
            });
        }
        filterState = {
            country_id: '',
            state_id: '',
            city_id: '',
            inquiry_source_id: '',
            inquiry_status_id: '',
            follow_up_status_id: '',
            assign_to: '',
            created_by: '',
            record_status: 'active',
            filter: '',
            q: ''
        };
        if (window.history && window.history.replaceState) {
            window.history.replaceState({}, document.title, window.location.pathname);
        }
        if (jQuery('#flt_record_status').length) {
            jQuery('#flt_record_status').val('active').trigger('change');
        }
        if (jQuery('#flt_inquiry_source_id').length) {
            jQuery('#flt_inquiry_source_id').val('').trigger('change');
        }
        if (jQuery('#flt_inquiry_status_id').length) {
            jQuery('#flt_inquiry_status_id').val('').trigger('change');
        }
        if (jQuery('#flt_follow_up_status_id').length) {
            jQuery('#flt_follow_up_status_id').val('').trigger('change');
        }
        if (jQuery('#flt_assign_to').length) {
            jQuery('#flt_assign_to').val('').trigger('change');
        }
        if (jQuery('#flt_created_by').length) {
            jQuery('#flt_created_by').val('').trigger('change');
        }
        table.ajax.reload();
    });

    jQuery('#flt_q').on('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            jQuery('#inquiryFilterForm').trigger('submit');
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

    function paintStatusSelect(sel) {
        if (!sel) return;
        var opt = sel.options[sel.selectedIndex];
        var color = opt ? (opt.getAttribute('data-color') || '').trim() : '';
        if (color) {
            if (color.charAt(0) !== '#') color = '#' + color;
            sel.style.borderColor = color;
            sel.style.color = color;
            sel.style.backgroundColor = color + '18';
            sel.style.backgroundImage = "url(\"data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%2364748b' d='M2.5 4.5L6 8l3.5-3.5'/%3E%3C/svg%3E\")";
            sel.style.backgroundRepeat = 'no-repeat';
            sel.style.backgroundPosition = 'right 10px center';
        } else {
            sel.style.borderColor = '';
            sel.style.color = '';
            sel.style.backgroundColor = '';
            sel.style.backgroundImage = '';
            sel.style.backgroundRepeat = '';
            sel.style.backgroundPosition = '';
        }
    }

    function refreshGridStatusColors(ctx) {
        var root = ctx || document;
        var nodes = root.querySelectorAll
            ? root.querySelectorAll('#inquiryTable .js-inq-grid-status')
            : [];
        for (var i = 0; i < nodes.length; i++) {
            paintStatusSelect(nodes[i]);
        }
    }

    $table.on('draw.dt', function () {
        refreshGridStatusColors(document);
    });

    jQuery(document).on('change', '#inquiryTable .js-inq-grid-status', function () {
        var sel = this;
        if (!window.INQUIRY_CAN_EDIT || !window.INQUIRY_STATUS_URL) {
            return;
        }
        var id = parseInt(sel.getAttribute('data-id') || '0', 10);
        var field = (sel.getAttribute('data-field') || '').toString();
        var prev = (sel.getAttribute('data-prev') || '0').toString();
        var statusId = (sel.value || '0').toString();
        if (!id || (field !== 'inquiry_status_id' && field !== 'follow_up_status_id')) {
            return;
        }
        if (statusId === prev) {
            paintStatusSelect(sel);
            return;
        }

        sel.disabled = true;
        var body = new FormData();
        body.append('id', String(id));
        body.append('field', field);
        body.append('status_id', statusId);

        fetch(window.INQUIRY_STATUS_URL, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            },
            body: body
        })
            .then(function (res) {
                return res.json().then(function (data) {
                    return { okHttp: res.ok, data: data };
                });
            })
            .then(function (pack) {
                var data = pack.data || {};
                sel.disabled = false;
                if (data.ok) {
                    sel.setAttribute('data-prev', statusId);
                    paintStatusSelect(sel);
                    toast('success', data.message || 'Status updated.');
                } else {
                    sel.value = prev;
                    paintStatusSelect(sel);
                    toast('error', data.message || 'Status update failed.');
                }
            })
            .catch(function () {
                sel.disabled = false;
                sel.value = prev;
                paintStatusSelect(sel);
                toast('error', 'Network error. Please try again.');
            });
    });

    function ajaxInquiryAction(url, fallbackMsg) {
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

    function setFilterVisible(show) {
        var card = document.getElementById('inquiryFilterCard');
        var btn = document.getElementById('inquiryFilterToggle');
        if (!card || !btn) return;
        if (show) {
            card.removeAttribute('hidden');
            btn.classList.add('is-active');
            btn.setAttribute('aria-expanded', 'true');
            if (window.CrmSelect2 && typeof window.CrmSelect2.init === 'function') {
                window.CrmSelect2.init(jQuery('#inquiryFilterForm'));
            }
        } else {
            card.setAttribute('hidden', 'hidden');
            btn.classList.remove('is-active');
            btn.setAttribute('aria-expanded', 'false');
        }
    }

    function closeSettingsMenu() {
        var wrap = document.getElementById('inquirySettingsMenu');
        if (!wrap) return;
        var menu = wrap.querySelector('.crm-tool-menu');
        var btn = document.getElementById('inquirySettingsBtn');
        if (menu) menu.setAttribute('hidden', 'hidden');
        if (btn) btn.setAttribute('aria-expanded', 'false');
        wrap.classList.remove('is-open');
    }

    function toggleSettingsMenu() {
        var wrap = document.getElementById('inquirySettingsMenu');
        if (!wrap) return;
        var menu = wrap.querySelector('.crm-tool-menu');
        var btn = document.getElementById('inquirySettingsBtn');
        if (!menu || !btn) return;
        var open = !menu.hasAttribute('hidden');
        if (open) {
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
        var sel = tmp.querySelector('select');
        if (sel) {
            var opt = sel.options[sel.selectedIndex];
            return opt ? String(opt.textContent || '').trim() : '';
        }
        return String(tmp.textContent || '').replace(/\s+/g, ' ').trim();
    }

    function exportInquiryExcel() {
        closeSettingsMenu();
        var headers = [
            'Sr.', 'Inquiry No', 'Date', 'Customer / Company', 'Phone / Location',
            'Source', 'Inquiry Status', 'Follow Up', 'Created By', 'Assign To'
        ];
        var rows = [];
        table.rows({ search: 'applied' }).every(function (rowIdx) {
            var d = this.data() || [];
            var line = [];
            for (var c = 0; c < 10; c++) {
                line.push(cellPlainText(d[c]));
            }
            line[0] = String(rowIdx + 1);
            rows.push(line);
        });

        function csvEscape(v) {
            var s = String(v == null ? '' : v);
            if (/[",\n\r]/.test(s)) {
                return '"' + s.replace(/"/g, '""') + '"';
            }
            return s;
        }

        var lines = [headers.map(csvEscape).join(',')];
        rows.forEach(function (r) {
            lines.push(r.map(csvEscape).join(','));
        });
        var bom = '\uFEFF';
        var blob = new Blob([bom + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
        var a = document.createElement('a');
        var stamp = new Date();
        var y = stamp.getFullYear();
        var m = String(stamp.getMonth() + 1).padStart(2, '0');
        var day = String(stamp.getDate()).padStart(2, '0');
        a.href = URL.createObjectURL(blob);
        a.download = 'inquiry-export-' + y + m + day + '.csv';
        document.body.appendChild(a);
        a.click();
        setTimeout(function () {
            URL.revokeObjectURL(a.href);
            a.remove();
        }, 0);
        if (window.toastr) {
            toastr.success('Excel export downloaded.');
        }
    }

    function printInquiryList() {
        closeSettingsMenu();
        var headers = [
            'Sr.', 'Inquiry No', 'Date', 'Customer / Company', 'Phone / Location',
            'Source', 'Inquiry Status', 'Follow Up', 'Created By', 'Assign To'
        ];
        var bodyRows = [];
        table.rows({ search: 'applied' }).every(function (rowIdx) {
            var d = this.data() || [];
            var tds = '';
            for (var c = 0; c < 10; c++) {
                var txt = c === 0 ? String(rowIdx + 1) : cellPlainText(d[c]);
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
            '<!DOCTYPE html><html><head><title>Inquiry List</title>' +
            '<style>' +
            'body{font-family:Calibri,Arial,sans-serif;padding:16px;color:#0f172a}' +
            'h1{font-size:18px;margin:0 0 12px}' +
            'table{width:100%;border-collapse:collapse;font-size:12px}' +
            'th,td{border:1px solid #cbd5e1;padding:6px 8px;text-align:left}' +
            'th{background:#f1f5f9}' +
            '@media print{body{padding:0}}' +
            '</style></head><body>' +
            '<h1>Inquiry List</h1>' +
            '<table><thead><tr>' +
            headers.map(function (h) { return '<th>' + h + '</th>'; }).join('') +
            '</tr></thead><tbody>' + bodyRows.join('') + '</tbody></table>' +
            '</body></html>'
        );
        win.document.close();
        win.focus();
        setTimeout(function () {
            win.print();
        }, 250);
    }

    // Open filters when arriving from dashboard shortcuts
    var openFiltersOnLoad = !!(
        filterState.filter ||
        filterState.inquiry_status_id ||
        filterState.follow_up_status_id ||
        filterState.assign_to ||
        filterState.created_by
    );
    setFilterVisible(openFiltersOnLoad);

    jQuery('#inquiryFilterToggle').on('click', function () {
        var card = document.getElementById('inquiryFilterCard');
        var showing = card && !card.hasAttribute('hidden');
        setFilterVisible(!showing);
    });

    jQuery('#inquirySettingsBtn').on('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        toggleSettingsMenu();
    });

    jQuery('#inquiryExportExcel').on('click', function (e) {
        e.preventDefault();
        exportInquiryExcel();
    });

    jQuery('#inquiryPrintBtn').on('click', function (e) {
        e.preventDefault();
        printInquiryList();
    });

    function resetActionDropdown(dd) {
        if (!dd) return;
        dd.setAttribute('hidden', 'hidden');
        dd.classList.remove('is-portal');
        dd.style.position = '';
        dd.style.top = '';
        dd.style.left = '';
        dd.style.right = '';
        dd.style.bottom = '';
        dd.style.zIndex = '';
        dd.style.minWidth = '';
    }

    function positionActionDropdown(btn, dd) {
        if (!btn || !dd) return;
        dd.classList.add('is-portal');
        dd.style.position = 'fixed';
        dd.style.zIndex = '10060';
        dd.style.right = 'auto';
        dd.style.bottom = 'auto';
        dd.removeAttribute('hidden');
        var rect = btn.getBoundingClientRect();
        var w = Math.max(dd.offsetWidth || 168, 168);
        var h = dd.offsetHeight || 160;
        var top = rect.bottom + 6;
        if (top + h > window.innerHeight - 8) {
            top = Math.max(8, rect.top - h - 6);
        }
        var left = rect.right - w;
        if (left < 8) left = 8;
        if (left + w > window.innerWidth - 8) {
            left = Math.max(8, window.innerWidth - w - 8);
        }
        dd.style.top = Math.round(top) + 'px';
        dd.style.left = Math.round(left) + 'px';
        dd.style.minWidth = w + 'px';
    }

    function closeAllActionMenus(except) {
        jQuery('#inquiryTable .crm-action-menu.is-open').each(function () {
            if (except && this === except) return;
            jQuery(this).removeClass('is-open');
            resetActionDropdown(this.querySelector('.crm-action-dropdown'));
            jQuery(this).find('.crm-action-dots').attr('aria-expanded', 'false');
        });
    }

    jQuery(document).on('click', '#inquiryTable .js-convert-customer', function (e) {
        e.preventDefault();
        e.stopPropagation();
        closeAllActionMenus();
        var href = this.getAttribute('href');
        if (!href) return;
        var go = function () { window.location.href = href; };
        if (window.ConfirmDelete && typeof ConfirmDelete.ask === 'function') {
            ConfirmDelete.ask(
                'Convert this inquiry to a customer? Inquiry status will be set to Converted and Customer Edit form will open.',
                go,
                {
                    title: 'Are you sure?',
                    yesHtml: '<i class="fa-solid fa-user-plus"></i> Yes, Convert',
                    cancelLabel: 'No, cancel please!',
                    iconClass: 'fa-solid fa-user-plus'
                }
            );
        } else {
            go();
        }
    });

    // Bind on table (not only document) so menu always receives the click
    jQuery('#inquiryTable').on('click', '.crm-action-dots', function (e) {
        e.preventDefault();
        e.stopPropagation();
        if (e.stopImmediatePropagation) e.stopImmediatePropagation();
        var menu = this.closest('.crm-action-menu');
        if (!menu) return;
        var open = menu.classList.contains('is-open');
        closeAllActionMenus();
        closeSettingsMenu();
        if (!open) {
            menu.classList.add('is-open');
            positionActionDropdown(this, menu.querySelector('.crm-action-dropdown'));
            this.setAttribute('aria-expanded', 'true');
        }
    });

    jQuery(window).on('resize.inquiryActionMenu', function () {
        closeAllActionMenus();
    });

    jQuery(document).on('click.inquiryActionOutside', function (e) {
        var wrap = document.getElementById('inquirySettingsMenu');
        if (wrap && !wrap.contains(e.target)) {
            closeSettingsMenu();
        }
        if (e.target.closest && e.target.closest('#inquiryTable .crm-action-menu')) {
            return;
        }
        closeAllActionMenus();
    });

    document.addEventListener('click', function (e) {
        var delBtn = e.target.closest('#inquiryTable .btn-delete[data-ajax="1"]');
        if (delBtn) {
            closeAllActionMenus();
            e.preventDefault();
            e.stopPropagation();
            e.stopImmediatePropagation();

            var delHref = delBtn.getAttribute('href');
            if (!delHref) return;
            var delName = delBtn.getAttribute('data-name') || 'inquiry';

            if (window.ConfirmDelete && typeof ConfirmDelete.ask === 'function') {
                ConfirmDelete.ask(
                    'Delete "' + delName + '"? This will soft-delete it. You can restore later from Inactive.',
                    function () { ajaxInquiryAction(delHref, 'Inquiry deleted.'); },
                    { title: 'Are you sure?', yesLabel: 'Yes, delete it!', cancelLabel: 'No, cancel please!' }
                );
            }
            return;
        }

        var restoreBtn = e.target.closest('#inquiryTable .btn-restore[data-ajax="1"]');
        if (!restoreBtn) return;
        closeAllActionMenus();
        e.preventDefault();
        e.stopPropagation();
        e.stopImmediatePropagation();

        var restoreHref = restoreBtn.getAttribute('href');
        if (!restoreHref) return;
        var restoreName = restoreBtn.getAttribute('data-name') || 'inquiry';

        if (window.ConfirmDelete && typeof ConfirmDelete.ask === 'function') {
            ConfirmDelete.ask(
                'Restore "' + restoreName + '" back to active?',
                function () { ajaxInquiryAction(restoreHref, 'Inquiry restored.'); },
                {
                    title: 'Are you sure?',
                    yesHtml: '<i class="fa-solid fa-rotate-left"></i> Yes, Restore',
                    cancelLabel: 'No, cancel please!',
                    iconClass: 'fa-solid fa-rotate-left'
                }
            );
        }
    }, true);

    // —— Multi-select transfer (Admin) ——
    if (canTransfer) {
        syncTransferBtn();

        jQuery('#inquiryTable').on('change', '.js-inq-select', function () {
            var id = String(this.value || '');
            if (!id) return;
            if (this.checked) {
                selectedIds[id] = true;
            } else {
                delete selectedIds[id];
            }
            restoreRowChecks();
        });

        jQuery('#inquirySelectAll').on('change', function () {
            var on = !!this.checked;
            jQuery('#inquiryTable tbody .js-inq-select').each(function () {
                var id = String(this.value || '');
                if (!id) return;
                this.checked = on;
                if (on) selectedIds[id] = true;
                else delete selectedIds[id];
            });
            restoreRowChecks();
        });

        var $modal = jQuery('#inquiryTransferModal');
        var $toUser = jQuery('#inquiryTransferToUser');

        function openTransferModal() {
            var n = selectedCount();
            if (n <= 0) {
                toast('error', 'Select at least one inquiry.');
                return;
            }
            jQuery('#inquiryTransferCountLabel').text(String(n));
            jQuery('#inquiryTransferCountPlural').text(n === 1 ? 'y' : 'ies');
            if ($toUser.length && window.CrmSelect2 && typeof window.CrmSelect2.init === 'function') {
                window.CrmSelect2.init($toUser);
            }
            $toUser.val('').trigger('change');
            $modal.prop('hidden', false).attr('aria-hidden', 'false');
            document.body.classList.add('confirm-modal-open');
        }

        function closeTransferModal() {
            $modal.prop('hidden', true).attr('aria-hidden', 'true');
            document.body.classList.remove('confirm-modal-open');
        }

        jQuery('#inquiryTransferSelectedBtn').on('click', function () {
            openTransferModal();
        });

        $modal.on('click', '[data-close-transfer]', function () {
            closeTransferModal();
        });

        jQuery(document).on('keydown.inquiryTransfer', function (e) {
            if (e.key === 'Escape' && $modal.length && !$modal.prop('hidden')) {
                closeTransferModal();
            }
        });

        jQuery('#inquiryTransferConfirmBtn').on('click', function () {
            var n = selectedCount();
            var toId = parseInt($toUser.val() || '0', 10);
            if (n <= 0) {
                toast('error', 'Select at least one inquiry.');
                return;
            }
            if (!toId) {
                toast('error', 'Select the sales person to transfer to.');
                return;
            }
            if (!window.INQUIRY_TRANSFER_URL) {
                toast('error', 'Transfer URL missing.');
                return;
            }

            var ids = Object.keys(selectedIds);
            var $btn = jQuery(this);
            $btn.prop('disabled', true);

            var fd = new FormData();
            ids.forEach(function (id) {
                fd.append('ids[]', id);
            });
            fd.append('to_user_id', String(toId));

            fetch(window.INQUIRY_TRANSFER_URL, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: fd
            }).then(function (res) {
                return res.json();
            }).then(function (data) {
                $btn.prop('disabled', false);
                if (!data || !data.ok) {
                    toast('error', (data && data.error) ? data.error : 'Transfer failed.');
                    return;
                }
                var msg = (data.count || 0) + ' inquir'
                    + ((data.count || 0) === 1 ? 'y' : 'ies')
                    + ' transferred to ' + (data.to_name || 'user') + '.';
                toast('success', msg);
                closeTransferModal();
                clearSelection();
                table.ajax.reload(null, false);
            }).catch(function () {
                $btn.prop('disabled', false);
                toast('error', 'Transfer failed.');
            });
        });

        // Filter apply/reset → keep selection by id (still valid); sync UI after reload
        jQuery('#inquiryFilterReset').on('click.inqSelClear', function () {
            clearSelection();
        });
    }

    // —— Add Follow-Up Modal ——
    var $fuModal = jQuery('#inquiryFollowupModal');
    var $fuForm = jQuery('#inquiryFollowupForm');
    if ($fuModal.length && $fuForm.length) {
        function pad2(n) {
            return n < 10 ? '0' + n : String(n);
        }

        var _fuCurrentInq = {};

        function openFollowupModal(btn) {
            var inqId = btn.getAttribute('data-id') || '';
            var inqNo = btn.getAttribute('data-inq-no') || '';
            var inqDate = btn.getAttribute('data-inq-date') || '';
            var customer = btn.getAttribute('data-customer') || '';
            var phone = btn.getAttribute('data-phone') || '';
            var whatsapp = btn.getAttribute('data-whatsapp') || '';
            var company = btn.getAttribute('data-company') || '';
            var inqStatusId = btn.getAttribute('data-inquiry-status-id') || '0';
            var fuStatusId = btn.getAttribute('data-follow-up-status-id') || '0';

            _fuCurrentInq = {
                id: inqId, inqNo: inqNo, inqDate: inqDate,
                customer: customer, phone: phone, whatsapp: whatsapp, company: company,
                followUpStatusId: parseInt(fuStatusId, 10) || 0
            };

            var now = new Date();
            var todayStr = now.getFullYear() + '-' + pad2(now.getMonth() + 1) + '-' + pad2(now.getDate());
            var timeStr = pad2(now.getHours()) + ':' + pad2(now.getMinutes());

            $fuForm[0].reset();
            jQuery('#fuModalInquiryId').val(inqId);
            jQuery('#fuModalDate').val(todayStr);
            jQuery('#fuModalTime').val(timeStr);
            jQuery('#fuModalDetails').val('');

            jQuery('#fuInfoInqNo').text(inqNo || '—');
            jQuery('#fuInfoInqDate').text(inqDate || '—');
            jQuery('#fuInfoContact').text(customer || '—');
            jQuery('#fuInfoMobile').text(phone || '—');

            jQuery('#fuModalMeta').text(company || 'Schedule or log a follow-up');

            if (window.CrmSelect2 && typeof window.CrmSelect2.init === 'function') {
                window.CrmSelect2.init($fuModal);
            }
            jQuery('#fuModalInqStatus').val(inqStatusId).trigger('change');
            jQuery('#fuModalStatus').val(fuStatusId).trigger('change');
            jQuery('#fuModalReason').val('0').trigger('change');
            jQuery('#fuModalThrough').val('').trigger('change');

            $fuModal.prop('hidden', false).attr('aria-hidden', 'false');
            document.body.classList.add('confirm-modal-open');
        }

        function closeFollowupModal() {
            $fuModal.prop('hidden', true).attr('aria-hidden', 'true');
            document.body.classList.remove('confirm-modal-open');
        }

        jQuery(document).on('click', '#inquiryTable .js-add-followup', function (e) {
            e.preventDefault();
            e.stopPropagation();
            closeAllActionMenus();
            openFollowupModal(this);
        });

        jQuery(document).on('click', '#inquiryTable .js-open-fulist, #inquiryTable .js-followup-list', function (e) {
            e.preventDefault();
            e.stopPropagation();
            closeAllActionMenus();
            var btn = this;
            _fuCurrentInq = {
                id: btn.getAttribute('data-id') || '',
                inqNo: btn.getAttribute('data-inq-no') || '',
                inqDate: btn.getAttribute('data-inq-date') || '',
                customer: btn.getAttribute('data-customer') || '',
                phone: btn.getAttribute('data-phone') || '',
                whatsapp: btn.getAttribute('data-whatsapp') || '',
                company: btn.getAttribute('data-company') || '',
                followUpStatusId: parseInt(btn.getAttribute('data-follow-up-status-id') || '0', 10) || 0
            };
            openFuListModal(_fuCurrentInq);
        });

        $fuModal.on('click', '[data-close-followup]', function () {
            closeFollowupModal();
        });

        jQuery(document).on('keydown.inquiryFollowup', function (e) {
            if (e.key === 'Escape' && !$fuModal.prop('hidden')) {
                closeFollowupModal();
            }
        });

        $fuForm.on('submit', function (e) {
            e.preventDefault();
            if (!window.INQUIRY_FOLLOWUP_URL) {
                toast('error', 'Follow-up URL missing.');
                return;
            }
            var $btn = jQuery('#fuModalSubmitBtn');
            $btn.prop('disabled', true);
            var fd = new FormData($fuForm[0]);
            fd.append('ajax', '1');

            // Context already saved in openFollowupModal

            fetch(window.INQUIRY_FOLLOWUP_URL, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: fd
            })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    $btn.prop('disabled', false);
                    if (!data || !data.ok) {
                        toast('error', (data && data.error) ? data.error : 'Failed to save follow-up.');
                        return;
                    }
                    toast('success', data.message || 'Follow-up added successfully.');
                    closeFollowupModal();
                    table.ajax.reload(null, false);
                    if (window.CrmHeaderNotify && typeof window.CrmHeaderNotify.refresh === 'function') {
                        window.CrmHeaderNotify.refresh();
                    }
                    // Open follow-up list modal
                    openFuListModal(_fuCurrentInq);
                })
                .catch(function () {
                    $btn.prop('disabled', false);
                    toast('error', 'Network error. Please try again.');
                });
        });

        // —— Follow-Up List Modal ——
        var $fuListModal = jQuery('#fuListModal');
        var $fuRespModal = jQuery('#fuResponseModal');

        function openFuListModal(inqCtx) {
            if (!$fuListModal.length) return;
            _fuCurrentInq = inqCtx || _fuCurrentInq;
            var infoHtml = fuInfoHtml();
            jQuery('#fuListInfo').html(infoHtml);
            jQuery('#fuListContent').html('<p class="crm-view-empty">Loading...</p>');
            $fuListModal.prop('hidden', false).attr('aria-hidden', 'false');
            document.body.classList.add('confirm-modal-open');
            loadFuList();
        }

        function closeFuListModal() {
            $fuListModal.prop('hidden', true).attr('aria-hidden', 'true');
            document.body.classList.remove('confirm-modal-open');
        }

        function loadFuList() {
            if (!_fuCurrentInq.id) return;
            fetch(window.INQUIRY_FOLLOWUP_URL + '?action=list&inquiry_id=' + _fuCurrentInq.id + '&ajax=1')
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (d.ok) {
                        jQuery('#fuListContent').html(d.html);
                        bindFuListActions();
                    }
                })
                .catch(function () {
                    jQuery('#fuListContent').html('<p class="crm-view-empty">Failed to load.</p>');
                });
        }

        function bindFuListActions() {
            jQuery('#fuListContent').find('.js-fu-response').off('click').on('click', function () {
                var $btn = jQuery(this);
                var fuId = $btn.data('id');
                var statusId = parseInt($btn.attr('data-status-id') || '0', 10) || 0;
                openFuResponseModal(fuId, statusId);
            });
        }

        $fuListModal.on('click', '[data-close-fulist]', function () {
            closeFuListModal();
        });

        jQuery('#fuListAddBtn').on('click', function () {
            closeFuListModal();
            if (_fuCurrentInq.id) reopenAddFollowup();
        });

        function reopenAddFollowup(followUpStatusId) {
            var fakeBtn = document.createElement('button');
            fakeBtn.setAttribute('data-id', _fuCurrentInq.id || '');
            fakeBtn.setAttribute('data-inq-no', _fuCurrentInq.inqNo || '');
            fakeBtn.setAttribute('data-inq-date', _fuCurrentInq.inqDate || '');
            fakeBtn.setAttribute('data-customer', _fuCurrentInq.customer || '');
            fakeBtn.setAttribute('data-phone', _fuCurrentInq.phone || '');
            fakeBtn.setAttribute('data-whatsapp', _fuCurrentInq.whatsapp || '');
            fakeBtn.setAttribute('data-company', _fuCurrentInq.company || '');
            fakeBtn.setAttribute('data-inquiry-status-id', '0');
            fakeBtn.setAttribute('data-follow-up-status-id', String(parseInt(followUpStatusId, 10) || 0));
            openFollowupModal(fakeBtn);
        }

        // —— Follow-Up Response Modal ——
        function fuInfoHtml() {
            var phoneLink = (_fuCurrentInq.phone || '—');
            if (_fuCurrentInq.phone) phoneLink = '<a href="tel:' + _fuCurrentInq.phone + '">' + _fuCurrentInq.phone + '</a>';
            var wpLink = '';
            if (_fuCurrentInq.whatsapp) wpLink = '<a href="tel:' + _fuCurrentInq.whatsapp + '">' + _fuCurrentInq.whatsapp + '</a>';
            var html = '<div class="fu-modal-info-row"><span>Inquiry :-</span> <strong>' + (_fuCurrentInq.inqNo || '—') + '</strong></div>'
                + '<div class="fu-modal-info-row"><span>Inquiry Date :-</span> <strong>' + (_fuCurrentInq.inqDate || '—') + '</strong></div>'
                + '<div class="fu-modal-info-row"><span>Customer Name :-</span> <strong>' + (_fuCurrentInq.customer || '—') + '</strong></div>'
                + '<div class="fu-modal-info-row"><span>Mobile No :-</span> <strong>' + phoneLink + '</strong></div>';
            if (wpLink) {
                html += '<div class="fu-modal-info-row"><span>Whatsapp No :-</span> <strong>' + wpLink + '</strong></div>';
            }
            return html;
        }

        function setFuRespStatusValue(statusId, keepClosed) {
            var $status = jQuery('#fuRespStatus');
            var id = parseInt(statusId, 10) || 0;
            $status.val(id > 0 ? String(id) : '0');
            if ($status.data('select2')) {
                $status.trigger('change.select2');
                if (keepClosed !== false) {
                    try { $status.select2('close'); } catch (e) { /* ignore */ }
                }
            }
        }

        function toggleFuRespStatus() {
            var isNext = jQuery('#fuRespAction').val() === 'Next Follow-up';
            var $wrap = jQuery('#fuRespStatusWrap');
            var $status = jQuery('#fuRespStatus');
            if (isNext) {
                $wrap.prop('hidden', false);
                $status.prop('required', true);
                var lastId = parseInt(_fuCurrentInq.lastFuStatusId || _fuCurrentInq.followUpStatusId || 0, 10) || 0;
                var cur = parseInt($status.val(), 10) || 0;
                if (lastId > 0 && cur <= 0) {
                    setFuRespStatusValue(lastId, true);
                }
                // Action select close pachhi focus status par jai ne open thatu — bandh rakho
                setTimeout(function () {
                    try {
                        if ($status.data('select2')) {
                            $status.select2('close');
                        }
                    } catch (e) { /* ignore */ }
                    var $s2 = $status.next('.select2-container').find('.select2-selection');
                    if ($s2.length) {
                        $s2.blur();
                    }
                    $status.blur();
                    if (document.activeElement && document.activeElement.blur) {
                        document.activeElement.blur();
                    }
                }, 0);
            } else {
                $wrap.prop('hidden', true);
                $status.prop('required', false);
                setFuRespStatusValue(0, true);
            }
        }

        function openFuResponseModal(fuId, statusId) {
            if (!$fuRespModal.length) return;
            closeFuListModal();
            var lastStatus = parseInt(statusId, 10) || 0;
            if (lastStatus <= 0) {
                lastStatus = parseInt(_fuCurrentInq.followUpStatusId || 0, 10) || 0;
            }
            _fuCurrentInq.lastFuStatusId = lastStatus;
            jQuery('#fuRespInfo').html(fuInfoHtml());
            jQuery('#fuRespInquiryId').val(_fuCurrentInq.id);
            jQuery('#fuRespFuId').val(fuId);
            jQuery('#fuRespText').val('');
            var $action = jQuery('#fuRespAction');
            $action.val('');
            if ($action.data('select2')) {
                $action.trigger('change.select2');
            }
            setFuRespStatusValue(lastStatus, true);
            toggleFuRespStatus();
            $fuRespModal.prop('hidden', false).attr('aria-hidden', 'false');
            document.body.classList.add('confirm-modal-open');
        }

        function closeFuResponseModal() {
            $fuRespModal.prop('hidden', true).attr('aria-hidden', 'true');
            document.body.classList.remove('confirm-modal-open');
        }

        jQuery('#fuRespAction').on('change', toggleFuRespStatus);

        $fuRespModal.on('click', '[data-close-furesp]', function () {
            closeFuResponseModal();
        });

        jQuery('#fuResponseForm').on('submit', function (e) {
            e.preventDefault();
            var actionVal = jQuery('#fuRespAction').val();
            if (actionVal === 'Next Follow-up' && parseInt(jQuery('#fuRespStatus').val(), 10) <= 0) {
                toast('error', 'Please select Follow-Up Status.');
                return;
            }
            var $btn = jQuery('#fuRespSubmitBtn');
            $btn.prop('disabled', true);
            var fd = new FormData(this);
            fd.append('ajax', '1');
            var nextStatusId = parseInt(jQuery('#fuRespStatus').val(), 10) || 0;

            fetch(window.INQUIRY_FOLLOWUP_URL, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: fd
            })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    $btn.prop('disabled', false);
                    if (!data || !data.ok) {
                        toast('error', (data && data.error) ? data.error : 'Failed to save response.');
                        return;
                    }
                    toast('success', data.message || 'Response saved.');
                    closeFuResponseModal();
                    table.ajax.reload(null, false);

                    if (data.follow_up_action === 'Next Follow-up') {
                        reopenAddFollowup(data.follow_up_status_id || nextStatusId);
                    } else {
                        openFuListModal(_fuCurrentInq);
                    }
                })
                .catch(function () {
                    $btn.prop('disabled', false);
                    toast('error', 'Network error.');
                });
        });

        // Escape key handling for new modals
        jQuery(document).on('keydown.fuListResp', function (e) {
            if (e.key === 'Escape') {
                if (!$fuRespModal.prop('hidden')) { closeFuResponseModal(); return; }
                if (!$fuListModal.prop('hidden')) { closeFuListModal(); return; }
            }
        });
    }
})();
