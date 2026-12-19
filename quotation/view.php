<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/quotation_helper.php';
require_once __DIR__ . '/../includes/inquiry_helper.php';
require_once __DIR__ . '/../includes/master_helper.php';
require_once __DIR__ . '/../includes/date_helper.php';

requireLogin();
ensureQuotationTables();
ensureMasterTables();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id <= 0) {
    header('Location: ' . app_url('quotation/index.php'));
    exit;
}
requireAccess('quotation', 'view');

$row = getQuotationRow($id);
if (!$row || !canAccessQuotationRecord($row)) {
    header('Location: ' . app_url('quotation/index.php'));
    exit;
}

$isActive = dbIsStatusActive($row['status'] ?? 0);
$isExpired = isQuotationExpired($row);
$canEdit = $isActive && !$isExpired && canAccess('quotation', 'edit');
$orderGenSid = function_exists('quotationResolveStatusId')
    ? quotationResolveStatusId(getDBConnection(), 'order generat')
    : 0;
$isOrderGenerated = $orderGenSid > 0 && (
    (int) ($row['is_approved'] ?? 0) === $orderGenSid
    || (int) ($row['sales_status_id'] ?? 0) === $orderGenSid
);
$canAddOrder = $isActive && !$isExpired && !$isOrderGenerated && canAccess('sales_orders', 'add')
    && !(function_exists('isProductionRole') && isProductionRole());
$items = getQuotationItems($id);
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

