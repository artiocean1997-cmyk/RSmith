<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/price_list_helper.php';

requireLogin();
requireAccess('price_list', 'view');
ensurePriceListTables();

$id = (int) ($_GET['id'] ?? 0);
$row = $id > 0 ? getPriceListRow($id) : null;
if (!$row || !canAccessPriceListRecord($row)) {
    header('Location: ' . app_url('price_list/index.php'));
    exit;
}
$items = getPriceListItems($id);
$pageTitle = 'View Price List';
$useSidebar = true;
$sidebarActive = 'price_list';
require_once __DIR__ . '/../includes/header.php';
$fmt = static function ($n) {
    return number_format((float) $n, 2, '.', '');
};
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('price_list/index.php'); ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back</a>
        <?php if (canAccess('price_list', 'edit') && dbIsStatusActive($row['status'] ?? 0)): ?>
        <a href="<?php echo app_url('price_list/edit.php?id=' . $id); ?>" class="btn-primary"><i class="fa-solid fa-pen"></i> Edit</a>
        <?php endif; ?>
    </div>
    <div class="data-card data-card-pad">
        <div class="pl-set-header">
            <h1 class="crm-form-section-title m-0">
                Set Price List of <?php echo htmlspecialchars((string) ($row['title'] ?? '')); ?>
            </h1>
            <p class="pl-set-sub">
                <strong>No:</strong> <?php echo htmlspecialchars((string) ($row['price_list_no'] ?? '')); ?>
            </p>
        </div>
        <div class="table-wrap pl-items-wrap">
            <table class="data-table pl-set-table w-full">
                <thead>
                    <tr>
                        <th class="pl-col-sr">Sr. No.</th>
                        <th class="pl-col-cat">Category &gt; Subcategory</th>
                        <th class="pl-col-name">Product Name</th>
                        <th class="pl-col-price">Price</th>
                        <th class="pl-col-selling">Discounted Selling Price</th>
                        <th class="pl-col-disc">Discounted Value</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($items === []): ?>
                    <tr class="pl-empty-row"><td colspan="6" class="pl-empty-cell">No products in this price list.</td></tr>
                <?php else: ?>
                    <?php foreach ($items as $i => $it):
                        $base = (float) ($it['base_price'] ?? 0);
                        $gst = (float) ($it['gst_rate'] ?? 0);
                        $rate = (float) ($it['rate'] ?? 0);
                        $disc = (float) ($it['discount_percent'] ?? 0);
                        $inclusive = round($base * (1 + $gst / 100), 2);
                        $discAmt = max(0, round($base - $rate, 2));
                        $cat = trim((string) ($it['category_name'] ?? ''));
                        $sub = trim((string) ($it['subcategory_name'] ?? ''));
                        $code = trim((string) ($it['product_code'] ?? ''));
                        ?>
                    <tr>
                        <td class="pl-col-sr"><span class="crm-sr"><?php echo (int) $i + 1; ?></span></td>
                        <td class="pl-col-cat">
                            <div class="pl-cat-stack">
                                <span class="pl-cat-main"><?php echo htmlspecialchars($cat !== '' ? $cat : '—'); ?></span>
                                <?php if ($sub !== ''): ?><span class="pl-cat-sub"><?php echo htmlspecialchars($sub); ?></span><?php endif; ?>
                            </div>
                        </td>
                        <td class="pl-col-name">
                            <div class="pl-prod-meta">
                                <div><span class="pl-meta-label">Name:</span> <?php echo htmlspecialchars((string) ($it['product_name'] ?? '')); ?></div>
                                <div><span class="pl-meta-label">Code:</span> <?php echo htmlspecialchars($code !== '' ? $code : '—'); ?></div>
                            </div>
                        </td>
                        <td class="pl-col-price">
                            <div class="pl-price-meta">
                                <div class="pl-price-base"><?php echo htmlspecialchars($fmt($base)); ?></div>
                                <div class="pl-price-inc">Include: <?php echo htmlspecialchars($fmt($inclusive)); ?> (GST <?php echo htmlspecialchars(rtrim(rtrim($fmt($gst), '0'), '.') ?: '0'); ?>%)</div>
                            </div>
                        </td>
                        <td class="pl-col-selling"><strong><?php echo htmlspecialchars($fmt($rate)); ?></strong></td>
                        <td class="pl-col-disc">
                            <div class="pl-disc-meta">
                                <div><span class="pl-meta-label">Discount Amount:</span> <?php echo htmlspecialchars($fmt($discAmt)); ?></div>
                                <div><span class="pl-meta-label">Discount Percentage:</span> <?php echo htmlspecialchars($fmt($disc)); ?>%</div>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php';
