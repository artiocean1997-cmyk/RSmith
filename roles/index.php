<?php
/**
 * Custom Roles — list (Admin only)
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dbsync.php';
require_once __DIR__ . '/../includes/permission_helper.php';

requireAdmin();
ensureRoleTables();

$recordStatus = apiNormalizeRecordStatusFilter($_GET['record_status'] ?? 'active');
$rows = fetchRoles(false, $recordStatus);

$pageTitle = 'Roles & Access';
$useSidebar = true;
$sidebarMode = 'workspace';
$sidebarActive = 'roles';
$extraCss = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];

require_once __DIR__ . '/../includes/header.php';

$toast = '';
$toastType = 'success';
if (isset($_GET['msg'])) {
    $map = [
        'added' => 'Role created.',
        'updated' => 'Role updated.',
        'deleted' => 'Role soft-deleted.',
        'restored' => 'Role restored.',
        'perms' => 'Permissions saved.',
        'assigned' => 'Role assigned with employee login.',
        'error' => (string) ($_GET['err'] ?? 'Something went wrong.'),
    ];
    $toast = $map[$_GET['msg']] ?? '';
    if ($_GET['msg'] === 'error') {
        $toastType = 'error';
    }
}
?>

<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
        </a>
        <div class="toolbar-actions crm-list-tools flex-wrap-gap-8">
            <button type="button" class="crm-tool-btn" id="roleFilterToggle" title="Filters" aria-expanded="false" aria-controls="roleFilterCard">
                <i class="fa-solid fa-filter"></i>
            </button>
            <div class="crm-tool-dropdown" id="roleSettingsMenu">
                <button type="button" class="crm-tool-btn" id="roleSettingsBtn" title="Settings" aria-expanded="false" aria-haspopup="true">
                    <i class="fa-solid fa-gear"></i>
                </button>
                <div class="crm-tool-menu" role="menu" hidden>
                    <button type="button" class="crm-tool-menu-item" id="roleExportExcel" role="menuitem">
                        <i class="fa-solid fa-file-excel"></i> Export Excel
                    </button>
                    <button type="button" class="crm-tool-menu-item" id="rolePrintBtn" role="menuitem">
                        <i class="fa-solid fa-print"></i> Print
                    </button>
                </div>
            </div>
            <a href="<?php echo app_url('users/index.php'); ?>" class="btn-secondary">
                <i class="fa-solid fa-user-gear"></i> Users
            </a>
            <a href="<?php echo app_url('roles/edit.php'); ?>" class="btn-primary">
                <i class="fa-solid fa-plus"></i> Add Role
            </a>
        </div>
    </div>

    <div class="form-page-card">
        <div class="form-page-header">
            <div class="master-list-title">
                <div class="master-list-icon master-list-icon--roles">
                    <i class="fa-solid fa-user-shield"></i>
                </div>
                <div>
                    <h1>Roles &amp; Access</h1>
                    <p>Custom roles and permission matrix for Ocean CRM</p>
                </div>
            </div>
        </div>

        <div class="data-card data-card-pad crm-filter-card" id="roleFilterCard" hidden>
            <form method="get" action="<?php echo htmlspecialchars(app_url('roles/index.php')); ?>" id="roleFilterForm" class="crm-filter-bar" autocomplete="off">
                <div class="crm-row">
                    <div class="col-md-3">
                        <div class="form-group crm-filter-item">
                            <label for="flt_record_status">Status</label>
                            <select id="flt_record_status" name="record_status" class="form-control">
                                <option value="all" <?php echo $recordStatus === 'all' ? 'selected' : ''; ?>>All</option>
                                <option value="active" <?php echo $recordStatus === 'active' ? 'selected' : ''; ?>>Active</option>
                                <option value="inactive" <?php echo $recordStatus === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-3 crm-filter-actions">
                        <button type="submit" class="btn-primary"><i class="fa-solid fa-filter"></i> Apply</button>
                        <a href="<?php echo htmlspecialchars(app_url('roles/index.php')); ?>" class="btn-secondary" id="roleFilterReset">
                            <i class="fa-solid fa-rotate-left"></i> Reset
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Sr</th>
                        <th>Role</th>
                        <th>Code</th>
                        <th>Users</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="6" class="text-muted empty-cell-pad">
                            No roles found for this filter.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $i => $r): ?>
                        <tr>
                            <td><?php echo $i + 1; ?></td>
                            <td>
                                <strong><?php echo htmlspecialchars($r['name']); ?></strong>
                                <?php if (!empty($r['description'])): ?>
                                    <div class="text-muted text-xs"><?php echo htmlspecialchars($r['description']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($r['code'] ?? '—'); ?></td>
                            <td><?php echo (int) ($r['user_count'] ?? 0); ?></td>
                            <td>
                                <?php if (dbIsStatusActive($r['status'] ?? 0)): ?>
                                    <span class="badge badge-success">Active</span>
                                <?php else: ?>
                                    <span class="badge badge-muted">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td class="crm-col-action text-center">
                                <?php
                                if (!function_exists('crmActionMenuHtml')) {
                                    require_once __DIR__ . '/../includes/list_filter_ui.php';
                                }
                                $roleLabel = htmlspecialchars((string) ($r['name'] ?? 'role'), ENT_QUOTES);
                                $roleMenu = '';
                                if (dbIsStatusActive($r['status'] ?? 0)) {
                                    $roleMenu .= crmActionItemLink(
                                        app_url('roles/permissions.php?role_id=' . (int) $r['id']),
                                        'fa-key',
                                        'Permissions'
                                    );
                                    $roleMenu .= crmActionItemLink(
                                        app_url('roles/edit.php?id=' . (int) $r['id']),
                                        'fa-pen',
                                        'Edit'
                                    );
                                    $roleMenu .= crmActionItemLink(
                                        app_url('roles/delete.php?id=' . (int) $r['id']),
                                        'fa-trash',
                                        'Delete',
                                        'is-danger btn-delete',
                                        'data-name="' . $roleLabel . '"'
                                    );
                                } else {
                                    $roleMenu .= crmActionItemLink(
                                        app_url('roles/restore.php?id=' . (int) $r['id']),
                                        'fa-rotate-left',
                                        'Restore',
                                        'btn-restore',
                                        'data-name="' . $roleLabel . '"'
                                    );
                                }
                                echo crmActionMenuHtml($roleMenu);
                                ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>

<script>
window.CRM_TOAST_MSG = <?php echo json_encode($toast); ?>;
window.CRM_TOAST_TYPE = <?php echo json_encode($toastType); ?>;
window.CRM_TOAST_MAP = {
    added: 'Role created.',
    updated: 'Role updated.',
    deleted: 'Role deleted.',
    restored: 'Role restored.',
    perms: 'Permissions saved successfully.',
    error: 'Something went wrong.'
};
(function () {
    var $ = window.jQuery;
    if (!$) return;

    // Filter toggle
    function setFilterVisible(show) {
        var card = document.getElementById('roleFilterCard');
        var btn = document.getElementById('roleFilterToggle');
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
    var hasActiveFilter = <?php echo json_encode($recordStatus !== 'active'); ?>;
    setFilterVisible(hasActiveFilter);
    $('#roleFilterToggle').on('click', function () {
        var card = document.getElementById('roleFilterCard');
        setFilterVisible(!(card && !card.hasAttribute('hidden')));
    });

    function closeSettingsMenu() {
        var w = document.getElementById('roleSettingsMenu');
        if (!w) return;
        var m = w.querySelector('.crm-tool-menu');
        var b = document.getElementById('roleSettingsBtn');
        if (m) m.setAttribute('hidden', 'hidden');
        if (b) b.setAttribute('aria-expanded', 'false');
        w.classList.remove('is-open');
    }
    function toggleSettingsMenu() {
        var w = document.getElementById('roleSettingsMenu');
        if (!w) return;
        var m = w.querySelector('.crm-tool-menu');
        var b = document.getElementById('roleSettingsBtn');
        if (!m || !b) return;
        if (!m.hasAttribute('hidden')) { closeSettingsMenu(); }
        else { m.removeAttribute('hidden'); b.setAttribute('aria-expanded', 'true'); w.classList.add('is-open'); }
    }
    function exportRoleExcel() {
        closeSettingsMenu();
        var headers = ['Sr', 'Role', 'Code', 'Users', 'Status'];
        var rows = [];
        $('table.data-table tbody tr').each(function () {
            var cells = $(this).find('td');
            if (cells.length < 5) return;
            var line = [];
            for (var c = 0; c < 5; c++) { line.push($.trim($(cells[c]).text())); }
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
        var dt = new Date();
        a.href = URL.createObjectURL(blob);
        a.download = 'roles-export-' + dt.getFullYear() + String(dt.getMonth() + 1).padStart(2, '0') + String(dt.getDate()).padStart(2, '0') + '.csv';
        document.body.appendChild(a); a.click();
        setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 0);
        if (window.toastr) toastr.success('Excel export downloaded.');
    }
    function printRoleList() {
        closeSettingsMenu();
        var headers = ['Sr', 'Role', 'Code', 'Users', 'Status'];
        var bodyRows = [];
        $('table.data-table tbody tr').each(function () {
            var cells = $(this).find('td');
            if (cells.length < 5) return;
            var tds = '';
            for (var c = 0; c < 5; c++) { tds += '<td>' + $('<div/>').text($.trim($(cells[c]).text())).html() + '</td>'; }
            bodyRows.push('<tr>' + tds + '</tr>');
        });
        var win = window.open('', '_blank');
        if (!win) { if (window.toastr) toastr.error('Please allow pop-ups to print.'); return; }
        win.document.write(
            '<!DOCTYPE html><html><head><title>Roles & Access</title>' +
            '
</head><body>' +
            '<h1>Roles & Access</h1><table><thead><tr>' +
            headers.map(function (h) { return '<th>' + h + '</th>'; }).join('') +
            '</tr></thead><tbody>' + bodyRows.join('') + '</tbody></table></body></html>'
        );
        win.document.close(); win.focus();
        setTimeout(function () { win.print(); }, 250);
    }
    $(function () {
        $('#roleSettingsBtn').on('click', function (e) { e.preventDefault(); e.stopPropagation(); toggleSettingsMenu(); });
        $('#roleExportExcel').on('click', function (e) { e.preventDefault(); exportRoleExcel(); });
        $('#rolePrintBtn').on('click', function (e) { e.preventDefault(); printRoleList(); });
        $(document).on('click', function (e) {
            var w = document.getElementById('roleSettingsMenu');
            if (w && !w.contains(e.target)) closeSettingsMenu();
        });
    });
})();
</script>
<?php
require_once __DIR__ . '/../includes/footer.php'; ?>
