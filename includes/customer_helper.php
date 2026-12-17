<?php
/**
 * Customer module helpers
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/dbsync.php';
require_once __DIR__ . '/date_helper.php';

function ensureCustomerTables($conn = null)
{
    static $ready = false;
    if ($ready) {
        return;
    }
    $ready = true;
    if ($conn === null) {
        $conn = getDBConnection();
    }
    syncDatabase($conn, false);
}

function getCustomerTypeOptions()
{
    if (!function_exists('getMasterSelectOptions')) {
        require_once __DIR__ . '/master_helper.php';
    }
    ensureCustomerTables();
    return getMasterSelectOptions('customer_types');
}

function generateCustomerCode($conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    ensureCustomerTables($conn);
    if (!function_exists('getCustomerCodePrefix')) {
        require_once __DIR__ . '/settings.php';
    }
    $code = getCustomerCodePrefix();
    $year = date('Y');
    $prefix = $code . '-' . $year . '-';
    $like = $prefix . '%';
    $likeEsc = $conn->real_escape_string($like);
    $res = $conn->query(
        "SELECT customer_code FROM customers WHERE customer_code LIKE '{$likeEsc}' ORDER BY id DESC LIMIT 1"
    );
    $last = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    $next = 1;
    if ($last && preg_match('/(\d+)$/', (string) ($last['customer_code'] ?? ''), $m)) {
        $next = ((int) $m[1]) + 1;
    }
    return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
}

/** @deprecated Use generateCustomerCode() */
function generateCustomerNo($conn = null)
{
    return generateCustomerCode($conn);
}

function findCustomerByCode($code, $excludeId = 0)
{
    $conn = getDBConnection();
    ensureCustomerTables($conn);
    $code = trim((string) $code);
    if ($code === '') {
        return null;
    }
    $excludeId = (int) $excludeId;
    $codeEsc = $conn->real_escape_string($code);
    if ($excludeId > 0) {
        $sql = "SELECT id, customer_code, customer_name FROM customers WHERE customer_code = '{$codeEsc}' AND id <> "
            . (int) $excludeId . ' LIMIT 1';
    } else {
        $sql = "SELECT id, customer_code, customer_name FROM customers WHERE customer_code = '{$codeEsc}' LIMIT 1";
    }
    $res = $conn->query($sql);
    $row = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    return $row ?: null;
}

function getCustomerRow($id)
{
    $conn = getDBConnection();
    ensureCustomerTables($conn);
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    $res = $conn->query('SELECT * FROM customers WHERE id = ' . (int) $id . ' LIMIT 1');
    return ($res && ($row = $res->fetch_assoc())) ? $row : null;
}

function softDeleteCustomer($id)
{
    $conn = getDBConnection();
    ensureCustomerTables($conn);
    $id = (int) $id;
    $deletedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE customers
         SET status = 'inactive', deleted_at = NOW(), deleted_by = " . (int) $deletedBy . "
         WHERE id = " . (int) $id . " AND status = 'active'"
    );
    $n = (int) $conn->affected_rows;
    return $ok && $n > 0;
}

function restoreCustomer($id)
{
    $conn = getDBConnection();
    ensureCustomerTables($conn);
    $id = (int) $id;
    $updatedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE customers
         SET status = 'active', deleted_at = NULL, deleted_by = 0, updated_by = " . (int) $updatedBy . "
         WHERE id = " . (int) $id . " AND status = 'inactive'"
    );
    $n = (int) $conn->affected_rows;
    return $ok && $n > 0;
}

