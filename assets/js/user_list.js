/**
 * Staff Users — DataTable + filters + status toggle + export/print
 */
(function () {
    if (!(window.jQuery && jQuery.fn.DataTable && document.getElementById('usersTable'))) {
        return;
    }

    var $ = window.jQuery;
    var desigList = Array.isArray(window.USER_DESIGNATIONS_CASCADE) ? window.USER_DESIGNATIONS_CASCADE : [];

    var filterState = {
        q: '',
        department_id: '',
        designation_id: '',
        role_id: '',
        reports_to: '',
        record_status: 'all'
    };

    function readFilters() {
        filterState.q = ($('#flt_q').val() || '').toString().trim();
        filterState.department_id = ($('#flt_department_id').val() || '').toString();
        filterState.designation_id = ($('#flt_designation_id').val() || '').toString();
        filterState.role_id = ($('#flt_role_id').val() || '').toString();
        filterState.reports_to = ($('#flt_reports_to').val() || '').toString();
        filterState.record_status = ($('#flt_record_status').val() || 'all').toString();
    }

    function fillDesignations(deptId, selectedId) {
        var $desig = $('#flt_designation_id');
        if (!$desig.length) return;
        if (window.CrmSelect2 && typeof window.CrmSelect2.destroy === 'function') {
            window.CrmSelect2.destroy($desig);
        }
        $desig.empty().append('<option value="">All</option>');
        desigList.forEach(function (it) {
            if (deptId && String(it.department_id) !== String(deptId)) return;
            $desig.append($('<option></option>').attr('value', it.id).text(it.name));
        });
        $desig.val(selectedId && $desig.find('option[value="' + selectedId + '"]').length ? String(selectedId) : '');
        if (window.CrmSelect2 && typeof window.CrmSelect2.rebind === 'function') {
            window.CrmSelect2.rebind($desig);
        }
    }

    function setFilterVisible(show) {
        var card = document.getElementById('userFilterCard');
        var btn = document.getElementById('userFilterToggle');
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

    function closeSettingsMenu() {
        var wrap = document.getElementById('userSettingsMenu');
        if (!wrap) return;
        var menu = wrap.querySelector('.crm-tool-menu');
        var btn = document.getElementById('userSettingsBtn');
        if (menu) menu.setAttribute('hidden', 'hidden');
        if (btn) btn.setAttribute('aria-expanded', 'false');
        wrap.classList.remove('is-open');
    }

    function toggleSettingsMenu() {
        var wrap = document.getElementById('userSettingsMenu');
        if (!wrap) return;
        var menu = wrap.querySelector('.crm-tool-menu');
        var btn = document.getElementById('userSettingsBtn');
        if (!menu || !btn) return;
        if (!menu.hasAttribute('hidden')) {
            closeSettingsMenu();
        } else {
            menu.removeAttribute('hidden');
            btn.setAttribute('aria-expanded', 'true');
            wrap.classList.add('is-open');
        }
    }

    readFilters();
    fillDesignations('', '');
    if (window.CrmSelect2 && typeof window.CrmSelect2.init === 'function') {
        window.CrmSelect2.init($('#userFilterForm'));
    }

    var table = $('#usersTable').DataTable({
        processing: false,
        serverSide: false,
        autoWidth: false,
        scrollX: false,
        deferRender: true,
        pageLength: 10,
        order: [[1, 'asc']],
        ajax: {
            url: window.USER_AJAX_URL,
            type: 'POST',
            data: function (d) {
                d.q = filterState.q || '';
                d.department_id = filterState.department_id || '';
                d.designation_id = filterState.designation_id || '';
                d.role_id = filterState.role_id || '';
                d.reports_to = filterState.reports_to || '';
                d.record_status = filterState.record_status || 'all';
            },
            dataSrc: 'data'
        },
        columnDefs: [
            { orderable: false, searchable: false, targets: [0, 9, 10] },
            { className: 'text-center crm-col-sr', targets: 0 },
            { className: 'crm-col-status', targets: 9 },
            { className: 'text-center crm-col-action', targets: 10 },
            { width: '42px', targets: 0 },
            { width: '110px', targets: 9 },
            { width: '120px', targets: 10 }
        ],
        language: {
            search: '',
            searchPlaceholder: 'Search...',
            lengthMenu: '_MENU_ per page',
            info: 'Showing _START_–_END_ of _TOTAL_',
            zeroRecords: 'No matching staff users found',
            emptyTable: 'No staff users yet',
            paginate: {
                previous: '<i class="fa-solid fa-chevron-left"></i>',
                next: '<i class="fa-solid fa-chevron-right"></i>'
            }
        },
        dom: '<"crm-dt-toolbar"<"crm-dt-left"l><"crm-dt-right"f>>rt<"crm-dt-footer"<"crm-dt-info"i><"crm-dt-pager"p>>',
        createdRow: function (row) {
            $(row).addClass('crm-dt-row js-user-row');
        },
        drawCallback: function () {
            var api = this.api();
            var info = api.page.info();
            api.column(0, { page: 'current' }).nodes().each(function (cell, i) {
                cell.innerHTML = '<span class="crm-sr">' + (info.start + i + 1) + '</span>';
            });
            $(api.table().container()).find('.dataTables_filter input')
                .attr('placeholder', 'Search users...')
                .addClass('crm-dt-search');
        }
    });

    $('#userFilterToggle').on('click', function () {
        var card = document.getElementById('userFilterCard');
        setFilterVisible(card ? card.hasAttribute('hidden') : true);
    });

    $('#flt_department_id').on('change', function () {
        fillDesignations($(this).val() || '', '');
    });

    $('#userFilterForm').on('submit', function (e) {
        e.preventDefault();
        readFilters();
        table.ajax.reload();
    });

    $('#userFilterReset').on('click', function () {
        $('#flt_q').val('');
        $('#flt_department_id').val('').trigger('change');
        fillDesignations('', '');
        $('#flt_designation_id').val('');
        $('#flt_role_id').val('');
        $('#flt_reports_to').val('');
        $('#flt_record_status').val('all');
        if (window.CrmSelect2 && typeof window.CrmSelect2.rebind === 'function') {
            window.CrmSelect2.rebind($('#userFilterForm select.js-select2'));
        }
        readFilters();
        table.ajax.reload();
    });

    function resetStatusDropdown(dd) {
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

    function positionStatusDropdown(btn, dd) {
        if (!btn || !dd) return;
        dd.classList.add('is-portal');
        dd.style.position = 'fixed';
        dd.style.zIndex = '10060';
        dd.style.right = 'auto';
        dd.style.bottom = 'auto';
        dd.removeAttribute('hidden');
        var rect = btn.getBoundingClientRect();
        var w = Math.max(dd.offsetWidth || 148, 148);
        var h = dd.offsetHeight || 96;
        var top = rect.bottom + 6;
        if (top + h > window.innerHeight - 8) {
            top = Math.max(8, rect.top - h - 6);
        }
        var left = rect.left;
        if (left + w > window.innerWidth - 8) {
            left = Math.max(8, rect.right - w);
        }
        if (left < 8) left = 8;
        dd.style.top = Math.round(top) + 'px';
        dd.style.left = Math.round(left) + 'px';
        dd.style.minWidth = w + 'px';
    }

    function closeAllStatusMenus(except) {
        $('#usersTable .crm-status-menu.is-open').each(function () {
            if (except && this === except) return;
            $(this).removeClass('is-open');
            resetStatusDropdown(this.querySelector('.crm-status-dropdown'));
            $(this).find('.js-user-status-trigger').attr('aria-expanded', 'false');
        });
    }

    $(document).on('click', '#usersTable .js-user-status-trigger', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var menu = this.closest('.crm-status-menu');
        if (!menu) return;
        var wasOpen = menu.classList.contains('is-open');
        closeAllStatusMenus();
        if (!wasOpen) {
            menu.classList.add('is-open');
            positionStatusDropdown(this, menu.querySelector('.crm-status-dropdown'));
            this.setAttribute('aria-expanded', 'true');
        }
    });

    $(document).on('click', '#usersTable .js-user-status-opt', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var $opt = $(this);
        var menu = this.closest('.crm-status-menu');
        if (!menu) return;
        var $menu = $(menu);
        var $btn = $menu.find('.js-user-status-trigger');
        var id = parseInt($menu.attr('data-id') || '0', 10);
        var prevStatus = String($menu.attr('data-status') || 'active');
        var newStatus = String($opt.attr('data-status') || '');
        var statusUrl = window.USER_STATUS_URL || '';

        closeAllStatusMenus();
        if (!id || !newStatus || !statusUrl || newStatus === prevStatus) {
            return;
        }

        $btn.prop('disabled', true);
        $.ajax({
            url: statusUrl,
            type: 'POST',
            dataType: 'json',
            data: { id: id, status: newStatus }
        }).done(function (res) {
            if (res && res.ok) {
                if (window.toastr) {
                    toastr.success(res.message || 'Status updated.');
                }
                table.ajax.reload(null, false);
            } else if (window.toastr) {
                toastr.error((res && res.message) ? res.message : 'Failed to update status.');
            }
        }).fail(function (xhr) {
            var msg = 'Failed to update status.';
            if (xhr && xhr.responseJSON && xhr.responseJSON.message) {
                msg = xhr.responseJSON.message;
            }
            if (window.toastr) {
                toastr.error(msg);
            }
        }).always(function () {
            $btn.prop('disabled', false);
        });
    });

    $(document).on('click.userStatusOutside', function (e) {
        if (e.target && e.target.closest && e.target.closest('#usersTable .crm-status-menu')) {
            return;
        }
        closeAllStatusMenus();
    });
    $(document).on('keydown.userStatusEsc', function (e) {
        if (e.key === 'Escape') {
            closeAllStatusMenus();
        }
    });
    $(window).on('resize.userStatusMenu scroll.userStatusMenu', function () {
        closeAllStatusMenus();
    });

    function exportUserExcel() {
        closeSettingsMenu();
        var headers = ['Sr', 'Name', 'Username', 'Role', 'Email', 'Phone', 'Emp. Code', 'Department', 'Reports To', 'Status'];
        var rows = [];
        var sr = 0;
        table.rows({ search: 'applied' }).every(function () {
            sr++;
            var node = $(this.node());
            var cells = node.find('td');
            var line = [String(sr)];
            for (var c = 1; c <= 9; c++) {
                line.push($.trim($(cells[c]).text()));
            }
            rows.push(line);
        });
        function csvEscape(v) {
            var s = String(v == null ? '' : v);
            if (/[",\n\r]/.test(s)) return '"' + s.replace(/"/g, '""') + '"';
            return s;
        }
        var lines = [headers.map(csvEscape).join(',')];
        rows.forEach(function (r) { lines.push(r.map(csvEscape).join(',')); });
        var blob = new Blob(['\ufeff' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
        var a = document.createElement('a');
        var dt = new Date();
        a.href = URL.createObjectURL(blob);
        a.download = 'staff-users-export-' + dt.getFullYear() + String(dt.getMonth() + 1).padStart(2, '0') + String(dt.getDate()).padStart(2, '0') + '.csv';
        document.body.appendChild(a);
        a.click();
        setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 0);
        if (window.toastr) toastr.success('Excel export downloaded.');
    }

    function printUserList() {
        closeSettingsMenu();
        var headers = ['Sr', 'Name', 'Username', 'Role', 'Email', 'Phone', 'Emp. Code', 'Department', 'Reports To', 'Status'];
        var bodyRows = [];
        var sr = 0;
        table.rows({ search: 'applied' }).every(function () {
            sr++;
            var cells = $(this.node()).find('td');
            var tds = '<td>' + sr + '</td>';
            for (var c = 1; c <= 9; c++) {
                tds += '<td>' + $('<div/>').text($.trim($(cells[c]).text())).html() + '</td>';
            }
            bodyRows.push('<tr>' + tds + '</tr>');
        });
        var win = window.open('', '_blank');
        if (!win) {
            if (window.toastr) toastr.error('Please allow pop-ups to print.');
            return;
        }
        win.document.write(
            '<!DOCTYPE html><html><head><title>Staff Users</title>' +
            '<style>body{font-family:Calibri,Arial,sans-serif;padding:16px;color:#0f172a}' +
            'h1{font-size:18px;margin:0 0 12px}' +
            'table{width:100%;border-collapse:collapse;font-size:12px}' +
            'th,td{border:1px solid #cbd5e1;padding:6px 8px;text-align:left}' +
            'th{background:#f1f5f9}@media print{body{padding:0}}</style></head><body>' +
            '<h1>Staff Users</h1>' +
            '<table><thead><tr>' +
            headers.map(function (h) { return '<th>' + h + '</th>'; }).join('') +
            '</tr></thead><tbody>' + bodyRows.join('') + '</tbody></table>' +
            '</body></html>'
        );
        win.document.close();
        win.focus();
        setTimeout(function () { win.print(); }, 250);
    }

    $('#userSettingsBtn').on('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        toggleSettingsMenu();
    });
    $('#userExportExcel').on('click', function (e) {
        e.preventDefault();
        exportUserExcel();
    });
    $('#userPrintBtn').on('click', function (e) {
        e.preventDefault();
        printUserList();
    });
    $(document).on('click.userSettingsOutside', function (e) {
        var wrap = document.getElementById('userSettingsMenu');
        if (wrap && !wrap.contains(e.target)) {
            closeSettingsMenu();
        }
    });
})();
