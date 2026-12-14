<?php
/**
 * Industry CRM dashboard — sales / stock / monthly ops data.
 */

function dashboardCan($module, $action = 'view')
{
    if (!function_exists('isAdmin')) {
        require_once __DIR__ . '/auth.php';
    }
    if (!function_exists('canAccess')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    return isAdmin() || canAccess($module, $action);
}

function dashboardTableExists(mysqli $conn, $table)
{
    if (!function_exists('dbTableExists')) {
        require_once __DIR__ . '/dbsync.php';
    }
    return dbTableExists($conn, $table);
}

function dashboardCount(mysqli $conn, $sql)
{
    $res = @$conn->query($sql);
    if ($res && ($row = $res->fetch_assoc())) {
        return (int) ($row['c'] ?? 0);
    }
    return 0;
}

function dashboardSum(mysqli $conn, $sql)
{
    $res = @$conn->query($sql);
    if ($res && ($row = $res->fetch_assoc())) {
        return (float) ($row['s'] ?? 0);
    }
    return 0.0;
}

function dashboardUserScopeSql($module, $userCol = 'created_by', $assignCol = null)
{
    if (isAdmin() || canAccess($module, 'all_data')) {
        return '';
    }
    if (!canAccess($module, 'personal_data') && !canAccess($module, 'view')) {
        return ' AND 1=0';
    }
    if (!function_exists('teamScopeSqlAny')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    $cols = [$userCol];
    if ($assignCol) {
        $cols[] = $assignCol;
    }
    return ' AND ' . teamScopeSqlAny($cols);
}

function dashboardMoney($amount)
{
    return '₹ ' . number_format((float) $amount, 2);
}

/**
 * Indian FY start (Apr 1) as Y-m-d.
 */
function dashboardFyStartDate($refTs = null)
{
    $ts = $refTs ?? time();
    $y = (int) date('Y', $ts);
    $m = (int) date('n', $ts);
    if ($m < 4) {
        $y--;
    }
    return sprintf('%04d-04-01', $y);
}

function dashboardFyLabel($refTs = null)
{
    $ts = $refTs ?? time();
    $y = (int) date('Y', $ts);
    $m = (int) date('n', $ts);
    if ($m < 4) {
        $y--;
    }
    $a = substr((string) $y, -2);
    $b = substr((string) ($y + 1), -2);
    return 'FY ' . $a . '-' . $b;
}

/**
 * Today + overdue follow-ups for dashboard (scoped like Follow-Ups list).
 *
 * @return array{can_view:bool,today_count:int,overdue_count:int,today_rows:array<int,array<string,mixed>>}
 */
function dashboardFollowUpStats(mysqli $conn, $todayEsc)
{
    $out = [
        'can_view' => false,
        'today_count' => 0,
        'overdue_count' => 0,
        'today_rows' => [],
    ];
    $canInq = dashboardCan('inquiry') || dashboardCan('followups');
    $canCust = dashboardCan('customers');
    if (!$canInq && !$canCust) {
        return $out;
    }
    if (!dashboardTableExists($conn, 'inquiry_follow_ups')) {
        return $out;
    }
    $out['can_view'] = true;
    $todayEsc = $conn->real_escape_string((string) $todayEsc);
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    $isAdm = function_exists('isAdmin') && isAdmin();
    $typeExpr = "IFNULL(NULLIF(TRIM(f.followup_type), ''), 'inquiry')";

    $parentParts = [];
    if ($canInq) {
        $inqAccess = "i.id IS NOT NULL AND i.status = 'active'";
        if (!$isAdm) {
            $inqAccess .= ' AND (i.assign_to = ' . $userId . ' OR i.created_by = ' . $userId . ')';
        }
        $parentParts[] = '(' . $typeExpr . " = 'inquiry' AND " . $inqAccess . ')';
    }
    if ($canCust) {
        $custAccess = "c.id IS NOT NULL AND c.status = 'active'";
        if (!$isAdm) {
            if (!function_exists('teamScopeSql')) {
                require_once __DIR__ . '/permission_helper.php';
            }
            $custAccess .= ' AND ' . teamScopeSql('c.created_by');
        }
        $parentParts[] = '(' . $typeExpr . " = 'customer' AND " . $custAccess . ')';
    }
    if ($parentParts === []) {
        return $out;
    }
    $parentSql = '(' . implode(' OR ', $parentParts) . ')';
    $baseFrom = "FROM inquiry_follow_ups f
        LEFT JOIN inquiries i ON i.id = f.inquiry_id AND {$typeExpr} = 'inquiry'
        LEFT JOIN customers c ON c.id = f.customer_id AND {$typeExpr} = 'customer'
        WHERE f.status = 'active' AND {$parentSql}";

    $out['today_count'] = dashboardCount(
        $conn,
        "SELECT COUNT(*) AS c {$baseFrom} AND f.follow_up_date = '{$todayEsc}'"
    );
    $out['overdue_count'] = dashboardCount(
        $conn,
        "SELECT COUNT(*) AS c {$baseFrom} AND f.follow_up_date < '{$todayEsc}'"
    );

    $sql = "SELECT f.id, f.follow_up_date, f.follow_up_time, f.follow_up_details, f.inquiry_id, f.customer_id,
                   {$typeExpr} AS followup_type_norm,
                   CASE WHEN {$typeExpr} = 'customer' THEN c.customer_code ELSE i.inquiry_no END AS ref_no,
                   CASE WHEN {$typeExpr} = 'customer' THEN c.customer_name ELSE i.customer_name END AS customer_name,
                   CASE WHEN {$typeExpr} = 'customer' THEN c.company_name ELSE i.company_name END AS company_name,
                   CASE WHEN {$typeExpr} = 'customer' THEN c.phone ELSE i.phone END AS phone,
                   fs.name AS fu_status_name
            FROM inquiry_follow_ups f
            LEFT JOIN inquiries i ON i.id = f.inquiry_id AND {$typeExpr} = 'inquiry'
            LEFT JOIN customers c ON c.id = f.customer_id AND {$typeExpr} = 'customer'
            LEFT JOIN master_follow_up_statuses fs ON fs.id = f.follow_up_status_id AND fs.status = 'active'
            WHERE f.status = 'active'
              AND {$parentSql}
              AND f.follow_up_date = '{$todayEsc}'
            ORDER BY IFNULL(f.follow_up_time, '99:99:99') ASC, f.id ASC
            LIMIT 20";
    $res = @$conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $out['today_rows'][] = $row;
        }
    }
    return $out;
}

