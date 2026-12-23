<?php
/**
 * Industry CRM Dashboard — sales, stock, monthly ops
 */

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/permission_helper.php';
require_once __DIR__ . '/includes/dashboard_helper.php';

requireLogin();

$canInquiryView = dashboardCan('inquiry');
$canQuotation = dashboardCan('quotation');
$canSalesOrders = dashboardCan('sales_orders');
$canDispatch = dashboardCan('dispatch');
$canPO = dashboardCan('purchase_orders');
$canStock = dashboardCan('product_stock');
$showStockCard = isAdmin();
$canExpenses = dashboardCan('expenses');
$canLeave = dashboardCan('leave_applications');

if (!function_exists('getBrandColor')) {
    require_once __DIR__ . '/includes/settings.php';
}
if ($canInquiryView && !function_exists('inquiryStatusBadge')) {
    require_once __DIR__ . '/includes/inquiry_helper.php';
}

$period = dashboardPeriod();
$dash = getDashboardData($period);
$periodKpis = $dash['period_kpis'] ?? [];
$kpis = $dash['kpis'] ?? [];
$chart = $dash['chart'] ?? ['labels' => [], 'sales' => [], 'orders' => []];
$pipeline = $dash['pipeline'] ?? ['title' => 'Pipeline', 'labels' => [], 'values' => [], 'colors' => [], 'total' => 0];
$stockRows = $dash['stock_rows'] ?? [];
$monthSummary = $dash['month_summary'] ?? [];
$recentOrders = $dash['recent_orders'] ?? [];
$inqRecent = $dash['inquiry']['recent'] ?? [];
$fuDash = $dash['followups'] ?? ['can_view' => false, 'today_count' => 0, 'overdue_count' => 0, 'today_rows' => []];
$canViewFollowupsDash = !empty($fuDash['can_view']);
$fuTodayCount = (int) ($fuDash['today_count'] ?? 0);
$fuOverdueCount = (int) ($fuDash['overdue_count'] ?? 0);
$fuTodayRows = is_array($fuDash['today_rows'] ?? null) ? $fuDash['today_rows'] : [];
$autoPunch = $dash['auto_punches'] ?? ['can_view' => false, 'count' => 0, 'rows' => []];

$pageTitle = 'Dashboard';
$extraJs = [
    'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js',
    'assets/js/dashboard.js',
];
$useSidebar = true;
$sidebarActive = 'dashboard';
require_once __DIR__ . '/includes/header.php';

$userLabel = function_exists('getUserName') ? getUserName() : 'User';
$hour = (int) date('G');
if ($hour < 12) {
    $greet = 'Good Morning';
} elseif ($hour < 17) {
    $greet = 'Good Afternoon';
} else {
    $greet = 'Good Evening';
}
$roleLabel = function_exists('getUserRoleLabel') ? getUserRoleLabel() : '';
$company = function_exists('getCompanyName') ? getCompanyName() : 'CRM';
?>

