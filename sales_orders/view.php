<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/sales_order_helper.php';
require_once __DIR__ . '/../includes/inquiry_helper.php';
require_once __DIR__ . '/../includes/master_helper.php';
require_once __DIR__ . '/../includes/date_helper.php';

requireLogin();
ensureSalesOrderTables();
ensureMasterTables();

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

$isActive = dbIsStatusActive($row['status'] ?? 0);
$isProductionView = function_exists('isProductionRole') && isProductionRole();
$canEdit = !$isProductionView && $isActive && canAccess('sales_orders', 'edit');
$items = getSalesOrderItems($id);
$inqNo = '';
$inqId = (int) ($row['inquiry_id'] ?? 0);
if ($inqId > 0 && function_exists('getInquiryRow')) {
    $inq = getInquiryRow($inqId);
    $inqNo = $inq ? (string) ($inq['inquiry_no'] ?? '') : '';
}

function quoViewVal($v)
{
    $v = trim((string) $v);
    return $v !== '' ? $v : '—';
}

function quoViewDate($d)
{
    $d = trim((string) $d);
    if ($d === '' || !strtotime($d)) {
        return '—';
    }
    return date('d-m-Y', strtotime($d));
}

$pageTitle = 'View Sales Order';
$extraCss = [
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css',
    'https://cdn.jsdelivr.net/npm/ckeditor5@49.2.0/dist/browser/ckeditor5-content.css',
];
$useSidebar = true;
$sidebarActive = 'sales_orders';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('sales_orders/index.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to Sales Orders
        </a>
        <div class="toolbar-actions">
            <?php if (!$isProductionView && $inqId > 0): ?>
            <a href="<?php echo app_url('inquiry/view.php?id=' . $inqId); ?>" class="btn-secondary">
                <i class="fa-solid fa-clipboard-question"></i> View Inquiry
            </a>
            <?php endif; ?>
            <a href="<?php echo app_url('sales_orders/print.php?id=' . $id); ?>" class="btn-secondary" target="_blank">
                <i class="fa-solid fa-print"></i> Print
            </a>
            <a href="<?php echo app_url('sales_orders/print.php?id=' . $id . '&download=1'); ?>" class="btn-secondary">
                <i class="fa-solid fa-file-pdf"></i> PDF
            </a>
            <?php
            if (!function_exists('canCreateProductionFromSalesOrder')) {
                require_once __DIR__ . '/../includes/production_helper.php';
            }
            if ($isActive && canCreateProductionFromSalesOrder($row)):
                $existingProd = getActiveProductionBySalesOrder($id);
            ?>
            <a href="<?php echo app_url($existingProd
                ? ('production/view.php?id=' . (int) $existingProd['id'])
                : ('production/add.php?sales_order_id=' . $id)); ?>" class="btn-secondary">
                <i class="fa-solid fa-industry"></i> <?php echo $existingProd ? 'View Production' : 'Create Production'; ?>
            </a>
            <?php endif; ?>
            <?php if ($canEdit): ?>
            <a href="<?php echo app_url('sales_orders/edit.php?id=' . $id); ?>" class="btn-primary">
                <i class="fa-solid fa-pen"></i> Edit
            </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--teal"><i class="fa-solid fa-file-invoice-dollar"></i></div>
            <div>
                <h1><?php echo $isProductionView ? 'Production Order' : 'View Sales Order'; ?></h1>
                <p><?php echo htmlspecialchars((string) ($row['sales_order_no'] ?? '')); ?></p>
            </div>
        </div>
    </div>

    <div class="data-card data-card-pad">
        <?php if (!$isActive): ?>
            <div class="crm-view-banner is-deleted">This sales order is deleted.</div>
        <?php endif; ?>
        <?php
        $qPhone = trim((string) ($row['phone'] ?? ''));
        $qWhatsapp = trim((string) ($row['whatsapp'] ?? ''));
        $qEmail = trim((string) ($row['email'] ?? ''));
        if (!function_exists('isIndiaCountryId')) {
            require_once __DIR__ . '/../includes/master_helper.php';
        }
        $showGstUi = isIndiaCountryId((int) ($row['country_id'] ?? 0));
        $isIgstUi = $showGstUi && isIgstForCustomerState((int) ($row['state_id'] ?? 0));
        $currencySymbol = function_exists('getCountryCurrencySymbol')
            ? getCountryCurrencySymbol((int) ($row['country_id'] ?? 0))
            : '₹';
        $fmtMoney = static function ($amount) use ($currencySymbol) {
            return $currencySymbol . ' ' . number_format((float) $amount, 2);
        };
        $qGstin = $showGstUi ? trim((string) ($row['gstin'] ?? '')) : '';
        $viewTaxTotal = $showGstUi ? (float) ($row['tax_total'] ?? 0) : 0.0;
        $viewCgst = $isIgstUi ? 0.0 : round($viewTaxTotal / 2, 2);
        $viewSgst = $isIgstUi ? 0.0 : round($viewTaxTotal - $viewCgst, 2);
        $viewColspan = !$showGstUi ? 6 : ($isIgstUi ? 8 : 9);
        $qCompany = trim((string) ($row['company_name'] ?? ''));
        $qBilling = trim((string) ($row['billing_address'] ?? ''));
        $qShipping = trim((string) ($row['shipping_address'] ?? ''));
        $qTransportBy = trim((string) ($row['transport_by'] ?? ''));
        $qTransporterDetail = trim((string) ($row['transporter_detail'] ?? ''));
        $termsHtml = function_exists('sanitizeSalesOrderHtml')
            ? sanitizeSalesOrderHtml($row['terms_conditions'] ?? '')
            : trim((string) ($row['terms_conditions'] ?? ''));
        $remarksHtml = function_exists('sanitizeSalesOrderHtml')
            ? sanitizeSalesOrderHtml($row['remarks'] ?? '')
            : trim((string) ($row['remarks'] ?? ''));
        ?>
        <div class="crm-view-grid">
            <div class="crm-view-item">
                <span class="crm-view-label">Sales Order No</span>
                <span class="crm-view-value"><?php echo htmlspecialchars(quoViewVal($row['sales_order_no'] ?? '')); ?></span>
            </div>
            <div class="crm-view-item">
                <span class="crm-view-label">Date</span>
                <span class="crm-view-value"><?php echo htmlspecialchars(quoViewDate($row['sales_order_date'] ?? '')); ?></span>
            </div>
            <?php if (!$isProductionView && $inqId > 0 && $inqNo !== ''): ?>
            <div class="crm-view-item">
                <span class="crm-view-label">Inquiry</span>
                <span class="crm-view-value">
                    <a class="crm-link" href="<?php echo app_url('inquiry/view.php?id=' . $inqId); ?>"><?php echo htmlspecialchars($inqNo); ?></a>
                </span>
            </div>
            <?php endif; ?>
            <?php if (!$isProductionView): ?>
            <div class="crm-view-item">
                <span class="crm-view-label">Customer</span>
                <span class="crm-view-value"><?php echo htmlspecialchars(quoViewVal($row['customer_name'] ?? '')); ?></span>
            </div>
            <?php if ($qCompany !== ''): ?>
            <div class="crm-view-item">
                <span class="crm-view-label">Company</span>
                <span class="crm-view-value"><?php echo htmlspecialchars($qCompany); ?></span>
            </div>
            <?php endif; ?>
            <?php if ($qGstin !== ''): ?>
            <div class="crm-view-item">
                <span class="crm-view-label">GSTIN</span>
                <span class="crm-view-value"><?php echo htmlspecialchars($qGstin); ?></span>
            </div>
            <?php endif; ?>
            <?php if ($qPhone !== ''): ?>
            <div class="crm-view-item">
                <span class="crm-view-label">Phone</span>
                <span class="crm-view-value"><?php echo htmlspecialchars($qPhone); ?></span>
            </div>
            <?php endif; ?>
            <?php if ($qWhatsapp !== '' && $qWhatsapp !== $qPhone): ?>
            <div class="crm-view-item">
                <span class="crm-view-label">WhatsApp</span>
                <span class="crm-view-value"><?php echo htmlspecialchars($qWhatsapp); ?></span>
            </div>
            <?php endif; ?>
            <?php if ($qEmail !== ''): ?>
            <div class="crm-view-item">
                <span class="crm-view-label">Email</span>
                <span class="crm-view-value"><?php echo htmlspecialchars($qEmail); ?></span>
            </div>
            <?php endif; ?>
            <?php if ($qBilling !== ''): ?>
            <div class="crm-view-item">
                <span class="crm-view-label">Billing Address</span>
                <span class="crm-view-value"><?php echo nl2br(htmlspecialchars($qBilling)); ?></span>
            </div>
            <?php endif; ?>
            <?php if ($qShipping !== '' && $qShipping !== $qBilling): ?>
            <div class="crm-view-item">
                <span class="crm-view-label">Shipping Address</span>
                <span class="crm-view-value"><?php echo nl2br(htmlspecialchars($qShipping)); ?></span>
            </div>
            <?php endif; ?>
            <?php if ($qTransportBy !== ''): ?>
            <div class="crm-view-item">
                <span class="crm-view-label">Transport By</span>
                <span class="crm-view-value"><?php echo htmlspecialchars($qTransportBy); ?></span>
            </div>
            <?php endif; ?>
            <?php if ($qTransporterDetail !== ''): ?>
            <div class="crm-view-item">
                <span class="crm-view-label">Transporter Detail</span>
                <span class="crm-view-value"><?php echo nl2br(htmlspecialchars($qTransporterDetail)); ?></span>
            </div>
            <?php endif; ?>
            <?php if ($termsHtml !== ''): ?>
            <div class="crm-view-item crm-view-item-wide">
                <span class="crm-view-label">Terms &amp; Conditions</span>
                <div class="crm-view-value ck-content quo-html-content"><?php echo $termsHtml; ?></div>
            </div>
            <?php endif; ?>
            <?php if ($remarksHtml !== ''): ?>
            <div class="crm-view-item crm-view-item-wide">
                <span class="crm-view-label">Remarks</span>
                <div class="crm-view-value ck-content quo-html-content"><?php echo $remarksHtml; ?></div>
            </div>
            <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="data-card data-card-pad mt-16">
        <h2 class="crm-view-section-title"><i class="fa-solid fa-boxes-stacked"></i> Items</h2>
        <?php if ($items === []): ?>
            <p class="crm-view-empty">No items.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Sr.</th>
                            <th>Product</th>
                            <th>HSN</th>
                            <th>Unit</th>
                            <th>Qty</th>
                            <?php if (!$isProductionView): ?>
                            <th>Rate (<?php echo htmlspecialchars($currencySymbol); ?>)</th>
                            <?php if ($showGstUi): ?>
                            <th>GST %</th>
                            <?php if ($isIgstUi): ?>
                            <th>IGST</th>
                            <?php else: ?>
                            <th>CGST</th>
                            <th>SGST</th>
                            <?php endif; ?>
                            <?php endif; ?>
                            <th>Amount (<?php echo htmlspecialchars($currencySymbol); ?>)</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $i => $it):
                            $lineTax = (float) ($it['tax_amount'] ?? 0);
                            $lineHalf = round($lineTax / 2, 2);
                        ?>
                        <tr>
                            <td class="text-center"><?php echo $i + 1; ?></td>
                            <td><?php echo htmlspecialchars(quoViewVal($it['product_name'] ?? '')); ?></td>
                            <td><?php echo htmlspecialchars(quoViewVal($it['hsn'] ?? '')); ?></td>
                            <td><?php echo htmlspecialchars(quoViewVal($it['unit'] ?? '')); ?></td>
                            <td><?php echo htmlspecialchars(number_format((float) ($it['qty'] ?? 0), 2)); ?></td>
                            <?php if (!$isProductionView): ?>
                            <td><?php echo htmlspecialchars($fmtMoney($it['rate'] ?? 0)); ?></td>
                            <?php if ($showGstUi): ?>
                            <td><?php echo htmlspecialchars(number_format((float) ($it['gst_rate'] ?? 0), 2)); ?></td>
                            <?php if ($isIgstUi): ?>
                            <td><?php echo htmlspecialchars($fmtMoney($lineTax)); ?></td>
                            <?php else: ?>
                            <td><?php echo htmlspecialchars($fmtMoney($lineHalf)); ?></td>
                            <td><?php echo htmlspecialchars($fmtMoney(round($lineTax - $lineHalf, 2))); ?></td>
                            <?php endif; ?>
                            <?php endif; ?>
                            <td><strong><?php echo htmlspecialchars($fmtMoney($it['amount'] ?? 0)); ?></strong></td>
                            <?php endif; ?>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <?php if (!$isProductionView): ?>
                    <tfoot class="quo-items-tfoot">
                        <tr class="quo-totals-row">
                            <td colspan="<?php echo (int) $viewColspan; ?>" class="quo-totals-label">Subtotal</td>
                            <td class="quo-totals-val"><strong><?php echo htmlspecialchars($fmtMoney($row['subtotal'] ?? 0)); ?></strong></td>
                        </tr>
                        <?php if ($showGstUi && $isIgstUi): ?>
                        <tr class="quo-totals-row">
                            <td colspan="<?php echo (int) $viewColspan; ?>" class="quo-totals-label">IGST Amount</td>
                            <td class="quo-totals-val"><strong><?php echo htmlspecialchars($fmtMoney($viewTaxTotal)); ?></strong></td>
                        </tr>
                        <?php elseif ($showGstUi): ?>
                        <tr class="quo-totals-row">
                            <td colspan="<?php echo (int) $viewColspan; ?>" class="quo-totals-label">CGST Amount</td>
                            <td class="quo-totals-val"><strong><?php echo htmlspecialchars($fmtMoney($viewCgst)); ?></strong></td>
                        </tr>
                        <tr class="quo-totals-row">
                            <td colspan="<?php echo (int) $viewColspan; ?>" class="quo-totals-label">SGST Amount</td>
                            <td class="quo-totals-val"><strong><?php echo htmlspecialchars($fmtMoney($viewSgst)); ?></strong></td>
                        </tr>
                        <?php endif; ?>
                        <?php if ((float) ($row['transport_charges'] ?? 0) > 0): ?>
                        <tr class="quo-totals-row">
                            <td colspan="<?php echo (int) $viewColspan; ?>" class="quo-totals-label">Transport Charges</td>
                            <td class="quo-totals-val"><strong><?php echo htmlspecialchars($fmtMoney($row['transport_charges'])); ?></strong></td>
                        </tr>
                        <?php endif; ?>
                        <?php if ((float) ($row['freight_charges'] ?? 0) > 0): ?>
                        <tr class="quo-totals-row">
                            <td colspan="<?php echo (int) $viewColspan; ?>" class="quo-totals-label">Freight Charges</td>
                            <td class="quo-totals-val"><strong><?php echo htmlspecialchars($fmtMoney($row['freight_charges'])); ?></strong></td>
                        </tr>
                        <?php endif; ?>
                        <tr class="quo-totals-row quo-totals-grand">
                            <td colspan="<?php echo (int) $viewColspan; ?>" class="quo-totals-label">Grand Total</td>
                            <td class="quo-totals-val"><strong><?php echo htmlspecialchars($fmtMoney($row['grand_total'] ?? 0)); ?></strong></td>
                        </tr>
                    </tfoot>
                    <?php endif; ?>
                </table>
            </div>
        <?php endif; ?>
    </div>
</main>
<?php
$extraJs = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js'];
require_once __DIR__ . '/../includes/footer.php';
