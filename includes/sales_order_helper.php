<?php
/**
 * Sales Order helper — CRUD + items + list AJAX
 */

/**
 * Soft-sanitize HTML from CKEditor (remarks / terms).
 */
function sanitizeSalesOrderHtml($html)
{
    $html = trim((string) $html);
    if ($html === '') {
        return '';
    }
    // Empty CKEditor body
    if (preg_match('/^<p>(?:\s|&nbsp;|<br\s*\/?>)*<\/p>$/i', $html)) {
        return '';
    }
    $html = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $html);
    $html = preg_replace('#<iframe\b[^>]*>.*?</iframe>#is', '', $html);
    $html = preg_replace('#\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html);
    $html = preg_replace('#javascript\s*:#i', '', $html);
    return trim((string) $html);
}

function ensureSalesOrderTables($conn = null)
{
    static $ready = false;
    if ($ready) {
        return;
    }
    $ready = true;
    if ($conn === null) {
        $conn = getDBConnection();
    }
    if (!function_exists('syncDatabase')) {
        require_once __DIR__ . '/dbsync.php';
    }
    syncDatabase($conn, false);
}

/**
 * Active sales statuses keyed by id: [id => ['name'=>..., 'color'=>..., 'text_color'=>...]]
 *
 * @return array<int, array{name:string,color:string,text_color:string}>
 */
function getSalesStatusRows()
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $cache = [];
    $conn = getDBConnection();
    if (!function_exists('dbTableExists') || !dbTableExists($conn, 'master_sales_statuses')) {
        return $cache;
    }
    $cols = function_exists('dbTableColumns') ? dbTableColumns($conn, 'master_sales_statuses') : [];
    $hasTextColor = in_array('text_color', $cols, true);
    $select = $hasTextColor ? 'id, name, color, text_color' : 'id, name, color';
    $res = $conn->query(
        "SELECT {$select} FROM master_sales_statuses WHERE status = 'active' ORDER BY sort_order ASC, name ASC"
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $cache[(int) $row['id']] = [
                'name' => (string) ($row['name'] ?? ''),
                'color' => (string) ($row['color'] ?? ''),
                'text_color' => (string) ($row['text_color'] ?? ''),
            ];
        }
    }
    return $cache;
}

function salesStatusBadge($statusId)
{
    if (!function_exists('crmStatusBadgeHtml')) {
        require_once __DIR__ . '/inquiry_helper.php';
    }
    return crmStatusBadgeHtml((int) $statusId, getSalesStatusRows(), '—');
}

/**
 * Resolve sales status id by name (case-insensitive). Cached per name.
 */
function getSalesStatusIdByName($name)
{
    static $cache = [];
    $key = strtolower(trim((string) $name));
    if ($key === '') {
        return 0;
    }
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    $id = 0;
    foreach (getSalesStatusRows() as $sid => $row) {
        if (strcasecmp(trim((string) ($row['name'] ?? '')), $key) === 0
            || strcasecmp(trim((string) ($row['name'] ?? '')), (string) $name) === 0) {
            $id = (int) $sid;
            break;
        }
    }
    if ($id <= 0) {
        $conn = getDBConnection();
        if (function_exists('dbTableExists') && dbTableExists($conn, 'master_sales_statuses')) {
            $esc = $conn->real_escape_string($key);
            $res = $conn->query(
                "SELECT id FROM master_sales_statuses
                 WHERE status = 'active' AND LOWER(TRIM(name)) = '{$esc}'
                 ORDER BY id ASC LIMIT 1"
            );
            if ($res && ($row = $res->fetch_assoc())) {
                $id = (int) ($row['id'] ?? 0);
            }
        }
    }
    $cache[$key] = $id;
    return $id;
}

/** @deprecated use getPendingSalesStatusId — production queue still calls this */
function getOpenSalesStatusId()
{
    $pending = getPendingSalesStatusId();
    if ($pending > 0) {
        return $pending;
    }
    return getSalesStatusIdByName('Open');
}

function getPendingSalesStatusId()
{
    return getSalesStatusIdByName('Pending');
}

function getApproveSalesStatusId()
{
    return getSalesStatusIdByName('Approve');
}

function getInProductionSalesStatusId()
{
    return getSalesStatusIdByName('In Production');
}

function getPartialDispatchSalesStatusId()
{
    return getSalesStatusIdByName('Partial Dispatch');
}

function getFullDispatchedSalesStatusId()
{
    $id = getSalesStatusIdByName('Full Dispatched');
    if ($id > 0) {
        return $id;
    }
    return getSalesStatusIdByName('Dispatched');
}

function isSalesOrderOpenStatus($statusId)
{
    // Production: Pending (legacy Open)
    return isSalesOrderPendingStatus($statusId);
}

function isSalesOrderPendingStatus($statusId)
{
    $id = getPendingSalesStatusId();
    if ($id <= 0) {
        $id = getSalesStatusIdByName('Open');
    }
    return $id > 0 && (int) $statusId === $id;
}

function isSalesOrderApproveStatus($statusId)
{
    $id = getApproveSalesStatusId();
    return $id > 0 && (int) $statusId === $id;
}

function isSalesOrderInProductionStatus($statusId)
{
    $id = getInProductionSalesStatusId();
    return $id > 0 && (int) $statusId === $id;
}

/** Approve, In Production, or an existing dispatch status can still be dispatched. */
function salesOrderAllowsDispatch($statusId)
{
    $statusId = (int) $statusId;
    if (isSalesOrderApproveStatus($statusId) || isSalesOrderInProductionStatus($statusId)) {
        return true;
    }
    $partial = getPartialDispatchSalesStatusId();
    $full = getFullDispatchedSalesStatusId();
    return ($partial > 0 && $statusId === $partial) || ($full > 0 && $statusId === $full);
}

/**
 * Approve → In Production once a production order is created.
 */
