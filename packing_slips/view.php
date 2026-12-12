<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/_disabled_guard.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/packing_slip_helper.php';
require_once __DIR__ . '/../includes/settings.php';
require_once __DIR__ . '/../includes/letterhead_helper.php';

requireLogin();
requireAccess('packing_slips', 'view');
ensurePackingSlipTables();

$id = (int) ($_GET['id'] ?? 0);
$row = $id > 0 ? getPackingSlipRow($id) : null;
if (!$row || !canAccessPackingSlipRecord($row)) {
    header('Location: ' . app_url('packing_slips/index.php'));
    exit;
}

$items = getPackingSlipItems($id);
$ctx = getPackingSlipViewContext($row);
$dispatch = $ctx['dispatch'] ?? null;
$so = $ctx['so'] ?? null;
$customer = $ctx['customer'] ?? null;
$isActive = dbIsStatusActive($row['status'] ?? 0);
$canEdit = $isActive && canAccess('packing_slips', 'edit');
$canDelete = $isActive && canAccess('packing_slips', 'delete');

$logoPath = $ctx['logo'] ?? getCompanyLogo();
$companyName = (string) ($ctx['company'] ?? getCompanyName());
$letterheadHtml = renderCompanyPrintLetterheadHtml([
    'class' => 'ps-view-letterhead',
    'img_class' => 'ps-view-letterhead-img',
]);
$watermarkHtml = renderCompanyPrintWatermarkHtml(['class' => 'crm-print-watermark']);

function psVal($v)
{
    $v = trim((string) $v);
    return $v !== '' ? $v : '-';
}
function psDate($d)
{
    $d = trim((string) $d);
    if ($d === '' || !strtotime($d)) {
        return '-';
    }
    return date('d-m-Y', strtotime($d));
}
function psNum($n, $dec = 2)
{
    return number_format((float) $n, $dec);
}

$slipNo = psVal($row['packing_slip_no'] ?? '');
$slipDate = psDate($row['packing_date'] ?? '');
$dispatchNo = psVal($dispatch['dispatch_no'] ?? '');
$custName = psVal($so['company_name'] ?? ($customer['company_name'] ?? ($row['customer_name'] ?? '')));
$person = psVal($so['customer_name'] ?? ($customer['customer_name'] ?? ($customer['contact_person'] ?? '')));
$phone = psVal($so['phone'] ?? ($customer['phone'] ?? ''));
$address = psVal($customer['address'] ?? ($so['billing_address'] ?? ''));
$state = psVal($customer['state_name'] ?? ($customer['state'] ?? ''));
$remarks = trim((string) ($row['remarks'] ?? ''));

$totalQty = 0.0;
$totalWeight = 0.0;
$typeWeights = [];
foreach ($items as $it) {
    $q = (float) ($it['qty'] ?? 0);
    $w = (float) ($it['weight'] ?? 0);
    $totalQty += $q;
    $totalWeight += $w;
    $tName = trim((string) ($it['packing_type_name'] ?? ''));
    if ($tName === '') {
        $tName = 'Other';
    }
    if (!isset($typeWeights[$tName])) {
        $typeWeights[$tName] = 0.0;
    }
    $typeWeights[$tName] += $w;
}
$actualWeight = (float) ($row['actual_weight'] ?? 0);
$displayWeight = $actualWeight > 0.0005 ? $actualWeight : $totalWeight;

