<?php
/**
 * Masters PHP Core — Add / Edit form
 */
require_once __DIR__ . '/bootstrap.php';

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$row = null;
if ($id > 0) {
    requireAccess('masters', 'edit');
    $row = getMasterRow($master['table'], $id);
    // Soft-deleted rows cannot be edited — restore first
    if (!$row || !dbIsStatusActive($row['status'] ?? 1)) {
        header('Location: ' . $masterListUrl);
        exit;
    }
} else {
    requireAccess('masters', 'add');
}

$hasCkEditor = false;
foreach ($master['fields'] as $f) {
    if (($f['type'] ?? '') === 'ckeditor') {
        $hasCkEditor = true;
        break;
    }
}

$pageTitle = ($row ? 'Edit ' : 'Add ') . $master['singular'];
$extraCss = [
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css',
];
if ($hasCkEditor) {
    $extraCss[] = 'https://cdn.jsdelivr.net/npm/ckeditor5@49.2.0/dist/browser/ckeditor5.css';
}
$useSidebar = true;
$sidebarMode = 'masters';
$sidebarActive = $master['key'];

require_once __DIR__ . '/../../includes/header.php';

if (!function_exists('masterFieldValue')) {
    function masterFieldValue($row, $field)
    {
        $name = $field['name'];
        if ($row && array_key_exists($name, $row) && $row[$name] !== null) {
            return $row[$name];
        }
        if (!$row && isset($_GET[$name]) && $_GET[$name] !== '') {
            return $_GET[$name];
        }
        return $field['default'] ?? '';
    }
}
?>
<main class="dashboard-main">
    <div class="page-toolbar">
        <a href="<?php echo htmlspecialchars($masterListUrl); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to <?php echo htmlspecialchars($master['title']); ?>
        </a>
    </div>

    <div class="form-page-card master-form-card">
        <div class="form-page-header">
            <div class="master-list-title">
                <div class="master-list-icon" style="--master-icon-bg: <?php echo htmlspecialchars($master['color']); ?>;">
                    <i class="fa-solid <?php echo htmlspecialchars($master['icon']); ?>"></i>
                </div>
                <div>
                    <h1><?php echo $row ? 'Edit' : 'Add'; ?> <?php echo htmlspecialchars($master['singular']); ?></h1>
                    <p><?php echo htmlspecialchars($master['title']); ?></p>
                </div>
            </div>
        </div>

        <form method="POST" action="<?php echo htmlspecialchars($masterSaveUrl); ?>" id="masterAjaxForm" class="employee-form master-form" autocomplete="off">
            <input type="hidden" name="id" value="<?php echo (int) $id; ?>">
            <input type="hidden" name="ajax" value="1">

            <div class="form-section">
                <h3><i class="fa-solid fa-pen-to-square"></i> Details</h3>
                <div class="form-grid form-grid-3">
                    <?php foreach ($master['fields'] as $field): ?>
                        <?php
                        $val = masterFieldValue($row, $field);
                        if (($field['type'] ?? '') === 'hidden'):
                        ?>
                            <input type="hidden"
                                   id="fld_<?php echo htmlspecialchars($field['name']); ?>"
                                   name="<?php echo htmlspecialchars($field['name']); ?>"
                                   value="<?php echo htmlspecialchars((string) $val); ?>">
                        <?php continue; endif; ?>
                        <?php
                        $span = (int) ($field['span'] ?? 1);
                        $spanClass = $span === 3 ? 'full' : ($span === 2 ? 'span-2' : '');
                        $req = !empty($field['required']) ? 'required' : '';
                        ?>
                        <div class="form-group <?php echo $spanClass; ?>">
                            <label>
                                <?php echo htmlspecialchars($field['label']); ?>
                                <?php if (!empty($field['required'])): ?><span class="req">*</span><?php endif; ?>
                            </label>

                            <?php if ($field['type'] === 'textarea'): ?>
                                <textarea name="<?php echo htmlspecialchars($field['name']); ?>"
                                          class="form-control" rows="3" <?php echo $req; ?>><?php echo htmlspecialchars((string) $val); ?></textarea>

                            <?php elseif ($field['type'] === 'ckeditor'): ?>
                                <textarea id="fld_<?php echo htmlspecialchars($field['name']); ?>"
                                          name="<?php echo htmlspecialchars($field['name']); ?>"
                                          class="form-control js-ckeditor"
                                          rows="8"
                                          data-required="<?php echo !empty($field['required']) ? '1' : '0'; ?>"
                                          placeholder="<?php echo htmlspecialchars($field['label']); ?>"><?php
                                    echo str_ireplace('</textarea>', '&lt;/textarea&gt;', (string) $val);
                                ?></textarea>

                            <?php elseif ($field['type'] === 'select'): ?>
                                <?php
                                $parent = $field['parent'] ?? '';
                                $parentKey = $field['parent_key'] ?? '';
                                $hasParent = $parent !== '';
                                // Parent-linked filters: options filled by JS. Skip heavy resolve when parent-driven.
                                $options = $hasParent ? [] : resolveMasterFieldOptions($field);
                                ?>
                                <select id="fld_<?php echo htmlspecialchars($field['name']); ?>"
                                        name="<?php echo htmlspecialchars($field['name']); ?>"
                                        class="form-control js-select2<?php echo $hasParent ? ' js-master-parent-child' : ''; ?>"
                                        <?php echo $req; ?>
                                        <?php if ($hasParent): ?>
                                            data-parent="<?php echo htmlspecialchars($parent); ?>"
                                            data-parent-key="<?php echo htmlspecialchars($parentKey ?: $parent); ?>"
                                        <?php endif; ?>>
                                    <option value="">Select <?php echo htmlspecialchars($field['label']); ?></option>
                                    <?php if (!$hasParent): ?>
                                        <?php foreach ($options as $optVal => $optLabel): ?>
                                            <option value="<?php echo htmlspecialchars((string) $optVal); ?>"
                                                <?php echo ((string) $val === (string) $optVal) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars((string) $optLabel); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </select>

                            <?php elseif ($field['type'] === 'date'): ?>
                                <input type="text"
                                       name="<?php echo htmlspecialchars($field['name']); ?>"
                                       class="form-control js-date"
                                       placeholder="DD-MM-YYYY"
                                       <?php echo $req; ?>
                                       value="<?php echo htmlspecialchars(dateInputValue($val)); ?>">

                            <?php elseif ($field['type'] === 'color'): ?>
                                <div class="color-input-row">
                                    <input type="color" class="form-control color-picker"
                                           value="<?php echo htmlspecialchars($val ?: '#e08a0a'); ?>"
                                           oninput="this.nextElementSibling.value=this.value">
                                    <input type="text" name="<?php echo htmlspecialchars($field['name']); ?>"
                                           class="form-control" <?php echo $req; ?>
                                           value="<?php echo htmlspecialchars((string) ($val ?: '#e08a0a')); ?>">
                                </div>

                            <?php elseif ($field['type'] === 'checkbox'): ?>
                                <label class="checkbox-inline checkbox-inline-mt8">
                                    <input type="hidden" name="<?php echo htmlspecialchars($field['name']); ?>" value="0">
                                    <input type="checkbox"
                                           name="<?php echo htmlspecialchars($field['name']); ?>"
                                           value="1"
                                           <?php echo ((int) $val === 1) ? 'checked' : ''; ?>>
                                    <span>Yes</span>
                                </label>

                            <?php else: ?>
                                <input type="<?php echo htmlspecialchars($field['type']); ?>"
                                       name="<?php echo htmlspecialchars($field['name']); ?>"
                                       class="form-control"
                                       <?php echo $req; ?>
                                       <?php if (!empty($field['step'])): ?>step="<?php echo htmlspecialchars($field['step']); ?>"<?php endif; ?>
                                       value="<?php echo htmlspecialchars((string) $val); ?>">
                            <?php endif; ?>

                            <?php if (!empty($field['help'])): ?>
                                <small class="form-help"><?php echo htmlspecialchars($field['help']); ?></small>
                            <?php elseif ($field['type'] === 'date'): ?>
                                <small class="form-help">Format: DD-MM-YYYY</small>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php if ($master['key'] === 'products'):
                $productVariants = [];
                if ($id > 0) {
                    $connProdVar = getDBConnection();
                    $pvRes = $connProdVar->query(
                        "SELECT id, name, code, price, sort_order
                         FROM master_product_variants
                         WHERE product_id = " . (int) $id . " AND status = 'active'
                         ORDER BY sort_order ASC, id ASC"
                    );
                    if ($pvRes) {
                        $productVariants = $pvRes->fetch_all(MYSQLI_ASSOC);
                    }
                }
            ?>
            <div class="form-section mt-20">
                <div class="section-head-flex">
                    <h3 class="m-0"><i class="fa-solid fa-cubes"></i> Product Variants</h3>
                    <button type="button" class="btn-secondary btn-sm" id="prodAddVariantBtn">
                        <i class="fa-solid fa-plus"></i> Add Variant
                    </button>
                </div>
                <div class="table-wrap">
                    <table class="data-table prod-variants-grid" id="prodVariantsGrid">
                        <thead>
                            <tr>
                                <th class="th-min-200">Variant Name</th>
                                <th class="th-min-140">Code</th>
                                <th class="th-w-150">Price (₹)</th>
                                <th class="th-w-100">Sort</th>
                                <th class="th-w-68-center">Action</th>
                            </tr>
                        </thead>
                        <tbody id="prodVariantsBody">
                            <tr id="prodVariantsEmptyRow" <?php echo !empty($productVariants) ? 'hidden' : ''; ?>>
                                <tdcolspan="5" class="quo-empty-row-sm">
                                    No variants added yet. Click <strong>Add Variant</strong> to add one.
                                </td>
                            </tr>
                            <?php foreach ($productVariants as $pv): ?>
                            <tr class="prod-var-row">
                                <td>
                                    <input type="hidden" name="variant_id[]" value="<?php echo (int) $pv['id']; ?>">
                                    <input type="text" name="variant_name[]" class="form-control" maxlength="150"
                                           placeholder="e.g. 100 MM, 500ml"
                                           value="<?php echo htmlspecialchars((string) ($pv['name'] ?? '')); ?>">
                                </td>
                                <td>
                                    <input type="text" name="variant_code[]" class="form-control" maxlength="40"
                                           placeholder="e.g. VAR-001"
                                           value="<?php echo htmlspecialchars((string) ($pv['code'] ?? '')); ?>">
                                </td>
                                <td>
                                    <input type="number" name="variant_price[]" class="form-control" min="0" step="0.01"
                                           value="<?php echo htmlspecialchars(number_format((float) ($pv['price'] ?? 0), 2, '.', '')); ?>">
                                </td>
                                <td>
                                    <input type="number" name="variant_sort[]" class="form-control" step="1"
                                           value="<?php echo (int) ($pv['sort_order'] ?? 0); ?>">
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn-sm btn-danger prod-var-remove" title="Remove">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>

            <div class="sticky-actions form-actions">
                <button type="submit" class="btn-primary" id="masterAjaxSubmit">
                    <i class="fa-solid fa-floppy-disk"></i>
                    <?php echo $row ? 'Update' : 'Save'; ?>
                </button>
                <a href="<?php echo htmlspecialchars($masterListUrl); ?>" class="btn-secondary">Cancel</a>
            </div>
        </form>
    </div>
