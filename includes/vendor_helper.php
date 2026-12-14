<?php
/**
 * Vendor helpers
 */
require_once __DIR__ . '/dbsync.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/master_helper.php';

function ensureVendorTables($conn = null)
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

function generateVendorCode($conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    ensureVendorTables($conn);
    if (!function_exists('getVendorCodePrefix')) {
        require_once __DIR__ . '/settings.php';
    }
    $code = getVendorCodePrefix();
    $year = date('Y');
    $prefix = $code . '-' . $year . '-';
    $likeEsc = $conn->real_escape_string($prefix . '%');
    $res = $conn->query(
        "SELECT vendor_code FROM vendors WHERE vendor_code LIKE '{$likeEsc}' ORDER BY id DESC LIMIT 1"
    );
    $last = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    $next = 1;
    if ($last && preg_match('/(\d+)$/', (string) ($last['vendor_code'] ?? ''), $m)) {
        $next = ((int) $m[1]) + 1;
    }
    return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
}

function getVendorRow($id)
{
    $conn = getDBConnection();
    ensureVendorTables($conn);
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    $res = $conn->query('SELECT * FROM vendors WHERE id = ' . $id . ' LIMIT 1');
    return ($res && ($row = $res->fetch_assoc())) ? $row : null;
}

function getVendorOptions()
{
    $conn = getDBConnection();
    ensureVendorTables($conn);
    $opts = [];
    $hasCurrency = dbTableExists($conn, 'master_countries')
        && in_array('currency_symbol', dbTableColumns($conn, 'master_countries'), true);
    $currencySelect = $hasCurrency ? ', co.currency_symbol' : ", '' AS currency_symbol";
    $currencyJoin = $hasCurrency ? ' LEFT JOIN master_countries co ON co.id = v.country_id' : '';
    $res = $conn->query(
        "SELECT v.id, v.name, v.company_name, v.vendor_code, v.gstin, v.country_id, v.state_id{$currencySelect}
         FROM vendors v{$currencyJoin}
         WHERE v.status = 'active' ORDER BY v.name ASC"
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $label = (string) ($row['name'] ?? '');
            $code = trim((string) ($row['vendor_code'] ?? ''));
            if ($code !== '') {
                $label = $label . ' (' . $code . ')';
            }
            $sym = trim((string) ($row['currency_symbol'] ?? ''));
            if ($sym === '' && function_exists('getCountryCurrencySymbol')) {
                $sym = getCountryCurrencySymbol((int) ($row['country_id'] ?? 0), $conn);
            }
            $opts[(int) $row['id']] = [
                'label' => $label,
                'name' => (string) ($row['name'] ?? ''),
                'company_name' => (string) ($row['company_name'] ?? ''),
                'gstin' => strtoupper(trim((string) ($row['gstin'] ?? ''))),
                'country_id' => (int) ($row['country_id'] ?? 0),
                'state_id' => (int) ($row['state_id'] ?? 0),
                'currency_symbol' => $sym !== '' ? $sym : '₹',
            ];
        }
    }
    return $opts;
}

