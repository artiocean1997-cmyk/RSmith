<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/inward_helper.php';
require_once __DIR__ . '/../includes/vendor_helper.php';
require_once __DIR__ . '/../includes/settings.php';
require_once __DIR__ . '/../includes/letterhead_helper.php';

requireLogin();
requireAccess('inwards', 'view');
ensureInwardTables();

$id = (int) ($_GET['id'] ?? 0);
$row = $id > 0 ? getInwardRow($id) : null;
if (!$row || !canAccessInwardRecord($row)) {
    header('Location: ' . app_url('inwards/index.php'));
    exit;
}

$items = getInwardItems($id);
$isActive = dbIsStatusActive($row['status'] ?? 0);
$canDelete = $isActive && canAccess('inwards', 'delete');

$company = getCompanySettings();
$companyName = (string) ($company['company_name'] ?? 'Ocean CRM');
$letterheadHtml = renderCompanyPrintLetterheadHtml([
    'class' => 'inw-view-letterhead',
    'img_class' => 'inw-view-letterhead-img',
]);
$watermarkHtml = renderCompanyPrintWatermarkHtml(['class' => 'crm-print-watermark']);
$logoPath = getCompanyLogo();

$vendorName = trim((string) ($row['vendor_name'] ?? ''));
$vendorPhone = '';
$vendorAddress = '';
$vendorGstin = '';
$vendorId = (int) ($row['vendor_id'] ?? 0);
if ($vendorId > 0) {
    $v = getVendorRow($vendorId);
    if ($v) {
        if ($vendorName === '') {
            $vendorName = trim((string) ($v['name'] ?? ''));
            if ($vendorName === '') {
                $vendorName = trim((string) ($v['company_name'] ?? ''));
            }
        }
        $vendorPhone = trim((string) ($v['phone'] ?? ''));
        $vendorAddress = trim((string) ($v['address'] ?? ''));
        $vendorGstin = strtoupper(trim((string) ($v['gstin'] ?? '')));
    }
}

function inwViewVal($v)
{
    $v = trim((string) $v);
    return $v !== '' ? $v : '-';
}

function inwViewDate($d)
{
    $d = trim((string) $d);
    if ($d === '' || !strtotime($d)) {
        return '-';
    }
    return date('d-m-Y', strtotime($d));
}

function inwViewQty($q)
{
    $n = (float) $q;
    if (abs($n - round($n)) < 0.0005) {
        return (string) (int) round($n);
    }
    return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
}

$pageTitle = 'Inward ' . (string) ($row['inward_no'] ?? '');
$useSidebar = true;
$sidebarActive = 'inwards';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between no-print">
        <a href="<?php echo app_url('inwards/index.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to Inwards
        </a>
        <div class="toolbar-actions">
            <?php if ($canDelete): ?>
            <a href="<?php echo app_url('inwards/delete.php?id=' . $id); ?>"
               class="btn-secondary"
               onclick="return confirm('Delete inward <?php echo htmlspecialchars((string) ($row['inward_no'] ?? ''), ENT_QUOTES); ?>?');">
                <i class="fa-solid fa-trash"></i> Delete
            </a>
            <?php endif; ?>
            <a href="<?php echo app_url('inwards/print.php?id=' . $id); ?>" class="btn-primary" target="_blank" rel="noopener">
                <i class="fa-solid fa-print"></i> Print
            </a>
        </div>
    </div>

    <?php if (!$isActive): ?>
        <div class="crm-view-banner is-deleted no-print">This inward is deleted.</div>
    <?php endif; ?>

    <div class="inw-view-sheet" id="inwViewSheet">
        <?php echo $watermarkHtml; ?>
        <?php if ($letterheadHtml !== ''): ?>
            <?php echo $letterheadHtml; ?>
        <?php else: ?>
        <div class="inw-view-brand">
            <?php if ($logoPath): ?>
                <img src="<?php echo app_url($logoPath); ?>"
                     alt="<?php echo htmlspecialchars($companyName); ?>"
                     class="inw-view-logo">
            <?php else: ?>
                <div class="inw-view-company"><?php echo htmlspecialchars($companyName); ?></div>
            <?php endif; ?>
            <div class="inw-view-brand-rule"></div>
        </div>
        <?php endif; ?>

        <div class="inw-view-meta">
            <div class="inw-view-col">
                <div class="inw-view-col-title">Vendor Detail</div>
                <div class="inw-view-line"><span class="lbl">Name</span><span class="sep">:</span><span class="val"><?php echo htmlspecialchars(inwViewVal($vendorName)); ?></span></div>
                <div class="inw-view-line"><span class="lbl">Phone</span><span class="sep">:</span><span class="val"><?php echo htmlspecialchars(inwViewVal($vendorPhone)); ?></span></div>
                <div class="inw-view-line"><span class="lbl">Address</span><span class="sep">:</span><span class="val"><?php echo htmlspecialchars(inwViewVal($vendorAddress)); ?></span></div>
                <div class="inw-view-line"><span class="lbl">GSTIN</span><span class="sep">:</span><span class="val"><?php echo htmlspecialchars(inwViewVal($vendorGstin)); ?></span></div>
            </div>
            <div class="inw-view-col">
                <div class="inw-view-col-title">Transport Detail</div>
                <div class="inw-view-line"><span class="lbl">Transport By</span><span class="sep">:</span><span class="val"><?php echo htmlspecialchars(inwViewVal($row['transport_by'] ?? '')); ?></span></div>
                <div class="inw-view-line"><span class="lbl">Transporter Detail</span><span class="sep">:</span><span class="val"><?php echo htmlspecialchars(inwViewVal($row['transporter_detail'] ?? '')); ?></span></div>
            </div>
            <div class="inw-view-col">
                <div class="inw-view-col-title">Inward Detail</div>
                <div class="inw-view-line"><span class="lbl">Inward No</span><span class="sep">:</span><span class="val"><?php echo htmlspecialchars(inwViewVal($row['inward_no'] ?? '')); ?></span></div>
                <div class="inw-view-line"><span class="lbl">Inward Date</span><span class="sep">:</span><span class="val"><?php echo htmlspecialchars(inwViewDate($row['inward_date'] ?? '')); ?></span></div>
            </div>
        </div>

        <div class="inw-view-table-wrap">
            <table class="inw-view-table">
                <thead>
                    <tr>
                        <th class="col-item">Item</th>
                        <th class="col-desc">Description</th>
                        <th class="col-unit">Unit</th>
                        <th class="col-qty">Inward Quantity</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($items === []): ?>
                        <tr><td colspan="4" class="text-center" style="color:#94a3b8;">No items</td></tr>
                    <?php else: ?>
                        <?php foreach ($items as $it): ?>
                            <tr>
                                <td class="col-item"><?php echo htmlspecialchars(inwViewVal($it['product_name'] ?? '')); ?></td>
                                <td class="col-desc"><?php echo htmlspecialchars(inwViewVal($it['product_description'] ?? '')); ?></td>
                                <td class="col-unit"><?php echo htmlspecialchars(inwViewVal($it['unit'] ?? '')); ?></td>
                                <td class="col-qty"><?php echo htmlspecialchars(inwViewQty($it['qty'] ?? 0)); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>
<?php
require_once __DIR__ . '/../includes/footer.php';
