<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permission_helper.php';
require_once __DIR__ . '/../../includes/permission_modules.php';
require_once __DIR__ . '/../../includes/list_filter_ui.php';
require_once __DIR__ . '/../../includes/sales_order_report_helper.php';
require_once __DIR__ . '/../../includes/product_sales_report_helper.php';

requireLogin();
requireAccessMenu('product_sales_report', 'view');

$companies = getSalesOrderReportCompanyOptions();
$customers = getSalesOrderReportCustomerOptions();
$categories = getProductSalesReportCategoryOptions();
$subcategories = getProductSalesReportSubcategoryOptions();
$products = getProductSalesReportProductOptions();

$dateTo = date('Y-m-d');
$dateFrom = date('Y-m-01', strtotime('-5 months'));
$dateFromDisp = date('d-m-Y', strtotime($dateFrom));
$dateToDisp = date('d-m-Y', strtotime($dateTo));
$dateRangeDisp = $dateFromDisp . ' to ' . $dateToDisp;

$pageTitle = 'Product Sales Report';
$useSidebar = true;
$sidebarActive = 'product_sales_report';
$extraJs = [
    'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js',
    'assets/js/report_charts.js',
    'assets/js/product_sales_report.js',
];
require_once __DIR__ . '/../../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
        </a>
        <div class="toolbar-actions crm-list-tools">
            <?php echo crmListFilterToggleHtml('psReportFilterToggle', 'psReportFilterCard'); ?>
            <div class="crm-tool-dropdown" id="psReportSettingsMenu">
                <button type="button" class="crm-tool-btn" id="psReportSettingsBtn" title="Settings" aria-expanded="false" aria-haspopup="true">
                    <i class="fa-solid fa-gear"></i>
                </button>
                <div class="crm-tool-menu" role="menu" hidden>
                    <button type="button" class="crm-tool-menu-item" id="psReportExportExcel" role="menuitem">
                        <i class="fa-solid fa-file-excel"></i> Export Excel
                    </button>
                    <button type="button" class="crm-tool-menu-item" id="psReportPrintBtn" role="menuitem">
                        <i class="fa-solid fa-print"></i> Print
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--teal">
                <i class="fa-solid fa-boxes-stacked"></i>
            </div>
            <div>
                <h1>Product Sales Report</h1>
                <p>Customer × product sales by period</p>
            </div>
        </div>
    </div>

    <div class="data-card data-card-pad crm-filter-card" id="psReportFilterCard">
        <form id="psReportFilterForm" class="crm-filter-bar" autocomplete="off"
              data-ajax-url="<?php echo htmlspecialchars(app_url('reports/product_sales_report/ajax_data.php')); ?>"
              data-default-from="<?php echo htmlspecialchars($dateFrom); ?>"
              data-default-to="<?php echo htmlspecialchars($dateTo); ?>">
            <div class="crm-filter-grid so-report-filter-grid">
                <div class="form-group crm-filter-item">
                    <label for="flt_type">Filter by Type</label>
                    <select id="flt_type" name="type" class="form-control">
                        <option value="month" selected>Month Wise</option>
                        <option value="day">Day Wise</option>
                        <option value="year">Year Wise</option>
                    </select>
                </div>
                <div class="form-group crm-filter-item">
                    <label for="flt_date_range">Filter by Date</label>
                    <input type="text" id="flt_date_range" class="form-control" value="<?php echo htmlspecialchars($dateRangeDisp); ?>"
                           placeholder="DD-MM-YYYY to DD-MM-YYYY" autocomplete="off" readonly>
                    <input type="hidden" id="flt_date_from" name="date_from" value="<?php echo htmlspecialchars($dateFrom); ?>">
                    <input type="hidden" id="flt_date_to" name="date_to" value="<?php echo htmlspecialchars($dateTo); ?>">
                </div>
                <div class="form-group crm-filter-item">
                    <label for="flt_company">Filter by Company</label>
                    <select id="flt_company" name="company" class="form-control js-select2" data-placeholder="Select Company">
                        <option value="">Select Company</option>
                        <?php foreach ($companies as $co): ?>
                            <option value="<?php echo htmlspecialchars($co); ?>"><?php echo htmlspecialchars($co); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group crm-filter-item">
                    <label for="flt_customer_id">Filter by Customer</label>
                    <select id="flt_customer_id" name="customer_id" class="form-control js-select2" data-placeholder="Filter by Customer">
                        <option value="0">Filter by Customer</option>
                        <?php foreach ($customers as $cust): ?>
                            <option value="<?php echo (int) $cust['id']; ?>"><?php echo htmlspecialchars($cust['label']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group crm-filter-item">
                    <label for="flt_category_id">Filter by Category</label>
                    <select id="flt_category_id" name="category_id" class="form-control js-select2" data-placeholder="Filter by Category">
                        <option value="0">Filter by Category</option>
                        <?php foreach ($categories as $cid => $cname): ?>
                            <option value="<?php echo (int) $cid; ?>"><?php echo htmlspecialchars((string) $cname); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group crm-filter-item">
                    <label for="flt_subcategory_id">Filter by Sub Category</label>
                    <select id="flt_subcategory_id" name="subcategory_id" class="form-control js-select2" data-placeholder="Filter by Sub Category">
                        <option value="0">Filter by Sub Category</option>
                        <?php foreach ($subcategories as $sid => $sname): ?>
                            <option value="<?php echo (int) $sid; ?>"><?php echo htmlspecialchars((string) $sname); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group crm-filter-item">
                    <label for="flt_product_id">Filter by Product</label>
                    <select id="flt_product_id" name="product_id" class="form-control js-select2" data-placeholder="Filter by Product">
                        <option value="0">Filter by Product</option>
                        <?php foreach ($products as $pid => $pname): ?>
                            <option value="<?php echo (int) $pid; ?>"><?php echo htmlspecialchars((string) $pname); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group crm-filter-item">
                    <label for="flt_display">Display Format</label>
                    <select id="flt_display" name="display" class="form-control">
                        <option value="table" selected>Table</option>
                        <option value="chart">Chart</option>
                    </select>
                </div>
                <div class="crm-filter-actions">
                    <button type="submit" class="btn-primary"><i class="fa-solid fa-filter"></i> Apply</button>
                    <button type="button" class="btn-secondary" id="psReportFilterReset" title="Clear filters">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
            </div>
        </form>
    </div>

    <div class="data-card data-card-pad so-report-table-wrap" id="psReportTableCard">
        <div class="so-report-scroll" id="psReportPrintArea">
            <table class="so-report-table ps-report-table" id="psReportTable">
                <thead>
                    <tr>
                        <th rowspan="2">SR NO</th>
                        <th rowspan="2">CUSTOMER NAME</th>
                        <th rowspan="2">PRODUCT NAME</th>
                        <th rowspan="2" class="num">PRICE</th>
                        <th rowspan="2" class="num">QTY</th>
                    </tr>
                    <tr></tr>
                </thead>
                <tbody>
                    <tr><td colspan="5" class="so-report-empty">Loading…</td></tr>
                </tbody>
                <tfoot></tfoot>
            </table>
        </div>
    </div>

    <div class="data-card data-card-pad crm-report-chart-card" id="psReportChartCard" hidden>
        <div class="crm-report-chart-head">
            <h2 class="crm-report-chart-title">Sales by Period</h2>
            <p class="crm-report-chart-sub">Price &amp; quantity totals</p>
        </div>
        <div class="crm-report-chart-canvas-wrap">
            <canvas id="psReportChartPeriod"></canvas>
        </div>
        <div class="crm-report-chart-head crm-report-chart-head--mt">
            <h2 class="crm-report-chart-title">Top Products</h2>
        </div>
        <div class="crm-report-chart-canvas-wrap">
            <canvas id="psReportChartProducts"></canvas>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