function canAccessVendorRecord(array $row)
{
    if (!function_exists('canAccessTeamOwnedRecord')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    return canAccessTeamOwnedRecord($row, 'vendors', ['created_by']);
}

function saveVendor(array $data, $id = 0, $userId = 0)
{
    $conn = getDBConnection();
    ensureVendorTables($conn);
    $id = (int) $id;
    $userId = (int) ($userId > 0 ? $userId : auditUserId());
    $name = trim((string) ($data['name'] ?? ''));
    if ($name === '') {
        return ['ok' => false, 'error' => 'Vendor name is required.', 'id' => $id];
    }
    $email = trim((string) ($data['email'] ?? ''));
    $phone = trim((string) ($data['phone'] ?? ''));
    if ($phone === '') {
        return ['ok' => false, 'error' => 'Mobile number is required.', 'id' => $id];
    }
    $dupPhone = findVendorByPhone($phone, $id);
    if ($dupPhone) {
        $dupLabel = trim((string) ($dupPhone['name'] ?? ''));
        $dupCode = trim((string) ($dupPhone['vendor_code'] ?? ''));
        $hint = $dupLabel !== '' ? $dupLabel : ($dupCode !== '' ? $dupCode : '#' . (int) ($dupPhone['id'] ?? 0));
        return ['ok' => false, 'error' => 'Mobile number already exists for vendor: ' . $hint, 'id' => $id];
    }
    $whatsapp = trim((string) ($data['whatsapp'] ?? ''));
    $address = trim((string) ($data['address'] ?? ''));
    if ($address === '') {
        return ['ok' => false, 'error' => 'Address is required.', 'id' => $id];
    }
    $pincode = trim((string) ($data['pincode'] ?? ''));
    $countryId = (int) ($data['country_id'] ?? 0);
    if (!function_exists('isIndiaCountryId')) {
        require_once __DIR__ . '/master_helper.php';
    }
    $gstin = '';
    if (isIndiaCountryId($countryId)) {
        if (!function_exists('normalizeGstin')) {
            require_once __DIR__ . '/gstin_helper.php';
        }
        $gstin = normalizeGstin($data['gstin'] ?? '');
        $gstinErr = gstinValidationError($gstin);
        if ($gstinErr !== '') {
            return ['ok' => false, 'error' => $gstinErr, 'id' => $id];
        }
        if ($gstin !== '') {
            $dupGstin = findVendorByGstin($gstin, $id);
            if ($dupGstin) {
                $dupLabel = trim((string) ($dupGstin['name'] ?? ''));
                $dupCode = trim((string) ($dupGstin['vendor_code'] ?? ''));
                $hint = $dupLabel !== '' ? $dupLabel : ($dupCode !== '' ? $dupCode : '#' . (int) ($dupGstin['id'] ?? 0));
                return ['ok' => false, 'error' => 'GST number already exists for vendor: ' . $hint, 'id' => $id];
            }
        }
    }
    $stateId = (int) ($data['state_id'] ?? 0);
    $cityId = (int) ($data['city_id'] ?? 0);
    $areaId = (int) ($data['area_id'] ?? 0);
    if ($countryId <= 0 || $stateId <= 0 || $cityId <= 0) {
        return ['ok' => false, 'error' => 'Country, state and city are required.', 'id' => $id];
    }
    $status = function_exists('dbNormalizeRecordStatus')
        ? dbNormalizeRecordStatus($data['status'] ?? 'active', true)
        : 'active';
    if ($id > 0) {
        $existing = getVendorRow($id);
        if (!$existing || !dbIsStatusActive($existing['status'] ?? 0)) {
            return ['ok' => false, 'error' => 'Vendor not found.', 'id' => $id];
        }
        $vendorCode = (string) ($existing['vendor_code'] ?? '');
        $ok = $conn->query(
            "UPDATE vendors SET
                vendor_code = '" . $conn->real_escape_string($vendorCode) . "',
                name = '" . $conn->real_escape_string($name) . "',
                email = '" . $conn->real_escape_string($email) . "',
                phone = '" . $conn->real_escape_string($phone) . "',
                whatsapp = '" . $conn->real_escape_string($whatsapp) . "',
                gstin = '" . $conn->real_escape_string($gstin) . "',
                address = '" . $conn->real_escape_string($address) . "',
                pincode = '" . $conn->real_escape_string($pincode) . "',
                country_id = " . $countryId . ",
                state_id = " . $stateId . ",
                city_id = " . $cityId . ",
                area_id = " . $areaId . ",
                status = '" . $conn->real_escape_string($status) . "',
                updated_by = " . $userId . "
             WHERE id = " . $id
        );
    } else {
        $vendorCode = generateVendorCode($conn);
        $dup = findVendorByCode($vendorCode, 0);
        if ($dup) {
            return ['ok' => false, 'error' => 'Vendor code already exists.', 'id' => 0];
        }
        $ok = $conn->query(
            "INSERT INTO vendors
             (vendor_code, name, email, phone, whatsapp, gstin, address, pincode,
              country_id, state_id, city_id, area_id, status, created_by, updated_by)
             VALUES (
                '" . $conn->real_escape_string($vendorCode) . "',
                '" . $conn->real_escape_string($name) . "',
                '" . $conn->real_escape_string($email) . "',
                '" . $conn->real_escape_string($phone) . "',
                '" . $conn->real_escape_string($whatsapp) . "',
                '" . $conn->real_escape_string($gstin) . "',
                '" . $conn->real_escape_string($address) . "',
                '" . $conn->real_escape_string($pincode) . "',
                " . $countryId . ", " . $stateId . ", " . $cityId . ", " . $areaId . ",
                '" . $conn->real_escape_string($status) . "', " . $userId . ", " . $userId . "
             )"
        );
        $id = (int) $conn->insert_id;
    }
    if (!$ok) {
        return ['ok' => false, 'error' => 'Save failed.', 'id' => $id];
    }
    return ['ok' => true, 'id' => $id, 'vendor_code' => $vendorCode];
}

function findVendorByCode($code, $excludeId = 0)
{
    $conn = getDBConnection();
    ensureVendorTables($conn);
    $code = trim((string) $code);
    if ($code === '') {
        return null;
    }
    $excludeId = (int) $excludeId;
    $codeEsc = $conn->real_escape_string($code);
    $sql = "SELECT id, vendor_code, name FROM vendors WHERE vendor_code = '{$codeEsc}'";
    if ($excludeId > 0) {
        $sql .= ' AND id <> ' . $excludeId;
    }
    $sql .= ' LIMIT 1';
    $res = $conn->query($sql);
    return ($res && ($r = $res->fetch_assoc())) ? $r : null;
}

/**
 * Active vendor with same mobile (digits compared). Exclude $excludeId on edit.
 */
function findVendorByPhone($phone, $excludeId = 0)
{
    $digits = preg_replace('/\D+/', '', (string) $phone);
    if ($digits === '') {
        return null;
    }
    $conn = getDBConnection();
    ensureVendorTables($conn);
    $excludeId = (int) $excludeId;
    $sql = "SELECT id, vendor_code, name, phone FROM vendors WHERE status = 'active'";
    if ($excludeId > 0) {
        $sql .= ' AND id <> ' . $excludeId;
    }
    $res = $conn->query($sql);
    if (!$res) {
        return null;
    }
    while ($row = $res->fetch_assoc()) {
        $other = preg_replace('/\D+/', '', (string) ($row['phone'] ?? ''));
        if ($other !== '' && $other === $digits) {
            return $row;
        }
    }
    return null;
}

/**
 * Active vendor with same GSTIN. Empty GSTIN skipped. Exclude $excludeId on edit.
 */
function findVendorByGstin($gstin, $excludeId = 0)
{
    if (!function_exists('normalizeGstin')) {
        require_once __DIR__ . '/gstin_helper.php';
    }
    $gstin = normalizeGstin($gstin);
    if ($gstin === '') {
        return null;
    }
    $conn = getDBConnection();
    ensureVendorTables($conn);
    $excludeId = (int) $excludeId;
    $esc = $conn->real_escape_string($gstin);
    $sql = "SELECT id, vendor_code, name, gstin FROM vendors
            WHERE status = 'active' AND UPPER(TRIM(gstin)) = '{$esc}'";
    if ($excludeId > 0) {
        $sql .= ' AND id <> ' . $excludeId;
    }
    $sql .= ' LIMIT 1';
    $res = $conn->query($sql);
    return ($res && ($r = $res->fetch_assoc())) ? $r : null;
}

function softDeleteVendor($id)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $deletedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE vendors SET status = 'inactive', deleted_at = NOW(), deleted_by = " . (int) $deletedBy
        . " WHERE id = " . $id . " AND status = 'active'"
    );
    return $ok && (int) $conn->affected_rows > 0;
}