function markSalesOrderInProduction($salesOrderId)
{
    $salesOrderId = (int) $salesOrderId;
    if ($salesOrderId <= 0) {
        return false;
    }
    $row = getSalesOrderRow($salesOrderId);
    if (!$row || !isSalesOrderApproveStatus((int) ($row['sales_status_id'] ?? 0))) {
        return false;
    }
    $statusId = getInProductionSalesStatusId();
    if ($statusId <= 0) {
        return false;
    }
    $conn = getDBConnection();
    $uid = function_exists('auditUserId') ? (int) auditUserId() : 0;
    return (bool) $conn->query(
        'UPDATE sales_orders SET sales_status_id = ' . (int) $statusId
        . ', updated_by = ' . $uid . ' WHERE id = ' . $salesOrderId
    );
}

/**
 * Change Sales Order status to Approve (from Pending only).
 *
 * @return array{ok:bool,message?:string}
 */
function approveSalesOrder($salesOrderId)
{
    $salesOrderId = (int) $salesOrderId;
    if ($salesOrderId <= 0) {
        return ['ok' => false, 'message' => 'Invalid sales order.'];
    }
    $row = getSalesOrderRow($salesOrderId);
    if (!$row || !dbIsStatusActive($row['status'] ?? 0)) {
        return ['ok' => false, 'message' => 'Sales order not found.'];
    }
    if (function_exists('isProductionRole') && isProductionRole()) {
        return ['ok' => false, 'message' => 'Not allowed for Production role.'];
    }
    if (!function_exists('canAccess') || !canAccess('sales_orders', 'edit')) {
        return ['ok' => false, 'message' => 'No permission to approve.'];
    }
    if (!canAccessSalesOrderRecord($row)) {
        return ['ok' => false, 'message' => 'Access denied.'];
    }
    if (!isSalesOrderPendingStatus((int) ($row['sales_status_id'] ?? 0))) {
        return ['ok' => false, 'message' => 'Only Pending orders can be approved.'];
    }
    $approveId = getApproveSalesStatusId();
    if ($approveId <= 0) {
        return ['ok' => false, 'message' => 'Approve status is missing in master.'];
    }
    $conn = getDBConnection();
    $uid = auditUserId();
    $ok = $conn->query(
        'UPDATE sales_orders SET sales_status_id = ' . (int) $approveId
        . ', updated_by = ' . (int) $uid . ' WHERE id = ' . $salesOrderId
    );
    if (!$ok) {
        return ['ok' => false, 'message' => 'Failed to update status.'];
    }
    return ['ok' => true, 'message' => 'Sales order approved.'];
}

function generateSalesOrderNo($conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    ensureSalesOrderTables($conn);
    if (!function_exists('getSalesOrderNoPrefix')) {
        require_once __DIR__ . '/settings.php';
    }
    $code = getSalesOrderNoPrefix();
    $year = date('Y');
    $prefix = $code . '-' . $year . '-';
    $likeEsc = $conn->real_escape_string($prefix . '%');
    $res = $conn->query(
        "SELECT sales_order_no FROM sales_orders WHERE sales_order_no LIKE '{$likeEsc}' ORDER BY id DESC LIMIT 1"
    );
    $last = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    $next = 1;
    if ($last && preg_match('/(\d+)$/', (string) ($last['sales_order_no'] ?? ''), $m)) {
        $next = ((int) $m[1]) + 1;
    }
    return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
}

/**
 * Active customers for quotation dropdown.
 * @return array<int, array{label:string,name:string,company:string,phone:string,code:string}>
 */
function getSalesOrderCustomerOptions()
{
    $conn = getDBConnection();
    ensureSalesOrderTables($conn);
    if (!function_exists('ensureCustomerTables')) {
        require_once __DIR__ . '/customer_helper.php';
    }
    ensureCustomerTables($conn);

    $out = [];
    $custCols = dbTableColumns($conn, 'customers');
    $hasPl = in_array('price_list_id', $custCols, true);
    $plSelect = $hasPl ? 'c.price_list_id' : '0 AS price_list_id';
    $hasCurrency = dbTableExists($conn, 'master_countries')
        && in_array('currency_symbol', dbTableColumns($conn, 'master_countries'), true);
    $currencySelect = $hasCurrency ? 'co.currency_symbol' : "'' AS currency_symbol";
    $currencyJoin = $hasCurrency ? 'LEFT JOIN master_countries co ON co.id = c.country_id' : '';
    $res = $conn->query(
        "SELECT c.id, c.customer_code, c.customer_name, c.contact_person, c.gstin,
                c.phone, c.whatsapp, c.email, c.address, c.billing_address, c.shipping_address,
                c.country_id, c.state_id, {$plSelect}, ci.name AS city_name, st.name AS state_name,
                {$currencySelect}
         FROM customers c
         LEFT JOIN master_cities ci ON ci.id = c.city_id
         LEFT JOIN master_states st ON st.id = c.state_id
         {$currencyJoin}
         WHERE c.status = 'active'
         ORDER BY c.customer_name ASC, c.id DESC
         LIMIT 5000"
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            $name = trim((string) ($row['customer_name'] ?? ''));
            $code = trim((string) ($row['customer_code'] ?? ''));
            $company = '';
            $contact = trim((string) ($row['contact_person'] ?? ''));
            $phone = trim((string) ($row['phone'] ?? ''));
            $whatsapp = trim((string) ($row['whatsapp'] ?? ''));
            if ($phone === '') {
                $phone = $whatsapp;
            }
            $locParts = array_filter([
                trim((string) ($row['city_name'] ?? '')),
                trim((string) ($row['state_name'] ?? '')),
            ]);
            $location = implode(', ', $locParts);
            $label = $name !== '' ? $name : ('#' . $id);
            if ($code !== '') {
                $label .= ' (' . $code . ')';
            }
            $out[$id] = [
                'label'            => $label,
                'name'             => $name,
                'company'          => $company,
                'contact'          => $contact,
                'gstin'            => trim((string) ($row['gstin'] ?? '')),
                'phone'            => $phone,
                'whatsapp'         => $whatsapp,
                'email'            => trim((string) ($row['email'] ?? '')),
                'address'          => trim((string) ($row['address'] ?? '')),
                'billing_address'  => trim((string) ($row['billing_address'] ?? '')),
                'shipping_address' => trim((string) ($row['shipping_address'] ?? '')),
                'location'         => $location,
                'code'             => $code,
                'country_id'       => (int) ($row['country_id'] ?? 0),
                'state_id'         => (int) ($row['state_id'] ?? 0),
                'price_list_id'    => (int) ($row['price_list_id'] ?? 0),
                'currency_symbol'  => trim((string) ($row['currency_symbol'] ?? '')) !== ''
                    ? trim((string) $row['currency_symbol'])
                    : (function_exists('getCountryCurrencySymbol')
                        ? getCountryCurrencySymbol((int) ($row['country_id'] ?? 0), $conn)
                        : '₹'),
            ];
        }
    }
    return $out;
}