</main>
<?php
$formCascade = ['product_subcategories' => []];
foreach (getActiveMasterRows('product_subcategories', 'name ASC') as $r) {
    $formCascade['product_subcategories'][] = [
        'id' => (int) $r['id'],
        'name' => (string) $r['name'],
        'product_category_id' => (int) ($r['product_category_id'] ?? 0),
    ];
}
$formSelected = [];
foreach ($master['fields'] as $field) {
    if (($field['type'] ?? '') === 'select') {
        $fname = $field['name'];
        $formSelected[$fname] = (int) masterFieldValue($row, $field);
    }
}
$productTaxRates = [];
if ($master['key'] === 'products') {
    foreach (getActiveMasterRows('product_tax', 'sort_order ASC, id ASC') as $pt) {
        $productTaxRates[(string) (int) $pt['id']] = (float) ($pt['rate'] ?? 0);
    }
}
?>
<script>
window.MASTER_FORM_CASCADE = <?php echo json_encode($formCascade); ?>;
window.MASTER_FORM_SELECTED = <?php echo json_encode($formSelected); ?>;
window.PRODUCT_TAX_RATES = <?php echo json_encode($productTaxRates); ?>;
document.addEventListener('DOMContentLoaded', function () {
    var taxSel = document.getElementById('fld_product_tax_id');
    var gstInp = document.getElementById('fld_gst_rate');
    if (!taxSel || !gstInp) return;
    function syncGstRate() {
        var tid = String(taxSel.value || '');
        var rates = window.PRODUCT_TAX_RATES || {};
        gstInp.value = Object.prototype.hasOwnProperty.call(rates, tid) ? String(rates[tid]) : '0';
    }
    if (window.jQuery) {
        jQuery(taxSel).on('change', syncGstRate);
    } else {
        taxSel.addEventListener('change', syncGstRate);
    }
    syncGstRate();
});
</script>
<?php if ($master['key'] === 'products'): ?>
<template id="prodVariantRowTpl">
    <tr class="prod-var-row">
        <td>
            <input type="hidden" name="variant_id[]" value="0">
            <input type="text" name="variant_name[]" class="form-control" maxlength="150" placeholder="e.g. 100 MM, 500ml" value="">
        </td>
        <td>
            <input type="text" name="variant_code[]" class="form-control" maxlength="40" placeholder="e.g. VAR-001" value="">
        </td>
        <td>
            <input type="number" name="variant_price[]" class="form-control" min="0" step="0.01" value="0.00">
        </td>
        <td>
            <input type="number" name="variant_sort[]" class="form-control" step="1" value="1">
        </td>
        <td class="text-center">
            <button type="button" class="btn-sm btn-danger prod-var-remove" title="Remove">
                <i class="fa-solid fa-trash"></i>
            </button>
        </td>
    </tr>
