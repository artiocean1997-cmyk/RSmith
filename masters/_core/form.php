<?php
/**
 * Masters PHP Core — Add / Edit form
 */
require_once __DIR__ . '/bootstrap.php';

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$row = null;
if ($id > 0) {
    requireAccessMenu($masterKey, 'edit');
    $row = getMasterRow($master['table'], $id);
    // Soft-deleted rows cannot be edited — restore first
    if (!$row || !dbIsStatusActive($row['status'] ?? 1)) {
        header('Location: ' . $masterListUrl);
        exit;
    }
} else {
    requireAccessMenu($masterKey, 'add');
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
        <h1 class="page-form-title"><?php echo htmlspecialchars($pageTitle); ?></h1>
        <a href="<?php echo htmlspecialchars($masterListUrl); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back
        </a>
    </div>

    <div class="form-page-card master-form-card">
        <div class="form-page-header">
            <div class="master-list-title">
                <div class="master-list-icon">
                    <i class="fa-solid <?php echo htmlspecialchars($master['icon']); ?>"></i>
                </div>
                <div>
                    <h1><?php echo $row ? 'Edit' : 'Add'; ?> <?php echo htmlspecialchars($master['singular']); ?></h1>
                    <p><?php echo htmlspecialchars($master['title']); ?></p>
                </div>
            </div>
        </div>

        <form method="POST" action="<?php echo htmlspecialchars($masterSaveUrl); ?>" id="masterAjaxForm" class="employee-form master-form" autocomplete="off" enctype="multipart/form-data">
            <input type="hidden" name="id" value="<?php echo (int) $id; ?>">
            <input type="hidden" name="ajax" value="1">

            <div class="form-section">
                <h3><i class="fa-solid fa-pen-to-square"></i> Details</h3>
                <div class="form-grid <?php
                    $mk = (string) ($master['key'] ?? '');
                    if ($mk === 'expense_subcategories') {
                        echo 'form-grid-3 exp-sub-form-grid';
                    } elseif ($mk === 'areas') {
                        echo 'form-grid-4 areas-form-grid';
                    } else {
                        echo 'form-grid-3';
                    }
                ?>">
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
                        $showWhen = !empty($field['show_when']) && is_array($field['show_when']) ? $field['show_when'] : [];
                        $showWhenAttr = '';
                        if ($showWhen !== []) {
                            $showWhenAttr = ' data-show-when="' . htmlspecialchars(json_encode($showWhen), ENT_QUOTES) . '"';
                        }
                        $requiredWhen = !empty($field['required_when']) && is_array($field['required_when']) ? $field['required_when'] : [];
                        $requiredWhenAttr = '';
                        if ($requiredWhen !== []) {
                            $requiredWhenAttr = ' data-required-when="' . htmlspecialchars(json_encode($requiredWhen), ENT_QUOTES) . '"';
                        }
                        ?>
                        <div class="form-group <?php echo $spanClass; ?><?php echo ($field['type'] ?? '') === 'multiselect' ? ' crm-multi-select-wrap' : ''; ?>"<?php echo $showWhenAttr . $requiredWhenAttr; ?>>
                            <?php if (empty($field['hide_label'])): ?>
                            <label>
                                <?php echo htmlspecialchars($field['label']); ?>
                                <?php if (!empty($field['required']) || $requiredWhen !== []): ?><span class="req">*</span><?php endif; ?>
                            </label>
                            <?php endif; ?>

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
                                $ajaxCascade = !empty($field['ajax_cascade']);
                                // Parent-linked / AJAX cascade: options filled by JS.
                                $options = ($hasParent || $ajaxCascade) ? [] : resolveMasterFieldOptions($field);
                                $selClass = 'form-control js-select2';
                                if ($hasParent && !$ajaxCascade) {
                                    $selClass .= ' js-master-parent-child';
                                }
                                if ($ajaxCascade || (($master['key'] ?? '') === 'areas' && in_array($field['name'], ['country_id', 'state_id', 'city_id'], true))) {
                                    $selClass .= ' js-master-loc-cascade';
                                }
                                ?>
                                <select id="fld_<?php echo htmlspecialchars($field['name']); ?>"
                                        name="<?php echo htmlspecialchars($field['name']); ?>"
                                        class="<?php echo htmlspecialchars($selClass); ?>"
                                        <?php echo $req; ?>
                                        <?php if ($hasParent): ?>
                                            data-parent="<?php echo htmlspecialchars($parent); ?>"
                                            data-parent-key="<?php echo htmlspecialchars($parentKey ?: $parent); ?>"
                                            data-cascade="<?php echo htmlspecialchars((string) ($field['options_from'] ?? $field['name'])); ?>"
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

                            <?php elseif ($field['type'] === 'multiselect'): ?>
                                <?php
                                $options = resolveMasterFieldOptions($field);
                                $selectedIds = [];
                                if (($field['name'] ?? '') === 'employee_ids' && ($master['key'] ?? '') === 'expense_subcategories') {
                                    $selectedIds = $id > 0 ? getExpenseSubcategoryEmployeeIds($id) : [];
                                } elseif (is_array($val)) {
                                    $selectedIds = array_map('intval', $val);
                                }
                                $selectedMap = array_fill_keys($selectedIds, true);
                                ?>
                                <select id="fld_<?php echo htmlspecialchars($field['name']); ?>"
                                        name="<?php echo htmlspecialchars($field['name']); ?>[]"
                                        class="form-control js-select2"
                                        multiple
                                        data-placeholder="<?php echo htmlspecialchars((string) ($field['placeholder'] ?? ('Select ' . $field['label']))); ?>">
                                    <?php foreach ($options as $optVal => $optLabel): ?>
                                        <option value="<?php echo htmlspecialchars((string) $optVal); ?>"
                                            <?php echo !empty($selectedMap[(int) $optVal]) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars((string) $optLabel); ?>
                                        </option>
                                    <?php endforeach; ?>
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
                                           value="<?php echo htmlspecialchars($val ?: '#ea5e20'); ?>"
                                           oninput="this.nextElementSibling.value=this.value">
                                    <input type="text" name="<?php echo htmlspecialchars($field['name']); ?>"
                                           class="form-control" <?php echo $req; ?>
                                           value="<?php echo htmlspecialchars((string) ($val ?: '#ea5e20')); ?>">
                                </div>

                            <?php elseif ($field['type'] === 'checkbox'): ?>
                                <label class="checkbox-inline checkbox-inline-mt8">
                                    <input type="hidden" name="<?php echo htmlspecialchars($field['name']); ?>" value="0">
                                    <input type="checkbox"
                                           name="<?php echo htmlspecialchars($field['name']); ?>"
                                           value="1"
                                           <?php echo ((int) $val === 1) ? 'checked' : ''; ?>>
                                    <span><?php echo htmlspecialchars((string) ($field['checkbox_label'] ?? 'Yes')); ?></span>
                                </label>

                            <?php elseif ($field['type'] === 'file'): ?>
                                <?php
                                $existingFile = ltrim(trim((string) $val), '/');
                                $accept = (string) ($field['accept'] ?? '');
                                $existingExt = strtolower(pathinfo($existingFile, PATHINFO_EXTENSION));
                                $isExistingImage = $existingFile !== '' && in_array($existingExt, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
                                $previewId = 'file_preview_' . preg_replace('/[^a-zA-Z0-9_]/', '_', (string) $field['name']);
                                ?>
                                <input type="hidden" name="<?php echo htmlspecialchars($field['name']); ?>_existing"
                                       value="<?php echo htmlspecialchars($existingFile); ?>">
                                <input type="file"
                                       id="fld_<?php echo htmlspecialchars($field['name']); ?>"
                                       name="<?php echo htmlspecialchars($field['name']); ?>"
                                       class="form-control js-master-file-preview"
                                       data-preview="#<?php echo htmlspecialchars($previewId); ?>"
                                       <?php echo $req; ?>
                                       <?php if ($accept !== ''): ?>accept="<?php echo htmlspecialchars($accept); ?>"<?php endif; ?>>
                                <div class="master-file-preview<?php echo $existingFile === '' ? ' is-empty' : ''; ?>"
                                     id="<?php echo htmlspecialchars($previewId); ?>"
                                     data-existing-src="<?php echo $isExistingImage ? htmlspecialchars(app_url($existingFile)) : ''; ?>"
                                     data-existing-name="<?php echo htmlspecialchars($existingFile !== '' ? basename($existingFile) : ''); ?>"
                                     data-existing-url="<?php echo $existingFile !== '' ? htmlspecialchars(app_url($existingFile)) : ''; ?>"
                                     data-existing-is-image="<?php echo $isExistingImage ? '1' : '0'; ?>">
                                    <?php if ($isExistingImage): ?>
                                        <a href="<?php echo htmlspecialchars(app_url($existingFile)); ?>" target="_blank" rel="noopener" class="master-file-preview-link">
                                            <img src="<?php echo htmlspecialchars(app_url($existingFile)); ?>"
                                                 alt="Current attachment"
                                                 class="master-file-preview-img">
                                        </a>
                                        <small class="form-help master-file-preview-name">
                                            Current: <?php echo htmlspecialchars(basename($existingFile)); ?>
                                        </small>
                                    <?php elseif ($existingFile !== ''): ?>
                                        <small class="form-help master-file-preview-name">
                                            Current:
                                            <a href="<?php echo htmlspecialchars(app_url($existingFile)); ?>" target="_blank" rel="noopener">
                                                <?php echo htmlspecialchars(basename($existingFile)); ?>
                                            </a>
                                        </small>
                                    <?php endif; ?>
                                </div>

                            <?php else: ?>
                                <input type="<?php echo htmlspecialchars($field['type']); ?>"
                                       id="fld_<?php echo htmlspecialchars($field['name']); ?>"
                                       name="<?php echo htmlspecialchars($field['name']); ?>"
                                       class="form-control<?php echo (($field['validate'] ?? '') === 'url') ? ' js-master-url' : ''; ?>"
                                       <?php echo $req; ?>
                                       <?php if (($field['validate'] ?? '') === 'url'): ?>data-validate="url" data-url-label="<?php echo htmlspecialchars((string) ($field['label'] ?? 'URL')); ?>"<?php endif; ?>
                                       <?php if (!empty($field['placeholder'])): ?>placeholder="<?php echo htmlspecialchars($field['placeholder']); ?>"<?php endif; ?>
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
                    $pvCols = dbTableColumns($connProdVar, 'master_product_variants');
                    $sel = 'id, name, code, price, sort_order';
                    foreach (['variant_id', 'description', 'weight', 'min_stock_qty', 'max_stock_qty', 'including_gst'] as $extraCol) {
                        if (in_array($extraCol, $pvCols, true)) {
                            $sel .= ', `' . $extraCol . '`';
                        }
                    }
                    $pvRes = $connProdVar->query(
                        "SELECT {$sel}
                         FROM master_product_variants
                         WHERE product_id = " . (int) $id . " AND status = 'active'
                         ORDER BY sort_order ASC, id ASC"
                    );
                    if ($pvRes) {
                        $productVariants = $pvRes->fetch_all(MYSQLI_ASSOC);
                    }
                }
                if ($productVariants === []) {
                    $productVariants[] = [
                        'id' => 0,
                        'variant_id' => 0,
                        'name' => 'Without Variant',
                        'code' => '',
                        'description' => '',
                        'weight' => 0,
                        'price' => 0,
                        'min_stock_qty' => 0,
                        'max_stock_qty' => 0,
                        'including_gst' => 0,
                    ];
                }
                $fmtN = static function ($n, $dec = 2) {
                    return number_format((float) $n, $dec, '.', '');
                };
            ?>
            <div class="form-section mt-20">
                <div class="table-wrap prod-variants-wrap">
                    <table class="data-table prod-variants-grid" id="prodVariantsGrid">
                        <thead>
                            <tr>
                                <th>Variant Name</th>
                                <th>Product Code</th>
                                <th>Description</th>
                                <th>Product Weight</th>
                                <th>Price</th>
                                <th>Min Stock Qty</th>
                                <th>Max Stock Qty</th>
                                <th class="text-center">Including GST</th>
                                <th class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody id="prodVariantsBody">
                            <?php foreach ($productVariants as $pv): ?>
                            <tr class="prod-var-row">
                                <td>
                                    <input type="hidden" name="variant_id[]" value="<?php echo (int) ($pv['id'] ?? 0); ?>">
                                    <input type="hidden" name="variant_master_id[]" value="<?php echo (int) ($pv['variant_id'] ?? 0); ?>">
                                    <input type="text" name="variant_name[]" class="form-control" maxlength="150" required
                                           placeholder="Variant Name"
                                           value="<?php echo htmlspecialchars((string) ($pv['name'] ?? '')); ?>">
                                </td>
                                <td>
                                    <input type="text" name="variant_code[]" class="form-control" maxlength="40"
                                           placeholder="Product Code"
                                           value="<?php echo htmlspecialchars((string) ($pv['code'] ?? '')); ?>">
                                </td>
                                <td>
                                    <input type="text" name="variant_description[]" class="form-control" maxlength="255"
                                           placeholder="Enter Description"
                                           value="<?php echo htmlspecialchars((string) ($pv['description'] ?? '')); ?>">
                                </td>
                                <td>
                                    <input type="number" name="variant_weight[]" class="form-control" min="0" step="0.001"
                                           placeholder="Enter Product Weight"
                                           value="<?php echo htmlspecialchars($fmtN($pv['weight'] ?? 0, 3)); ?>">
                                </td>
                                <td>
                                    <input type="number" name="variant_price[]" class="form-control" min="0" step="0.01"
                                           placeholder="Enter Price"
                                           value="<?php echo htmlspecialchars($fmtN($pv['price'] ?? 0, 2)); ?>">
                                </td>
                                <td>
                                    <input type="number" name="variant_min_stock[]" class="form-control" min="0" step="0.001"
                                           placeholder="Enter Min Stock"
                                           value="<?php echo htmlspecialchars($fmtN($pv['min_stock_qty'] ?? 0, 3)); ?>">
                                </td>
                                <td>
                                    <input type="number" name="variant_max_stock[]" class="form-control" min="0" step="0.001"
                                           placeholder="Enter Max Stock"
                                           value="<?php echo htmlspecialchars($fmtN($pv['max_stock_qty'] ?? 0, 3)); ?>">
                                </td>
                                <td class="text-center">
                                    <input type="hidden" class="prod-var-inc-gst" name="variant_including_gst[]"
                                           value="<?php echo !empty($pv['including_gst']) ? '1' : '0'; ?>">
                                    <input type="checkbox" class="prod-var-inc-gst-cb" value="1"
                                           <?php echo !empty($pv['including_gst']) ? 'checked' : ''; ?>>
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
$formCascade = ['product_subcategories' => [], 'states' => []];
foreach (getActiveMasterRows('product_subcategories', 'name ASC') as $r) {
    $formCascade['product_subcategories'][] = [
        'id' => (int) $r['id'],
        'name' => (string) $r['name'],
        'product_category_id' => (int) ($r['product_category_id'] ?? 0),
    ];
}
foreach (getActiveMasterRows('states', 'name ASC') as $r) {
    $formCascade['states'][] = [
        'id' => (int) $r['id'],
        'name' => (string) $r['name'],
        'country_id' => (int) ($r['country_id'] ?? 0),
    ];
}
$formSelected = [];
foreach ($master['fields'] as $field) {
    if (($field['type'] ?? '') === 'select') {
        $fname = $field['name'];
        $formSelected[$fname] = (int) masterFieldValue($row, $field);
    }
}
// City edit: if country_id missing on row, derive from selected state
if (($master['key'] ?? '') === 'cities' && !empty($formSelected['state_id']) && empty($formSelected['country_id'])) {
    foreach ($formCascade['states'] as $st) {
        if ((int) ($st['id'] ?? 0) === (int) $formSelected['state_id']) {
            $formSelected['country_id'] = (int) ($st['country_id'] ?? 0);
            break;
        }
    }
}
// Area edit: derive country/state from city when missing on row
if (($master['key'] ?? '') === 'areas' && !empty($formSelected['city_id'])) {
    $cityIdSel = (int) $formSelected['city_id'];
    $connForm = getDBConnection();
    if ($cityIdSel > 0 && dbTableExists($connForm, 'master_cities')) {
        $cityColsForm = dbTableColumns($connForm, 'master_cities');
        $cSqlForm = in_array('country_id', $cityColsForm, true)
            ? 'SELECT state_id, country_id FROM master_cities WHERE id = ' . $cityIdSel . ' LIMIT 1'
            : 'SELECT state_id FROM master_cities WHERE id = ' . $cityIdSel . ' LIMIT 1';
        $cResForm = $connForm->query($cSqlForm);
        if ($cResForm && ($cRowForm = $cResForm->fetch_assoc())) {
            if (empty($formSelected['state_id'])) {
                $formSelected['state_id'] = (int) ($cRowForm['state_id'] ?? 0);
            }
            if (empty($formSelected['country_id'])) {
                $formSelected['country_id'] = (int) ($cRowForm['country_id'] ?? 0);
            }
        }
        if (empty($formSelected['country_id']) && !empty($formSelected['state_id'])) {
            foreach ($formCascade['states'] as $st) {
                if ((int) ($st['id'] ?? 0) === (int) $formSelected['state_id']) {
                    $formSelected['country_id'] = (int) ($st['country_id'] ?? 0);
                    break;
                }
            }
        }
    }
}
$productTaxRates = [];
$productVariantMasterMap = [];
if ($master['key'] === 'products') {
    foreach (getActiveMasterRows('product_tax', 'sort_order ASC, id ASC') as $pt) {
        $productTaxRates[(string) (int) $pt['id']] = (float) ($pt['rate'] ?? 0);
    }
    foreach (getActiveMasterRows('product_variant_masters', 'sort_order ASC, name ASC') as $vm) {
        $productVariantMasterMap[(string) (int) $vm['id']] = (string) ($vm['name'] ?? '');
    }
}
?>
<script>
window.MASTER_KEY = <?php echo json_encode((string) ($master['key'] ?? '')); ?>;
window.LOCATION_OPTIONS_URL = <?php echo json_encode(app_url('api/location/options.php')); ?>;
window.MASTER_FORM_CASCADE = <?php echo json_encode($formCascade); ?>;
window.MASTER_FORM_SELECTED = <?php echo json_encode($formSelected); ?>;
window.PRODUCT_TAX_RATES = <?php echo json_encode($productTaxRates); ?>;
window.PRODUCT_VARIANT_MASTERS = <?php echo json_encode($productVariantMasterMap, JSON_UNESCAPED_UNICODE); ?>;
document.addEventListener('DOMContentLoaded', function () {
    if (window.MASTER_KEY === 'areas' && window.CrmLocationCascade && window.jQuery) {
        window.CrmLocationCascade.bind({
            country: '#fld_country_id',
            state: '#fld_state_id',
            city: '#fld_city_id',
            selected: {
                country_id: String((window.MASTER_FORM_SELECTED && window.MASTER_FORM_SELECTED.country_id) || ''),
                state_id: String((window.MASTER_FORM_SELECTED && window.MASTER_FORM_SELECTED.state_id) || ''),
                city_id: String((window.MASTER_FORM_SELECTED && window.MASTER_FORM_SELECTED.city_id) || '')
            },
            emptyLabel: 'Select'
        });
    }
    var taxSel = document.getElementById('fld_product_tax_id');
    var gstInp = document.getElementById('fld_gst_rate');
    if (taxSel && gstInp) {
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
    }

    // Product Variant master dropdown → add/fill variant grid row
    var varPicker = document.getElementById('fld_product_variant_picker');
    var varBody = document.getElementById('prodVariantsBody');
    var varTpl = document.getElementById('prodVariantRowTpl');
    function addVariantFromMaster() {
        if (!varPicker || !varBody || !varTpl) return;
        var id = String(varPicker.value || '');
        var map = window.PRODUCT_VARIANT_MASTERS || {};
        var name = map[id] || '';
        if (!id || !name) return;

        var existing = false;
        varBody.querySelectorAll('.prod-var-row').forEach(function (row) {
            var mid = row.querySelector('input[name="variant_master_id[]"]');
            var inp = row.querySelector('input[name="variant_name[]"]');
            if (mid && String(mid.value || '') === id) {
                existing = true;
            }
            if (inp && String(inp.value || '').trim().toLowerCase() === name.toLowerCase()) {
                existing = true;
            }
        });
        if (existing) {
            if (window.toastr) toastr.info('Variant "' + name + '" is already in the grid.');
            return;
        }

        var rows = varBody.querySelectorAll('.prod-var-row');
        var target = null;
        if (rows.length === 1) {
            var onlyName = rows[0].querySelector('input[name="variant_name[]"]');
            var onlyVal = onlyName ? String(onlyName.value || '').trim() : '';
            if (onlyVal === '' || onlyVal.toLowerCase() === 'without variant') {
                target = rows[0];
            }
        }
        if (!target) {
            varBody.insertAdjacentHTML('beforeend', varTpl.innerHTML);
            rows = varBody.querySelectorAll('.prod-var-row');
            target = rows[rows.length - 1];
        }
        if (!target) return;
        var nameInp = target.querySelector('input[name="variant_name[]"]');
        var masterInp = target.querySelector('input[name="variant_master_id[]"]');
        if (masterInp) {
            masterInp.value = id;
        }
        if (nameInp) {
            nameInp.value = name;
            nameInp.focus();
        }
        if (window.jQuery) {
            jQuery(varPicker).val('').trigger('change.select2');
        } else {
            varPicker.value = '';
        }
        if (window.toastr) toastr.success('Variant "' + name + '" added.');
    }
    if (varPicker) {
        if (window.jQuery) {
            jQuery(varPicker).on('change select2:select', addVariantFromMaster);
        } else {
            varPicker.addEventListener('change', addVariantFromMaster);
        }
    }
});
</script>
<?php if ($master['key'] === 'products'): ?>
<template id="prodVariantRowTpl">
    <tr class="prod-var-row">
        <td>
            <input type="hidden" name="variant_id[]" value="0">
            <input type="hidden" name="variant_master_id[]" value="0">
            <input type="text" name="variant_name[]" class="form-control" maxlength="150" required placeholder="Variant Name" value="">
        </td>
        <td>
            <input type="text" name="variant_code[]" class="form-control" maxlength="40" placeholder="Product Code" value="">
        </td>
        <td>
            <input type="text" name="variant_description[]" class="form-control" maxlength="255" placeholder="Enter Description" value="">
        </td>
        <td>
            <input type="number" name="variant_weight[]" class="form-control" min="0" step="0.001" placeholder="Enter Product Weight" value="0.000">
        </td>
        <td>
            <input type="number" name="variant_price[]" class="form-control" min="0" step="0.01" placeholder="Enter Price" value="0.00">
        </td>
        <td>
            <input type="number" name="variant_min_stock[]" class="form-control" min="0" step="0.001" placeholder="Enter Min Stock" value="0.000">
        </td>
        <td>
            <input type="number" name="variant_max_stock[]" class="form-control" min="0" step="0.001" placeholder="Enter Max Stock" value="0.000">
        </td>
        <td class="text-center">
            <input type="hidden" class="prod-var-inc-gst" name="variant_including_gst[]" value="0">
            <input type="checkbox" class="prod-var-inc-gst-cb" value="1">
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
    if (!body || !tpl) return;

    if (addBtn) {
        addBtn.addEventListener('click', function () {
            body.insertAdjacentHTML('beforeend', tpl.innerHTML);
            var rows = body.querySelectorAll('.prod-var-row');
            var last = rows[rows.length - 1];
            if (last) {
                var nameInp = last.querySelector('input[name="variant_name[]"]');
                if (nameInp) nameInp.focus();
            }
        });
    }

    body.addEventListener('click', function (e) {
        var btn = e.target.closest('.prod-var-remove');
        if (!btn) return;
        var rows = body.querySelectorAll('.prod-var-row');
        if (rows.length <= 1) {
            if (window.toastr) toastr.warning('At least one variant row is required.');
            return;
        }
        var row = btn.closest('.prod-var-row');
        if (row) row.remove();
    });

    body.addEventListener('change', function (e) {
        var cb = e.target.closest('.prod-var-inc-gst-cb');
        if (!cb) return;
        var row = cb.closest('.prod-var-row');
        var hidden = row ? row.querySelector('.prod-var-inc-gst') : null;
        if (hidden) hidden.value = cb.checked ? '1' : '0';
    });

    var form = document.getElementById('masterAjaxForm');
    if (form) {
        form.addEventListener('submit', function () {
            body.querySelectorAll('.prod-var-row').forEach(function (row) {
                var cb = row.querySelector('.prod-var-inc-gst-cb');
                var hidden = row.querySelector('.prod-var-inc-gst');
                if (hidden) hidden.value = (cb && cb.checked) ? '1' : '0';
            });
        });
    }
});
</script>
<?php endif; ?>
<?php
$extraJs = [
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
];
if ($master['key'] === 'products') {
    $extraJs[] = 'https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js';
}
if ($hasCkEditor) {
    $extraJs[] = 'https://cdn.jsdelivr.net/npm/ckeditor5@49.2.0/dist/browser/ckeditor5.umd.js';
}
if (($master['key'] ?? '') === 'areas') {
    $extraJs[] = 'assets/js/location_cascade.js';
}
$extraJs[] = 'assets/js/masters_form.js';
?>
<?php
require_once __DIR__ . '/../../includes/footer.php';