/**
 * @param int $priceListId When > 0, return only that price list's products with PL rates.
 *                         When 0, return all active master products (default catalog).
 */
function getSalesOrderProductOptions($priceListId = 0)
{
    $priceListId = (int) $priceListId;
    if ($priceListId > 0) {
        if (!function_exists('getPriceListProductOptionsForSales')) {
            require_once __DIR__ . '/price_list_helper.php';
        }
        return getPriceListProductOptionsForSales($priceListId);
    }
    if (!function_exists('getQuotationProductOptions')) {
        require_once __DIR__ . '/quotation_helper.php';
    }
    return getQuotationProductOptions();
}

function getSalesOrderRow($id)
{
    $conn = getDBConnection();
    ensureSalesOrderTables($conn);
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    $res = $conn->query('SELECT * FROM sales_orders WHERE id = ' . $id . ' LIMIT 1');
    $row = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    if ($row !== null) {
        $row['terms_conditions'] = getSalesOrderTermsContent((int) ($row['terms_condition_id'] ?? 0), $conn);
    }
    return $row;
}

/**
 * Terms & Conditions master content by id.
 */
function getSalesOrderTermsContent($termsId, $conn = null)
{
    $termsId = (int) $termsId;
    if ($termsId <= 0) {
        return '';
    }
    if ($conn === null) {
        $conn = getDBConnection();
    }
    $res = $conn->query('SELECT content FROM master_terms_conditions WHERE id = ' . $termsId . ' LIMIT 1');
    return ($res && ($r = $res->fetch_assoc())) ? (string) ($r['content'] ?? '') : '';
}

function getSalesOrderItems($quotationId)
{
    $conn = getDBConnection();
    ensureSalesOrderTables($conn);
    $quotationId = (int) $quotationId;
    $rows = [];
    if ($quotationId <= 0) {
        return $rows;
    }
    $res = $conn->query(
        'SELECT id, product_id, variant_id, product_name, hsn, unit, qty, rate, amount, gst_rate, tax_amount
         FROM sales_order_items
         WHERE sales_order_id = ' . $quotationId . '
         ORDER BY sort_order ASC, id ASC'
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = [
                'id'           => (int) ($row['id'] ?? 0),
                'product_id'   => (int) ($row['product_id'] ?? 0),
                'variant_id'   => (int) ($row['variant_id'] ?? 0),
                'product_name' => (string) ($row['product_name'] ?? ''),
                'hsn'          => (string) ($row['hsn'] ?? ''),
                'unit'         => (string) ($row['unit'] ?? ''),
                'qty'          => (float) ($row['qty'] ?? 1),
                'rate'         => (float) ($row['rate'] ?? 0),
                'amount'       => (float) ($row['amount'] ?? 0),
                'gst_rate'     => (float) ($row['gst_rate'] ?? 0),
                'tax_amount'   => (float) ($row['tax_amount'] ?? 0),
            ];
        }
    }
    return $rows;
}