</template>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var addBtn = document.getElementById('prodAddVariantBtn');
    var body = document.getElementById('prodVariantsBody');
    var tpl = document.getElementById('prodVariantRowTpl');
    var emptyRow = document.getElementById('prodVariantsEmptyRow');
    if (!body || !tpl) return;

    function syncEmpty() {
        if (!emptyRow) return;
        emptyRow.hidden = body.querySelectorAll('.prod-var-row').length > 0;
    }

    if (addBtn) {
        addBtn.addEventListener('click', function () {
            var count = body.querySelectorAll('.prod-var-row').length + 1;
            body.insertAdjacentHTML('beforeend', tpl.innerHTML);
            var rows = body.querySelectorAll('.prod-var-row');
            var last = rows[rows.length - 1];
            if (last) {
                var sortInp = last.querySelector('input[name="variant_sort[]"]');
                if (sortInp) sortInp.value = String(count);
                var nameInp = last.querySelector('input[name="variant_name[]"]');
                if (nameInp) nameInp.focus();
            }
            syncEmpty();
        });
    }

    body.addEventListener('click', function (e) {
        var btn = e.target.closest('.prod-var-remove');
        if (!btn) return;
        var row = btn.closest('.prod-var-row');
        if (row) {
            row.remove();
            syncEmpty();
        }
    });
});
</script>
<?php endif; ?>
<?php
$extraJs = [
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
];
if ($hasCkEditor) {
    $extraJs[] = 'https://cdn.jsdelivr.net/npm/ckeditor5@49.2.0/dist/browser/ckeditor5.umd.js';
}
$extraJs[] = 'assets/js/masters_form.js';
?>
<?php
require_once __DIR__ . '/../../includes/footer.php';
