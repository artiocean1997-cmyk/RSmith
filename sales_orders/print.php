<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/sales_order_helper.php';
require_once __DIR__ . '/../includes/settings.php';
require_once __DIR__ . '/../includes/date_helper.php';

requireLogin();
ensureSalesOrderTables();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id <= 0) {
    header('Location: ' . app_url('sales_orders/index.php'));
    exit;
}
requireAccess('sales_orders', 'view');

$row = getSalesOrderRow($id);
if (!$row || !canAccessSalesOrderRecord($row)) {
    header('Location: ' . app_url('sales_orders/index.php'));
    exit;
}

$isProductionView = function_exists('isProductionRole') && isProductionRole();
$items = getSalesOrderItems($id);
$company = getCompanySettings();
$companyName = (string) ($company['company_name'] ?? 'Ocean CRM');
$companyPhone = (string) ($company['phone'] ?? '');
$companyEmail = (string) ($company['email'] ?? '');
$companyAddress = (string) ($company['address'] ?? '');
$companyCity = (string) ($company['city'] ?? '');
$companyState = (string) ($company['state'] ?? '');
$companyPincode = (string) ($company['pincode'] ?? '');
$companyGstin = (string) ($company['gstin'] ?? '');
$companyWebsite = (string) ($company['website'] ?? '');
$letterhead = getCompanyLetterhead();
$logoPath = getCompanyLogo();

$companyAddr = array_filter([$companyAddress, $companyCity, $companyState, $companyPincode]);

function pv($v) { $v = trim((string) $v); return $v !== '' ? htmlspecialchars($v) : ''; }
function pd($d) { $d = trim((string) $d); return ($d && strtotime($d)) ? date('d-m-Y', strtotime($d)) : ''; }

$quotationNo = pv($row['sales_order_no'] ?? '');
$quotationDate = pd($row['sales_order_date'] ?? '');
$customerName = pv($row['customer_name'] ?? '');
$companyNameCust = pv($row['company_name'] ?? '');
$custPhone = pv($row['phone'] ?? '');
$custEmail = pv($row['email'] ?? '');
$custGstin = pv($row['gstin'] ?? '');
$billingAddr = pv($row['billing_address'] ?? '');
$shippingAddr = pv($row['shipping_address'] ?? '');
$transportBy = pv($row['transport_by'] ?? '');
$transporterDetail = pv($row['transporter_detail'] ?? '');
$subtotal = number_format((float) ($row['subtotal'] ?? 0), 2);
$taxTotal = number_format((float) ($row['tax_total'] ?? 0), 2);
$transportChargesVal = (float) ($row['transport_charges'] ?? 0);
$freightChargesVal = (float) ($row['freight_charges'] ?? 0);
$grandTotal = number_format((float) ($row['grand_total'] ?? 0), 2);

$gujaratStateId = 1;
$custStateId = (int) ($row['state_id'] ?? 0);
$isIGST = ($custStateId > 0 && $custStateId !== $gujaratStateId);

$headerDetails = trim((string) ($company['header_details'] ?? ''));
$footerDetails = trim((string) ($company['footer_details'] ?? ''));

$termsHtml = function_exists('sanitizeSalesOrderHtml')
    ? sanitizeSalesOrderHtml($row['terms_conditions'] ?? '')
    : trim((string) ($row['terms_conditions'] ?? ''));