function saveSalesOrderItems($quotationId, array $data, $userId = 0)
{
    $conn = getDBConnection();
    ensureSalesOrderTables($conn);
    $quotationId = (int) $quotationId;
    $userId = (int) $userId;
    if ($quotationId <= 0) {
        return 0.0;
    }

    $conn->query('DELETE FROM sales_order_items WHERE sales_order_id = ' . $quotationId);

    $productIds = $data['product_id'] ?? [];
    $variantIds = $data['variant_id'] ?? [];
    $hsns = $data['hsn'] ?? [];
    $units = $data['unit'] ?? [];
    $qtys = $data['qty'] ?? [];
    $rates = $data['rate'] ?? [];
    if (!is_array($productIds)) {
        $productIds = [];
    }

    $custStateId = 0;
    $priceListId = 0;
    $quoRow = getSalesOrderRow($quotationId);
    if ($quoRow) {
        $custStateId = (int) ($quoRow['state_id'] ?? 0);
        $customerId = (int) ($quoRow['customer_id'] ?? 0);
        if ($customerId <= 0) {
            $customerId = (int) ($data['customer_id'] ?? 0);
        }
        if ($customerId > 0) {
            if (!function_exists('getCustomerPriceListId')) {
                require_once __DIR__ . '/price_list_helper.php';
            }
            $priceListId = getCustomerPriceListId($customerId);
        }
    } elseif (!empty($data['customer_id'])) {
        if (!function_exists('getCustomerPriceListId')) {
            require_once __DIR__ . '/price_list_helper.php';
        }
        $priceListId = getCustomerPriceListId((int) $data['customer_id']);
    }
    $productMap = getSalesOrderProductOptions($priceListId);
    // Fallback to master catalog for name/hsn if PL map misses a posted product
    if ($priceListId > 0) {
        $masterMap = getSalesOrderProductOptions(0);
        foreach ($productIds as $pidCheck) {
            $pidCheck = (int) $pidCheck;
            if ($pidCheck > 0 && !isset($productMap[$pidCheck]) && isset($masterMap[$pidCheck])) {
                $productMap[$pidCheck] = $masterMap[$pidCheck];
            }
        }
    }
    $applyGst = !isset($data['apply_gst']) || (string) $data['apply_gst'] === '1';
    $taxEnabled = $applyGst;

    $subtotal = 0.0;
    $taxTotal = 0.0;
    $sort = 0;
    foreach ($productIds as $i => $pid) {
        $pid = (int) $pid;
        if ($pid <= 0) {
            continue;
        }
        $vid = isset($variantIds[$i]) ? (int) $variantIds[$i] : 0;
        $variantRow = null;
        if ($vid > 0 && isset($productMap[$pid]['variants'])) {
            foreach ($productMap[$pid]['variants'] as $vr) {
                if ((int) $vr['id'] === $vid) {
                    $variantRow = $vr;
                    break;
                }
            }
        }
        $qty = isset($qtys[$i]) ? (float) $qtys[$i] : 1;
        if ($qty <= 0) {
            $qty = 1;
        }
        $rate = isset($rates[$i]) ? (float) $rates[$i] : 0;
        if ($rate < 0) {
            $rate = 0;
        }
        if ($rate <= 0) {
            if ($variantRow !== null && (float) ($variantRow['price'] ?? 0) > 0) {
                $rate = (float) $variantRow['price'];
            } elseif (isset($productMap[$pid])) {
                $rate = (float) ($productMap[$pid]['price'] ?? 0);
            }
        }
        $amount = round($qty * $rate, 2);
        $subtotal += $amount;
        $gstRate = isset($productMap[$pid]) ? (float) ($productMap[$pid]['gst_rate'] ?? 0) : 0;
        $taxAmount = ($taxEnabled && $gstRate > 0) ? round($amount * $gstRate / 100, 2) : 0;
        $taxTotal += $taxAmount;
        if (!function_exists('crmProductOptionLabel')) {
            require_once __DIR__ . '/quotation_helper.php';
        }
        $pName = isset($productMap[$pid])
            ? crmProductOptionLabel($productMap[$pid], $variantRow)
            : '';
        $hsn = isset($hsns[$i]) ? trim((string) $hsns[$i]) : '';
        if ($hsn === '' && isset($productMap[$pid])) {
            $hsn = (string) ($productMap[$pid]['hsn'] ?? '');
        }
        $unit = isset($units[$i]) ? trim((string) $units[$i]) : '';
        if ($unit === '' && isset($productMap[$pid])) {
            $unit = (string) ($productMap[$pid]['unit'] ?? '');
        }
        $conn->query(
            'INSERT INTO sales_order_items
             (sales_order_id, product_id, variant_id, product_name, hsn, unit, qty, rate, amount, gst_rate, tax_amount, sort_order, created_by, updated_by)
             VALUES ('
            . $quotationId . ', ' . $pid . ', ' . $vid . ', \'' . $conn->real_escape_string($pName) . '\', \''
            . $conn->real_escape_string($hsn) . '\', \''
            . $conn->real_escape_string($unit) . '\', '
            . number_format($qty, 2, '.', '') . ', '
            . number_format($rate, 2, '.', '') . ', '
            . number_format($amount, 2, '.', '') . ', '
            . number_format($gstRate, 2, '.', '') . ', '
            . number_format($taxAmount, 2, '.', '') . ', '
            . (int) $sort . ', ' . $userId . ', ' . $userId . ')'
        );
        $sort++;
    }

    $transportCharges = 0.0;
    $freightCharges = 0.0;
    if ($quoRow) {
        $transportCharges = (float) ($quoRow['transport_charges'] ?? 0);
        $freightCharges = (float) ($quoRow['freight_charges'] ?? 0);
    }
    $grandTotal = round($subtotal + $taxTotal + $transportCharges + $freightCharges);
    $conn->query(
        'UPDATE sales_orders SET subtotal = ' . number_format($subtotal, 2, '.', '')
        . ', tax_total = ' . number_format($taxTotal, 2, '.', '')
        . ', grand_total = ' . number_format($grandTotal, 2, '.', '')
        . ', updated_by = ' . $userId
        . ' WHERE id = ' . $quotationId
    );

    return $subtotal;
}

function softDeleteSalesOrder($id)
{
    $conn = getDBConnection();
    ensureSalesOrderTables($conn);
    $id = (int) $id;
    $row = getSalesOrderRow($id);
    $deletedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE sales_orders
         SET status = 'inactive', deleted_at = NOW(), deleted_by = " . (int) $deletedBy . "
         WHERE id = " . (int) $id . " AND status = 'active'"
    );
    $done = $ok && (int) $conn->affected_rows > 0;
    if ($done && $row && !empty($row['sales_order_no'])) {
        if (!function_exists('crmDocumentPdfDeleteStored')) {
            require_once __DIR__ . '/document_pdf_helper.php';
        }
        crmDocumentPdfDeleteStored('sales_order', (string) $row['sales_order_no']);
    }
    return $done;
}

function restoreSalesOrder($id)
{
    $conn = getDBConnection();
    ensureSalesOrderTables($conn);
    $id = (int) $id;
    $updatedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE sales_orders
         SET status = 'active', deleted_at = NULL, deleted_by = 0, updated_by = " . (int) $updatedBy . "
         WHERE id = " . (int) $id . " AND status = 'inactive'"
    );
    return $ok && (int) $conn->affected_rows > 0;
}

