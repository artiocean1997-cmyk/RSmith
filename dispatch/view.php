<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/dispatch_helper.php';
require_once __DIR__ . '/../includes/settings.php';
require_once __DIR__ . '/../includes/letterhead_helper.php';
require_once __DIR__ . '/../includes/sales_order_helper.php';

requireLogin();
requireAccess('dispatch', 'view');
ensureDispatchTables();

$id = (int) ($_GET['id'] ?? 0);
$row = $id > 0 ? getDispatchRow($id) : null;
if (!$row || !canAccessDispatchRecord($row)) {
    header('Location: ' . app_url('dispatch/index.php'));
    exit;
}

$items = getDispatchItems($id);
$ctx = getDispatchViewContext($row);
$so = $ctx['so'] ?? null;
$customer = $ctx['customer'] ?? null;
$isActive = dbIsStatusActive($row['status'] ?? 0);
$canDelete = $isActive && canAccess('dispatch', 'delete');
$canEdit = $isActive && canAccess('dispatch', 'edit') && empty($ctx['is_full']);

$logoPath = getCompanyLogo();
$company = getCompanySettings();
$companyName = (string) ($company['company_name'] ?? '');
$letterheadHtml = renderCompanyPrintLetterheadHtml([
    'class' => 'dsp-view-letterhead',
    'img_class' => 'dsp-view-letterhead-img',
]);
$watermarkHtml = renderCompanyPrintWatermarkHtml(['class' => 'crm-print-watermark']);

function dspVal($v)
{
    $v = trim((string) $v);
    return $v !== '' ? $v : '-';
}

function dspDate($d)
{
    $d = trim((string) $d);
    if ($d === '' || !strtotime($d)) {
        return '-';
    }
    return date('d-m-Y', strtotime($d));
}

function dspQty($q)
{
    $n = (float) $q;
    if (abs($n - round($n)) < 0.0005) {
        return (string) (int) round($n);
    }
    return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
}

$dispatchNo = dspVal($row['dispatch_no'] ?? '');
$dispatchDate = dspDate($row['dispatch_date'] ?? '');
$transportBy = dspVal($row['transport_by'] ?? ($so['transport_by'] ?? ''));
$transporterDetail = dspVal($row['transporter_detail'] ?? ($so['transporter_detail'] ?? ''));
$lrNo = dspVal($row['lr_no'] ?? '');
$transportNumber = dspVal($row['transport_number'] ?? '');
$gstin = dspVal($so['gstin'] ?? ($customer['gstin'] ?? ''));

$custName = dspVal($so['company_name'] ?? ($customer['company_name'] ?? ($row['customer_name'] ?? '')));
$person = dspVal($so['customer_name'] ?? ($customer['customer_name'] ?? ($customer['contact_person'] ?? '')));
if ($custName === '-' && $person !== '-') {
    $custName = $person;
}
$phone = dspVal($so['phone'] ?? ($customer['phone'] ?? ''));
$email = dspVal($so['email'] ?? ($customer['email'] ?? ''));
$address = dspVal($customer['address'] ?? ($so['billing_address'] ?? ''));
$billing = dspVal($so['billing_address'] ?? ($customer['billing_address'] ?? ($customer['address'] ?? '')));
$shipping = dspVal($so['shipping_address'] ?? ($customer['shipping_address'] ?? ''));

$priceListLabel = '-';
$plId = (int) ($customer['price_list_id'] ?? ($so['price_list_id'] ?? 0));
if ($plId > 0 && function_exists('dbTableExists')) {
    $connPl = getDBConnection();
    if (dbTableExists($connPl, 'price_list')) {
        $plRes = $connPl->query('SELECT title, price_list_no FROM price_list WHERE id = ' . $plId . ' LIMIT 1');
        if ($plRes && ($pl = $plRes->fetch_assoc())) {
            $priceListLabel = trim((string) ($pl['title'] ?? ''));
            if ($priceListLabel === '') {
                $priceListLabel = trim((string) ($pl['price_list_no'] ?? ''));
            }
            if ($priceListLabel === '') {
                $priceListLabel = '-';
            }
        }
    }
}
$remarks = trim((string) ($row['remarks'] ?? ''));