$remarksHtml = function_exists('sanitizeSalesOrderHtml')
    ? sanitizeSalesOrderHtml($row['remarks'] ?? '')
    : trim((string) ($row['remarks'] ?? ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <link rel="stylesheet" href="<?php echo app_url('assets/css/style.css'); ?>">
    <title>Sales order - <?php echo $quotationNo; ?></title>
</head>
<body class="quo-print-page">
    <div class="no-print print-actions">
        <button class="btn-print" onclick="window.print()"><i class="fa-solid fa-print"></i> Print</button>
        <button class="btn-close" onclick="window.close()">Close</button>
    </div>

    <div class="quo-print">
        <?php if ($letterhead): ?>
            <div class="quo-letterhead">
                <img src="<?php echo app_url($letterhead); ?>" alt="Letterhead">
            </div>
        <?php else: ?>
            <div class="quo-header">
                <div class="quo-header-left">
                    <div class="quo-company-name"><?php echo htmlspecialchars($companyName); ?></div>
                    <div class="quo-company-info">
                        <?php if ($headerDetails): ?>
                            <?php echo nl2br(htmlspecialchars($headerDetails)); ?>
                        <?php else: ?>
                            <?php if ($companyAddr): echo htmlspecialchars(implode(', ', $companyAddr)); echo '<br>'; endif; ?>
                            <?php if ($companyPhone): ?>Phone: <?php echo htmlspecialchars($companyPhone); ?><br><?php endif; ?>
                            <?php if ($companyEmail): ?>Email: <?php echo htmlspecialchars($companyEmail); ?><br><?php endif; ?>
                            <?php if ($companyGstin): ?>GSTIN: <?php echo htmlspecialchars($companyGstin); ?><br><?php endif; ?>
                            <?php if ($companyWebsite): ?><?php echo htmlspecialchars($companyWebsite); ?><?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if ($logoPath): ?>
                <div class="quo-header-right">
                    <img src="<?php echo app_url($logoPath); ?>" alt="Logo">
                </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="quo-title-bar"><?php echo $isProductionView ? 'Production Order' : 'Sales order'; ?></div>

        <div class="quo-meta-row">
            <div class="quo-meta-box">
                <div class="quo-meta-label">Sales Order No</div>
                <div class="quo-meta-value"><?php echo $quotationNo; ?></div>
            </div>
            <div class="quo-meta-box">
                <div class="quo-meta-label">Date</div>
                <div class="quo-meta-value"><?php echo $quotationDate; ?></div>
            </div>
            <?php if (!$isProductionView): ?>
            <div class="quo-meta-box is-total">
                <div class="quo-meta-label">Grand Total</div>
                <div class="quo-meta-value">₹ <?php echo $grandTotal; ?></div>
            </div>
            <?php endif; ?>
        </div>

        <?php if (!$isProductionView): ?>
        <div class="quo-info-row">
            <div class="quo-info-box">
                <div class="quo-info-box-title">Customer Details</div>
                <?php if ($customerName): ?><div class="quo-info-line"><strong>Name:</strong> <?php echo $customerName; ?></div><?php endif; ?>
                <?php if ($companyNameCust): ?><div class="quo-info-line"><strong>Company:</strong> <?php echo $companyNameCust; ?></div><?php endif; ?>
                <?php if ($custPhone): ?><div class="quo-info-line"><strong>Phone:</strong> <?php echo $custPhone; ?></div><?php endif; ?>
                <?php if ($custEmail): ?><div class="quo-info-line"><strong>Email:</strong> <?php echo $custEmail; ?></div><?php endif; ?>
                <?php if ($custGstin): ?><div class="quo-info-line"><strong>GSTIN:</strong> <?php echo $custGstin; ?></div><?php endif; ?>
            </div>
            <div class="quo-info-box">
                <div class="quo-info-box-title">Delivery Details</div>
                <?php if ($transportBy): ?><div class="quo-info-line"><strong>Transport:</strong> <?php echo $transportBy; ?></div><?php endif; ?>
                <?php if ($transporterDetail): ?><div class="quo-info-line"><strong>Transporter:</strong> <?php echo $transporterDetail; ?></div><?php endif; ?>
                <?php if (!$transportBy && !$transporterDetail): ?><div class="quo-info-line text-slate-muted">—</div><?php endif; ?>
            </div>
        </div>

        <?php if ($billingAddr || $shippingAddr): ?>
        <div class="quo-addr-row">
            <?php if ($billingAddr): ?>
            <div class="quo-addr-box">
                <div class="quo-addr-title">Billing Address</div>
                <div class="quo-addr-text"><?php echo nl2br($billingAddr); ?></div>
            </div>
            <?php endif; ?>
            <?php if ($shippingAddr): ?>
            <div class="quo-addr-box">
                <div class="quo-addr-title">Shipping Address</div>
                <div class="quo-addr-text"><?php echo nl2br($shippingAddr); ?></div>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <?php endif; ?>

        <?php if ($items): ?>
        <table class="quo-items-table">
            <thead>
                <tr>
                    <th class="text-center th-w-35">Sr.</th>
                    <th>Product</th>
                    <th>HSN</th>
                    <th>Unit</th>
                    <th class="text-right">Qty</th>
                    <?php if (!$isProductionView): ?>
                    <th class="text-right">Rate (₹)</th>
                    <th class="text-right">GST %</th>
                    <?php if ($isIGST): ?>
                        <th class="text-right">IGST (₹)</th>
                    <?php else: ?>
                        <th class="text-right">CGST (₹)</th>
                        <th class="text-right">SGST (₹)</th>
                    <?php endif; ?>
                    <th class="text-right">Amount (₹)</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $i => $it):
                    $itemTax = (float) ($it['tax_amount'] ?? 0);
                ?>
                <tr>
                    <td class="text-center"><?php echo $i + 1; ?></td>
                    <td><?php echo pv($it['product_name'] ?? ''); ?></td>
                    <td><?php echo pv($it['hsn'] ?? ''); ?></td>
                    <td><?php echo pv($it['unit'] ?? ''); ?></td>
                    <td class="text-right"><?php echo number_format((float) ($it['qty'] ?? 0), 2); ?></td>
                    <?php if (!$isProductionView): ?>
                    <td class="text-right"><?php echo number_format((float) ($it['rate'] ?? 0), 2); ?></td>
                    <td class="text-right"><?php echo number_format((float) ($it['gst_rate'] ?? 0), 2); ?></td>
                    <?php if ($isIGST): ?>
                        <td class="text-right"><?php echo number_format($itemTax, 2); ?></td>
                    <?php else: ?>
                        <td class="text-right"><?php echo number_format($itemTax / 2, 2); ?></td>
                        <td class="text-right"><?php echo number_format($itemTax / 2, 2); ?></td>
                    <?php endif; ?>
                    <td class="text-right"><strong><?php echo number_format((float) ($it['amount'] ?? 0), 2); ?></strong></td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php if (!$isProductionView): ?>
        <div class="quo-totals">
            <table>
                <tr><td class="lbl">Subtotal</td><td class="val">₹ <?php echo $subtotal; ?></td></tr>
                <tr><td class="lbl">Tax Total</td><td class="val">₹ <?php echo $taxTotal; ?></td></tr>
                <?php if ($transportChargesVal > 0): ?>
                <tr><td class="lbl">Transport Charges</td><td class="val">₹ <?php echo number_format($transportChargesVal, 2); ?></td></tr>
                <?php endif; ?>
                <?php if ($freightChargesVal > 0): ?>
                <tr><td class="lbl">Freight Charges</td><td class="val">₹ <?php echo number_format($freightChargesVal, 2); ?></td></tr>
                <?php endif; ?>
                <tr class="grand"><td class="lbl">Grand Total</td><td class="val">₹ <?php echo $grandTotal; ?></td></tr>
            </table>
        </div>
        <?php endif; ?>
        <?php endif; ?>

        <?php if (!$isProductionView && $termsHtml): ?>
        <div class="quo-section">
            <div class="quo-section-title">Terms &amp; Conditions</div>
            <div class="quo-section-body"><?php echo $termsHtml; ?></div>
        </div>
        <?php endif; ?>

        <?php if (!$isProductionView && $remarksHtml): ?>
        <div class="quo-section">
            <div class="quo-section-title">Remarks</div>
            <div class="quo-section-body"><?php echo $remarksHtml; ?></div>
        </div>
        <?php endif; ?>

        <?php if ($footerDetails): ?>
        <div class="quo-section">
            <div class="quo-section-title">Company Details</div>
            <div class="quo-section-body"><?php echo nl2br(htmlspecialchars($footerDetails)); ?></div>
        </div>
        <?php endif; ?>

        <div class="quo-footer">
            <div class="quo-footer-left">
                Generated on <?php echo date('d-m-Y h:i A'); ?>
            </div>
            <div class="quo-sign-box">
                <div class="quo-sign-line">Authorized Signature</div>
            </div>
        </div>
    </div>

    <script>
    window.onafterprint = function () { /* optional: auto-close after print */ };
    </script>
</body>
</html>