function saveCustomer(array $data, $id = 0, $userId = 0)
{
    $conn = getDBConnection();
    ensureCustomerTables($conn);

    $id = (int) $id;
    $userId = (int) $userId;
    $customerTypeId = (int) ($data['customer_type_id'] ?? 0);
    $priceListId = (int) ($data['price_list_id'] ?? 0);
    $customerName = trim((string) ($data['customer_name'] ?? ''));
    $companyName = trim((string) ($data['company_name'] ?? ''));
    $contactPerson = trim((string) ($data['contact_person'] ?? ''));
    if (!function_exists('normalizeGstin')) {
        require_once __DIR__ . '/gstin_helper.php';
    }
    $gstin = normalizeGstin($data['gstin'] ?? '');
    $email = trim((string) ($data['email'] ?? ''));
    $phone = trim((string) ($data['phone'] ?? ''));
    $whatsapp = trim((string) ($data['whatsapp'] ?? ''));
    $countryId = (int) ($data['country_id'] ?? 0);
    $stateId = (int) ($data['state_id'] ?? 0);
    $cityId = (int) ($data['city_id'] ?? 0);
    $areaId = (int) ($data['area_id'] ?? 0);
    $address = trim((string) ($data['address'] ?? ''));
    $billingAddress = trim((string) ($data['billing_address'] ?? ''));
    $shippingAddress = trim((string) ($data['shipping_address'] ?? ''));
    $remarks = trim((string) ($data['remarks'] ?? ''));
    $bankName = trim((string) ($data['bank_name'] ?? ''));
    $accountNo = trim((string) ($data['account_no'] ?? ''));
    $ifscCode = strtoupper(trim((string) ($data['ifsc_code'] ?? '')));
    $bankAddress = trim((string) ($data['bank_address'] ?? ''));
    $inquiryId = (int) ($data['inquiry_id'] ?? 0);

    // Ensure bank columns exist on customers table
    $custCols = dbTableColumns($conn, 'customers');
    if (!in_array('bank_name', $custCols, true)) {
        @$conn->query("ALTER TABLE customers ADD COLUMN bank_name VARCHAR(150) DEFAULT NULL");
    }
    if (!in_array('account_no', $custCols, true)) {
        @$conn->query("ALTER TABLE customers ADD COLUMN account_no VARCHAR(60) DEFAULT NULL");
    }
    if (!in_array('ifsc_code', $custCols, true)) {
        @$conn->query("ALTER TABLE customers ADD COLUMN ifsc_code VARCHAR(20) DEFAULT NULL");
    }
    if (!in_array('bank_address', $custCols, true)) {
        @$conn->query("ALTER TABLE customers ADD COLUMN bank_address VARCHAR(255) DEFAULT NULL");
    }

    // Unique mobile_number (phone) & company_name check
    $idInt = (int) $id;
    if ($phone !== '') {
        $phEsc = $conn->real_escape_string($phone);
        $dupPh = $conn->query("SELECT id FROM customers WHERE phone = '{$phEsc}' AND id != {$idInt} AND status != 'deleted' LIMIT 1");
        if ($dupPh && $dupPh->num_rows > 0) {
            return ['ok' => false, 'error' => 'Mobile number already exists.', 'id' => 0];
        }
    }
    if ($companyName !== '') {
        $coEsc = $conn->real_escape_string($companyName);
        $dupCo = $conn->query("SELECT id FROM customers WHERE LOWER(TRIM(company_name)) = LOWER('{$coEsc}') AND id != {$idInt} AND status != 'deleted' LIMIT 1");
        if ($dupCo && $dupCo->num_rows > 0) {
            return ['ok' => false, 'error' => 'Company name already exists.', 'id' => 0];
        }
    }

    // Required (except customer_code, price_list, billing/shipping address, remarks)
    if ($customerTypeId <= 0) {
        return ['ok' => false, 'error' => 'Customer Type is required.', 'id' => $id];
    }
    if ($customerName === '') {
        return ['ok' => false, 'error' => 'Customer Name is required.', 'id' => $id];
    }
    if (!function_exists('validateCrmNameTextFields')) {
        require_once __DIR__ . '/name_validation_helper.php';
    }
    $nameCheck = validateCrmNameTextFields([
        'customer_name'  => $customerName,
        'company_name'   => $companyName,
        'contact_person' => $contactPerson,
    ], ['customer_name', 'company_name', 'contact_person']);
    if (empty($nameCheck['ok'])) {
        return ['ok' => false, 'error' => (string) ($nameCheck['error'] ?? 'Invalid name.'), 'id' => $id];
    }
    if ($companyName === '') {
        return ['ok' => false, 'error' => 'Company is required.', 'id' => $id];
    }
    if ($contactPerson === '') {
        return ['ok' => false, 'error' => 'Contact Person is required.', 'id' => $id];
    }
    $gstinErr = gstinValidationError($gstin);
    if ($gstinErr !== '') {
        return ['ok' => false, 'error' => $gstinErr, 'id' => $id];
    }
    if ($phone === '') {
        return ['ok' => false, 'error' => 'Phone is required.', 'id' => $id];
    }
    if ($whatsapp === '') {
        return ['ok' => false, 'error' => 'WhatsApp is required.', 'id' => $id];
    }
    if ($email === '') {
        return ['ok' => false, 'error' => 'Email is required.', 'id' => $id];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Enter a valid email address.', 'id' => $id];
    }
    $locationOptional = !empty($data['location_optional']);
    if (!$locationOptional) {
        if ($countryId <= 0) {
            return ['ok' => false, 'error' => 'Country is required.', 'id' => $id];
        }
        if ($stateId <= 0) {
            return ['ok' => false, 'error' => 'State is required.', 'id' => $id];
        }
        if ($cityId <= 0) {
            return ['ok' => false, 'error' => 'City is required.', 'id' => $id];
        }
        if ($areaId <= 0) {
            return ['ok' => false, 'error' => 'Area is required.', 'id' => $id];
        }
        if ($address === '') {
            return ['ok' => false, 'error' => 'Address is required.', 'id' => $id];
        }
    }

    if (!function_exists('getInquiryPhoneMaxLength')) {
        require_once __DIR__ . '/settings.php';
    }
    $phoneMaxLen = getInquiryPhoneMaxLength();
    foreach (['Phone' => $phone, 'WhatsApp' => $whatsapp] as $label => $val) {
        if (!isValidInquiryPhoneChars($val)) {
            return [
                'ok' => false,
                'error' => $label . ' may only contain digits and special characters (+ - ( ) . / space).',
                'id' => $id,
            ];
        }
        if (mb_strlen($val) > $phoneMaxLen) {
            return [
                'ok' => false,
                'error' => $label . ' cannot exceed ' . $phoneMaxLen . ' characters.',
                'id' => $id,
            ];
        }
    }

    if (!function_exists('isCustomerCodeAuto')) {
        require_once __DIR__ . '/settings.php';
    }
    $customerCodeAuto = isCustomerCodeAuto();
    $customerCodeManual = trim((string) ($data['customer_code'] ?? ''));

    if ($id > 0) {
        $existing = getCustomerRow($id);
        if (!$existing || !dbIsStatusActive($existing['status'] ?? 0)) {
            return ['ok' => false, 'error' => 'Customer not found.', 'id' => $id];
        }
        $customerCode = (string) ($existing['customer_code'] ?? '');
        if (!$customerCodeAuto) {
            if ($customerCodeManual === '') {
                return ['ok' => false, 'error' => 'Customer Code is required.', 'id' => $id];
            }
            $dup = findCustomerByCode($customerCodeManual, $id);
            if ($dup) {
                return ['ok' => false, 'error' => 'Customer Code already exists.', 'id' => $id];
            }
            $customerCode = $customerCodeManual;
        }
        $updatedBy = $userId > 0 ? $userId : auditUserId();
        $sq = static function ($s) use ($conn) {
            return "'" . $conn->real_escape_string((string) $s) . "'";
        };
        $hasPlCol = in_array('price_list_id', dbTableColumns($conn, 'customers'), true);
        $sql = 'UPDATE customers SET customer_code=' . $sq($customerCode)
            . ', customer_type_id=' . (int) $customerTypeId
            . ($hasPlCol ? (', price_list_id=' . (int) $priceListId) : '')
            . ', customer_name=' . $sq($customerName)
            . ', company_name=' . $sq($companyName)
            . ', contact_person=' . $sq($contactPerson)
            . ', gstin=' . $sq($gstin)
            . ', bank_name=' . $sq($bankName)
            . ', account_no=' . $sq($accountNo)
            . ', ifsc_code=' . $sq($ifscCode)
            . ', bank_address=' . $sq($bankAddress)
            . ', email=' . $sq($email)
            . ', phone=' . $sq($phone)
            . ', whatsapp=' . $sq($whatsapp)
            . ', country_id=' . (int) $countryId
            . ', state_id=' . (int) $stateId
            . ', city_id=' . (int) $cityId
            . ', area_id=' . (int) $areaId
            . ', address=' . $sq($address)
            . ', billing_address=' . $sq($billingAddress)
            . ', shipping_address=' . $sq($shippingAddress)
            . ', remarks=' . $sq($remarks)
            . ', updated_by=' . (int) $updatedBy
            . ' WHERE id=' . (int) $id . " AND status='active'";
        $ok = $conn->query($sql);
        $err = $conn->error;
        return ['ok' => $ok, 'error' => $err, 'id' => $id, 'customer_code' => $customerCode];
    }

    if ($customerCodeAuto) {
        $customerCode = generateCustomerCode($conn);
    } else {
        if ($customerCodeManual === '') {
            return ['ok' => false, 'error' => 'Customer Code is required.', 'id' => 0];
        }
        if (findCustomerByCode($customerCodeManual)) {
            return ['ok' => false, 'error' => 'Customer Code already exists.', 'id' => 0];
        }
        $customerCode = $customerCodeManual;
    }
    $createdBy = $userId > 0 ? $userId : auditUserId();
    $sq = static function ($s) use ($conn) {
        return "'" . $conn->real_escape_string((string) $s) . "'";
    };
    $hasPlCol = in_array('price_list_id', dbTableColumns($conn, 'customers'), true);
    $insertCols = 'customer_code, customer_type_id'
        . ($hasPlCol ? ', price_list_id' : '')
        . ', customer_name, company_name, contact_person, gstin,
          email, phone, whatsapp, country_id, state_id, city_id, area_id, address,
          billing_address, shipping_address, remarks,
          bank_name, account_no, ifsc_code, bank_address,
          inquiry_id, created_by, updated_by, status';
    $sql = 'INSERT INTO customers (' . $insertCols . ') VALUES ('
        . $sq($customerCode) . ','
        . (int) $customerTypeId . ','
        . ($hasPlCol ? ((int) $priceListId . ',') : '')
        . $sq($customerName) . ','
        . $sq($companyName) . ','
        . $sq($contactPerson) . ','
        . $sq($gstin) . ','
        . $sq($email) . ','
        . $sq($phone) . ','
        . $sq($whatsapp) . ','
        . (int) $countryId . ','
        . (int) $stateId . ','
        . (int) $cityId . ','
        . (int) $areaId . ','
        . $sq($address) . ','
        . $sq($billingAddress) . ','
        . $sq($shippingAddress) . ','
        . $sq($remarks) . ','
        . $sq($bankName) . ','
        . $sq($accountNo) . ','
        . $sq($ifscCode) . ','
        . $sq($bankAddress) . ','
        . (int) $inquiryId . ','
        . (int) $createdBy . ','
        . (int) $createdBy . ", 'active')";
    $ok = $conn->query($sql);
    $err = $conn->error;
    $newId = (int) $conn->insert_id;
    return ['ok' => $ok, 'error' => $err, 'id' => $newId, 'customer_code' => $customerCode];
}

