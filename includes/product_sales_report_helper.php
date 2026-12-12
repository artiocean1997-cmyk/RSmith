<?php
/**
 * Product Sales Report — customer × product matrix by period (price + qty)
 */

/**
 * Period column labels (month uses MM/YYYY like reference UI).
 *
 * @return array<int,string>
 */
function productSalesReportPeriodKeys($type, $dateFrom, $dateTo)
{
    if (!function_exists('salesOrderReportPeriodKeys')) {
        require_once __DIR__ . '/sales_order_report_helper.php';
    }
    $type = strtolower(trim((string) $type));
    if ($type === 'month') {
        $from = strtotime((string) $dateFrom . ' 00:00:00');
        $to = strtotime((string) $dateTo . ' 00:00:00');
        if ($from === false || $to === false || $from > $to) {
            return [];
        }
        $keys = [];
        $cur = strtotime(date('Y-m-01', $from));
        $end = strtotime(date('Y-m-01', $to));
        while ($cur !== false && $cur <= $end) {
            $keys[] = date('m/Y', $cur);
            $cur = strtotime('+1 month', $cur);
        }
        return $keys;
    }
    if ($type === 'day') {
        $from = strtotime((string) $dateFrom . ' 00:00:00');
        $to = strtotime((string) $dateTo . ' 00:00:00');
        if ($from === false || $to === false || $from > $to) {
            return [];
        }
        $keys = [];
        $cur = $from;
        while ($cur <= $to) {
            $keys[] = date('d/m/Y', $cur);
            $cur = strtotime('+1 day', $cur);
        }
        return $keys;
    }
    return salesOrderReportPeriodKeys($type, $dateFrom, $dateTo);
}

function productSalesReportPeriodSqlExpr($type, $alias = 'so')
{
    $type = strtolower(trim((string) $type));
    $col = $alias . '.sales_order_date';
    if ($type === 'day') {
        return "DATE_FORMAT({$col}, '%d/%m/%Y')";
    }
    if ($type === 'year') {
        return "CAST(YEAR({$col}) AS CHAR)";
    }
    return "DATE_FORMAT({$col}, '%m/%Y')";
}

/**
 * Category options for filter.
 *
 * @return array<int,string>
 */
function getProductSalesReportCategoryOptions()
{
    if (!function_exists('getMasterSelectOptions')) {
        require_once __DIR__ . '/master_helper.php';
    }
    return getMasterSelectOptions('product_categories');
}

/**
 * Subcategory options, optionally filtered by category.
 *
 * @return array<int,string>
 */
function getProductSalesReportSubcategoryOptions($categoryId = 0)
{
    $conn = getDBConnection();
    if (!function_exists('dbTableExists') || !dbTableExists($conn, 'master_product_subcategories')) {
        return [];
    }
    $where = ["status = 'active'"];
    $categoryId = (int) $categoryId;
    if ($categoryId > 0) {
        $where[] = 'product_category_id = ' . $categoryId;
    }
    $sql = 'SELECT id, name FROM master_product_subcategories WHERE '
        . implode(' AND ', $where)
        . ' ORDER BY name ASC LIMIT 3000';
    $res = $conn->query($sql);
    $out = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $out[(int) $row['id']] = (string) ($row['name'] ?? '');
        }
    }
    return $out;
}

/**
 * Product options for filter (optional category/subcategory).
 *
 * @return array<int,string>
 */
