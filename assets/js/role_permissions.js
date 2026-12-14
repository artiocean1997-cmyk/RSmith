/**
 * Role permissions matrix — column / row / module-group select-all helpers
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

    function groupModuleRows(groupKey) {
        return $('#permMatrixTable tbody tr.perm-module-row[data-group="' + groupKey + '"]');
    }

    function syncGroupAll(groupKey) {
        var $rows = groupModuleRows(groupKey);
        var $checks = $rows.find('.perm-check');
        var allOn = $checks.length > 0 && $checks.filter(':checked').length === $checks.length;
        $('#permMatrixTable .perm-group-row[data-group="' + groupKey + '"] .perm-group-all')
            .prop('checked', allOn);
    }

    function syncAllGroups() {
        $('#permMatrixTable tbody tr.perm-group-row').each(function () {
            var groupKey = $(this).attr('data-group') || '';
            if (groupKey) {
                syncGroupAll(groupKey);
            }
        });
    }

    function syncAllHeaders() {
        ['view', 'add', 'edit', 'delete', 'personal_data', 'all_data'].forEach(syncColAll);
        $('#permMatrixTable tbody tr.perm-module-row').each(function () {
            syncRowAll($(this));
        });
        syncAllGroups();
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

        // Main menu (group) select-all → all submenu permissions in that group
        $('#permMatrixTable').on('change', '.perm-group-all', function () {
            var groupKey = $(this).attr('data-group')
                || $(this).closest('tr.perm-group-row').attr('data-group')
                || '';
            var on = this.checked;
            if (!groupKey) {
                return;
            }
            groupModuleRows(groupKey).find('.perm-check, .perm-row-all').prop('checked', on);
            syncAllHeaders();
        });

        $('#permSelectAll').on('click', function () {
            $('#permMatrixTable .perm-check').prop('checked', true);
            syncAllHeaders();
        });

        $('#permClearAll').on('click', function () {
            $('#permMatrixTable .perm-check, #permMatrixTable .perm-row-all, #permMatrixTable .perm-col-all, #permMatrixTable .perm-group-all')
                .prop('checked', false);
        });
    });
})(jQuery);
