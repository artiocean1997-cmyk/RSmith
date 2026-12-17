<?php
$row = $row ?? [];
$listItems = $listItems ?? [];
$formError = $formError ?? '';
$isEdit = !empty($isEdit);
$categoryOptions = $categoryOptions ?? [];
$subcategoryTree = $subcategoryTree ?? [];
if (!function_exists('isPriceListNoAuto')) {
    require_once __DIR__ . '/../includes/settings.php';
}
$no = (string) ($row['price_list_no'] ?? '');
if ($no === '' && !$isEdit && isPriceListNoAuto()) {
    $no = generatePriceListNo();
}
$listTitle = trim((string) ($row['title'] ?? ''));
$fmt = static function ($n) {
    return number_format((float) $n, 2, '.', '');
};
?>
<form method="post" action="<?php echo app_url('price_list/save.php'); ?>" class="crm-form" id="priceListForm" autocomplete="off">
    <input type="hidden" name="id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
    <?php if ($formError !== ''): ?>
        <div class="form-alert is-error mb-14"><?php echo htmlspecialchars($formError); ?></div>
    <?php endif; ?>

    <input type="hidden" name="price_list_no" value="<?php echo htmlspecialchars($no); ?>">
    <div class="crm-form-section">
        <h3 class="crm-form-section-title"><i class="fa-solid fa-file-invoice"></i> Price List Details</h3>
        <div class="crm-row">
            <div class="col-md-6">
                <div class="form-group">
                    <label for="pl_title">Title <span class="req">*</span></label>
                    <input type="text" id="pl_title" name="title" class="form-control" required
                           value="<?php echo htmlspecialchars($listTitle); ?>"
                           placeholder="e.g. Ocean Price list 2">
                </div>
            </div>
        </div>
    </div>

    <div class="crm-form-section pl-set-section">
        <div class="pl-set-header">
            <h3 class="crm-form-section-title m-0">
                <i class="fa-solid fa-tags"></i>
                Set Price List of <span id="plSetTitleText"><?php echo htmlspecialchars($listTitle !== '' ? $listTitle : '…'); ?></span>
            </h3>
            <p class="pl-set-sub">Use filters to see products.</p>
        </div>

        <div class="pl-set-toolbar">
            <div class="crm-row pl-set-filters">
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="flt_product_category_id">Product Category <span class="req">*</span></label>
                        <select id="flt_product_category_id" class="form-control js-select2" data-placeholder="Select category">
                            <option value="">Select category</option>
                            <?php foreach ($categoryOptions as $cid => $cname): ?>
                                <option value="<?php echo (int) $cid; ?>"><?php echo htmlspecialchars((string) $cname); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="flt_product_subcategory_id">Product Sub Category <span class="req">*</span></label>
                        <select id="flt_product_subcategory_id" class="form-control js-select2" data-placeholder="Select sub category">
                            <option value="">Select sub category</option>
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="flt_product_id">Product (Variant)</label>
                        <select id="flt_product_id" class="form-control js-select2" data-placeholder="Select product">
                            <option value="">All Products</option>
                            <?php
                            $connPl = function_exists('getDBConnection') ? getDBConnection() : null;
                            if ($connPl) {
                                $pvRes = @$connPl->query(
                                    "SELECT p.id AS pid, p.name AS pname, p.product_category_id, p.product_subcategory_id, v.id AS vid, v.name AS vname, v.code AS vcode
                                     FROM master_products p
                                     LEFT JOIN master_product_variants v ON v.product_id = p.id AND v.status = 'active'
                                     WHERE p.status = 'active'
                                     ORDER BY p.name ASC, v.id ASC"
                                );
                                if ($pvRes) {
                                    while ($pvr = $pvRes->fetch_assoc()) {
                                        $pId = (int) ($pvr['pid'] ?? 0);
                                        $vId = (int) ($pvr['vid'] ?? 0);
                                        $catId = (int) ($pvr['product_category_id'] ?? 0);
                                        $subId = (int) ($pvr['product_subcategory_id'] ?? 0);
                                        $lbl = trim((string) ($pvr['pname'] ?? ''));
                                        if ($vId > 0 && trim((string) ($pvr['vname'] ?? '')) !== '') {
                                            $lbl .= ' - ' . trim((string) $pvr['vname']);
                                        }
                                        if (trim((string) ($pvr['vcode'] ?? '')) !== '') {
                                            $lbl .= ' (' . trim((string) $pvr['vcode']) . ')';
                                        }
                                        echo '<option value="' . $pId . '" data-variant-id="' . $vId . '" data-cat-id="' . $catId . '" data-sub-id="' . $subId . '">' . htmlspecialchars($lbl) . '</option>';
                                    }
                                }
                            }
                            ?>
                        </select>
                        <script>
                        (function () {
                            if (!window.jQuery) return;
                            var $ = window.jQuery;
                            var $allOpts = $('#flt_product_id option').clone();
                            function filterPlProducts() {
                                var cid = String($('#flt_product_category_id').val() || '');
                                var sid = String($('#flt_product_subcategory_id').val() || '');
                                var $sel = $('#flt_product_id');
                                $sel.empty();
                                $allOpts.each(function () {
                                    var $o = $(this);
                                    var v = $o.val();
                                    if (!v) { $sel.append($o.clone()); return; }
                                    var oc = String($o.attr('data-cat-id') || '');
                                    var os = String($o.attr('data-sub-id') || '');
                                    if ((cid === '' || oc === cid) && (sid === '' || os === sid)) {
                                        $sel.append($o.clone());
                                    }
                                });
                                $sel.val('').trigger('change.select2');
                            }
                            $(document).on('change', '#flt_product_category_id, #flt_product_subcategory_id', filterPlProducts);
                        })();
                        </script>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="pl_bulk_discount">Enter Discount (in %) <span class="req">*</span></label>
                        <div class="pl-discount-apply">
                            <input type="number" id="pl_bulk_discount" class="form-control" min="0" max="100" step="0.01" value="0" placeholder="0">
                            <button type="button" class="btn-primary" id="plApplyDiscount">Apply</button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="pl-set-actions">
                <button type="button" class="btn-primary" id="plViewProducts">
                    <i class="fa-solid fa-eye"></i> View Products
                </button>
                <button type="submit" class="btn-primary">
                    <i class="fa-solid fa-check"></i> Save
                </button>
                <a href="<?php echo app_url('price_list/index.php'); ?>" class="btn-danger-outline">Cancel</a>
            </div>
        </div>

        <div class="table-wrap pl-items-wrap" id="plItemsWrap">
            <table class="data-table pl-items-table pl-set-table w-full" id="plItemsTable">
                <thead>
                    <tr>
                        <th class="pl-col-sr">Sr. No.</th>
                        <th class="pl-col-cat">Category &gt; Subcategory</th>
                        <th class="pl-col-name">Product Name</th>
                        <th class="pl-col-price">Price</th>
                        <th class="pl-col-selling">Discounted Selling Price</th>
                        <th class="pl-col-disc">Discounted Value</th>
                        <th class="pl-col-act">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($listItems === []): ?>
                    <tr class="pl-empty-row">
                        <td colspan="7" class="pl-empty-cell">Select category filters and click <strong>View Products</strong> to load rates.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($listItems as $i => $it):
                        $base = (float) ($it['base_price'] ?? 0);
                        $gst = (float) ($it['gst_rate'] ?? 0);
                        $rate = (float) ($it['rate'] ?? 0);
                        $disc = (float) ($it['discount_percent'] ?? 0);
                        if ($rate <= 0 && $base > 0) {
                            $rate = $disc > 0 ? round($base * (1 - $disc / 100), 2) : $base;
                        }
                        if ($disc <= 0 && $base > 0 && $rate > 0 && $rate < $base) {
                            $disc = round((($base - $rate) / $base) * 100, 2);
                        }
                        $inclusive = round($base * (1 + $gst / 100), 2);
                        $discAmt = max(0, round($base - $rate, 2));
                        $catLabel = trim((string) ($it['category_name'] ?? ''));
                        $subLabel = trim((string) ($it['subcategory_name'] ?? ''));
                        $catStack = $catLabel !== '' ? $catLabel : '—';
                        if ($subLabel !== '') {
                            $catStack .= "\n" . $subLabel;
                        }
                        $pName = (string) ($it['product_name'] ?? '');
                        $pCode = (string) ($it['product_code'] ?? '');
                        ?>
                    <tr class="pl-item-row" data-product-id="<?php echo (int) ($it['product_id'] ?? 0); ?>">
                        <td class="pl-col-sr"><span class="crm-sr"><?php echo (int) $i + 1; ?></span></td>
                        <td class="pl-col-cat">
                            <div class="pl-cat-stack">
                                <span class="pl-cat-main"><?php echo htmlspecialchars($catLabel !== '' ? $catLabel : '—'); ?></span>
                                <?php if ($subLabel !== ''): ?>
                                    <span class="pl-cat-sub"><?php echo htmlspecialchars($subLabel); ?></span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td class="pl-col-name">
                            <input type="hidden" name="product_id[]" value="<?php echo (int) ($it['product_id'] ?? 0); ?>">
                            <input type="hidden" name="product_name[]" value="<?php echo htmlspecialchars($pName); ?>">
                            <input type="hidden" name="unit[]" value="<?php echo htmlspecialchars((string) ($it['unit'] ?? '')); ?>">
                            <input type="hidden" name="base_price[]" class="pl-base" value="<?php echo htmlspecialchars($fmt($base)); ?>">
                            <input type="hidden" name="gst_rate[]" class="pl-gst" value="<?php echo htmlspecialchars($fmt($gst)); ?>">
                            <input type="hidden" name="discount_percent[]" class="pl-disc-pct" value="<?php echo htmlspecialchars($fmt($disc)); ?>">
                            <div class="pl-prod-meta">
                                <div><span class="pl-meta-label">Name:</span> <span class="pl-meta-name"><?php echo htmlspecialchars($pName); ?></span></div>
                                <div><span class="pl-meta-label">Code:</span> <span class="pl-meta-code"><?php echo htmlspecialchars($pCode !== '' ? $pCode : '—'); ?></span></div>
                            </div>
                        </td>
                        <td class="pl-col-price">
                            <div class="pl-price-meta">
                                <div class="pl-price-base"><?php echo htmlspecialchars($fmt($base)); ?></div>
                                <div class="pl-price-inc">Include: <?php echo htmlspecialchars($fmt($inclusive)); ?> (GST <?php echo htmlspecialchars(rtrim(rtrim($fmt($gst), '0'), '.') ?: '0'); ?>%)</div>
                            </div>
                        </td>
                        <td class="pl-col-selling">
                            <input type="number" step="0.01" min="0" name="rate[]" class="form-control pl-rate"
                                   value="<?php echo htmlspecialchars($fmt($rate)); ?>">
                        </td>
                        <td class="pl-col-disc">
                            <div class="pl-disc-meta">
                                <div><span class="pl-meta-label">Discount Amount:</span> <span class="pl-disc-amt"><?php echo htmlspecialchars($fmt($discAmt)); ?></span></div>
                                <div><span class="pl-meta-label">Discount Percentage:</span> <span class="pl-disc-pct-label"><?php echo htmlspecialchars($fmt($disc)); ?>%</span></div>
                            </div>
                        </td>
                        <td class="pl-col-act">
                            <div class="pl-row-actions">
                                <button type="button" class="btn-primary btn-sm pl-btn-net">Net Discount</button>
                                <button type="button" class="btn-danger btn-sm pl-btn-clear">Clear</button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="pl-set-footer-actions">
            <button type="submit" class="btn-primary">
                <i class="fa-solid fa-check"></i> Save
            </button>
        </div>
    </div>
</form>

<script>
window.PL_PRODUCTS_URL = <?php echo json_encode(app_url('price_list/ajax_products.php')); ?>;
window.PL_SUBCATEGORY_TREE = <?php echo json_encode($subcategoryTree, JSON_UNESCAPED_UNICODE); ?>;
</script>