function getProductSalesReportProductOptions($categoryId = 0, $subcategoryId = 0)
{
    $conn = getDBConnection();
    if (!function_exists('dbTableExists') || !dbTableExists($conn, 'master_products')) {
        return [];
    }
    $where = ["status = 'active'"];
    $categoryId = (int) $categoryId;
    $subcategoryId = (int) $subcategoryId;
    if ($categoryId > 0) {
        $where[] = 'product_category_id = ' . $categoryId;
    }
    if ($subcategoryId > 0) {
        $where[] = 'product_subcategory_id = ' . $subcategoryId;
    }
    $sql = 'SELECT id, name, code FROM master_products WHERE '
        . implode(' AND ', $where)
        . ' ORDER BY name ASC LIMIT 5000';
    $res = $conn->query($sql);
    $out = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $name = trim((string) ($row['name'] ?? ''));
            $code = trim((string) ($row['code'] ?? ''));
            $label = $name;
            if ($code !== '') {
                $label .= ($label !== '' ? ' - ' : '') . $code;
            }
            if ($label === '') {
                $label = '#' . (int) $row['id'];
            }
            $out[(int) $row['id']] = $label;
        }
    }
    return $out;
}

/**
 * @param array{
 *   type?:string,
 *   date_from?:string,
 *   date_to?:string,
 *   company?:string,
 *   customer_id?:int,
 *   category_id?:int,
 *   subcategory_id?:int,
 *   product_id?:int
 * } $filters
 * @return array{periods:array<int,string>,rows:array<int,array>,totals:array}
 */