$pageTitle = 'Dispatch ' . (string) ($row['dispatch_no'] ?? '');
$useSidebar = true;
$sidebarActive = 'dispatch';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between no-print">
        <a href="<?php echo app_url('dispatch/index.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to Dispatch
        </a>
        <div class="toolbar-actions">
            <?php if ($canEdit): ?>
            <a href="<?php echo app_url('dispatch/edit.php?id=' . $id); ?>" class="btn-secondary">
                <i class="fa-solid fa-pen"></i> Edit
            </a>
            <?php endif; ?>
            <?php if ($canDelete): ?>
            <a href="<?php echo app_url('dispatch/delete.php?id=' . $id); ?>"
               class="btn-secondary btn-delete"
               data-name="<?php echo htmlspecialchars((string) ($row['dispatch_no'] ?? '')); ?>">
                <i class="fa-solid fa-trash"></i> Delete
            </a>
            <?php endif; ?>
            <a href="<?php echo app_url('dispatch/print.php?id=' . $id); ?>" class="btn-primary" target="_blank" rel="noopener">
                <i class="fa-solid fa-print"></i> Print
            </a>
        </div>
    </div>

    <div class="dsp-view-sheet" id="dspViewSheet">
        <?php echo $watermarkHtml; ?>
        <?php if ($letterheadHtml !== ''): ?>
            <?php echo $letterheadHtml; ?>
        <?php else: ?>
        <div class="dsp-view-brand">
            <?php if ($logoPath): ?>
                <img src="<?php echo app_url($logoPath); ?>" alt="<?php echo htmlspecialchars($companyName !== '' ? $companyName : 'Logo'); ?>" class="dsp-view-logo">
            <?php elseif ($companyName !== ''): ?>
                <div class="dsp-view-company"><?php echo htmlspecialchars($companyName); ?></div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <h1 class="dsp-view-title">Dispatch</h1>

        <div class="dsp-view-meta">
            <div class="dsp-view-col">
                <div class="dsp-view-line is-strong">
                    <span class="lbl">Dispatch No</span><span class="val"> : <?php echo htmlspecialchars($dispatchNo); ?></span>
                </div>
                <div class="dsp-view-line">
                    <span class="lbl">Dispatch Date</span><span class="val"> : <?php echo htmlspecialchars($dispatchDate); ?></span>
                </div>
                <div class="dsp-view-line">
                    <span class="lbl">GSTIN</span><span class="val"> : <?php echo htmlspecialchars($gstin); ?></span>
                </div>
                <div class="dsp-view-line">
                    <span class="lbl">Transport By</span><span class="val"> : <?php echo htmlspecialchars($transportBy); ?></span>
                </div>
                <div class="dsp-view-line">
                    <span class="lbl">Transporter Detail</span><span class="val"> : <?php echo htmlspecialchars($transporterDetail); ?></span>
                </div>
                <div class="dsp-view-line">
                    <span class="lbl">LR No</span><span class="val"> : <?php echo htmlspecialchars($lrNo); ?></span>
                </div>
                <div class="dsp-view-line">
                    <span class="lbl">Transport Number</span><span class="val"> : <?php echo htmlspecialchars($transportNumber); ?></span>
                </div>
            </div>
            <div class="dsp-view-col">
                <div class="dsp-view-col-title">Customer Detail</div>
                <div class="dsp-view-line"><span class="lbl">Name</span><span class="val"> : <?php echo htmlspecialchars($custName); ?></span></div>
                <div class="dsp-view-line"><span class="lbl">Person</span><span class="val"> : <?php echo htmlspecialchars($person); ?></span></div>
                <div class="dsp-view-line"><span class="lbl">Phone</span><span class="val"> : <?php echo htmlspecialchars($phone); ?></span></div>
                <div class="dsp-view-line"><span class="lbl">Email</span><span class="val"> : <?php echo htmlspecialchars($email); ?></span></div>
                <div class="dsp-view-line"><span class="lbl">Price List</span><span class="val"> : <?php echo htmlspecialchars($priceListLabel); ?></span></div>
                <div class="dsp-view-line"><span class="lbl">Address</span><span class="val"> : <?php echo htmlspecialchars($address); ?></span></div>
            </div>
            <div class="dsp-view-col">
                <div class="dsp-view-col-title">Billing Address :</div>
                <div class="dsp-view-addr"><?php echo nl2br(htmlspecialchars($billing)); ?></div>
            </div>
            <div class="dsp-view-col">
                <div class="dsp-view-col-title">Shipping Address :</div>
                <div class="dsp-view-addr"><?php echo nl2br(htmlspecialchars($shipping)); ?></div>
            </div>
        </div>

        <div class="dsp-view-table-wrap">
            <table class="dsp-view-table">
                <thead>
                    <tr>
                        <th class="col-item">Item</th>
                        <th class="col-desc">Description</th>
                        <th class="col-hsn">HSN</th>
                        <th class="col-unit">Unit</th>
                        <th class="col-qty">Qty</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($items === []): ?>
                    <tr><td colspan="5" class="text-center">No items.</td></tr>
                <?php else: ?>
                    <?php foreach ($items as $it): ?>
                    <tr>
                        <td class="col-item"><?php echo htmlspecialchars(dspVal($it['product_name'] ?? ($it['so_product_name'] ?? ''))); ?></td>
                        <td class="col-desc"><?php echo htmlspecialchars(dspVal($it['description'] ?? '')); ?></td>
                        <td class="col-hsn"><?php echo htmlspecialchars(dspVal($it['hsn'] ?? '')); ?></td>
                        <td class="col-unit"><?php echo htmlspecialchars(dspVal($it['unit'] ?? '')); ?></td>
                        <td class="col-qty"><?php echo htmlspecialchars(dspQty($it['qty'] ?? 0)); ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="dsp-view-note">
            <strong>Note :</strong> <?php echo $remarks !== '' ? nl2br(htmlspecialchars($remarks)) : '-'; ?>
        </div>
    </div>
</main>
<?php
require_once __DIR__ . '/../includes/footer.php';