function getConvertedInquiryStatusId()
{
    if (!function_exists('getInquiryStatusRows')) {
        require_once __DIR__ . '/inquiry_helper.php';
    }
    $rows = getInquiryStatusRows();
    foreach ($rows as $id => $row) {
        $n = strtolower((string) ($row['name'] ?? ''));
        if (strpos($n, 'convert') !== false || strpos($n, 'won') !== false) {
            return (int) $id;
        }
    }
    return 0;
}

/**
 * Convert inquiry → customer.
 */
function convertInquiryToCustomer($inquiryId, $userId = 0, $customerTypeId = 0)
{
    if (!function_exists('getInquiryRow')) {
        require_once __DIR__ . '/inquiry_helper.php';
    }
    if (!function_exists('canAccessInquiryRecord')) {
        require_once __DIR__ . '/inquiry_helper.php';
    }

    $conn = getDBConnection();
    ensureCustomerTables($conn);
    if (function_exists('ensureInquiryTables')) {
        ensureInquiryTables($conn);
    }

    $inquiryId = (int) $inquiryId;
    $userId = (int) $userId;
    $customerTypeId = (int) $customerTypeId;
    $row = getInquiryRow($inquiryId);
    if (!$row || !dbIsStatusActive($row['status'] ?? 0)) {
        return ['ok' => false, 'error' => 'Inquiry not found.', 'customer_id' => 0, 'customer_code' => ''];
    }
    if (!canAccessInquiryRecord($row)) {
        return ['ok' => false, 'error' => 'You do not have access to this inquiry.', 'customer_id' => 0, 'customer_code' => ''];
    }

    $existingCustomerId = (int) ($row['customer_id'] ?? 0);
    if ($existingCustomerId > 0) {
        $cust = getCustomerRow($existingCustomerId);
        if ($cust && dbIsStatusActive($cust['status'] ?? 0)) {
            return [
                'ok' => true,
                'error' => '',
                'customer_id' => $existingCustomerId,
                'customer_code' => (string) ($cust['customer_code'] ?? ''),
                'already' => true,
            ];
        }
    }

    $chkRes = $conn->query(
        "SELECT id, customer_code FROM customers WHERE inquiry_id = " . (int) $inquiryId . " AND status = 'active' LIMIT 1"
    );
    $exist = ($chkRes && ($er = $chkRes->fetch_assoc())) ? $er : null;
    if ($exist) {
        $cid = (int) $exist['id'];
        $conn->query('UPDATE inquiries SET customer_id = ' . $cid . ' WHERE id = ' . $inquiryId);
        return [
            'ok' => true,
            'error' => '',
            'customer_id' => $cid,
            'customer_code' => (string) ($exist['customer_code'] ?? ''),
            'already' => true,
        ];
    }

    $customerName = trim((string) ($row['customer_name'] ?? ''));
    $companyName = trim((string) ($row['company_name'] ?? ''));
    $contactPerson = trim((string) ($row['contact_person_name'] ?? ''));
    if ($contactPerson === '') {
        $contactPerson = $customerName;
    }

    $remarkParts = [];
    $reqDetails = trim((string) ($row['requirement_details'] ?? ''));
    if ($reqDetails !== '') {
        $remarkParts[] = $reqDetails;
    }

    if (function_exists('getInquiryProducts')) {
        $inqProducts = getInquiryProducts($inquiryId);
        if (!empty($inqProducts)) {
            $productMap = function_exists('getInquiryProductOptions') ? getInquiryProductOptions() : [];
            $prodLines = [];
            foreach ($inqProducts as $line) {
                $pid = (int) ($line['product_id'] ?? 0);
                if ($pid <= 0) {
                    continue;
                }
                $pname = trim((string) ($productMap[$pid] ?? ('#' . $pid)));
                $qtyVal = (float) ($line['qty'] ?? 1);
                $qtyStr = fmod($qtyVal, 1.0) === 0.0 ? (string) (int) $qtyVal : rtrim(rtrim(number_format($qtyVal, 2, '.', ''), '0'), '.');
                $lineReq = trim((string) ($line['requirements'] ?? ''));
                $itemText = $pname . ' (Qty: ' . $qtyStr . ($lineReq !== '' ? ' - ' . $lineReq : '') . ')';
                $prodLines[] = $itemText;
            }
            if ($prodLines !== []) {
                $remarkParts[] = 'Products: ' . implode(', ', $prodLines);
            }
        }
    }

    $inqNo = trim((string) ($row['inquiry_no'] ?? ''));
    $sourceName = '';
    $sourceId = (int) ($row['inquiry_source_id'] ?? 0);
    if ($sourceId > 0 && function_exists('getInquirySources')) {
        $sources = getInquirySources();
        $sourceName = trim((string) ($sources[$sourceId] ?? ''));
    }

    if (!function_exists('isCustomerCodeAuto')) {
        require_once __DIR__ . '/settings.php';
    }
    $customerPayload = [
        'customer_type_id' => $customerTypeId,
        'customer_name' => $customerName,
        'company_name' => $companyName,
        'contact_person' => $contactPerson,
        'email' => $row['email'] ?? '',
        'phone' => $row['phone'] ?? '',
        'whatsapp' => $row['whatsapp'] ?? '',
        'country_id' => $row['country_id'] ?? 0,
        'state_id' => $row['state_id'] ?? 0,
        'city_id' => $row['city_id'] ?? 0,
        'area_id' => $row['area_id'] ?? 0,
        'address' => $row['address'] ?? '',
        'remarks' => implode("\n", $remarkParts),
        'inquiry_id' => $inquiryId,
    ];
    if (!isCustomerCodeAuto()) {
        $customerPayload['customer_code'] = generateCustomerCode($conn);
    }

    $result = saveCustomer($customerPayload, 0, $userId);

    if (!$result['ok'] || (int) $result['id'] <= 0) {
        return [
            'ok' => false,
            'error' => (string) ($result['error'] ?? 'Failed to create customer.'),
            'customer_id' => 0,
            'customer_code' => '',
        ];
    }

    $customerId = (int) $result['id'];
    $cust = getCustomerRow($customerId);
    $customerCode = (string) ($cust['customer_code'] ?? ($result['customer_code'] ?? ''));

    $convertedStatusId = getConvertedInquiryStatusId();
    if ($convertedStatusId > 0) {
        $fromStatusId = (int) ($row['inquiry_status_id'] ?? 0);
        $conn->query(
            'UPDATE inquiries SET customer_id = ' . (int) $customerId
            . ', inquiry_status_id = ' . (int) $convertedStatusId
            . ' WHERE id = ' . (int) $inquiryId
        );
        if (!function_exists('logInquiryStatusHistory')) {
            require_once __DIR__ . '/inquiry_helper.php';
        }
        logInquiryStatusHistory($inquiryId, $fromStatusId, $convertedStatusId, $userId, $conn);
    } else {
        $conn->query(
            'UPDATE inquiries SET customer_id = ' . (int) $customerId . ' WHERE id = ' . (int) $inquiryId
        );
    }

    return [
        'ok' => true,
        'error' => '',
        'customer_id' => $customerId,
        'customer_code' => $customerCode,
        'already' => false,
    ];
}

