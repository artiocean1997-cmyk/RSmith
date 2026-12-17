<?php
/**
 * Customer Report — quotation / order / dispatch summary per customer
 */

/**
 * @param array{
 *   q?:string,
 *   date_from?:string,
 *   date_to?:string,
 *   company?:string,
 *   customer_type_id?:int,
 *   customer_id?:int
 * } $filters
 * @return array{rows:array<int,array>,date_from:string,date_to:string}
 */
function fetchCustomerReport(array $filters = [])
{
    $conn = getDBConnection();
    if (!function_exists('ensureCustomerTables')) {
        require_once __DIR__ . '/customer_helper.php';
    }
    ensureCustomerTables($conn);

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

    $where = ["c.status = 'active'"];

    if (!function_exists('isAdmin')) {
        require_once __DIR__ . '/auth.php';
    }
    if (!function_exists('canAccess')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    if (!isAdmin()) {
        $hasAllData = canAccess('customer_report', 'all_data')
            || canAccess('customers', 'all_data');
        if (!$hasAllData) {
            $hasPersonal = canAccess('customer_report', 'personal_data')
                || canAccess('customers', 'personal_data');
            if ($hasPersonal) {
                if (!function_exists('teamScopeSql')) {
                    require_once __DIR__ . '/permission_helper.php';
                }
                $where[] = teamScopeSql('c.created_by');
            } else {
                $where[] = '1=0';
            }
        }
    }

    $q = trim((string) ($filters['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . $q . '%';
        $esc = $conn->real_escape_string($like);
        $where[] = "(c.customer_name LIKE '{$esc}' OR c.contact_person LIKE '{$esc}' OR c.phone LIKE '{$esc}' OR c.email LIKE '{$esc}' OR c.customer_code LIKE '{$esc}')";
    }

    $company = trim((string) ($filters['company'] ?? ''));
    if ($company !== '') {
        $escCo = $conn->real_escape_string($company);
        $where[] = "c.id IN (SELECT so.customer_id FROM sales_orders so WHERE so.company_name = '{$escCo}')";
    }

    $customerTypeId = (int) ($filters['customer_type_id'] ?? 0);
    if ($customerTypeId > 0) {
        $where[] = 'c.customer_type_id = ' . $customerTypeId;
    }

    $customerId = (int) ($filters['customer_id'] ?? 0);
    if ($customerId > 0) {
        $where[] = 'c.id = ' . $customerId;
    }

    $fromEsc = $conn->real_escape_string($dateFrom);
    $toEsc = $conn->real_escape_string($dateTo);

    $hasQuotation = function_exists('dbTableExists') && dbTableExists($conn, 'quotation');
    $hasOrders = function_exists('dbTableExists') && dbTableExists($conn, 'sales_orders');
    $hasDispatch = function_exists('dbTableExists') && dbTableExists($conn, 'dispatch');
    $hasStates = function_exists('dbTableExists') && dbTableExists($conn, 'master_states');
    $hasCities = function_exists('dbTableExists') && dbTableExists($conn, 'master_cities');
    $hasTypes = function_exists('dbTableExists') && dbTableExists($conn, 'master_customer_types');

    $quoJoin = $hasQuotation
        ? "LEFT JOIN (
                SELECT customer_id,
                       SUM(grand_total) AS quotation_value,
                       COUNT(*) AS quotation_count
                FROM quotation
                WHERE status = 'active'
                  AND quotation_date >= '{$fromEsc}'
                  AND quotation_date <= '{$toEsc}'
                  AND customer_id > 0
                GROUP BY customer_id
           ) q ON q.customer_id = c.id"
        : '';
    $quoSelect = $hasQuotation
        ? 'COALESCE(q.quotation_value, 0) AS quotation_value, COALESCE(q.quotation_count, 0) AS quotation_count'
        : '0 AS quotation_value, 0 AS quotation_count';

    $ordJoin = $hasOrders
        ? "LEFT JOIN (
                SELECT customer_id,
                       SUM(grand_total) AS order_value,
                       COUNT(*) AS order_count
                FROM sales_orders
                WHERE status = 'active'
                  AND sales_order_date >= '{$fromEsc}'
                  AND sales_order_date <= '{$toEsc}'
                  AND customer_id > 0
                GROUP BY customer_id
           ) o ON o.customer_id = c.id"
        : '';
    $ordSelect = $hasOrders
        ? 'COALESCE(o.order_value, 0) AS order_value, COALESCE(o.order_count, 0) AS order_count'
        : '0 AS order_value, 0 AS order_count';

    $dspJoin = $hasDispatch
        ? "LEFT JOIN (
                SELECT customer_id, COUNT(*) AS dispatch_count
                FROM dispatch
                WHERE status = 'active'
                  AND dispatch_date >= '{$fromEsc}'
                  AND dispatch_date <= '{$toEsc}'
                  AND customer_id > 0
                GROUP BY customer_id
           ) d ON d.customer_id = c.id"
        : '';
    $dspSelect = $hasDispatch
        ? 'COALESCE(d.dispatch_count, 0) AS dispatch_count'
        : '0 AS dispatch_count';

    $typeJoin = $hasTypes
        ? 'LEFT JOIN master_customer_types ct ON ct.id = c.customer_type_id'
        : '';
    $typeSelect = $hasTypes ? 'COALESCE(ct.name, \'\') AS customer_type' : '\'\' AS customer_type';

    $stateJoin = $hasStates
        ? 'LEFT JOIN master_states st ON st.id = c.state_id'
        : '';
    $cityJoin = $hasCities
        ? 'LEFT JOIN master_cities ci ON ci.id = c.city_id'
        : '';
    if ($hasStates && $hasCities) {
        $locSelect = "TRIM(BOTH ' - ' FROM CONCAT(COALESCE(st.name, ''), IF(COALESCE(st.name, '') <> '' AND COALESCE(ci.name, '') <> '', ' - ', ''), COALESCE(ci.name, ''))) AS state_city";
    } elseif ($hasStates) {
        $locSelect = "COALESCE(st.name, '') AS state_city";
    } elseif ($hasCities) {
        $locSelect = "COALESCE(ci.name, '') AS state_city";
    } else {
        $locSelect = "'' AS state_city";
    }

    $sql = "SELECT
                c.id,
                '' AS company_name,
                COALESCE(NULLIF(c.customer_name, ''), '') AS customer_name,
                COALESCE(NULLIF(c.contact_person, ''), '') AS contact_person,
                {$typeSelect},
                {$locSelect},
                {$quoSelect},
                {$ordSelect},
                {$dspSelect}
            FROM customers c
            {$typeJoin}
            {$stateJoin}
            {$cityJoin}
            {$quoJoin}
            {$ordJoin}
            {$dspJoin}
            WHERE " . implode(' AND ', $where) . "
            ORDER BY c.id DESC
            LIMIT 5000";

    $res = $conn->query($sql);
    $rows = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $companyName = trim((string) ($row['company_name'] ?? ''));
            $person = trim((string) (($row['contact_person'] ?? '') !== ''
                ? $row['contact_person']
                : ($row['customer_name'] ?? '')));
            $customerLabel = '';
            if ($companyName !== '' && $person !== '') {
                $customerLabel = $companyName . ' - ' . $person;
            } elseif ($person !== '') {
                $customerLabel = $person;
            } elseif ($companyName !== '') {
                $customerLabel = $companyName;
            } else {
                $customerLabel = 'Customer #' . (int) ($row['id'] ?? 0);
            }

            $rows[] = [
                'id' => (int) ($row['id'] ?? 0),
                'company_name' => $companyName !== '' ? $companyName : '—',
                'customer_name' => $customerLabel,
                'customer_type' => trim((string) ($row['customer_type'] ?? '')) !== ''
                    ? trim((string) $row['customer_type'])
                    : '—',
                'state_city' => trim((string) ($row['state_city'] ?? '')) !== ''
                    ? trim((string) $row['state_city'])
                    : '—',
                'quotation_value' => (float) ($row['quotation_value'] ?? 0),
                'quotation_count' => (int) ($row['quotation_count'] ?? 0),
                'order_value' => (float) ($row['order_value'] ?? 0),
                'order_count' => (int) ($row['order_count'] ?? 0),
                'dispatch_count' => (int) ($row['dispatch_count'] ?? 0),
            ];
        }
    }

    return [
        'rows' => $rows,
        'date_from' => $dateFrom,
        'date_to' => $dateTo,
    ];
}