function canAccessSalesOrderRecord(array $row)
{
    if (!function_exists('isAdmin')) {
        require_once __DIR__ . '/auth.php';
    }
    if (isAdmin()) {
        return true;
    }
    // Production Manager: only Pending-status orders (no customer/price UI elsewhere)
    if (function_exists('isProductionRole') && isProductionRole()) {
        if (!function_exists('canAccess') || !canAccess('sales_orders', 'view')) {
            return false;
        }
        return isSalesOrderPendingStatus((int) ($row['sales_status_id'] ?? 0));
    }
    if (!function_exists('canAccessTeamOwnedRecord')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    return canAccessTeamOwnedRecord($row, 'sales_orders', ['created_by']);
}

function saveSalesOrder(array $data, $id = 0, $userId = 0)
{
    $conn = getDBConnection();
    ensureSalesOrderTables($conn);
    if (!function_exists('isSalesOrderNoAuto')) {
        require_once __DIR__ . '/settings.php';
    }
    if (!function_exists('parseDateInput') && file_exists(__DIR__ . '/date_helper.php')) {
        require_once __DIR__ . '/date_helper.php';
    }

    $id = (int) $id;
    $userId = (int) $userId;
    $actingUserId = $userId > 0 ? $userId : auditUserId();
    $isUpdate = $id > 0;
    $existing = null;

    $quotationNo = trim((string) ($data['sales_order_no'] ?? ''));
    $rawDate = trim((string) ($data['sales_order_date'] ?? ''));
    $quotationDate = $rawDate;
    if ($rawDate !== '' && function_exists('parseDateInput')) {
        $parsed = parseDateInput($rawDate);
        if ($parsed) {
            $quotationDate = $parsed;
        }
    }
    if ($quotationDate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $quotationDate)) {
        $quotationDate = date('Y-m-d');
    }

    $inquiryId = (int) ($data['inquiry_id'] ?? 0);
    $quotationId = (int) ($data['quotation_id'] ?? 0);
    if (!$isUpdate && $quotationId > 0) {
        if (!function_exists('getQuotationRow')) {
            require_once __DIR__ . '/quotation_helper.php';
        }
        $quotCheck = getQuotationRow($quotationId);
        if ($quotCheck && function_exists('isQuotationExpired') && isQuotationExpired($quotCheck)) {
            return ['ok' => false, 'error' => 'This quotation has expired. Convert to Order is not allowed.', 'id' => 0];
        }
    }
    // Status is system-managed (Pending on create; workflow actions change it later).
    $salesStatusId = 0;
    if ($id > 0) {
        $existingSo = getSalesOrderRow($id);
        $salesStatusId = (int) ($existingSo['sales_status_id'] ?? 0);
    }
    if ($salesStatusId <= 0) {
        $salesStatusId = getPendingSalesStatusId();
        if ($salesStatusId <= 0) {
            $salesStatusId = getSalesStatusIdByName('Open');
        }
    }
    if ($salesStatusId <= 0) {
        if (!function_exists('getActiveMasterRows')) {
            require_once __DIR__ . '/master_helper.php';
        }
        foreach (getActiveMasterRows('sales_statuses', 'is_default DESC, sort_order ASC, name ASC') as $st) {
            if (!empty($st['is_default'])) {
                $salesStatusId = (int) ($st['id'] ?? 0);
                break;
            }
        }
        if ($salesStatusId <= 0) {
            foreach (getActiveMasterRows('sales_statuses', 'sort_order ASC, name ASC') as $st) {
                $salesStatusId = (int) ($st['id'] ?? 0);
                if ($salesStatusId > 0) {
                    break;
                }
            }
        }
    }
    $customerId = (int) ($data['customer_id'] ?? 0);
    $transportBy = trim((string) ($data['transport_by'] ?? ''));
    $transporterDetail = trim((string) ($data['transporter_detail'] ?? ''));
    $transportCharges = round((float) ($data['transport_charges'] ?? 0), 2);
    $freightCharges = round((float) ($data['freight_charges'] ?? 0), 2);
    $termsConditionId = (int) ($data['terms_condition_id'] ?? ($data['term_condition_id'] ?? 0));
    if ($termsConditionId > 0) {
        $tcRes = $conn->query(
            "SELECT id FROM master_terms_conditions WHERE id = {$termsConditionId} AND deleted_at IS NULL LIMIT 1"
        );
        if (!$tcRes || !$tcRes->fetch_assoc()) {
            return ['ok' => false, 'error' => 'Selected Terms & Conditions not found.', 'id' => $id];
        }
    }
    $remarks = sanitizeSalesOrderHtml($data['remarks'] ?? '');

    if ($customerId <= 0) {
        return ['ok' => false, 'error' => 'Please select a Customer.', 'id' => $id];
    }

    if (!function_exists('getCustomerRow')) {
        require_once __DIR__ . '/customer_helper.php';
    }
    $cust = getCustomerRow($customerId);
    if (!$cust || !dbIsStatusActive($cust['status'] ?? 0)) {
        return ['ok' => false, 'error' => 'Selected customer not found or inactive.', 'id' => $id];
    }

    $customerName = trim((string) ($cust['customer_name'] ?? ''));
    if ($customerName === '') {
        return ['ok' => false, 'error' => 'Selected customer has no name.', 'id' => $id];
    }
    $companyName = '';
    $gstin = strtoupper(trim((string) ($data['gstin'] ?? '')));
    if ($gstin === '' && $id <= 0) {
        $gstin = strtoupper(trim((string) ($cust['gstin'] ?? '')));
    }
    $applyGst = (!isset($data['apply_gst']) || (string) $data['apply_gst'] === '1') ? 1 : 0;
    $email = trim((string) ($cust['email'] ?? ''));
    $phone = trim((string) ($cust['phone'] ?? ''));
    $whatsapp = trim((string) ($cust['whatsapp'] ?? ''));
    $countryId = (int) ($cust['country_id'] ?? 0);
    if (!function_exists('isIndiaCountryId')) {
        require_once __DIR__ . '/master_helper.php';
    }
    if (!isIndiaCountryId($countryId)) {
        $applyGst = 0;
        $gstin = '';
        $data['apply_gst'] = '0';
    }
    $stateId = (int) ($cust['state_id'] ?? 0);
    $cityId = (int) ($cust['city_id'] ?? 0);
    $areaId = (int) ($cust['area_id'] ?? 0);
    $address = trim((string) ($cust['address'] ?? ''));
    $billingAddress = trim((string) ($data['billing_address'] ?? ''));
    $shippingAddress = trim((string) ($data['shipping_address'] ?? ''));
    if ($billingAddress === '' && $id <= 0) {
        $billingAddress = trim((string) ($cust['billing_address'] ?? ''));
        if ($billingAddress === '') {
            $billingAddress = $address;
        }
    }
    if ($shippingAddress === '' && $id <= 0) {
        $shippingAddress = trim((string) ($cust['shipping_address'] ?? ''));
        if ($shippingAddress === '') {
            $shippingAddress = $billingAddress !== '' ? $billingAddress : $address;
        }
    }
    if ($inquiryId <= 0) {
        $inquiryId = (int) ($cust['inquiry_id'] ?? 0);
    }

    $auto = isSalesOrderNoAuto();
    if ($id <= 0) {
        if ($auto || $quotationNo === '') {
            $quotationNo = generateSalesOrderNo($conn);
        }
    } else {
        $existing = getSalesOrderRow($id);
        if (!$existing) {
            return ['ok' => false, 'error' => 'Sales order not found.', 'id' => $id];
        }
        if ($auto) {
            $quotationNo = (string) ($existing['sales_order_no'] ?? $quotationNo);
        } elseif ($quotationNo === '') {
            $quotationNo = (string) ($existing['sales_order_no'] ?? '');
        }
    }

    if ($quotationNo === '') {
        return ['ok' => false, 'error' => 'Sales Order No is required.', 'id' => $id];
    }

    $dup = $conn->query(
        "SELECT id FROM sales_orders WHERE sales_order_no = '" . $conn->real_escape_string($quotationNo) . "'"
        . ($id > 0 ? ' AND id <> ' . $id : '')
        . ' LIMIT 1'
    );
    if ($dup && $dup->fetch_assoc()) {
        return ['ok' => false, 'error' => 'Sales Order No already exists.', 'id' => $id];
    }

    $productIds = $data['product_id'] ?? [];
    if (!is_array($productIds)) {
        $productIds = [];
    }
    $hasItems = false;
    foreach ($productIds as $pid) {
        if ((int) $pid > 0) { $hasItems = true; break; }
    }
    if (!$hasItems) {
        return ['ok' => false, 'error' => 'Please add at least one product item.', 'id' => $id];
    }

    if ($id > 0) {
        $ok = $conn->query(
            "UPDATE sales_orders SET
                sales_order_no = '" . $conn->real_escape_string($quotationNo) . "',
                sales_order_date = '" . $conn->real_escape_string($quotationDate) . "',
                inquiry_id = " . $inquiryId . ",
                quotation_id = " . $quotationId . ",
                sales_status_id = " . $salesStatusId . ",
                customer_id = " . $customerId . ",
                customer_name = '" . $conn->real_escape_string($customerName) . "',
                company_name = '" . $conn->real_escape_string($companyName) . "',
                gstin = '" . $conn->real_escape_string($gstin) . "',
                apply_gst = " . $applyGst . ",
                email = '" . $conn->real_escape_string($email) . "',
                phone = '" . $conn->real_escape_string($phone) . "',
                whatsapp = '" . $conn->real_escape_string($whatsapp) . "',
                country_id = " . $countryId . ",
                state_id = " . $stateId . ",
                city_id = " . $cityId . ",
                area_id = " . $areaId . ",
                address = '" . $conn->real_escape_string($address) . "',
                billing_address = '" . $conn->real_escape_string($billingAddress) . "',
                shipping_address = '" . $conn->real_escape_string($shippingAddress) . "',
                transport_by = '" . $conn->real_escape_string($transportBy) . "',
                transporter_detail = '" . $conn->real_escape_string($transporterDetail) . "',
                transport_charges = " . number_format($transportCharges, 2, '.', '') . ",
                freight_charges = " . number_format($freightCharges, 2, '.', '') . ",
                terms_condition_id = " . $termsConditionId . ",
                terms_conditions = NULL,
                remarks = '" . $conn->real_escape_string($remarks) . "',
                updated_by = " . $actingUserId . "
             WHERE id = " . $id
        );
        if (!$ok) {
            return ['ok' => false, 'error' => 'Failed to update sales order.', 'id' => $id];
        }
    } else {
        $ok = $conn->query(
            "INSERT INTO sales_orders
             (sales_order_no, sales_order_date, quotation_id, sales_status_id, inquiry_id, customer_id, customer_name, company_name, gstin, apply_gst,
              email, phone, whatsapp, country_id, state_id, city_id, area_id, address,
              billing_address, shipping_address, transport_by, transporter_detail,
              transport_charges, freight_charges, terms_condition_id, terms_conditions, remarks,
              subtotal, grand_total, status, created_by, updated_by)
             VALUES (
                '" . $conn->real_escape_string($quotationNo) . "',
                '" . $conn->real_escape_string($quotationDate) . "',
                " . $quotationId . ",
                " . $salesStatusId . ",
                " . $inquiryId . ",
                " . $customerId . ",
                '" . $conn->real_escape_string($customerName) . "',
                '" . $conn->real_escape_string($companyName) . "',
                '" . $conn->real_escape_string($gstin) . "',
                " . $applyGst . ",
                '" . $conn->real_escape_string($email) . "',
                '" . $conn->real_escape_string($phone) . "',
                '" . $conn->real_escape_string($whatsapp) . "',
                " . $countryId . ",
                " . $stateId . ",
                " . $cityId . ",
                " . $areaId . ",
                '" . $conn->real_escape_string($address) . "',
                '" . $conn->real_escape_string($billingAddress) . "',
                '" . $conn->real_escape_string($shippingAddress) . "',
                '" . $conn->real_escape_string($transportBy) . "',
                '" . $conn->real_escape_string($transporterDetail) . "',
                " . number_format($transportCharges, 2, '.', '') . ",
                " . number_format($freightCharges, 2, '.', '') . ",
                " . $termsConditionId . ",
                NULL,
                '" . $conn->real_escape_string($remarks) . "',
                0, 0, 'active',
                " . $actingUserId . ",
                " . $actingUserId . "
             )"
        );
        if (!$ok) {
            return ['ok' => false, 'error' => 'Failed to create sales order.', 'id' => 0];
        }
        $id = (int) $conn->insert_id;
    }

    $total = saveSalesOrderItems($id, $data, $actingUserId);

    if (!$isUpdate && $quotationId > 0 && $id > 0 && dbTableExists($conn, 'quotation')) {
        if (!function_exists('quotationResolveStatusId')) {
            require_once __DIR__ . '/quotation_helper.php';
        }
        $orderStatusId = quotationResolveStatusId($conn, 'order generat');
        if ($orderStatusId > 0) {
            $qCols = dbTableColumns($conn, 'quotation');
            $qSets = ['updated_by = ' . (int) $actingUserId];
            if (in_array('is_approved', $qCols, true)) {
                $qSets[] = 'is_approved = ' . (int) $orderStatusId;
            }
            if (in_array('sales_status_id', $qCols, true)) {
                $qSets[] = 'sales_status_id = ' . (int) $orderStatusId;
            }
            $conn->query(
                'UPDATE quotation SET ' . implode(', ', $qSets) . ' WHERE id = ' . (int) $quotationId
            );
        }
    }

    if ($gstin !== '' && $customerId > 0) {
        $conn->query(
            "UPDATE customers SET gstin = '" . $conn->real_escape_string($gstin) . "', updated_by = " . $actingUserId
            . ' WHERE id = ' . $customerId
        );
    }

    // If a PDF was already generated, replace it with the updated document
    if ($isUpdate && $id > 0 && $quotationNo !== '') {
        if (!function_exists('crmDocumentPdfRefreshAfterSave')) {
            require_once __DIR__ . '/document_pdf_helper.php';
        }
        if (is_array($existing) && !empty($existing['sales_order_no'])
            && (string) $existing['sales_order_no'] !== $quotationNo) {
            crmDocumentPdfDeleteStored('sales_order', (string) $existing['sales_order_no']);
        }
        crmDocumentPdfRefreshAfterSave('sales_order', $id, false);
    }

    return [
        'ok'          => true,
        'id'          => $id,
        'sales_order_no'=> $quotationNo,
        'grand_total' => $total,
    ];
}

