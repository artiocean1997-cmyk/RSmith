<?php
/**
 * Masters PHP Core — List (client-side DataTable + filters)
 */
require_once __DIR__ . '/bootstrap.php';

$pageTitle = $master['title'];
$extraCss = [
    'https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css',
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css',
];
$useSidebar = true;
$sidebarMode = 'masters';
$sidebarActive = $master['key'];

require_once __DIR__ . '/../../includes/header.php';

$toastMsg = '';
if (isset($_GET['msg'])) {
    $map = [
        'added'    => $master['singular'] . ' added successfully.',
        'updated'  => $master['singular'] . ' updated successfully.',
        'deleted'  => $master['singular'] . ' deleted successfully.',
        'restored' => $master['singular'] . ' restored successfully.',
    ];
    $toastMsg = $map[$_GET['msg']] ?? '';
}

$colKeys = ['sr'];
foreach ($master['list_columns'] as $col) {
    $colKeys[] = $col['key'];
}
$colKeys[] = 'status';
$showProductVideoView = (($master['key'] ?? '') === 'products');
if ($showProductVideoView) {
    $colKeys[] = '_video_view';
}
$colKeys[] = 'action';
$actionColIndex = count($colKeys) - 1;

$filters = $master['filters'] ?? [];

// Search first, then other filters; Status last (before Apply)
$searchFilters = [];
$otherFilters = [];
foreach ($filters as $f) {
    if (($f['name'] ?? '') === 'q') {
        $searchFilters[] = $f;
    } else {
        $otherFilters[] = $f;
    }
}
$filters = array_merge($searchFilters, $otherFilters);

if (!empty($canMasterDelete)) {
    $filters[] = [
        'name'    => 'record_status',
        'label'   => 'Status',
        'type'    => 'select',
        'options' => [
            'all'      => 'All',
            'active'   => 'Active',
            'inactive' => 'Inactive',
        ],
        'default' => 'active',
    ];
}

// Product cascade only (location filters load via AJAX)
$filterCascade = [
    'product_subcategories' => [],
    'products' => [],
];
foreach (getActiveMasterRows('product_subcategories', 'name ASC') as $r) {
    $filterCascade['product_subcategories'][] = [
        'id' => (int) $r['id'],
        'name' => (string) $r['name'],
        'product_category_id' => (int) ($r['product_category_id'] ?? 0),
    ];
}
foreach (getActiveMasterRows('products', 'name ASC') as $r) {
    $filterCascade['products'][] = [
        'id' => (int) $r['id'],
        'name' => (string) $r['name'],
        'product_category_id' => (int) ($r['product_category_id'] ?? 0),
    ];
}
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo htmlspecialchars($masterBackUrl); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> <?php echo htmlspecialchars($masterBackLabel); ?>
        </a>
        <div class="toolbar-actions crm-list-tools">
            <button type="button" class="crm-tool-btn" id="masterFilterToggle" title="Filters" aria-expanded="false" aria-controls="masterFilterCard">
                <i class="fa-solid fa-filter"></i>
            </button>
            <div class="crm-tool-dropdown" id="masterSettingsMenu">
                <button type="button" class="crm-tool-btn" id="masterSettingsBtn" title="Settings" aria-expanded="false" aria-haspopup="true">
                    <i class="fa-solid fa-gear"></i>
                </button>
                <div class="crm-tool-menu" role="menu" hidden>
                    <button type="button" class="crm-tool-menu-item" id="masterExportExcel" role="menuitem">
                        <i class="fa-solid fa-file-excel"></i> Export Excel
                    </button>
                    <button type="button" class="crm-tool-menu-item" id="masterPrintBtn" role="menuitem">
                        <i class="fa-solid fa-print"></i> Print
                    </button>
                </div>
            </div>
            <?php if (!empty($canMasterAdd)): ?>
            <a href="<?php echo htmlspecialchars($masterAddUrl); ?>" class="btn-primary">
                <i class="fa-solid fa-plus"></i> Add <?php echo htmlspecialchars($master['singular']); ?>
            </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon">
                <i class="fa-solid <?php echo htmlspecialchars($master['icon']); ?>"></i>
            </div>
            <div>
                <h1><?php echo htmlspecialchars($master['title']); ?></h1>
            </div>
        </div>
    </div>

    <?php if (!empty($filters)): ?>
    <div class="data-card data-card-pad crm-filter-card" id="masterFilterCard" hidden>
        <form id="masterFilterForm" class="crm-filter-bar" autocomplete="off">
            <div class="crm-row">
                <?php foreach ($filters as $f): ?>
                    <?php
                    $fname = $f['name'];
                    $flabel = $f['label'] ?? $fname;
                    $ftype = $f['type'] ?? 'text';
                    ?>
                    <div class="col-md-3">
                        <div class="form-group crm-filter-item">
                            <label for="flt_<?php echo htmlspecialchars($fname); ?>"><?php echo htmlspecialchars($flabel); ?></label>
                            <?php if ($ftype === 'select'): ?>
                                <?php
                                $opts = !empty($f['options']) && is_array($f['options'])
                                    ? $f['options']
                                    : (!empty($f['options_from']) ? getMasterSelectOptions($f['options_from']) : []);
                                $parent = $f['parent'] ?? '';
                                $parentKey = $f['parent_key'] ?? '';
                                $defaultVal = (string) ($f['default'] ?? '');
                                $isStatusFlt = ($fname === 'record_status');
                                ?>
                                <select id="flt_<?php echo htmlspecialchars($fname); ?>"
                                        name="<?php echo htmlspecialchars($fname); ?>"
                                        class="form-control js-master-filter"
                                        data-filter="<?php echo htmlspecialchars($fname); ?>"
                                        <?php if ($parent): ?>data-parent="<?php echo htmlspecialchars($parent); ?>"<?php endif; ?>
                                        <?php if ($parentKey): ?>data-parent-key="<?php echo htmlspecialchars($parentKey); ?>"<?php endif; ?>>
                                    <?php if (!$isStatusFlt): ?>
                                        <option value="">All</option>
                                    <?php endif; ?>
                                    <?php if (empty($parent)): ?>
                                        <?php foreach ($opts as $oid => $olabel): ?>
                                            <option value="<?php echo htmlspecialchars((string) $oid); ?>"
                                                <?php echo ($defaultVal !== '' && (string) $oid === $defaultVal) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars((string) $olabel); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </select>
                            <?php else: ?>
                                <input type="text"
                                       id="flt_<?php echo htmlspecialchars($fname); ?>"
                                       name="<?php echo htmlspecialchars($fname); ?>"
                                       class="form-control js-master-filter"
                                       data-filter="<?php echo htmlspecialchars($fname); ?>"
                                       placeholder="<?php echo htmlspecialchars($f['placeholder'] ?? $flabel); ?>">
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                <div class="col-md-3 crm-filter-actions">
                    <button type="submit" class="btn-primary" id="masterFilterApply">
                        <i class="fa-solid fa-filter"></i> Apply
                    </button>
                    <button type="button" class="btn-secondary" id="masterFilterReset">
                        <i class="fa-solid fa-rotate-left"></i> Reset
                    </button>
                </div>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <div class="data-card data-card-pad crm-dt-shell">
        <div class="table-wrap crm-dt-wrap">
            <table id="mastersTable" class="display data-table crm-dt-table w-full<?php echo !empty($master['list_class']) ? ' ' . htmlspecialchars((string) $master['list_class']) : ''; ?>" data-row-hover-actions="1">
                <thead>
                    <tr>
                        <th>Sr.</th>
                        <?php foreach ($master['list_columns'] as $col): ?>
                            <th><?php echo htmlspecialchars($col['label']); ?></th>
                        <?php endforeach; ?>
                        <th>Status</th>
                        <?php if (!empty($showProductVideoView)): ?>
                        <th>View</th>
                        <?php endif; ?>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</main>