function restoreVendor($id)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $updatedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE vendors SET status = 'active', deleted_at = NULL, deleted_by = 0, updated_by = " . (int) $updatedBy
        . " WHERE id = " . $id . " AND status = 'inactive'"
    );
    return $ok && (int) $conn->affected_rows > 0;
}

function vendorAjaxListJson()
{
    $conn = getDBConnection();
    ensureVendorTables($conn);
    $dt = crmDtParams(100);
    $q = $dt['search'];
    $recordStatus = apiNormalizeRecordStatusFilter($_POST['record_status'] ?? 'active');
    $canDelete = canAccess('vendors', 'delete');
    $canEdit = canAccess('vendors', 'edit');
    if (!$canDelete && $recordStatus !== 'active') {
        $recordStatus = 'active';
    }
    $where = [];
    if ($recordStatus === 'active') {
        $where[] = "v.status = 'active'";
    } elseif ($recordStatus === 'inactive') {
        $where[] = "v.status = 'inactive'";
    }
    if (!isAdmin()) {
        if (!canAccess('vendors', 'all_data')) {
            if (canAccess('vendors', 'personal_data')) {
                if (!function_exists('teamScopeSql')) {
                    require_once __DIR__ . '/permission_helper.php';
                }
                $where[] = teamScopeSql('v.created_by');
            } else {
                $where[] = '1=0';
            }
        }
    }
    $whereBase = $where;
    if ($q !== '') {
        $like = $conn->real_escape_string('%' . $q . '%');
        $where[] = "(v.vendor_code LIKE '{$like}' OR v.name LIKE '{$like}' OR v.phone LIKE '{$like}' OR v.whatsapp LIKE '{$like}' OR v.email LIKE '{$like}' OR v.gstin LIKE '{$like}')";
    }
    if ($where === []) {
        $where[] = '1=1';
    }
    $whereSql = implode(' AND ', $where);
    $whereBaseSql = implode(' AND ', $whereBase !== [] ? $whereBase : ['1=1']);
    [$recordsTotal, $recordsFiltered, $res] = crmDtQuery(
        $conn,
        'v.*',
        'vendors v WHERE ' . $whereSql,
        'v.id DESC',
        $dt,
        'vendors v WHERE ' . $whereBaseSql
    );
    $data = [];
    $sr = $dt['start'] + 1;
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            $isActive = dbIsStatusActive($row['status'] ?? 1);
            $label = (string) ($row['name'] ?? '');
            if (!function_exists('crmRecordStatusToggleHtml')) {
                require_once __DIR__ . '/record_status_helper.php';
            }
            $statusCell = crmRecordStatusToggleHtml($id, $isActive, [
                'can_toggle' => $canDelete,
                'activate_url' => app_url('vendors/restore.php?id=' . $id),
                'deactivate_url' => app_url('vendors/delete.php?id=' . $id),
            ]);
            $actions = _vendorActionMenu($id, $label, $isActive, $canEdit, $canDelete);
            $data[] = [
                '<span class="crm-sr">' . ($sr++) . '</span>',
                '<span class="code-badge">' . htmlspecialchars((string) ($row['vendor_code'] ?? '')) . '</span>',
                htmlspecialchars($label),
                htmlspecialchars((string) ($row['phone'] ?? '—')),
                htmlspecialchars((string) (($row['email'] ?? '') !== '' ? $row['email'] : '—')),
                $statusCell,
                $actions,
            ];
        }
    }
    return crmDtResponse($dt['draw'], $recordsTotal, $recordsFiltered, $data);
}

function _vendorActionMenu($id, $label, $isActive, $canEdit, $canDelete)
{
    $esc = htmlspecialchars($label);
    $items = '';
    if ($isActive && $canEdit) {
        $items .= '<a href="' . htmlspecialchars(app_url('vendors/edit.php?id=' . $id)) . '" class="crm-action-item"><i class="fa-solid fa-pen"></i><span>Edit</span></a>';
    }
    if ($isActive && $canDelete) {
        $items .= '<a href="' . htmlspecialchars(app_url('vendors/delete.php?id=' . $id)) . '" class="crm-action-item is-danger btn-delete" data-ajax="1" data-name="' . $esc . '"><i class="fa-solid fa-trash"></i><span>Delete</span></a>';
    }
    if ($items === '') {
        return '<span class="crm-cell-empty">—</span>';
    }
    return '<div class="crm-action-menu"><button type="button" class="crm-action-dots" aria-expanded="false"><i class="fa-solid fa-ellipsis-vertical"></i></button><div class="crm-action-dropdown" role="menu" hidden>' . $items . '</div></div>';
}