<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permission_helper.php';
require_once __DIR__ . '/../../includes/permission_modules.php';
require_once __DIR__ . '/../../includes/list_filter_ui.php';
require_once __DIR__ . '/../../includes/customer_helper.php';
require_once __DIR__ . '/../../includes/sales_order_report_helper.php';

requireLogin();
requireAccessMenu('sales_order_report', 'view');

$customerTypes = getCustomerTypeOptions();
$companies = getSalesOrderReportCompanyOptions();
$customers = getSalesOrderReportCustomerOptions();

$dateTo = date('Y-m-d');
$dateFrom = date('Y-m-01', strtotime('-5 months'));
$dateFromDisp = date('d-m-Y', strtotime($dateFrom));
$dateToDisp = date('d-m-Y', strtotime($dateTo));
$dateRangeDisp = $dateFromDisp . ' to ' . $dateToDisp;

$pageTitle = 'Sales Order Report';
$useSidebar = true;
$sidebarActive = 'sales_order_report';
$extraJs = [
    'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js',
    'assets/js/report_charts.js',
    'assets/js/sales_order_report.js',
];
require_once __DIR__ . '/../../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
        </a>
        <div class="toolbar-actions crm-list-tools">
            <?php echo crmListFilterToggleHtml('soReportFilterToggle', 'soReportFilterCard'); ?>
            <div class="crm-tool-dropdown" id="soReportSettingsMenu">
                <button type="button" class="crm-tool-btn" id="soReportSettingsBtn" title="Settings" aria-expanded="false" aria-haspopup="true">
                    <i class="fa-solid fa-gear"></i>
                </button>
                <div class="crm-tool-menu" role="menu" hidden>
                    <button type="button" class="crm-tool-menu-item" id="soReportExportExcel" role="menuitem">
                        <i class="fa-solid fa-file-excel"></i> Export Excel
                    </button>
                    <button type="button" class="crm-tool-menu-item" id="soReportPrintBtn" role="menuitem">
                        <i class="fa-solid fa-print"></i> Print
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--teal">
                <i class="fa-solid fa-chart-column"></i>
            </div>
            <div>
                <h1>Sales Order Report</h1>
                <p>Customer-wise sales matrix by period</p>
            </div>
        </div>
    </div>

    <div class="data-card data-card-pad crm-filter-card" id="soReportFilterCard">
        <form id="soReportFilterForm" class="crm-filter-bar" autocomplete="off"
              data-ajax-url="<?php echo htmlspecialchars(app_url('reports/sales_order_report/ajax_data.php')); ?>"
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
                    <label for="flt_customer_type_id">Filter by Customer Type</label>
                    <select id="flt_customer_type_id" name="customer_type_id" class="form-control js-select2" data-placeholder="Filter by Customer Type">
                        <option value="0">Filter by Customer Type</option>
                        <?php foreach ($customerTypes as $tid => $tname): ?>
                            <option value="<?php echo (int) $tid; ?>"><?php echo htmlspecialchars((string) $tname); ?></option>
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
                    <label for="flt_display">Display Format</label>
                    <select id="flt_display" name="display" class="form-control">
                        <option value="table" selected>Table</option>
                        <option value="chart">Chart</option>
                    </select>
                </div>
                <div class="crm-filter-actions">
                    <button type="submit" class="btn-primary"><i class="fa-solid fa-filter"></i> Apply</button>
                    <button type="button" class="btn-secondary" id="soReportFilterReset" title="Clear filters">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
            </div>
        </form>
    </div>

    <div class="data-card data-card-pad so-report-table-wrap" id="soReportTableCard">
        <div class="so-report-scroll" id="soReportPrintArea">
            <table class="so-report-table" id="soReportTable">
                <thead>
                    <tr>
                        <th>SR NO</th>
                        <th>CUSTOMER NAME</th>
                        <th>TOTAL SALES</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td colspan="3" class="so-report-empty">Loading…</td></tr>
                </tbody>
                <tfoot></tfoot>
            </table>
        </div>
    </div>

    <div class="data-card data-card-pad crm-report-chart-card" id="soReportChartCard" hidden>
        <div class="crm-report-chart-head">
            <h2 class="crm-report-chart-title">Sales by Period</h2>
            <p class="crm-report-chart-sub" id="soReportChartSub">Total sales across selected months</p>
        </div>
        <div class="crm-report-chart-canvas-wrap">
            <canvas id="soReportChart"></canvas>
        </div>
        <div class="crm-report-chart-head crm-report-chart-head--mt">
            <h2 class="crm-report-chart-title">Top Customers</h2>
        </div>
        <div class="crm-report-chart-canvas-wrap">
            <canvas id="soReportChartCustomers"></canvas>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