$pageTitle = 'View Quotation';
$extraCss = [
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css',
    'https://cdn.jsdelivr.net/npm/ckeditor5@49.2.0/dist/browser/ckeditor5-content.css',
];
$useSidebar = true;
$sidebarActive = 'quotation';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('quotation/index.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to Quotation
        </a>
        <div class="toolbar-actions">
            <?php if ($inqId > 0): ?>
            <a href="<?php echo app_url('inquiry/view.php?id=' . $inqId); ?>" class="btn-secondary">
                <i class="fa-solid fa-clipboard-question"></i> View Inquiry
            </a>
            <?php endif; ?>
            <a href="<?php echo app_url('quotation/print.php?id=' . $id); ?>" class="btn-secondary" target="_blank">
                <i class="fa-solid fa-print"></i> Print
            </a>
            <a href="<?php echo app_url('quotation/print.php?id=' . $id . '&download=1'); ?>" class="btn-secondary">
                <i class="fa-solid fa-file-pdf"></i> PDF
            </a>
            <?php if ($canAddOrder): ?>
            <a href="<?php echo app_url('sales_orders/add.php?quotation_id=' . $id); ?>" class="btn-secondary">
                <i class="fa-solid fa-cart-plus"></i> Convert to Order
            </a>
            <?php endif; ?>
            <?php if ($canEdit): ?>
            <a href="<?php echo app_url('quotation/edit.php?id=' . $id); ?>" class="btn-primary">
                <i class="fa-solid fa-pen"></i> Edit
            </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--teal"><i class="fa-solid fa-file-invoice-dollar"></i></div>
            <div>
                <h1>View Quotation</h1>
                <p><?php echo htmlspecialchars((string) ($row['quotation_no'] ?? '')); ?></p>
            </div>
        </div>
    </div>

    <div class="data-card data-card-pad">
        <?php if (!$isActive): ?>
            <div class="crm-view-banner is-deleted">This quotation is deleted.</div>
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
        $termsHtml = function_exists('sanitizeQuotationHtml')
            ? sanitizeQuotationHtml($row['terms_conditions'] ?? '')
            : trim((string) ($row['terms_conditions'] ?? ''));
        $remarksHtml = function_exists('sanitizeQuotationHtml')
            ? sanitizeQuotationHtml($row['remarks'] ?? '')
            : trim((string) ($row['remarks'] ?? ''));
        $regardsHtml = function_exists('sanitizeQuotationHtml')
            ? sanitizeQuotationHtml($row['regards'] ?? '')
            : trim((string) ($row['regards'] ?? ''));
        ?>
        <div class="crm-view-grid">
            <div class="crm-view-item">
                <span class="crm-view-label">Quotation No</span>
                <span class="crm-view-value"><?php echo htmlspecialchars(quoViewVal($row['quotation_no'] ?? '')); ?></span>
            </div>
            <div class="crm-view-item">
                <span class="crm-view-label">Date</span>
                <span class="crm-view-value"><?php echo htmlspecialchars(quoViewDate($row['quotation_date'] ?? '')); ?></span>
            </div>
            <div class="crm-view-item">
                <span class="crm-view-label">Expiry Date</span>
                <span class="crm-view-value"><?php echo htmlspecialchars(quoViewDate($row['expiry_date'] ?? '')); ?></span>
            </div>
            <?php if ($inqId > 0 && $inqNo !== ''): ?>
            <div class="crm-view-item">
                <span class="crm-view-label">Inquiry</span>
                <span class="crm-view-value">
                    <a class="crm-link" href="<?php echo app_url('inquiry/view.php?id=' . $inqId); ?>"><?php echo htmlspecialchars($inqNo); ?></a>
                </span>
            </div>
            <?php endif; ?>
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
                <span class="crm-view-label">Notes</span>
                <div class="crm-view-value ck-content quo-html-content"><?php echo $remarksHtml; ?></div>
            </div>
            <?php endif; ?>
            <?php if ($regardsHtml !== ''): ?>
            <div class="crm-view-item crm-view-item-wide">
                <span class="crm-view-label">Regards</span>
                <div class="crm-view-value ck-content quo-html-content"><?php echo $regardsHtml; ?></div>
            </div>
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
                            <th>Item</th>
                            <th>Description</th>
                            <th>HSN</th>
                            <th>Unit</th>
                            <th>Qty</th>
                            <th>Price</th>
                            <th>Discount Flat</th>
                            <th>Discount %</th>
                            <th>Rate</th>
                            <th>Amount</th>
                            <th>Taxable</th>
                            <?php if ($showGstUi): ?>
                            <th>GST</th>
                            <th>GST Amount</th>
                            <?php endif; ?>
                            <th>Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $it):
                            $linePrice = (float) ($it['price'] ?? 0);
                            $lineRate = (float) ($it['rate'] ?? 0);
                            if ($linePrice <= 0) {
                                $linePrice = $lineRate;
                            }
                            $lineAmt = (float) ($it['amount'] ?? 0);
                            $lineTaxable = (float) ($it['taxable_amount'] ?? 0);
                            $lineTax = $showGstUi ? (float) ($it['tax_amount'] ?? 0) : 0.0;
                            $lineSub = (float) ($it['line_subtotal'] ?? 0);
                            if ($lineTaxable <= 0 && $lineAmt > 0 && $lineSub <= 0) {
                                $lineTaxable = $lineAmt;
                                $lineSub = $lineAmt + $lineTax;
                            }
                            $gstRateView = (float) ($it['gst_rate'] ?? 0);
                            $gstShown = abs($gstRateView - round($gstRateView)) < 0.001
                                ? (string) (int) round($gstRateView)
                                : number_format($gstRateView, 2);
                        ?>
                        <tr>
                            <td><?php echo htmlspecialchars(quoViewVal($it['product_name'] ?? '')); ?></td>
                            <td><?php echo htmlspecialchars(quoViewVal($it['description'] ?? '')); ?></td>
                            <td><?php echo htmlspecialchars(quoViewVal($it['hsn'] ?? '')); ?></td>
                            <td><?php echo htmlspecialchars(quoViewVal($it['unit'] ?? '')); ?></td>
                            <td><?php echo htmlspecialchars(rtrim(rtrim(number_format((float) ($it['qty'] ?? 0), 2, '.', ''), '0'), '.')); ?></td>
                            <td><?php echo htmlspecialchars(number_format($linePrice, 2)); ?></td>
                            <td><?php echo htmlspecialchars(number_format((float) ($it['discount_flat'] ?? 0), 2)); ?></td>
                            <td><?php echo htmlspecialchars(number_format((float) ($it['discount_percentage'] ?? 0), 2)); ?></td>
                            <td><?php echo htmlspecialchars(number_format($lineRate, 2)); ?></td>
                            <td><?php echo htmlspecialchars(number_format($lineAmt, 2)); ?></td>
                            <td><?php echo htmlspecialchars(number_format($lineTaxable, 2)); ?></td>
                            <?php if ($showGstUi): ?>
                            <td><?php echo htmlspecialchars($gstShown); ?></td>
                            <td><?php echo htmlspecialchars(number_format($lineTax, 2)); ?></td>
                            <?php endif; ?>
                            <td><strong><?php echo htmlspecialchars(number_format($lineSub, 2)); ?></strong></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="quo-items-tfoot">
                        <?php
                        $viewTaxable = (float) ($row['taxable_total'] ?? 0);
                        $viewCash = (float) ($row['cash_discount_amount'] ?? 0);
                        $viewAdd = (float) ($row['additional_discount_amount'] ?? 0);
                        $viewTcs = (float) ($row['tcs_amount'] ?? 0);
                        $viewRound = (float) ($row['round_off'] ?? 0);
                        $viewGrand = (float) ($row['grand_total'] ?? 0);
                        $viewGrandShown = abs($viewGrand - round($viewGrand)) < 0.001
                            ? (string) (int) round($viewGrand)
                            : number_format($viewGrand, 2);
                        $sumSpan = $showGstUi ? 13 : 11;
                        ?>
                        <?php if ($viewCash > 0): ?>
                        <tr class="quo-totals-row">
                            <td colspan="<?php echo (int) $sumSpan; ?>" class="quo-totals-label">Cash Discount</td>
                            <td class="quo-totals-val"><strong><?php echo htmlspecialchars(number_format($viewCash, 2)); ?></strong></td>
                        </tr>
                        <?php endif; ?>
                        <?php if ($viewAdd > 0): ?>
                        <tr class="quo-totals-row">
                            <td colspan="<?php echo (int) $sumSpan; ?>" class="quo-totals-label">Additional Discount</td>
                            <td class="quo-totals-val"><strong><?php echo htmlspecialchars(number_format($viewAdd, 2)); ?></strong></td>
                        </tr>
                        <?php endif; ?>
                        <tr class="quo-totals-row">
                            <td colspan="<?php echo (int) $sumSpan; ?>" class="quo-totals-label">Total Taxable</td>
                            <td class="quo-totals-val"><strong><?php echo htmlspecialchars(number_format($viewTaxable > 0 ? $viewTaxable : (float) ($row['subtotal'] ?? 0), 2)); ?></strong></td>
                        </tr>
                        <?php if ($showGstUi): ?>
                        <tr class="quo-totals-row">
                            <td colspan="<?php echo (int) $sumSpan; ?>" class="quo-totals-label">GST Amount</td>
                            <td class="quo-totals-val"><strong><?php echo htmlspecialchars(number_format($viewTaxTotal, 2)); ?></strong></td>
                        </tr>
                        <?php endif; ?>
                        <?php if ($viewTcs > 0): ?>
                        <tr class="quo-totals-row">
                            <td colspan="<?php echo (int) $sumSpan; ?>" class="quo-totals-label">TCS Amount</td>
                            <td class="quo-totals-val"><strong><?php echo htmlspecialchars(number_format($viewTcs, 2)); ?></strong></td>
                        </tr>
                        <?php endif; ?>
                        <?php if ((float) ($row['freight_charges'] ?? 0) > 0): ?>
                        <tr class="quo-totals-row">
                            <td colspan="<?php echo (int) $sumSpan; ?>" class="quo-totals-label">Packing &amp; Forwarding</td>
                            <td class="quo-totals-val"><strong><?php echo htmlspecialchars(number_format((float) $row['freight_charges'], 2)); ?></strong></td>
                        </tr>
                        <?php endif; ?>
                        <?php if ((float) ($row['transport_charges'] ?? 0) > 0): ?>
                        <tr class="quo-totals-row">
                            <td colspan="<?php echo (int) $sumSpan; ?>" class="quo-totals-label">Transport</td>
                            <td class="quo-totals-val"><strong><?php echo htmlspecialchars(number_format((float) $row['transport_charges'], 2)); ?></strong></td>
                        </tr>
                        <?php endif; ?>
                        <?php if (abs($viewRound) >= 0.01): ?>
                        <tr class="quo-totals-row">
                            <td colspan="<?php echo (int) $sumSpan; ?>" class="quo-totals-label">Round Off</td>
                            <td class="quo-totals-val"><strong><?php echo htmlspecialchars(number_format(abs($viewRound), 2)); ?></strong></td>
                        </tr>
                        <?php endif; ?>
                        <tr class="quo-totals-row quo-totals-grand">
                            <td colspan="<?php echo (int) $sumSpan; ?>" class="quo-totals-label">Grand Total</td>
                            <td class="quo-totals-val"><strong><?php echo htmlspecialchars($currencySymbol . ' ' . $viewGrandShown); ?></strong></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        <?php endif; ?>
    </div>
</main>
<?php
$extraJs = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js'];
require_once __DIR__ . '/../includes/footer.php';
