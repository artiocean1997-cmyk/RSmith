/**
 * App Rights / Permission matrix — column/row select-all helpers
 */
(function ($) {
    'use strict';

    var ACTIONS = ['add', 'view', 'update', 'delete', 'restore', 'personal_data', 'approval', 'all_data'];

    function syncRowAll($row) {
        var $checks = $row.find('.perm-check');
        var allOn = $checks.length > 0 && $checks.filter(':checked').length === $checks.length;
        $row.find('.perm-row-all').prop('checked', allOn);
    }

    function syncColAll(action) {
        var $checks = $('#appPermMatrixTable .perm-check[data-action="' + action + '"]');
        var allOn = $checks.length > 0 && $checks.filter(':checked').length === $checks.length;
        $('#appPermMatrixTable .perm-col-all[data-action="' + action + '"]').prop('checked', allOn);
    }

    function syncAllHeaders() {
        ACTIONS.forEach(syncColAll);
        $('#appPermMatrixTable tbody tr').each(function () {
            syncRowAll($(this));
        });
    }

    $(function () {
        if (!$('#appPermMatrixTable').length) {
            return;
        }

        syncAllHeaders();

        $('#appPermMatrixTable').on('change', '.perm-check', function () {
            syncAllHeaders();
        });

        $('#appPermMatrixTable').on('change', '.perm-row-all', function () {
            var on = this.checked;
            $(this).closest('tr').find('.perm-check').prop('checked', on);
            syncAllHeaders();
        });

        $('#appPermMatrixTable').on('change', '.perm-col-all', function () {
            var action = $(this).data('action');
            var on = this.checked;
            $('#appPermMatrixTable .perm-check[data-action="' + action + '"]').prop('checked', on);
            syncAllHeaders();
        });

        $('#appPermSelectAll').on('click', function () {
            $('#appPermMatrixTable .perm-check').prop('checked', true);
            syncAllHeaders();
        });

        $('#appPermClearAll').on('click', function () {
            $('#appPermMatrixTable .perm-check, #appPermMatrixTable .perm-row-all, #appPermMatrixTable .perm-col-all')
                .prop('checked', false);
        });
    });
})(jQuery);