<script>
    window.CRM_TOAST_MSG = <?php echo json_encode($toastMsg); ?>;
    window.CRM_TOAST_MAP = {
        added: <?php echo json_encode($master['singular'] . ' added successfully.'); ?>,
        updated: <?php echo json_encode($master['singular'] . ' updated successfully.'); ?>,
        deleted: <?php echo json_encode($master['singular'] . ' deleted successfully.'); ?>,
        restored: <?php echo json_encode($master['singular'] . ' restored successfully.'); ?>
    };
    window.MASTER_TOAST_MSG = window.CRM_TOAST_MSG;
    window.MASTER_AJAX_URL  = <?php echo json_encode($masterAjaxUrl); ?>;
    window.MASTER_ACTION_COL = <?php echo (int) $actionColIndex; ?>;
    window.MASTER_LABEL = <?php echo json_encode($master['singular']); ?>;
    window.MASTER_COL_KEYS = <?php echo json_encode($colKeys); ?>;
    window.MASTER_FILTER_CASCADE = <?php echo json_encode($filterCascade); ?>;
    window.LOCATION_OPTIONS_URL = <?php echo json_encode(app_url('api/location/options.php')); ?>;
    window.MASTER_CAN_DELETE = <?php echo !empty($canMasterDelete) ? 'true' : 'false'; ?>;
    window.MASTER_KEY = <?php echo json_encode((string) ($master['key'] ?? '')); ?>;
    window.MASTER_SORTABLE = <?php echo !empty($master['sortable']) && !empty($canMasterEdit) ? 'true' : 'false'; ?>;
    window.MASTER_SORTABLE_CLIENT = <?php echo !empty($master['sortable']) && !empty($master['sortable_client']) ? 'true' : 'false'; ?>;
    window.MASTER_REORDER_URL = <?php echo json_encode(app_url('masters/ajax_reorder.php')); ?>;
    window.MASTER_STATUS_URL = <?php echo json_encode(app_url('masters/ajax_status.php?key=' . rawurlencode((string) ($master['key'] ?? '')))); ?>;
</script>
<?php
$extraJs = [
    'https://code.jquery.com/jquery-3.7.1.min.js',
    'https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js',
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
    'https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js',
    'assets/js/location_cascade.js',
    'assets/js/masters_list.js',
];
require_once __DIR__ . '/../../includes/footer.php';