<main class="dashboard-main dash-workspace ind-dash">
    <header class="ind-top">
        <div class="ind-top-copy">
            <h1><?php echo htmlspecialchars($greet); ?>, <?php echo htmlspecialchars($userLabel); ?></h1>
            <p>
                <?php echo htmlspecialchars($company); ?>
                <?php if ($roleLabel !== ''): ?> · <?php echo htmlspecialchars($roleLabel); ?><?php endif; ?>
                · <?php echo htmlspecialchars(date('d M Y · H:i')); ?>
            </p>
        </div>
    </header>

    <form class="ind-period-bar" method="get" action="<?php echo app_url('dashboard.php'); ?>">
        <label for="dashMonth"><i class="fa-regular fa-calendar"></i> Month</label>
        <input type="month" id="dashMonth" name="month"
               value="<?php echo htmlspecialchars($period['value']); ?>"
               max="<?php echo htmlspecialchars(date('Y-m')); ?>"
               onchange="this.form.submit()">
        <?php if (!$period['is_current']): ?>
        <a class="ind-btn" href="<?php echo app_url('dashboard.php'); ?>">Current month</a>
        <?php endif; ?>
    </form>

    <?php foreach (['is-period' => $periodKpis, '' => $kpis] as $kpiRowClass => $kpiGroup): ?>
    <?php if ($kpiGroup !== []): ?>
    <section class="ind-kpi-row <?php echo count($kpiGroup) < 4 ? 'is-period' : $kpiRowClass; ?>">
        <?php foreach ($kpiGroup as $i => $kpi):
            $href = (string) ($kpi['href'] ?? '#');
            $tag = ($href !== '' && $href !== '#') ? 'a' : 'div';
            $tone = (string) ($kpi['tone'] ?? 'plain');
        ?>
        <<?php echo $tag; ?>
            class="ind-kpi <?php echo $tone === 'primary' ? 'is-primary' : ''; ?>"
            <?php if ($tag === 'a'): ?>href="<?php echo htmlspecialchars($href); ?>"<?php endif; ?>>
            <span class="ind-kpi-lab"><?php echo htmlspecialchars((string) ($kpi['label'] ?? '')); ?></span>
            <strong class="ind-kpi-val"><?php echo htmlspecialchars((string) ($kpi['value'] ?? '0')); ?></strong>
            <?php if (!empty($kpi['hint'])): ?>
            <span class="ind-kpi-hint"><?php echo htmlspecialchars((string) $kpi['hint']); ?></span>
            <?php endif; ?>
        </<?php echo $tag; ?>>
        <?php endforeach; ?>
    </section>
    <?php endif; ?>
    <?php endforeach; ?>

    <?php if ($canViewFollowupsDash): ?>
    <section class="ind-card ind-followups-card">
        <div class="ind-card-head">
            <h2>Today's Follow-ups</h2>
            <div class="ind-followups-head-meta">
                <span class="ind-fu-pill"><?php echo $fuTodayCount; ?> today</span>
                <?php if ($fuOverdueCount > 0): ?>
                <a class="ind-fu-pill is-overdue" href="<?php echo app_url('inquiry/followups.php?status=overdue'); ?>">
                    <?php echo $fuOverdueCount; ?> overdue
                </a>
                <?php endif; ?>
                <a href="<?php echo app_url('inquiry/followups.php?status=today'); ?>">View all</a>
            </div>
        </div>
        <div class="ind-table-wrap">
            <table class="ind-table">
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Type</th>
                        <th>Ref</th>
                        <th>Customer</th>
                        <th>Status</th>
                        <th>Details</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($fuTodayRows === []): ?>
                    <tr><td colspan="7" class="ind-empty">No follow-ups for today.</td></tr>
                <?php else: ?>
                    <?php foreach ($fuTodayRows as $fu):
                        $fuType = strtolower((string) ($fu['followup_type_norm'] ?? 'inquiry'));
                        $fuTime = trim((string) ($fu['follow_up_time'] ?? ''));
                        $fuTimeLabel = ($fuTime !== '' && preg_match('/^\d{2}:\d{2}/', $fuTime))
                            ? substr($fuTime, 0, 5)
                            : '—';
                        $openUrl = $fuType === 'customer'
                            ? app_url('customers/view.php?id=' . (int) ($fu['customer_id'] ?? 0))
                            : app_url('inquiry/view.php?id=' . (int) ($fu['inquiry_id'] ?? 0));
                        $detail = trim((string) ($fu['follow_up_details'] ?? ''));
                        if (function_exists('mb_strlen') && mb_strlen($detail) > 80) {
                            $detail = mb_substr($detail, 0, 80) . '…';
                        } elseif (strlen($detail) > 80) {
                            $detail = substr($detail, 0, 80) . '…';
                        }
                    ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($fuTimeLabel); ?></strong></td>
                        <td><?php echo $fuType === 'customer' ? 'Customer' : 'Inquiry'; ?></td>
                        <td><span class="code-badge"><?php echo htmlspecialchars((string) ($fu['ref_no'] ?? '—')); ?></span></td>
                        <td>
                            <strong><?php echo htmlspecialchars((string) ($fu['customer_name'] ?? '—')); ?></strong>
                            <?php if (!empty($fu['company_name'])): ?>
                                <span class="ind-sub"><?php echo htmlspecialchars((string) $fu['company_name']); ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars((string) ($fu['fu_status_name'] ?? '—')); ?></td>
                        <td><?php echo htmlspecialchars($detail !== '' ? $detail : '—'); ?></td>
                        <td class="num">
                            <a class="ind-go" href="<?php echo htmlspecialchars($openUrl); ?>" title="Open">
                                <i class="fa-solid fa-arrow-up-right-from-square"></i>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php endif; ?>

    <?php if (!empty($autoPunch['can_view'])): ?>
    <section class="ind-card ind-followups-card">
        <div class="ind-card-head">
            <h2>Auto Punch Out Attendance</h2>
            <div class="ind-followups-head-meta">
                <span class="ind-fu-pill"><?php echo (int) $autoPunch['count']; ?> in <?php echo htmlspecialchars($period['label']); ?></span>
                <a href="<?php echo app_url('attendance/index.php'); ?>">View all</a>
            </div>
        </div>
        <div class="ind-table-wrap">
            <table class="ind-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Employee</th>
                        <th>Check In</th>
                        <th>Check Out</th>
                        <th>Working Time</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($autoPunch['rows'])): ?>
                    <tr><td colspan="6" class="ind-empty">No auto punch out in <?php echo htmlspecialchars($period['label']); ?>.</td></tr>
                <?php else: ?>
                    <?php foreach ($autoPunch['rows'] as $ap):
                        $apDate = !empty($ap['attendance_date']) ? date('d-m-Y', strtotime((string) $ap['attendance_date'])) : '—';
                        $apIn = !empty($ap['check_in']) ? substr((string) $ap['check_in'], 0, 5) : '—';
                        $apOut = !empty($ap['check_out']) ? substr((string) $ap['check_out'], 0, 5) : '—';
                        $apWork = !empty($ap['working_time']) ? substr((string) $ap['working_time'], 0, 5) : '—';
                        $apAttId = (int) ($ap['attendance_id'] ?? 0);
                    ?>
                    <tr>
                        <td class="ind-nowrap"><?php echo htmlspecialchars($apDate); ?></td>
                        <td>
                            <strong><?php echo htmlspecialchars((string) ($ap['full_name'] ?? '—')); ?></strong>
                            <?php if (!empty($ap['employee_code'])): ?>
                                <span class="ind-sub"><?php echo htmlspecialchars((string) $ap['employee_code']); ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($apIn); ?></td>
                        <td><strong><?php echo htmlspecialchars($apOut); ?></strong></td>
                        <td><?php echo htmlspecialchars($apWork); ?></td>
                        <td class="num">
                            <?php if ($apAttId > 0): ?>
                            <a class="ind-go" href="<?php echo app_url('attendance/edit.php?id=' . $apAttId); ?>" title="Open">
                                <i class="fa-solid fa-arrow-up-right-from-square"></i>
                            </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php endif; ?>

    <section class="ind-mid">
        <div class="ind-card ind-chart-card">
            <div class="ind-card-head">
                <h2>Month Wise Sales</h2>
                <span>Last 12 months</span>
            </div>
            <div class="ind-chart-wrap">
                <?php if (empty($chart['labels'])): ?>
                    <p class="ind-empty">No sales data yet.</p>
                <?php else: ?>
                    <canvas id="indSalesChart" height="120"></canvas>
                <?php endif; ?>
            </div>
        </div>

        <div class="ind-card ind-donut-card">
            <div class="ind-card-head">
                <h2><?php echo htmlspecialchars((string) ($pipeline['title'] ?? 'Pipeline')); ?></h2>
                <span>Live mix</span>
            </div>
            <div class="ind-donut-wrap">
                <?php if (empty($pipeline['labels'])): ?>
                    <p class="ind-empty">No pipeline data yet.</p>
                <?php else: ?>
                    <div class="ind-donut-canvas-box">
                        <canvas id="indPipelineChart"></canvas>
                        <div class="ind-donut-center">
                            <strong id="indPipeTotal"><?php echo (int) ($pipeline['total'] ?? 0); ?></strong>
                            <span>Total</span>
                        </div>
                    </div>
                    <ul class="ind-donut-legend" id="indPipeLegend"></ul>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section class="ind-bottom<?php echo $showStockCard ? '' : ' is-two'; ?>">
        <?php if ($showStockCard): ?>
        <div class="ind-card">
            <div class="ind-card-head">
                <h2>Stock Available</h2>
                <?php if ($canStock): ?>
                <a href="<?php echo app_url('product_stock/index.php'); ?>">View all</a>
                <?php endif; ?>
            </div>
            <div class="ind-table-wrap">
                <table class="ind-table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Warehouse</th>
                            <th class="num">Qty</th>
                            <th class="num">Value</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if ($stockRows === []): ?>
                        <tr><td colspan="4" class="ind-empty">No stock available.</td></tr>
                    <?php else: ?>
                        <?php foreach ($stockRows as $sr): ?>
                        <tr>
                            <td>
                                <strong><?php echo htmlspecialchars((string) $sr['product']); ?></strong>
                                <?php if (!empty($sr['unit'])): ?>
                                    <span class="ind-unit"><?php echo htmlspecialchars((string) $sr['unit']); ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars((string) $sr['warehouse']); ?></td>
                            <td class="num is-ok"><?php echo htmlspecialchars(number_format((float) $sr['qty'], 2)); ?></td>
                            <td class="num"><?php echo htmlspecialchars(dashboardMoney($sr['amount'] ?? 0)); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <div class="ind-card">
            <div class="ind-card-head">
                <h2><?php echo $canSalesOrders ? 'Recent Sales Orders' : 'Recent Inquiries'; ?></h2>
                <?php if ($canSalesOrders): ?>
                <a href="<?php echo app_url('sales_orders/index.php'); ?>">View all</a>
                <?php elseif ($canInquiryView): ?>
                <a href="<?php echo app_url('inquiry/index.php'); ?>">View all</a>
                <?php endif; ?>
            </div>
            <div class="ind-table-wrap">
                <?php if ($canSalesOrders): ?>
                <table class="ind-table">
                    <thead>
                        <tr>
                            <th>SO No</th>
                            <th>Date</th>
                            <th>Customer</th>
                            <th class="num">Basic</th>
                            <th class="num">Total</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if ($recentOrders === []): ?>
                        <tr><td colspan="6" class="ind-empty">No sales orders yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recentOrders as $so):
                            $sid = (int) ($so['id'] ?? 0);
                            $d = !empty($so['sales_order_date']) ? date('d-m-Y', strtotime((string) $so['sales_order_date'])) : '—';
                        ?>
                        <tr>
                            <td><span class="code-badge"><?php echo htmlspecialchars((string) ($so['sales_order_no'] ?? '')); ?></span></td>
                            <td class="ind-nowrap"><?php echo htmlspecialchars($d); ?></td>
                            <td>
                                <strong><?php echo htmlspecialchars((string) ($so['customer_name'] ?? '')); ?></strong>
                                <?php if (!empty($so['company_name'])): ?>
                                    <span class="ind-sub"><?php echo htmlspecialchars((string) $so['company_name']); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="num"><?php echo htmlspecialchars(dashboardMoney($so['subtotal'] ?? 0)); ?></td>
                            <td class="num is-strong"><?php echo htmlspecialchars(dashboardMoney($so['grand_total'] ?? 0)); ?></td>
                            <td class="num">
                                <a class="ind-go" href="<?php echo app_url('sales_orders/view.php?id=' . $sid); ?>" title="Open">
                                    <i class="fa-solid fa-arrow-up-right-from-square"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <table class="ind-table">
                    <thead>
                        <tr>
                            <th>Inquiry</th>
                            <th>Date</th>
                            <th>Customer</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if ($inqRecent === []): ?>
                        <tr><td colspan="5" class="ind-empty">No inquiries yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($inqRecent as $r):
                            $rid = (int) ($r['id'] ?? 0);
                            $d = !empty($r['inquiry_date']) ? date('d-m-Y', strtotime((string) $r['inquiry_date'])) : '—';
                        ?>
                        <tr>
                            <td><span class="code-badge"><?php echo htmlspecialchars((string) ($r['inquiry_no'] ?? '')); ?></span></td>
                            <td class="ind-nowrap"><?php echo htmlspecialchars($d); ?></td>
                            <td>
                                <strong><?php echo htmlspecialchars((string) ($r['customer_name'] ?? '')); ?></strong>
                                <?php if (!empty($r['company_name'])): ?>
                                    <span class="ind-sub"><?php echo htmlspecialchars((string) $r['company_name']); ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo inquiryStatusBadge((int) ($r['inquiry_status_id'] ?? 0)); ?></td>
                            <td class="num">
                                <a class="ind-go" href="<?php echo app_url('inquiry/view.php?id=' . $rid); ?>"><i class="fa-solid fa-arrow-up-right-from-square"></i></a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>

        <div class="ind-card">
            <div class="ind-card-head">
                <h2>Month Wise Sales Summary</h2>
            </div>
            <div class="ind-table-wrap">
                <table class="ind-table">
                    <thead>
                        <tr>
                            <th>Month</th>
                            <th class="num">SO</th>
                            <th class="num">Qty</th>
                            <th class="num">Basic</th>
                            <th class="num">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if ($monthSummary === []): ?>
                        <tr><td colspan="5" class="ind-empty">No monthly summary.</td></tr>
                    <?php else: ?>
                        <?php foreach ($monthSummary as $ms): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars((string) $ms['month']); ?></strong></td>
                            <td class="num"><?php echo (int) ($ms['orders'] ?? 0); ?></td>
                            <td class="num"><?php echo htmlspecialchars(number_format((float) ($ms['qty'] ?? 0), 2)); ?></td>
                            <td class="num"><?php echo htmlspecialchars(dashboardMoney($ms['basic'] ?? 0)); ?></td>
                            <td class="num is-strong"><?php echo htmlspecialchars(dashboardMoney($ms['total'] ?? 0)); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</main>

<script>
window.IND_DASH_CHART = <?php echo json_encode([
    'labels' => $chart['labels'] ?? [],
    'sales' => $chart['sales'] ?? [],
    'orders' => $chart['orders'] ?? [],
    'brand' => function_exists('getBrandColor') ? getBrandColor() : '#ea5e20',
], JSON_UNESCAPED_UNICODE); ?>;
window.IND_DASH_PIPELINE = <?php echo json_encode([
    'title' => $pipeline['title'] ?? 'Pipeline',
    'labels' => $pipeline['labels'] ?? [],
    'values' => $pipeline['values'] ?? [],
    'colors' => $pipeline['colors'] ?? [],
    'total' => (int) ($pipeline['total'] ?? 0),
], JSON_UNESCAPED_UNICODE); ?>;
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
