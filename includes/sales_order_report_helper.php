<?php
/**
 * Sales Order Report — month/day/year-wise customer matrix
 */

/**
 * Distinct company names for filter dropdown.
 *
 * @return array<int,string>
 */
function getSalesOrderReportCompanyOptions()
{
    $conn = getDBConnection();
    if (!function_exists('dbTableExists') || !dbTableExists($conn, 'customers')) {
        return [];
    }
    $out = [];
    $res = $conn->query(
        "SELECT DISTINCT TRIM(company_name) AS company_name
         FROM customers
         WHERE status = 'active'
           AND company_name IS NOT NULL
           AND TRIM(company_name) <> ''
         ORDER BY company_name ASC
         LIMIT 2000"
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $name = trim((string) ($row['company_name'] ?? ''));
            if ($name !== '') {
                $out[] = $name;
            }
        }
    }
    return $out;
}

/**
 * Active customers for filter dropdown.
 *
 * @return array<int,array{id:int,label:string}>
 */
function getSalesOrderReportCustomerOptions($companyName = '', $customerTypeId = 0)
{
    $conn = getDBConnection();
    if (!function_exists('dbTableExists') || !dbTableExists($conn, 'customers')) {
        return [];
    }
    $where = ["c.status = 'active'"];
    $companyName = trim((string) $companyName);
    if ($companyName !== '') {
        $where[] = "c.company_name = '" . $conn->real_escape_string($companyName) . "'";
    }
    $customerTypeId = (int) $customerTypeId;
    if ($customerTypeId > 0) {
        $where[] = 'c.customer_type_id = ' . $customerTypeId;
    }
    $sql = "SELECT c.id, c.customer_name, c.company_name, c.contact_person
            FROM customers c
            WHERE " . implode(' AND ', $where) . "
            ORDER BY COALESCE(NULLIF(c.company_name,''), c.customer_name) ASC
            LIMIT 3000";
    $res = $conn->query($sql);
    $out = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $company = trim((string) ($row['company_name'] ?? ''));
            $person = trim((string) (($row['contact_person'] ?? '') !== '' ? $row['contact_person'] : ($row['customer_name'] ?? '')));
            if ($company !== '' && $person !== '') {
                $label = $company . ' (' . $person . ')';
            } elseif ($company !== '') {
                $label = $company;
            } else {
                $label = $person !== '' ? $person : ('#' . $id);
            }
            $out[] = ['id' => $id, 'label' => $label];
        }
    }
    return $out;
}

/**
 * Build contiguous period keys between two dates.
 *
 * @return array<int,string>
 */
function salesOrderReportPeriodKeys($type, $dateFrom, $dateTo)
{
    $type = strtolower(trim((string) $type));
    if (!in_array($type, ['month', 'day', 'year'], true)) {
        $type = 'month';
    }
    $from = strtotime((string) $dateFrom . ' 00:00:00');
    $to = strtotime((string) $dateTo . ' 00:00:00');
    if ($from === false || $to === false || $from > $to) {
        return [];
    }
    $keys = [];
    if ($type === 'day') {
        $cur = $from;
        while ($cur <= $to) {
            $keys[] = date('d-m-Y', $cur);
            $cur = strtotime('+1 day', $cur);
        }
        return $keys;
    }
    if ($type === 'year') {
        $yFrom = (int) date('Y', $from);
        $yTo = (int) date('Y', $to);
        for ($y = $yFrom; $y <= $yTo; $y++) {
            $keys[] = (string) $y;
        }
        return $keys;
    }
    // month
    $cur = strtotime(date('Y-m-01', $from));
    $end = strtotime(date('Y-m-01', $to));
    while ($cur !== false && $cur <= $end) {
        $keys[] = date('m-Y', $cur);
        $cur = strtotime('+1 month', $cur);
    }
    return $keys;
}

/**
 * Period expression for SQL DATE_FORMAT / YEAR.
 */
