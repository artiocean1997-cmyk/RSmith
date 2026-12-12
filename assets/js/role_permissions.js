/**
 * Role permissions matrix — column/row select-all helpers
 */
(function ($) {
    'use strict';

    function syncRowAll($row) {
        var $checks = $row.find('.perm-check');
        var allOn = $checks.length > 0 && $checks.filter(':checked').length === $checks.length;
        $row.find('.perm-row-all').prop('checked', allOn);
    }

    function syncColAll(action) {
        var $checks = $('#permMatrixTable .perm-check[data-action="' + action + '"]');
        var allOn = $checks.length > 0 && $checks.filter(':checked').length === $checks.length;
        $('#permMatrixTable .perm-col-all[data-action="' + action + '"]').prop('checked', allOn);
    }

    function syncAllHeaders() {
        ['view', 'add', 'edit', 'delete', 'personal_data', 'all_data'].forEach(syncColAll);
        $('#permMatrixTable tbody tr.perm-module-row').each(function () {
            syncRowAll($(this));
        });
    }

    $(function () {
        if (!$('#permMatrixTable').length) {
            return;
        }

        syncAllHeaders();

        $('#permMatrixTable').on('change', '.perm-check', function () {
            syncAllHeaders();
        });

        $('#permMatrixTable').on('change', '.perm-row-all', function () {
            var on = this.checked;
            $(this).closest('tr.perm-module-row').find('.perm-check').prop('checked', on);
            syncAllHeaders();
        });

        $('#permMatrixTable').on('change', '.perm-col-all', function () {
            var action = $(this).data('action');
            var on = this.checked;
            $('#permMatrixTable .perm-check[data-action="' + action + '"]').prop('checked', on);
            syncAllHeaders();
        });

        $('#permSelectAll').on('click', function () {
            $('#permMatrixTable .perm-check').prop('checked', true);
            syncAllHeaders();
        });

        $('#permClearAll').on('click', function () {
            $('#permMatrixTable .perm-check, #permMatrixTable .perm-row-all, #permMatrixTable .perm-col-all')
                .prop('checked', false);
        });
    });
})(jQuery);
