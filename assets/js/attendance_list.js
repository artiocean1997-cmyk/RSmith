(function () {
    if (!(window.jQuery && jQuery.fn.DataTable && document.getElementById('attTable'))) {
        return;
    }
    var filterState = { record_status: 'active', q: '', date_from: '', date_to: '', user_id: '' };
    var dtInit = (window.CrmDt && CrmDt.init) ? CrmDt.init.bind(CrmDt) : function(s,o){ return jQuery(s).DataTable(o); };
    var table = dtInit('#attTable', {
        processing: true,
        serverSide: true,
        pageLength: 25,
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        order: [[1, 'desc']],
        ajax: {
            url: window.ATT_AJAX_URL,
            type: 'POST',
            data: function (d) {
                d.record_status = filterState.record_status || 'active';
                d.q = filterState.q || '';
                d.date_from = filterState.date_from || '';
                d.date_to = filterState.date_to || '';
                d.user_id = filterState.user_id || '';
            },
            dataSrc: 'data'
        },
        columnDefs: [{ orderable: false, targets: [0, 8, 9] }],
        language: { search: '', searchPlaceholder: 'Search...', emptyTable: 'No attendance yet', zeroRecords: 'No matches' }
    });
    function readFilters() {
        filterState.q = (jQuery('#flt_q').val() || '').trim();
        filterState.date_from = (jQuery('#flt_date_from').val() || '').trim();
        filterState.date_to = (jQuery('#flt_date_to').val() || '').trim();
        filterState.user_id = (jQuery('#flt_user_id').val() || '').toString();
        filterState.record_status = (jQuery('#flt_record_status').val() || 'active');
    }
    readFilters();
    jQuery('#attFilterForm').on('submit', function (e) {
        e.preventDefault();
        readFilters();
        table.ajax.reload();
    });
    jQuery('#attFilterReset').on('click', function () {
        if (window.CrmListFilter) CrmListFilter.resetFormFields('#attFilterForm');
        readFilters();
        table.ajax.reload();
    });
    function ajaxAction(url, msg) {
        fetch(url + (url.indexOf('?') >= 0 ? '&' : '?') + 'ajax=1', { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (d) { if (window.toastr) toastr[d.ok ? 'success' : 'error'](d.message || msg); table.ajax.reload(null, false); });
    }
    jQuery(document).on('click', '#attTable .btn-delete[data-ajax="1"]', function (e) {
        e.preventDefault();
        ajaxAction(this.getAttribute('href'), 'Deleted.');
    });
    jQuery(document).on('click', '#attTable .btn-restore[data-ajax="1"]', function (e) {
        e.preventDefault();
        ajaxAction(this.getAttribute('href'), 'Restored.');
    });
    jQuery(document).on('click', '#attTable .crm-action-dots', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var menu = this.parentNode;
        jQuery('#attTable .crm-action-menu').removeClass('is-open').find('.crm-action-dropdown').attr('hidden', 'hidden');
        menu.classList.add('is-open');
        menu.querySelector('.crm-action-dropdown').removeAttribute('hidden');
    });

    // —— Punch sessions view modal ——
    var $modal = jQuery('#attPunchModal');
    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }
    function fmtTime(t) {
        t = String(t || '').trim();
        if (!t) return '—';
        return t.length >= 5 ? t.substring(0, 5) : t;
    }
    function openPunchModal() {
        if (!$modal.length) return;
        $modal.prop('hidden', false).attr('aria-hidden', 'false');
        document.body.classList.add('confirm-modal-open');
    }
    function closePunchModal() {
        if (!$modal.length) return;
        $modal.prop('hidden', true).attr('aria-hidden', 'true');
        document.body.classList.remove('confirm-modal-open');
    }
    function renderPunches(payload) {
        var att = payload.attendance || {};
        var punches = payload.punches || [];
        jQuery('#attPunchSub').html(
            '<strong>' + esc(att.employee || '—') + '</strong>'
            + ' · ' + esc(att.date || '—')
            + (att.status ? ' · ' + esc(att.status) : '')
            + (att.working_time ? ' · Total work: ' + esc(fmtTime(att.working_time)) : '')
        );
        if (!punches.length) {
            jQuery('#attPunchBody').html('<p class="crm-cell-empty">No punch sessions for this day.</p>');
            return;
        }
        var html = '<div class="table-responsive"><table class="data-table w-full" style="font-size:11px;">'
            + '<thead><tr>'
            + '<th>#</th><th>In</th><th>Out</th><th>Work</th><th>In location</th><th>Out location</th><th>Images</th>'
            + '</tr></thead><tbody>';
        punches.forEach(function (p, i) {
            var inImg = p.check_in_image_url
                ? '<a href="' + esc(p.check_in_image_url) + '" target="_blank" rel="noopener">In</a>'
                : '—';
            var outImg = p.check_out_image_url
                ? '<a href="' + esc(p.check_out_image_url) + '" target="_blank" rel="noopener">Out</a>'
                : '—';
            var badge = p.is_open
                ? ' <span class="pa-status is-pending">Open</span>'
                : '';
            html += '<tr>'
                + '<td>' + (i + 1) + badge + '</td>'
                + '<td>' + esc(fmtTime(p.check_in)) + '</td>'
                + '<td>' + esc(fmtTime(p.check_out)) + '</td>'
                + '<td>' + esc(fmtTime(p.working_time) || '—') + '</td>'
                + '<td style="max-width:180px;white-space:normal;">' + esc(p.check_in_address || '—') + '</td>'
                + '<td style="max-width:180px;white-space:normal;">' + esc(p.check_out_address || '—') + '</td>'
                + '<td>' + inImg + ' / ' + outImg + '</td>'
                + '</tr>';
        });
        html += '</tbody></table></div>';
        jQuery('#attPunchBody').html(html);
    }
    jQuery(document).on('click', '#attTable .btn-att-view', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var id = parseInt(this.getAttribute('data-id') || '0', 10);
        if (!id || !window.ATT_PUNCHES_URL) return;
        jQuery('#attPunchBody').html('<p class="crm-cell-empty">Loading…</p>');
        jQuery('#attPunchSub').text('');
        openPunchModal();
        fetch(window.ATT_PUNCHES_URL + '?id=' + id, {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d || !d.ok) {
                    jQuery('#attPunchBody').html('<p class="crm-cell-empty">' + esc((d && d.message) || 'Failed to load.') + '</p>');
                    return;
                }
                renderPunches(d);
            })
            .catch(function () {
                jQuery('#attPunchBody').html('<p class="crm-cell-empty">Failed to load.</p>');
            });
    });
    jQuery(document).on('click', '[data-close-att-punch]', function () {
        closePunchModal();
    });
    jQuery(document).on('keydown', function (e) {
        if (e.key === 'Escape' && $modal.length && !$modal.prop('hidden')) {
            closePunchModal();
        }
    });
})();