function salesOrderReportPeriodSqlExpr($type, $alias = 'so')
{
    $type = strtolower(trim((string) $type));
    $col = $alias . '.sales_order_date';
    if ($type === 'day') {
        return "DATE_FORMAT({$col}, '%d-%m-%Y')";
    }
    if ($type === 'year') {
        return "CAST(YEAR({$col}) AS CHAR)";
    }
    return "DATE_FORMAT({$col}, '%m-%Y')";
}

/**
 * Fetch pivot report rows.
 *
 * @param array{
 *   type?:string,
 *   date_from?:string,
 *   date_to?:string,
 *   company?:string,
 *   customer_type_id?:int,
 *   customer_id?:int
 * } $filters
 * @return array{periods:array<int,string>,rows:array<int,array>,totals:array{total:float,periods:array<string,float>}}
 */
function fetchSalesOrderReport(array $filters = [])
{
    $conn = getDBConnection();
    if (!function_exists('ensureSalesOrderTables')) {
        require_once __DIR__ . '/sales_order_helper.php';
    }
    ensureSalesOrderTables($conn);

    $type = strtolower(trim((string) ($filters['type'] ?? 'month')));
    if (!in_array($type, ['month', 'day', 'year'], true)) {
        $type = 'month';
    }

    $dateFrom = trim((string) ($filters['date_from'] ?? ''));
    $dateTo = trim((string) ($filters['date_to'] ?? ''));
    if ($dateFrom === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
        $dateFrom = date('Y-m-01', strtotime('-5 months'));
    }
    if ($dateTo === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        $dateTo = date('Y-m-d');
    }
    if ($dateFrom > $dateTo) {
        $tmp = $dateFrom;
        $dateFrom = $dateTo;
        $dateTo = $tmp;
    }

    $periods = salesOrderReportPeriodKeys($type, $dateFrom, $dateTo);
    $empty = [
        'periods' => $periods,
        'rows' => [],
        'totals' => ['total' => 0.0, 'periods' => array_fill_keys($periods, 0.0)],
    ];

    if (!dbTableExists($conn, 'sales_orders')) {
        return $empty;
    }

    $where = [
        "so.status = 'active'",
        "so.sales_order_date >= '" . $conn->real_escape_string($dateFrom) . "'",
        "so.sales_order_date <= '" . $conn->real_escape_string($dateTo) . "'",
    ];

    if (!function_exists('isAdmin')) {
        require_once __DIR__ . '/auth.php';
    }
    if (!isAdmin()) {
        if (!function_exists('canAccess')) {
            require_once __DIR__ . '/permission_helper.php';
        }
        $hasAllData = canAccess('sales_order_report', 'all_data')
            || canAccess('sales_orders', 'all_data');
        if (!$hasAllData) {
            $hasPersonal = canAccess('sales_order_report', 'personal_data')
                || canAccess('sales_orders', 'personal_data');
            if ($hasPersonal) {
                if (!function_exists('teamScopeSql')) {
                    require_once __DIR__ . '/permission_helper.php';
                }
                $where[] = teamScopeSql('so.created_by');
            } else {
                $where[] = '1=0';
            }
        }
    }

    $company = trim((string) ($filters['company'] ?? ''));
    if ($company !== '') {
        $esc = $conn->real_escape_string($company);
        $where[] = "(COALESCE(NULLIF(c.company_name,''), NULLIF(so.company_name,'')) = '{$esc}')";
    }

    $customerTypeId = (int) ($filters['customer_type_id'] ?? 0);
    if ($customerTypeId > 0) {
        $where[] = 'c.customer_type_id = ' . $customerTypeId;
    }

    $customerId = (int) ($filters['customer_id'] ?? 0);
    if ($customerId > 0) {
        $where[] = 'so.customer_id = ' . $customerId;
    }

    $periodExpr = salesOrderReportPeriodSqlExpr($type, 'so');
    $companyExpr = "COALESCE(NULLIF(c.company_name, ''), NULLIF(so.company_name, ''), so.customer_name, '')";
    $personExpr = "COALESCE(NULLIF(c.contact_person, ''), NULLIF(c.customer_name, ''), NULLIF(so.customer_name, ''), '')";
    $sql = "SELECT
                so.customer_id,
                {$companyExpr} AS company_name,
                {$personExpr} AS person_name,
                {$periodExpr} AS period_key,
                SUM(so.grand_total) AS amount
            FROM sales_orders so
            LEFT JOIN customers c ON c.id = so.customer_id
            WHERE " . implode(' AND ', $where) . "
            GROUP BY so.customer_id, {$companyExpr}, {$personExpr}, {$periodExpr}
            ORDER BY company_name ASC, person_name ASC, so.customer_id DESC";

    $res = $conn->query($sql);
    if (!$res) {
        return $empty;
    }

    /** @var array<string,array{customer_id:int,customer_name:string,periods:array<string,float>,total:float}> $byCustomer */
    $byCustomer = [];
    while ($row = $res->fetch_assoc()) {
        $cid = (int) ($row['customer_id'] ?? 0);
        $companyName = trim((string) ($row['company_name'] ?? ''));
        $personName = trim((string) ($row['person_name'] ?? ''));
        if ($companyName !== '' && $personName !== '' && strcasecmp($companyName, $personName) !== 0) {
            $label = $companyName . ' (' . $personName . ')';
        } elseif ($companyName !== '') {
            $label = $companyName;
        } elseif ($personName !== '') {
            $label = $personName;
        } else {
            $label = $cid > 0 ? ('Customer #' . $cid) : 'Unknown';
        }
        $key = $cid > 0 ? ('c' . $cid) : ('n:' . md5($label));
        $period = (string) ($row['period_key'] ?? '');
        $amount = (float) ($row['amount'] ?? 0);

        if (!isset($byCustomer[$key])) {
            $byCustomer[$key] = [
                'customer_id' => $cid,
                'customer_name' => $label,
                'periods' => array_fill_keys($periods, 0.0),
                'total' => 0.0,
            ];
        }
        if ($period !== '' && array_key_exists($period, $byCustomer[$key]['periods'])) {
            $byCustomer[$key]['periods'][$period] += $amount;
        } elseif ($period !== '') {
            // Period outside generated keys (shouldn't happen) — still count in total
            $byCustomer[$key]['periods'][$period] = ($byCustomer[$key]['periods'][$period] ?? 0) + $amount;
            if (!in_array($period, $periods, true)) {
                $periods[] = $period;
            }
        }
        $byCustomer[$key]['total'] += $amount;
    }

    // Sort by customer_id desc like reference screenshot when ids exist
    $rows = array_values($byCustomer);
    usort($rows, static function ($a, $b) {
        $aid = (int) ($a['customer_id'] ?? 0);
        $bid = (int) ($b['customer_id'] ?? 0);
        if ($aid !== $bid) {
            return $bid <=> $aid;
        }
        return strcasecmp((string) ($a['customer_name'] ?? ''), (string) ($b['customer_name'] ?? ''));
    });

    $totalsPeriods = array_fill_keys($periods, 0.0);
    $grand = 0.0;
    foreach ($rows as &$r) {
        // Ensure all period keys exist after any late adds
        foreach ($periods as $pk) {
            if (!isset($r['periods'][$pk])) {
                $r['periods'][$pk] = 0.0;
            }
            $totalsPeriods[$pk] = ($totalsPeriods[$pk] ?? 0) + (float) $r['periods'][$pk];
        }
        $grand += (float) $r['total'];
    }
    unset($r);

    return [
        'periods' => $periods,
        'rows' => $rows,
        'totals' => [
            'total' => $grand,
            'periods' => $totalsPeriods,
        ],
    ];
}