function salesOrderAjaxListJson()
{
    if (!function_exists('formatCrmMoney')) {
        require_once __DIR__ . '/master_helper.php';
    }
    $conn = getDBConnection();
    ensureSalesOrderTables($conn);

    $dt = crmDtParams(100);
    $q = $dt['search'];
    $recordStatus = apiNormalizeRecordStatusFilter($_POST['record_status'] ?? 'active');
    $canDelete = function_exists('canAccess') ? canAccess('sales_orders', 'delete') : false;
    $canEdit = function_exists('canAccess') ? canAccess('sales_orders', 'edit') : false;
    $canView = function_exists('canAccess') ? canAccess('sales_orders', 'view') : false;
    if (!$canDelete && $recordStatus !== 'active') {
        $recordStatus = 'active';
    }

    $where = [];
    if ($recordStatus === 'active') {
        $where[] = "q.status = 'active'";
    } elseif ($recordStatus === 'inactive') {
        $where[] = "q.status = 'inactive'";
    }

    if (!function_exists('isAdmin')) {
        require_once __DIR__ . '/auth.php';
    }
    $isProductionView = function_exists('isProductionRole') && isProductionRole();

    if ($isProductionView) {
        // Production Manager: all Pending orders only
        $pendingStatusId = getPendingSalesStatusId();
        if ($pendingStatusId <= 0) {
            $pendingStatusId = getSalesStatusIdByName('Open');
        }
        if ($pendingStatusId > 0) {
            $where[] = 'q.sales_status_id = ' . (int) $pendingStatusId;
        } else {
            $where[] = '1=0';
        }
    } elseif (!isAdmin()) {
        $hasAllData = function_exists('canAccess') && canAccess('sales_orders', 'all_data');
        if (!$hasAllData) {
            $hasPersonalData = function_exists('canAccess') && canAccess('sales_orders', 'personal_data');
            if ($hasPersonalData) {
                if (!function_exists('teamScopeSql')) {
                    require_once __DIR__ . '/permission_helper.php';
                }
                $where[] = teamScopeSql('q.created_by');
            } else {
                $where[] = '1=0';
            }
        }
    }

    $whereBase = $where;

    if ($q !== '') {
        $likeEsc = $conn->real_escape_string('%' . $q . '%');
        if ($isProductionView) {
            $where[] = "(q.sales_order_no LIKE '{$likeEsc}')";
        } else {
            $where[] = "(q.sales_order_no LIKE '{$likeEsc}' OR q.customer_name LIKE '{$likeEsc}' OR q.company_name LIKE '{$likeEsc}' OR q.phone LIKE '{$likeEsc}' OR q.email LIKE '{$likeEsc}')";
        }
    }
    if ($where === []) {
        $where[] = '1=1';
    }

    $joinFrom = 'sales_orders q LEFT JOIN inquiries i ON i.id = q.inquiry_id';
    $whereSql = implode(' AND ', $where);
    $whereBaseSql = implode(' AND ', $whereBase !== [] ? $whereBase : ['1=1']);
    [$recordsTotal, $recordsFiltered, $res] = crmDtQuery(
        $conn,
        'q.*, i.inquiry_no, (SELECT quo.quotation_no FROM quotation quo WHERE quo.id = q.quotation_id LIMIT 1) AS quotation_no, (SELECT COUNT(*) FROM sales_order_items qi WHERE qi.sales_order_id = q.id) AS item_count',
        $joinFrom . ' WHERE ' . $whereSql,
        'q.id DESC',
        $dt,
        $joinFrom . ' WHERE ' . $whereBaseSql
    );

    $data = [];
    $sr = $dt['start'] + 1;
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            $isActive = dbIsStatusActive($row['status'] ?? 1);
            $label = $row['sales_order_no'] ?: ('#' . $id);
            $viewUrl = app_url('sales_orders/view.php?id=' . $id);
            $editUrl = app_url('sales_orders/edit.php?id=' . $id);
            $delUrl = app_url('sales_orders/delete.php?id=' . $id);
            $escLabel = htmlspecialchars((string) $label);

            $menuItems = '';
            $salesStatusId = (int) ($row['sales_status_id'] ?? 0);
            $isPending = isSalesOrderPendingStatus($salesStatusId);
            $isApproved = isSalesOrderApproveStatus($salesStatusId);
            $isInProduction = isSalesOrderInProductionStatus($salesStatusId);
            $isPartialDispatch = $salesStatusId > 0 && $salesStatusId === getPartialDispatchSalesStatusId();

            // Production role: view + print only (no customer/price on those pages)
            if (!$isProductionView && $isActive && $canEdit) {
                $menuItems .= '<a href="' . htmlspecialchars($editUrl) . '" class="crm-action-item" role="menuitem">'
                    . '<i class="fa-solid fa-pen"></i><span>Edit</span></a>';
            }
            if (!$isProductionView && $isActive && $canDelete) {
                $menuItems .= '<a href="' . htmlspecialchars($delUrl) . '" class="crm-action-item is-danger btn-delete" data-ajax="1" data-name="' . $escLabel . '" role="menuitem">'
                    . '<i class="fa-solid fa-trash"></i><span>Delete</span></a>';
            }
            if ($canView) {
                $menuItems .= '<a href="' . htmlspecialchars($viewUrl) . '" class="crm-action-item" role="menuitem">'
                    . '<i class="fa-solid fa-eye"></i><span>View</span></a>';
            }
            if ($canView) {
                $printUrl = app_url('sales_orders/print.php?id=' . $id);
                $menuItems .= '<a href="' . htmlspecialchars($printUrl) . '" class="crm-action-item" role="menuitem" target="_blank">'
                    . '<i class="fa-solid fa-print"></i><span>Print</span></a>';
            }
            if (!$isProductionView && $isActive && $canEdit && $isPending) {
                $approveUrl = app_url('sales_orders/ajax_approve.php?id=' . $id);
                $menuItems .= '<a href="' . htmlspecialchars($approveUrl) . '" class="crm-action-item btn-so-approve" data-ajax="1" data-name="' . $escLabel . '" role="menuitem">'
                    . '<i class="fa-solid fa-circle-check"></i><span>Change to Approve</span></a>';
            }
            if (!function_exists('canCreateProductionFromSalesOrder')) {
                require_once __DIR__ . '/production_helper.php';
            }
            if (!$isProductionView && $isActive && ($isApproved || $isInProduction || $isPartialDispatch)
                && canCreateProductionFromSalesOrder($row)) {
                $prodMap = productionIdBySalesOrderMap();
                $prodId = (int) ($prodMap[$id] ?? 0);
                if ($prodId > 0) {
                    $prodUrl = app_url('production/view.php?id=' . $prodId);
                    $menuItems .= '<a href="' . htmlspecialchars($prodUrl) . '" class="crm-action-item" role="menuitem">'
                        . '<i class="fa-solid fa-industry"></i><span>View Production</span></a>';
                } else {
                    $prodUrl = app_url('production/add.php?sales_order_id=' . $id);
                    $menuItems .= '<a href="' . htmlspecialchars($prodUrl) . '" class="crm-action-item" role="menuitem">'
                        . '<i class="fa-solid fa-industry"></i><span>Create Production</span></a>';
                }
            }
            if ($menuItems === '') {
                $actions = '<span class="crm-cell-empty">—</span>';
            } else {
                $actions = '<div class="crm-action-menu">'
                    . '<button type="button" class="crm-action-dots" title="Actions" aria-label="Actions" aria-expanded="false" aria-haspopup="true">'
                    . '<i class="fa-solid fa-ellipsis-vertical"></i></button>'
                    . '<div class="crm-action-dropdown" role="menu" hidden>' . $menuItems . '</div></div>';
            }

            $qDate = (string) ($row['sales_order_date'] ?? '');
            $qDateDisp = ($qDate !== '' && strtotime($qDate)) ? date('d-m-Y', strtotime($qDate)) : '—';
            $inqNo = trim((string) ($row['inquiry_no'] ?? ''));
            $quoNo = trim((string) ($row['quotation_no'] ?? ''));
            $refBadges = [];
            if ($quoNo !== '') {
                $refBadges[] = '<a class="crm-link" href="' . htmlspecialchars(app_url('quotation/view.php?id=' . (int) ($row['quotation_id'] ?? 0))) . '">'
                    . '<span class="code-badge">' . htmlspecialchars($quoNo) . '</span></a>';
            }
            if ($inqNo !== '') {
                $refBadges[] = '<a class="crm-link" href="' . htmlspecialchars(app_url('inquiry/view.php?id=' . (int) $row['inquiry_id'])) . '">'
                    . '<span class="code-badge">' . htmlspecialchars($inqNo) . '</span></a>';
            }
            $inqCell = $refBadges !== []
                ? '<div style="display:flex;flex-direction:column;gap:4px;align-items:flex-start;">' . implode('', $refBadges) . '</div>'
                : '<span class="crm-cell-empty">—</span>';
            $statusCell = salesStatusBadge((int) ($row['sales_status_id'] ?? 0));
            $custName = trim((string) ($row['customer_name'] ?? ''));
            $companyName = trim((string) ($row['company_name'] ?? ''));
            $phoneText = trim((string) ($row['phone'] ?? ''));
            $custParts = [];
            if ($custName !== '') {
                $custParts[] = '<span class="crm-name-cell">' . htmlspecialchars($custName) . '</span>';
            }
            if ($companyName !== '') {
                $custParts[] = '<span class="crm-company-cell">' . htmlspecialchars($companyName) . '</span>';
            }
            if ($phoneText !== '') {
                $custParts[] = '<span class="crm-phone-cell"><i class="fa-solid fa-phone"></i>'
                    . htmlspecialchars($phoneText) . '</span>';
            }
            $customerCell = $custParts === []
                ? '<span class="crm-cell-empty">—</span>'
                : '<div class="crm-customer-company-cell">' . implode(' ', $custParts) . '</div>';

            if ($isProductionView) {
                $data[] = [
                    '<span class="crm-sr">' . ($sr++) . '</span>',
                    '<span class="code-badge">' . htmlspecialchars((string) $row['sales_order_no']) . '</span>',
                    htmlspecialchars($qDateDisp),
                    $inqCell,
                    $statusCell,
                    '<span class="crm-badge">' . (int) ($row['item_count'] ?? 0) . '</span>',
                    $actions,
                ];
            } else {
                $data[] = [
                    '<span class="crm-sr">' . ($sr++) . '</span>',
                    '<span class="code-badge">' . htmlspecialchars((string) $row['sales_order_no']) . '</span>',
                    htmlspecialchars($qDateDisp),
                    $inqCell,
                    $statusCell,
                    $customerCell,
                    '<span class="crm-badge">' . (int) ($row['item_count'] ?? 0) . '</span>',
                    '<strong>' . htmlspecialchars(formatCrmMoney($row['grand_total'] ?? 0, (int) ($row['country_id'] ?? 0))) . '</strong>',
                    $actions,
                ];
            }
        }
    }

    return crmDtResponse($dt['draw'], $recordsTotal, $recordsFiltered, $data);
}