/**
 * @return array<string,mixed>
 */
function getDashboardData()
{
    $conn = getDBConnection();
    $today = $conn->real_escape_string(date('Y-m-d'));
    $monthStart = $conn->real_escape_string(date('Y-m-01'));
    $fyStart = $conn->real_escape_string(dashboardFyStartDate());
    $fyLabel = dashboardFyLabel();

    $data = [
        'kpis' => [],
        'chart' => [
            'labels' => [],
            'sales' => [],
            'orders' => [],
        ],
        'pipeline' => [
            'title' => 'Inquiry Pipeline',
            'labels' => [],
            'values' => [],
            'colors' => [],
            'total' => 0,
        ],
        'month_summary' => [],
        'stock_rows' => [],
        'recent_orders' => [],
        'inquiry' => [
            'recent' => [],
            'by_status' => [],
            'follow_up' => 0,
            'open' => 0,
            'total' => 0,
        ],
        'followups' => [
            'today_count' => 0,
            'overdue_count' => 0,
            'today_rows' => [],
        ],
        'pending' => [
            'expenses' => [],
            'leaves' => [],
        ],
    ];

    $soScope = dashboardCan('sales_orders') ? dashboardUserScopeSql('sales_orders', 'created_by') : ' AND 1=0';
    $poScope = dashboardCan('purchase_orders') ? dashboardUserScopeSql('purchase_orders', 'created_by') : ' AND 1=0';
    $qScope = dashboardCan('quotation') ? dashboardUserScopeSql('quotation', 'created_by') : ' AND 1=0';
    $dScope = dashboardCan('dispatch') ? dashboardUserScopeSql('dispatch', 'created_by') : ' AND 1=0';
    $inqScope = dashboardCan('inquiry') ? dashboardUserScopeSql('inquiry', 'created_by', 'assign_to') : ' AND 1=0';

    $fySales = 0.0;
    $monthSales = 0.0;
    $soCount = 0;
    $quoteTotal = 0.0;
    $poPendingAmt = 0.0;
    $poPendingCnt = 0;
    $stockQty = 0.0;
    $stockSkus = 0;
    $stockValue = 0.0;
    $dispatchMonth = 0;
    $dispatchQtyMonth = 0.0;

    if (dashboardCan('sales_orders') && dashboardTableExists($conn, 'sales_orders')) {
        $fySales = dashboardSum(
            $conn,
            "SELECT COALESCE(SUM(grand_total),0) AS s FROM sales_orders
             WHERE status = 'active' AND sales_order_date >= '{$fyStart}'" . $soScope
        );
        $monthSales = dashboardSum(
            $conn,
            "SELECT COALESCE(SUM(grand_total),0) AS s FROM sales_orders
             WHERE status = 'active' AND sales_order_date >= '{$monthStart}'" . $soScope
        );
        $soCount = dashboardCount(
            $conn,
            "SELECT COUNT(*) AS c FROM sales_orders WHERE status = 'active'" . $soScope
        );
    }

    if (dashboardCan('quotation') && dashboardTableExists($conn, 'quotation')) {
        $quoteTotal = dashboardSum(
            $conn,
            "SELECT COALESCE(SUM(grand_total),0) AS s FROM quotation
             WHERE status = 'active' AND quotation_date >= '{$monthStart}'" . $qScope
        );
    }

    if (dashboardCan('purchase_orders') && dashboardTableExists($conn, 'purchase_orders')) {
        $poPendingAmt = dashboardSum(
            $conn,
            "SELECT COALESCE(SUM(grand_total),0) AS s FROM purchase_orders
             WHERE status = 'active' AND LOWER(po_status) IN ('pending','partial','open')" . $poScope
        );
        $poPendingCnt = dashboardCount(
            $conn,
            "SELECT COUNT(*) AS c FROM purchase_orders
             WHERE status = 'active' AND LOWER(po_status) IN ('pending','partial','open')" . $poScope
        );
    }

    if (dashboardCan('product_stock') && dashboardTableExists($conn, 'product_stock')) {
        $stockQty = dashboardSum($conn, 'SELECT COALESCE(SUM(qty),0) AS s FROM product_stock WHERE qty > 0');
        $stockSkus = dashboardCount($conn, 'SELECT COUNT(*) AS c FROM product_stock WHERE qty > 0');
        if (dashboardTableExists($conn, 'master_products')) {
            $stockValue = dashboardSum(
                $conn,
                'SELECT COALESCE(SUM(s.qty * COALESCE(NULLIF(v.price,0), p.price, 0)),0) AS s
                 FROM product_stock s
                 LEFT JOIN master_products p ON p.id = s.product_id
                 LEFT JOIN master_product_variants v ON v.id = s.variant_id
                 WHERE s.qty > 0'
            );
        }
    }

    if (dashboardCan('dispatch') && dashboardTableExists($conn, 'dispatch')) {
        $dispatchMonth = dashboardCount(
            $conn,
            "SELECT COUNT(*) AS c FROM dispatch WHERE status = 'active' AND dispatch_date >= '{$monthStart}'" . $dScope
        );
        $dispatchQtyMonth = dashboardSum(
            $conn,
            "SELECT COALESCE(SUM(dispatch_qty_total),0) AS s FROM dispatch
             WHERE status = 'active' AND dispatch_date >= '{$monthStart}'" . $dScope
        );
    }

    $inqOpen = 0;
    $inqFollow = 0;
    $inqTotal = 0;
    if (dashboardCan('inquiry') && dashboardTableExists($conn, 'inquiries')) {
        if (!function_exists('ensureInquiryTables')) {
            require_once __DIR__ . '/inquiry_helper.php';
        }
        ensureInquiryTables($conn);
        $inqTotal = dashboardCount($conn, "SELECT COUNT(*) AS c FROM inquiries WHERE status = 'active'" . $inqScope);
        $inqFollow = dashboardCount(
            $conn,
            "SELECT COUNT(*) AS c FROM inquiries
             WHERE status = 'active' AND follow_up_date IS NOT NULL AND follow_up_date <= '{$today}'" . $inqScope
        );
        $data['inquiry']['total'] = $inqTotal;
        $data['inquiry']['follow_up'] = $inqFollow;

        $byStatus = [];
        $sr = $conn->query(
            "SELECT inquiry_status_id, COUNT(*) AS c FROM inquiries WHERE status = 'active'" . $inqScope . ' GROUP BY inquiry_status_id'
        );
        if ($sr) {
            while ($row = $sr->fetch_assoc()) {
                $byStatus[(int) $row['inquiry_status_id']] = (int) $row['c'];
            }
        }
        $data['inquiry']['by_status'] = $byStatus;
        $statusRows = function_exists('getInquiryStatusRows') ? getInquiryStatusRows() : [];
        $skip = [];
        foreach ($statusRows as $sid => $srow) {
            $n = strtolower((string) ($srow['name'] ?? ''));
            if (strpos($n, 'convert') !== false || strpos($n, 'won') !== false
                || strpos($n, 'close') !== false || strpos($n, 'lost') !== false || strpos($n, 'cancel') !== false) {
                $skip[] = (int) $sid;
            }
        }
        foreach ($byStatus as $sid => $cnt) {
            if (!in_array((int) $sid, $skip, true)) {
                $inqOpen += (int) $cnt;
            }
        }
        $data['inquiry']['open'] = $inqOpen;

        $rr = $conn->query(
            "SELECT id, inquiry_no, inquiry_date, customer_name, company_name, phone, inquiry_status_id
             FROM inquiries WHERE status = 'active'" . $inqScope . '
             ORDER BY inquiry_date DESC, id DESC LIMIT 8'
        );
        if ($rr) {
            while ($row = $rr->fetch_assoc()) {
                $data['inquiry']['recent'][] = $row;
            }
        }
    }

    // KPI strip (highlight first like reference)
    $data['kpis'] = [
        [
            'label' => 'Total Sales (' . $fyLabel . ')',
            'value' => dashboardMoney($fySales),
            'hint' => $soCount . ' sales orders',
            'tone' => 'primary',
            'href' => dashboardCan('sales_orders') ? app_url('sales_orders/index.php') : '#',
        ],
        [
            'label' => 'Sales This Month',
            'value' => dashboardMoney($monthSales),
            'hint' => date('M Y'),
            'tone' => 'plain',
            'href' => dashboardCan('sales_orders') ? app_url('sales_orders/index.php') : '#',
        ],
        [
            'label' => 'Quotations This Month',
            'value' => dashboardMoney($quoteTotal),
            'hint' => 'Quoted value',
            'tone' => 'plain',
            'href' => dashboardCan('quotation') ? app_url('quotation/index.php') : '#',
        ],
        [
            'label' => 'Purchase Outstanding',
            'value' => dashboardMoney($poPendingAmt),
            'hint' => $poPendingCnt . ' open PO',
            'tone' => 'plain',
            'href' => dashboardCan('purchase_orders') ? app_url('purchase_orders/index.php') : '#',
        ],
        [
            'label' => 'Stock Value',
            'value' => dashboardMoney($stockValue),
            'hint' => 'At product price',
            'tone' => 'plain',
            'href' => dashboardCan('product_stock') ? app_url('product_stock/index.php') : '#',
        ],
        [
            'label' => 'Dispatch This Month',
            'value' => (string) $dispatchMonth,
            'hint' => number_format($dispatchQtyMonth, 2) . ' qty',
            'tone' => 'plain',
            'href' => dashboardCan('dispatch') ? app_url('dispatch/index.php') : '#',
        ],
        [
            'label' => 'Open Inquiries',
            'value' => (string) $inqOpen,
            'hint' => $inqFollow . ' due follow-up',
            'tone' => 'plain',
            'href' => dashboardCan('inquiry') ? app_url('inquiry/index.php') : '#',
        ],
    ];

    // Today's + overdue follow-ups (inquiry_follow_ups)
    $fuBundle = dashboardFollowUpStats($conn, $today);
    $data['followups'] = $fuBundle;
    if (($fuBundle['can_view'] ?? false)) {
        array_splice($data['kpis'], 0, 0, [[
            'label' => "Today's Follow-ups",
            'value' => (string) (int) ($fuBundle['today_count'] ?? 0),
            'hint' => (int) ($fuBundle['overdue_count'] ?? 0) . ' overdue',
            'tone' => ((int) ($fuBundle['overdue_count'] ?? 0) > 0) ? 'primary' : 'plain',
            'href' => app_url('inquiry/followups.php?status=today'),
        ]]);
    }

    // Month-wise sales (last 12 calendar months)
    $labels = [];
    $salesSeries = [];
    $orderSeries = [];
    $monthSummary = [];
    if (dashboardCan('sales_orders') && dashboardTableExists($conn, 'sales_orders')) {
        for ($i = 11; $i >= 0; $i--) {
            $ts = strtotime(date('Y-m-01') . " -{$i} months");
            $ym = date('Y-m', $ts);
            $label = date('M-y', $ts);
            $from = $conn->real_escape_string($ym . '-01');
            $to = $conn->real_escape_string(date('Y-m-t', $ts));
            $sum = dashboardSum(
                $conn,
                "SELECT COALESCE(SUM(grand_total),0) AS s FROM sales_orders
                 WHERE status = 'active' AND sales_order_date >= '{$from}' AND sales_order_date <= '{$to}'" . $soScope
            );
            $cnt = dashboardCount(
                $conn,
                "SELECT COUNT(*) AS c FROM sales_orders
                 WHERE status = 'active' AND sales_order_date >= '{$from}' AND sales_order_date <= '{$to}'" . $soScope
            );
            $basic = dashboardSum(
                $conn,
                "SELECT COALESCE(SUM(subtotal),0) AS s FROM sales_orders
                 WHERE status = 'active' AND sales_order_date >= '{$from}' AND sales_order_date <= '{$to}'" . $soScope
            );
            $qty = 0.0;
            if (dashboardTableExists($conn, 'sales_order_items')) {
                $qty = dashboardSum(
                    $conn,
                    "SELECT COALESCE(SUM(i.qty),0) AS s
                     FROM sales_order_items i
                     INNER JOIN sales_orders s ON s.id = i.sales_order_id
                     WHERE s.status = 'active' AND s.sales_order_date >= '{$from}' AND s.sales_order_date <= '{$to}'" . str_replace('created_by', 's.created_by', $soScope)
                );
            }
            $labels[] = $label;
            $salesSeries[] = round($sum, 2);
            $orderSeries[] = $cnt;
            $monthSummary[] = [
                'month' => $label,
                'orders' => $cnt,
                'qty' => $qty,
                'basic' => $basic,
                'total' => $sum,
            ];
        }
    }
    $data['chart']['labels'] = $labels;
    $data['chart']['sales'] = $salesSeries;
    $data['chart']['orders'] = $orderSeries;
    $data['month_summary'] = array_reverse($monthSummary); // latest first for table
    $data['month_summary'] = array_slice($data['month_summary'], 0, 8);

    // Stock available
    if (dashboardCan('product_stock') && dashboardTableExists($conn, 'product_stock')) {
        $sql = 'SELECT s.product_id, s.variant_id, s.warehouse_id, s.qty,
                       p.name AS product_name, p.unit AS product_unit, p.price AS product_price,
                       v.name AS variant_name, v.price AS variant_price,
                       w.name AS warehouse_name
                FROM product_stock s
                LEFT JOIN master_products p ON p.id = s.product_id
                LEFT JOIN master_product_variants v ON v.id = s.variant_id
                LEFT JOIN master_warehouses w ON w.id = s.warehouse_id
                WHERE s.qty > 0
                ORDER BY s.qty DESC
                LIMIT 12';
        $res = @$conn->query($sql);
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $name = trim((string) ($row['product_name'] ?? 'Product'));
                $vname = trim((string) ($row['variant_name'] ?? ''));
                if ($vname !== '') {
                    $name .= ' / ' . $vname;
                }
                $qty = (float) ($row['qty'] ?? 0);
                $price = (float) (($row['variant_price'] ?? 0) > 0 ? $row['variant_price'] : ($row['product_price'] ?? 0));
                $data['stock_rows'][] = [
                    'product' => $name,
                    'warehouse' => (string) ($row['warehouse_name'] ?? '—'),
                    'qty' => $qty,
                    'unit' => (string) ($row['product_unit'] ?? ''),
                    'amount' => round($qty * $price, 2),
                ];
            }
        }
    }

    // Recent sales orders
    if (dashboardCan('sales_orders') && dashboardTableExists($conn, 'sales_orders')) {
        $res = @$conn->query(
            "SELECT id, sales_order_no, sales_order_date, customer_name, company_name, grand_total, subtotal
             FROM sales_orders
             WHERE status = 'active'" . $soScope . '
             ORDER BY sales_order_date DESC, id DESC
             LIMIT 10'
        );
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $data['recent_orders'][] = $row;
            }
        }
    }

    // Pending expenses / leave (side widgets optional)
    if (dashboardCan('expenses') && dashboardTableExists($conn, 'expenses')) {
        $exScope = dashboardUserScopeSql('expenses', 'user_id');
        $er = @$conn->query(
            "SELECT id, expense_no, expense_date, amount, user_id FROM expenses
             WHERE status = 'active' AND LOWER(expense_status) = 'pending'" . $exScope . '
             ORDER BY id DESC LIMIT 5'
        );
        if ($er) {
            while ($row = $er->fetch_assoc()) {
                $data['pending']['expenses'][] = $row;
            }
        }
    }
    if (dashboardCan('leave_applications') && dashboardTableExists($conn, 'leave_applications')) {
        $lvScope = dashboardUserScopeSql('leave_applications', 'user_id');
        $lr = @$conn->query(
            "SELECT id, leave_no, from_date, to_date, days, user_id, leave_type_id FROM leave_applications
             WHERE status = 'active' AND LOWER(leave_status) = 'pending'" . $lvScope . '
             ORDER BY id DESC LIMIT 5'
        );
        if ($lr) {
            while ($row = $lr->fetch_assoc()) {
                $data['pending']['leaves'][] = $row;
            }
        }
    }

    // Doughnut: inquiry pipeline (fallback = ops mix)
    $pipeLabels = [];
    $pipeValues = [];
    $pipeColors = [];
    $pipeTotal = 0;
    $palette = ['#ea5e20', '#0f766e', '#0284c7', '#4338ca', '#d97706', '#be123c', '#475569', '#059669'];
    if (dashboardCan('inquiry') && !empty($data['inquiry']['by_status'])) {
        $statusRows = function_exists('getInquiryStatusRows') ? getInquiryStatusRows() : [];
        $pi = 0;
        foreach ($statusRows as $sid => $srow) {
            $cnt = (int) ($data['inquiry']['by_status'][$sid] ?? 0);
            if ($cnt <= 0) {
                continue;
            }
            $color = trim((string) ($srow['color'] ?? ''));
            if ($color !== '' && $color[0] !== '#') {
                $color = '#' . $color;
            }
            if ($color === '') {
                $color = $palette[$pi % count($palette)];
            }
            $pipeLabels[] = (string) ($srow['name'] ?? ('Status ' . $sid));
            $pipeValues[] = $cnt;
            $pipeColors[] = $color;
            $pipeTotal += $cnt;
            $pi++;
        }
        $data['pipeline']['title'] = 'Inquiry Pipeline';
    }
    if ($pipeLabels === []) {
        $mix = [
            ['Inquiry', $inqTotal, '#ea5e20'],
            ['Sales Orders', $soCount, '#0f766e'],
            ['Quotations', dashboardCan('quotation') && dashboardTableExists($conn, 'quotation')
                ? dashboardCount($conn, "SELECT COUNT(*) AS c FROM quotation WHERE status = 'active' AND quotation_date >= '{$monthStart}'" . $qScope)
                : 0, '#0284c7'],
            ['Dispatch', $dispatchMonth, '#4338ca'],
            ['Open PO', $poPendingCnt, '#d97706'],
        ];
        foreach ($mix as $m) {
            if ((int) $m[1] <= 0) {
                continue;
            }
            $pipeLabels[] = $m[0];
            $pipeValues[] = (int) $m[1];
            $pipeColors[] = $m[2];
            $pipeTotal += (int) $m[1];
        }
        $data['pipeline']['title'] = 'Operations Mix';
    }
    $data['pipeline']['labels'] = $pipeLabels;
    $data['pipeline']['values'] = $pipeValues;
    $data['pipeline']['colors'] = $pipeColors;
    $data['pipeline']['total'] = $pipeTotal;

    return $data;
}