$pageTitle = 'Packing Slip ' . (string) ($row['packing_slip_no'] ?? '');
$useSidebar = true;
$sidebarActive = 'packing_slips';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between no-print">
        <a href="<?php echo app_url('packing_slips/index.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back
        </a>
        <div class="toolbar-actions">
            <?php if ($canEdit): ?>
            <a href="<?php echo app_url('packing_slips/edit.php?id=' . $id); ?>" class="btn-secondary">
                <i class="fa-solid fa-pen"></i> Edit
            </a>
            <?php endif; ?>
            <?php if ($canDelete): ?>
            <a href="<?php echo app_url('packing_slips/delete.php?id=' . $id); ?>"
               class="btn-secondary btn-delete"
               data-name="<?php echo htmlspecialchars((string) ($row['packing_slip_no'] ?? '')); ?>">
                <i class="fa-solid fa-trash"></i> Delete
            </a>
            <?php endif; ?>
            <button type="button" class="btn-primary" onclick="window.print()">
                <i class="fa-solid fa-print"></i> Print
            </button>
        </div>
    </div>

    <div class="ps-view-sheet" id="psViewSheet">
        <?php echo $watermarkHtml; ?>
        <?php if ($letterheadHtml !== ''): ?>
            <?php echo $letterheadHtml; ?>
        <?php else: ?>
        <div class="ps-view-brand">
            <?php if ($logoPath): ?>
                <img src="<?php echo app_url($logoPath); ?>" alt="<?php echo htmlspecialchars($companyName !== '' ? $companyName : 'Logo'); ?>" class="ps-view-logo">
            <?php elseif ($companyName !== ''): ?>
                <div class="ps-view-company"><?php echo htmlspecialchars($companyName); ?></div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="ps-view-meta-grid">
            <div class="ps-view-card">
                <div class="ps-view-card-title">Packing Slip Details</div>
                <div class="ps-view-line"><span class="lbl">Slip No</span><span class="val">: <?php echo htmlspecialchars($slipNo); ?></span></div>
                <div class="ps-view-line"><span class="lbl">Slip Date</span><span class="val">: <?php echo htmlspecialchars($slipDate); ?></span></div>
                <div class="ps-view-line"><span class="lbl">Dispatch No</span><span class="val">: <?php echo htmlspecialchars($dispatchNo); ?></span></div>
            </div>
            <div class="ps-view-card">
                <div class="ps-view-card-title">Customer Details</div>
                <div class="ps-view-line"><span class="lbl">Name</span><span class="val">: <?php echo htmlspecialchars($custName); ?></span></div>
                <div class="ps-view-line"><span class="lbl">Contact Person</span><span class="val">: <?php echo htmlspecialchars($person); ?></span></div>
                <div class="ps-view-line"><span class="lbl">Phone</span><span class="val">: <?php echo htmlspecialchars($phone); ?></span></div>
                <div class="ps-view-line"><span class="lbl">Address</span><span class="val">: <?php echo htmlspecialchars($address); ?></span></div>
                <div class="ps-view-line"><span class="lbl">State</span><span class="val">: <?php echo htmlspecialchars($state); ?></span></div>
            </div>
        </div>

        <div class="ps-view-table-wrap">
            <table class="ps-view-table">
                <thead>
                    <tr>
                        <th>Sr. No.</th>
                        <th>Item Name</th>
                        <th>HSN Code</th>
                        <th>Packing Type</th>
                        <th>Cartoon No</th>
                        <th class="text-right">Quantity</th>
                        <th class="text-right">Weight (KGS)</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($items === []): ?>
                    <tr><td colspan="7" class="text-center">No items.</td></tr>
                <?php else: ?>
                    <?php foreach ($items as $i => $it):
                        $typeName = trim((string) ($it['packing_type_name'] ?? ''));
                        if ($typeName === '') {
                            $typeName = '-';
                        }
                    ?>
                    <tr>
                        <td><?php echo (int) ($i + 1); ?></td>
                        <td><?php echo htmlspecialchars(psVal($it['product_name'] ?? '')); ?></td>
                        <td><?php echo htmlspecialchars(psVal($it['hsn'] ?? '')); ?></td>
                        <td>
                            <?php if ($typeName !== '-'): ?>
                                <span class="ps-type-badge"><?php echo htmlspecialchars($typeName); ?></span>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars(psVal($it['carton_no'] ?? '')); ?></td>
                        <td class="text-right"><?php echo htmlspecialchars(psNum($it['qty'] ?? 0)); ?></td>
                        <td class="text-right"><?php echo htmlspecialchars(psNum($it['weight'] ?? 0)); ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
                <tfoot>
                    <?php foreach ($typeWeights as $tName => $tw): ?>
                    <tr class="ps-view-type-total">
                        <td colspan="6" class="text-right"><?php echo htmlspecialchars($tName); ?></td>
                        <td class="text-right"><?php echo htmlspecialchars(psNum($tw)); ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <tr class="ps-view-grand">
                        <td colspan="5" class="text-right"><strong>Total</strong></td>
                        <td class="text-right"><strong><?php echo htmlspecialchars(psNum($totalQty)); ?></strong></td>
                        <td class="text-right"><strong><?php echo htmlspecialchars(psNum($displayWeight)); ?></strong></td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <div class="ps-view-bottom">
            <div class="ps-view-card">
                <div class="ps-view-card-title">Remarks</div>
                <div class="ps-view-remarks"><?php echo $remarks !== '' ? nl2br(htmlspecialchars($remarks)) : 'No remarks'; ?></div>
            </div>
            <div class="ps-view-card">
                <div class="ps-view-card-title">Summary</div>
                <div class="ps-view-line"><span class="lbl">Dispatch No</span><span class="val">: <?php echo htmlspecialchars($dispatchNo); ?></span></div>
                <div class="ps-view-line"><span class="lbl">Total Quantity</span><span class="val">: <?php echo htmlspecialchars(psNum($totalQty)); ?></span></div>
                <div class="ps-view-line"><span class="lbl">Total Weight</span><span class="val">: <?php echo htmlspecialchars(psNum($displayWeight)); ?> KGS</span></div>
            </div>
        </div>
    </div>
</main>
<?php
require_once __DIR__ . '/../includes/footer.php';