/**
 * Non-admin (Sales Person) sees only customers they created.
 */
function canAccessCustomerRecord(array $row)
{
    if (!function_exists('canAccessTeamOwnedRecord')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    return canAccessTeamOwnedRecord($row, 'customers', ['created_by']);
}

function customerAjaxListJson()
{
    $conn = getDBConnection();
    ensureCustomerTables($conn);

    $dt = crmDtParams(100);
    $q = $dt['search'];
    $customerTypeId = (int) ($_POST['customer_type_id'] ?? 0);
    $countryId = (int) ($_POST['country_id'] ?? 0);
    $stateId = (int) ($_POST['state_id'] ?? 0);
    $cityId = (int) ($_POST['city_id'] ?? 0);
    $recordStatus = apiNormalizeRecordStatusFilter($_POST['record_status'] ?? 'active');

    $canDelete = function_exists('canAccess') ? canAccess('customers', 'delete') : false;
    $canEdit = function_exists('canAccess') ? canAccess('customers', 'edit') : false;
    $canView = function_exists('canAccess') ? canAccess('customers', 'view') : false;
    if (!$canDelete && $recordStatus !== 'active') {
        $recordStatus = 'active';
    }

    $where = [];

    if ($recordStatus === 'active') {
        $where[] = "c.status = 'active'";
    } elseif ($recordStatus === 'inactive') {
        $where[] = "c.status = 'inactive'";
    }

    // Sales / role users: scope by role's All Data vs Personal Data right
    if (!function_exists('isAdmin')) {
        require_once __DIR__ . '/auth.php';
    }
    if (!isAdmin()) {
        $hasAllData = function_exists('canAccess') && canAccess('customers', 'all_data');
        if (!$hasAllData) {
            $hasPersonalData = function_exists('canAccess') && canAccess('customers', 'personal_data');
            if ($hasPersonalData) {
                if (!function_exists('teamScopeSql')) {
                    require_once __DIR__ . '/permission_helper.php';
                }
                $where[] = teamScopeSql('c.created_by');
            } else {
                $where[] = '1=0';
            }
        }
    }

    $whereBase = $where;

    if ($customerTypeId > 0) {
        $where[] = 'c.customer_type_id = ' . (int) $customerTypeId;
    }
    if ($countryId > 0) {
        $where[] = 'c.country_id = ' . (int) $countryId;
    }
    if ($stateId > 0) {
        $where[] = 'c.state_id = ' . (int) $stateId;
    }
    if ($cityId > 0) {
        $where[] = 'c.city_id = ' . (int) $cityId;
    }
    if ($q !== '') {
        $likeEsc = $conn->real_escape_string('%' . $q . '%');
        $where[] = "(c.customer_code LIKE '{$likeEsc}' OR c.customer_name LIKE '{$likeEsc}' OR c.company_name LIKE '{$likeEsc}' OR c.contact_person LIKE '{$likeEsc}' OR c.phone LIKE '{$likeEsc}' OR c.whatsapp LIKE '{$likeEsc}' OR c.email LIKE '{$likeEsc}' OR c.address LIKE '{$likeEsc}')";
    }
    if ($where === []) {
        $where[] = '1=1';
    }

    $whereSql = implode(' AND ', $where);
    $whereBaseSql = implode(' AND ', $whereBase !== [] ? $whereBase : ['1=1']);
    [$recordsTotal, $recordsFiltered, $res] = crmDtQuery(
        $conn,
        'c.*',
        'customers c WHERE ' . $whereSql,
        'c.id DESC',
        $dt,
        'customers c WHERE ' . $whereBaseSql
    );

    if (!function_exists('getMasterNamesByIds')) {
        require_once __DIR__ . '/master_helper.php';
    }
    $typesMap = getCustomerTypeOptions();

    $rawRows = [];
    $cityIds = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rawRows[] = $row;
            $cid = (int) ($row['city_id'] ?? 0);
            if ($cid > 0) {
                $cityIds[] = $cid;
            }
        }
    }
    $cities = getMasterNamesByIds('cities', $cityIds);

    $data = [];
    $sr = $dt['start'] + 1;
    foreach ($rawRows as $row) {
            $id = (int) $row['id'];
            $isActive = dbIsStatusActive($row['status'] ?? 1);
            $label = $row['customer_name'] ?: ($row['customer_code'] ?? ('#' . $id));
            $viewUrl = app_url('customers/view.php?id=' . $id);
            $editUrl = app_url('customers/edit.php?id=' . $id);
            $delUrl = app_url('customers/delete.php?id=' . $id);

            $typeName = $typesMap[(int) ($row['customer_type_id'] ?? 0)] ?? '';
            $cityName = $cities[(int) ($row['city_id'] ?? 0)] ?? '';
            $escLabel = htmlspecialchars((string) $label);

            $menuItems = '';
            if ($canView) {
                $menuItems .= '<a href="' . htmlspecialchars($viewUrl) . '" class="crm-action-item" role="menuitem">'
                    . '<i class="fa-solid fa-eye"></i><span>View</span></a>';
            }
            if ($isActive) {
                if ($canEdit) {
                    $menuItems .= '<a href="' . htmlspecialchars($editUrl) . '" class="crm-action-item" role="menuitem">'
                        . '<i class="fa-solid fa-pen"></i><span>Edit</span></a>';
                    $custCode = htmlspecialchars((string) ($row['customer_code'] ?? ''), ENT_QUOTES);
                    $custName = htmlspecialchars((string) ($row['customer_name'] ?? ''), ENT_QUOTES);
                    $custCo = htmlspecialchars((string) ($row['company_name'] ?? ''), ENT_QUOTES);
                    $custPhone = htmlspecialchars((string) ($row['phone'] ?? ''), ENT_QUOTES);
                    $custWp = htmlspecialchars((string) ($row['whatsapp'] ?? ''), ENT_QUOTES);
                    $menuItems .= '<button type="button" class="crm-action-item js-customer-add-followup" role="menuitem"'
                        . ' data-id="' . $id . '"'
                        . ' data-customer-code="' . $custCode . '"'
                        . ' data-customer="' . $custName . '"'
                        . ' data-company="' . $custCo . '"'
                        . ' data-phone="' . $custPhone . '"'
                        . ' data-whatsapp="' . $custWp . '">'
                        . '<i class="fa-solid fa-clock-rotate-left"></i><span>Add Follow-Up</span></button>';
                    $menuItems .= '<button type="button" class="crm-action-item js-customer-followup-list" role="menuitem"'
                        . ' data-id="' . $id . '"'
                        . ' data-customer-code="' . $custCode . '"'
                        . ' data-customer="' . $custName . '"'
                        . ' data-company="' . $custCo . '"'
                        . ' data-phone="' . $custPhone . '"'
                        . ' data-whatsapp="' . $custWp . '">'
                        . '<i class="fa-solid fa-list"></i><span>Follow-Up List</span></button>';
                }
                if ($canDelete) {
                    $menuItems .= '<a href="' . htmlspecialchars($delUrl) . '" class="crm-action-item is-danger btn-delete" data-ajax="1" data-name="' . $escLabel . '" role="menuitem">'
                        . '<i class="fa-solid fa-trash"></i><span>Delete</span></a>';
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

            if (!function_exists('crmRecordStatusToggleHtml')) {
                require_once __DIR__ . '/record_status_helper.php';
            }
            $recordStatusCell = crmRecordStatusToggleHtml($id, $isActive, [
                'can_toggle' => $canDelete,
                'activate_url' => app_url('customers/restore.php?id=' . $id),
                'deactivate_url' => app_url('customers/delete.php?id=' . $id),
            ]);

            $data[] = [
                '<span class="crm-sr">' . ($sr++) . '</span>',
                '<span class="code-badge">' . htmlspecialchars((string) $row['customer_code']) . '</span>',
                htmlspecialchars((string) ($typeName !== '' ? $typeName : '—')),
                '<span class="crm-name-cell">' . htmlspecialchars((string) $row['customer_name']) . '</span>',
                htmlspecialchars((string) (($row['company_name'] ?? '') !== '' ? $row['company_name'] : '—')),
                htmlspecialchars((string) (($row['phone'] ?? '') !== '' ? $row['phone'] : '—')),
                htmlspecialchars((string) ($cityName !== '' ? $cityName : '—')),
                $recordStatusCell,
                $actions,
            ];
    }
    return crmDtResponse($dt['draw'], $recordsTotal, $recordsFiltered, $data);
}