function fetchProductSalesReport(array $filters = [])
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

    $periods = productSalesReportPeriodKeys($type, $dateFrom, $dateTo);
    $emptyPeriodTotals = [];
    foreach ($periods as $pk) {
        $emptyPeriodTotals[$pk] = ['price' => 0.0, 'qty' => 0.0];
    }
    $empty = [
        'periods' => $periods,
        'rows' => [],
        'totals' => [
            'price' => 0.0,
            'qty' => 0.0,
            'periods' => $emptyPeriodTotals,
        ],
    ];

    if (!dbTableExists($conn, 'sales_orders') || !dbTableExists($conn, 'sales_order_items')) {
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
    if (!function_exists('canAccess')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    if (!isAdmin()) {
        $hasAllData = canAccess('product_sales_report', 'all_data')
            || canAccess('sales_orders', 'all_data');
        if (!$hasAllData) {
            $hasPersonal = canAccess('product_sales_report', 'personal_data')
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

    $customerId = (int) ($filters['customer_id'] ?? 0);
    if ($customerId > 0) {
        $where[] = 'so.customer_id = ' . $customerId;
    }

    $categoryId = (int) ($filters['category_id'] ?? 0);
    $subcategoryId = (int) ($filters['subcategory_id'] ?? 0);
    $productId = (int) ($filters['product_id'] ?? 0);

    $hasProducts = dbTableExists($conn, 'master_products');
    $productJoin = $hasProducts
        ? 'LEFT JOIN master_products p ON p.id = soi.product_id'
        : '';

    if ($hasProducts && $categoryId > 0) {
        $where[] = 'p.product_category_id = ' . $categoryId;
    }
    if ($hasProducts && $subcategoryId > 0) {
        $where[] = 'p.product_subcategory_id = ' . $subcategoryId;
    }
    if ($productId > 0) {
        $where[] = 'soi.product_id = ' . $productId;
    }

    $periodExpr = productSalesReportPeriodSqlExpr($type, 'so');
    $customerExpr = "COALESCE(NULLIF(c.company_name, ''), NULLIF(so.company_name, ''), NULLIF(so.customer_name, ''), '')";
    $productExpr = "COALESCE(NULLIF(soi.product_name, ''), CONCAT('Product #', soi.product_id), '—')";

    $sql = "SELECT
                so.customer_id,
                {$customerExpr} AS customer_name,
                soi.product_id,
                soi.variant_id,
                {$productExpr} AS product_name,
                {$periodExpr} AS period_key,
                SUM(soi.amount) AS price_sum,
                SUM(soi.qty) AS qty_sum
            FROM sales_order_items soi
            INNER JOIN sales_orders so ON so.id = soi.sales_order_id
            LEFT JOIN customers c ON c.id = so.customer_id
            {$productJoin}
            WHERE " . implode(' AND ', $where) . "
            GROUP BY so.customer_id, {$customerExpr}, soi.product_id, soi.variant_id, {$productExpr}, {$periodExpr}
            ORDER BY so.customer_id DESC, product_name ASC";

    $res = $conn->query($sql);
    if (!$res) {
        return $empty;
    }

    /** @var array<string,array> $byKey */
    $byKey = [];
    while ($row = $res->fetch_assoc()) {
        $cid = (int) ($row['customer_id'] ?? 0);
        $pid = (int) ($row['product_id'] ?? 0);
        $vid = (int) ($row['variant_id'] ?? 0);
        $cname = trim((string) ($row['customer_name'] ?? ''));
        if ($cname === '') {
            $cname = $cid > 0 ? ('Customer #' . $cid) : 'Unknown';
        }
        $pname = trim((string) ($row['product_name'] ?? ''));
        if ($pname === '') {
            $pname = $pid > 0 ? ('Product #' . $pid) : '—';
        }
        $period = (string) ($row['period_key'] ?? '');
        $price = (float) ($row['price_sum'] ?? 0);
        $qty = (float) ($row['qty_sum'] ?? 0);

        $key = $cid . '|' . $pid . '|' . $vid . '|' . md5($pname);
        if (!isset($byKey[$key])) {
            $periodMap = [];
            foreach ($periods as $pk) {
                $periodMap[$pk] = ['price' => 0.0, 'qty' => 0.0];
            }
            $byKey[$key] = [
                'customer_id' => $cid,
                'customer_name' => $cname,
                'product_id' => $pid,
                'product_name' => $pname,
                'price' => 0.0,
                'qty' => 0.0,
                'periods' => $periodMap,
            ];
        }
        if ($period !== '' && isset($byKey[$key]['periods'][$period])) {
            $byKey[$key]['periods'][$period]['price'] += $price;
            $byKey[$key]['periods'][$period]['qty'] += $qty;
        } elseif ($period !== '') {
            if (!isset($byKey[$key]['periods'][$period])) {
                $byKey[$key]['periods'][$period] = ['price' => 0.0, 'qty' => 0.0];
            }
            $byKey[$key]['periods'][$period]['price'] += $price;
            $byKey[$key]['periods'][$period]['qty'] += $qty;
            if (!in_array($period, $periods, true)) {
                $periods[] = $period;
            }
        }
        $byKey[$key]['price'] += $price;
        $byKey[$key]['qty'] += $qty;
    }

    $rows = array_values($byKey);
    usort($rows, static function ($a, $b) {
        $cmp = ((int) ($b['customer_id'] ?? 0)) <=> ((int) ($a['customer_id'] ?? 0));
        if ($cmp !== 0) {
            return $cmp;
        }
        return strcasecmp((string) ($a['product_name'] ?? ''), (string) ($b['product_name'] ?? ''));
    });

    $totalsPeriods = [];
    foreach ($periods as $pk) {
        $totalsPeriods[$pk] = ['price' => 0.0, 'qty' => 0.0];
    }
    $totalPrice = 0.0;
    $totalQty = 0.0;
    foreach ($rows as &$r) {
        foreach ($periods as $pk) {
            if (!isset($r['periods'][$pk])) {
                $r['periods'][$pk] = ['price' => 0.0, 'qty' => 0.0];
            }
            $totalsPeriods[$pk]['price'] += (float) $r['periods'][$pk]['price'];
            $totalsPeriods[$pk]['qty'] += (float) $r['periods'][$pk]['qty'];
        }
        $totalPrice += (float) $r['price'];
        $totalQty += (float) $r['qty'];
    }
    unset($r);

    return [
        'periods' => $periods,
        'rows' => $rows,
        'totals' => [
            'price' => $totalPrice,
            'qty' => $totalQty,
            'periods' => $totalsPeriods,
        ],
    ];
}
