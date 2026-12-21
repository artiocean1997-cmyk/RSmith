<?php
/**
 * RSmith Mobile API — Flutter endpoint handlers (Bearer token).
 * Wired from api.php default case via apiMobileDispatch().
 */

function apiMobilePageLimit(array $input)
{
    $page = max(1, (int) ($input['page'] ?? 1));
    $limit = (int) ($input['limit'] ?? $input['per_page'] ?? 20);
    if ($limit <= 0) {
        $limit = 20;
    }
    $limit = min(100, $limit);
    return [$page, $limit, ($page - 1) * $limit];
}

function apiMobileAuth($require = true)
{
    $authUser = apiAuthUser($require);
    if (is_array($authUser)) {
        apiBootstrapSession($authUser);
    }
    return $authUser;
}

function apiMobileRequireWebAccess($module, $action = 'view')
{
    if (function_exists('isAdmin') && isAdmin()) {
        return;
    }
    if (!function_exists('canAccess') || !canAccess($module, $action)) {
        apiJson(false, 'Permission denied.', null, 403);
    }
}

function apiMobileRequireAppOrWeb($authUser, $appModule, $appAction, $webModule, $webAction)
{
    if (function_exists('apiHasAppPermission') && apiHasAppPermission($authUser, $appModule, $appAction)) {
        return;
    }
    if (function_exists('canAccess') && canAccess($webModule, $webAction)) {
        return;
    }
    if (function_exists('isAdmin') && isAdmin()) {
        return;
    }
    apiJson(false, 'Permission denied.', null, 403);
}

function apiMobilePaginationPayload($total, $page, $limit)
{
    $total = (int) $total;
    $pages = $limit > 0 ? (int) ceil($total / $limit) : 1;
    return [
        'current_page'   => (int) $page,
        'per_page'       => (int) $limit,
        'total_records'  => $total,
        'total_pages'    => max(1, $pages),
        'has_next_page'  => $page < $pages,
        'has_prev_page'  => $page > 1,
    ];
}

function apiMobileEscLike(mysqli $conn, $q)
{
    $q = trim((string) $q);
    if ($q === '') {
        return '';
    }
    return $conn->real_escape_string('%' . $q . '%');
}

function apiMobileMasterSimpleList($table, array $input, $orderBy = 'sort_order ASC, name ASC', $paginate = false)
{
    require_once __DIR__ . '/master_helper.php';
    ensureMasterTables();
    $conn = getDBConnection();
    $table = resolveMasterTableName($table);
    $search = trim((string) ($input['search'] ?? $input['q'] ?? ''));
    $status = function_exists('apiNormalizeRecordStatusFilter')
        ? apiNormalizeRecordStatusFilter($input['status'] ?? 'active')
        : 'active';
    $where = [];
    if ($status === 'active') {
        $where[] = "status = 'active'";
    } elseif ($status === 'inactive') {
        $where[] = "status = 'inactive'";
    }
    if ($search !== '') {
        $like = apiMobileEscLike($conn, $search);
        $where[] = "(name LIKE '{$like}' OR IFNULL(code,'') LIKE '{$like}')";
    }
    $whereSql = $where ? implode(' AND ', $where) : '1=1';
    $limitSql = '';
    if ($paginate) {
        if (!isset($input['per_page']) && !isset($input['limit'])) {
            $input['per_page'] = 10;
        }
        list($page, $limit, $offset) = apiMobilePageLimit($input);
        $total = 0;
        $cRes = $conn->query("SELECT COUNT(*) AS cnt FROM `{$table}` WHERE {$whereSql}");
        if ($cRes && ($cRow = $cRes->fetch_assoc())) {
            $total = (int) $cRow['cnt'];
        }
        $limitSql = " LIMIT {$offset}, {$limit}";
    }
    $items = [];
    $res = $conn->query("SELECT * FROM `{$table}` WHERE {$whereSql} ORDER BY {$orderBy}{$limitSql}");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $item = [
                'id'     => (int) ($row['id'] ?? 0),
                'name'   => (string) ($row['name'] ?? ''),
                'status' => function_exists('apiRecordStatusLabel')
                    ? apiRecordStatusLabel($row['status'] ?? 0)
                    : (string) ($row['status'] ?? ''),
            ];
            foreach (['code', 'details', 'description', 'content'] as $k) {
                if (array_key_exists($k, $row)) {
                    $item[$k] = (string) ($row[$k] ?? '');
                }
            }
            if (array_key_exists('rate', $row)) {
                $item['rate'] = (float) ($row['rate'] ?? 0);
            }
            if (array_key_exists('sort_order', $row)) {
                $item['sort_order'] = (int) ($row['sort_order'] ?? 0);
            }
            $items[] = $item;
        }
    }
    if ($paginate) {
        return [
            'total'       => (string) $total,
            'perPage'     => (string) $limit,
            'currentPage' => (string) $page,
            'totalPage'   => (string) ($limit > 0 ? (int) ceil($total / $limit) : 0),
            'items'       => $items,
        ];
    }
    return $items;
}

function apiMobileMasterSaveByKey($key, array $input)
{
    require_once __DIR__ . '/masters_config.php';
    require_once __DIR__ . '/master_helper.php';
    $cfg = getMasterConfig($key);
    if (!$cfg) {
        apiJson(false, 'Master config not found.', null, 500);
    }
    $id = (int) ($input['id'] ?? 0);
    $data = [];
    foreach (($cfg['fields'] ?? []) as $f) {
        $name = (string) ($f['name'] ?? '');
        if ($name === '' || !empty($f['virtual'])) {
            continue;
        }
        if (!array_key_exists($name, $input)) {
            continue;
        }
        $val = $input[$name];
        $bind = (string) ($f['bind'] ?? '');
        if ($bind === 'int') {
            $data[$name] = (int) $val;
        } elseif ($bind === 'float') {
            $data[$name] = (float) $val;
        } else {
            $data[$name] = is_string($val) ? trim($val) : $val;
        }
    }
    if (!isset($data['name']) && array_key_exists('name', $input)) {
        $data['name'] = trim((string) $input['name']);
    }
    if (array_key_exists('sort_order', $input)) {
        $data['sort_order'] = (int) $input['sort_order'];
    }
    if (array_key_exists('rate', $input) && !isset($data['rate'])) {
        $data['rate'] = (float) $input['rate'];
    }
    if ($data === []) {
        apiJson(false, 'No fields to save.', null, 422);
    }
    $result = saveMasterRow($cfg, $data, $id);
    if (empty($result['ok'])) {
        apiJson(false, (string) ($result['error'] ?? 'Save failed.'), null, 400);
    }
    return (int) ($result['id'] ?? $id);
}

function apiMobileMasterDeleteTable($table, array $input)
{
    require_once __DIR__ . '/master_helper.php';
    $id = (int) ($input['delete_id'] ?? ($input['id'] ?? 0));
    if ($id <= 0) {
        apiJson(false, 'delete_id is required.', null, 422);
    }
    if (!softDeleteMasterRow($table, $id)) {
        apiJson(false, 'Record not found or already deleted.', null, 404);
    }
    return true;
}

function apiMobileDispatch($action, array $input)
{
    $map = apiMobileRouteMap();
    if (!isset($map[$action])) {
        return false;
    }
    $fn = $map[$action];
    if (!is_callable($fn)) {
        return false;
    }
    call_user_func($fn, $input);
    return true;
}

function apiMobileRouteMap()
{
    return [
        'get_profile' => 'apiMobileGetProfile',
        'update_profile' => 'apiMobileUpdateProfile',
        'add_current_location' => 'apiMobileAddCurrentLocation',
        'verify_appkey' => 'apiMobileVerifyAppKey',
        'get_country' => 'apiMobileGetCountry',
        'get_state' => 'apiMobileGetState',
        'get_city' => 'apiMobileGetCity',
        'get_area' => 'apiMobileGetArea',
        'punch_in_out' => 'apiMobilePunchInOut',
        'punch_history' => 'apiMobilePunchHistory',
        'leave_list' => 'apiMobileLeaveList',
        'leave_type_list' => 'apiMobileLeaveTypeList',
        'leave_add_edit' => 'apiMobileLeaveAddEdit',
        'leave_delete' => 'apiMobileLeaveDelete',
        'expense_list' => 'apiMobileExpenseList',
        'expense_category_list' => 'apiMobileExpenseCategoryList',
        'expense_sub_category_list' => 'apiMobileExpenseSubCategoryList',
        'expense_add_edit' => 'apiMobileExpenseAddEdit',
        'expense_delete' => 'apiMobileExpenseDelete',
        'expense_chart' => 'apiMobileExpenseChart',
        'customer_list' => 'apiMobileCustomerList',
        'customer_type_list' => 'apiMobileCustomerTypeList',
        'customer_add_edit' => 'apiMobileCustomerAddEdit',
        'customer_delete' => 'apiMobileCustomerDelete',
        'get_followup_reason' => 'apiMobileFollowupReasonList',
        'team_person_list' => 'apiMobileTeamPersonList',
        'follow_up_list' => 'apiMobileFollowUpList',
        'followup_list' => 'apiMobileFollowUpList',
        'follow_up_add_edit' => 'apiMobileFollowUpAddEdit',
        'followup_add_edit' => 'apiMobileFollowUpAddEdit',
        'follow_up_response_add' => 'apiMobileFollowUpResponseAdd',
        'followup_response_add' => 'apiMobileFollowUpResponseAdd',
        'follow_up_update_status' => 'apiMobileFollowUpUpdateStatus',
        'visit_list' => 'apiMobileVisitList',
        'visit_start' => 'apiMobileVisitStart',
        'visit_end' => 'apiMobileVisitEnd',
        'visit_delete' => 'apiMobileVisitDelete',
        'product_category_add_edit' => 'apiMobileProductCategoryAddEdit',
        'product_category_delete' => 'apiMobileProductCategoryDelete',
        'product_sub_category_add_edit' => 'apiMobileProductSubCategoryAddEdit',
        'product_sub_category_delete' => 'apiMobileProductSubCategoryDelete',
        'product_variant_list' => 'apiMobileProductVariantMasterList',
        'get_product_variant' => 'apiMobileGetProductVariantList',
        'get-product-variant' => 'apiMobileGetProductVariantList',
        'get_product_and_variant' => 'apiMobileGetProductVariantList',
        'get-product-and-variant' => 'apiMobileGetProductVariantList',
        'product_variant_add_edit' => 'apiMobileProductVariantMasterAddEdit',
        'product_variant_delete' => 'apiMobileProductVariantMasterDelete',
        'tax_list' => 'apiMobileTaxList',
        'tax_add_edit' => 'apiMobileTaxAddEdit',
        'tax_delete' => 'apiMobileTaxDelete',
        'master_unit_list' => 'apiMobileUnitList',
        'master_unit_add_edit' => 'apiMobileUnitAddEdit',
        'master_unit_delete' => 'apiMobileUnitDelete',
        'product_add_edit' => 'apiMobileProductAddEdit',
        'get_product_and_variant' => 'apiMobileGetProductAndVariant',
        'get_product_info' => 'apiMobileGetProductInfo',
        'get_price_lists' => 'apiMobileGetPriceLists',
        'get_status' => 'apiMobileGetSalesStatus',
        'get_transportby' => 'apiMobileGetTransportBy',
        'get_transport_details' => 'apiMobileGetTransportDetails',
        'get_transport_detail' => 'apiMobileGetTransportDetails',
        'get-transport-detail' => 'apiMobileGetTransportDetails',
        'transport-detail' => 'apiMobileGetTransportDetails',
        'get_terms' => 'apiMobileGetTerms',
        'get_terms_info' => 'apiMobileGetTermsInfo',
        'v2_quotation_list' => 'apiMobileQuotationList',
        'v2_quotation_detail' => 'apiMobileQuotationDetail',
        'v2_quotation_add_edit' => 'apiMobileQuotationAddEdit',
        'v2_quotation_delete' => 'apiMobileQuotationDelete',
        'v2_quotation_approve_status' => 'apiMobileQuotationApprove',
        'v2_quotation_download_pdf' => 'apiMobileQuotationPdf',
        'v2_sales_order_list' => 'apiMobileSalesOrderList',
        'v2_sales_order_detail' => 'apiMobileSalesOrderDetail',
        'v2_sales_order_add_edit' => 'apiMobileSalesOrderAddEdit',
        'v2_sales_order_delete' => 'apiMobileSalesOrderDelete',
        'v2_sales_order_approve_status' => 'apiMobileSalesOrderApprove',
        'v2_sales_order_download_pdf' => 'apiMobileSalesOrderPdf',
    ];
}

/* ===== Profile / App ===== */

function apiMobileGetProfile(array $input, $successMessage = 'Get Profile successfully.')
{
    $auth = apiMobileAuth(true);
    $uid = (int) ($auth['id'] ?? 0);
    $conn = getDBConnection();
    $res = $conn->query(
        "SELECT u.*,
                d.name AS department_name,
                ds.name AS designation_name,
                mc.name AS country_name,
                ms.name AS state_name,
                mci.name AS city_name,
                ma.name AS area_name,
                r.name AS team_role_name
         FROM users u
         LEFT JOIN master_departments d ON d.id = u.department_id
         LEFT JOIN master_designations ds ON ds.id = u.designation_id
         LEFT JOIN master_countries mc ON mc.id = u.country_id
         LEFT JOIN master_states ms ON ms.id = u.state_id
         LEFT JOIN master_cities mci ON mci.id = u.city_id
         LEFT JOIN master_areas ma ON ma.id = u.area_id
         LEFT JOIN roles r ON r.id = u.role_id
         WHERE u.id = " . $uid . " LIMIT 1"
    );
    $row = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    if (!$row) {
        apiJson(false, 'Profile not found.', null, 404);
    }

    $profileImg = trim((string) ($row['profile_image'] ?? ($row['avatar'] ?? '')));
    $profileImgUrl = $profileImg !== '' ? app_full_url(ltrim($profileImg, '/')) : '';

    $punchInTime = '';
    $today = date('Y-m-d');
    $attRes = @$conn->query("SELECT punch_in_time FROM attendance WHERE user_id = {$uid} AND attendance_date = '{$today}' LIMIT 1");
    if ($attRes && ($attRow = $attRes->fetch_assoc())) {
        $punchInTime = (string) ($attRow['punch_in_time'] ?? '');
    }

    $statusVal = $row['status'] ?? 'active';
    $statusStr = is_numeric($statusVal) ? ((int) $statusVal === 1 ? 'active' : 'inactive') : (string) $statusVal;

    apiJson(true, $successMessage, [
        'id'                                   => (string) ($row['id'] ?? ''),
        'parent_type_id'                       => (string) ($row['parent_id'] ?? ($row['parent_type_id'] ?? '')),
        'name'                                 => (string) ($row['full_name'] ?? ''),
        'email'                                => (string) ($row['email'] ?? ''),
        'mobile_no'                            => (string) ($row['phone'] ?? ''),
        'employee_code'                        => (string) ($row['employee_code'] ?? ''),
        'username'                             => (string) ($row['username'] ?? ''),
        'profile_image_url'                    => $profileImgUrl,
        'per_minutes_request_current_location' => (string) ($row['per_minutes_request_current_location'] ?? '5'),
        'request_current_location_in_meters'   => (string) ($row['request_current_location_in_meters'] ?? '500'),
        'min_working_start_time'               => (string) ($row['min_working_start_time'] ?? '09:00:00'),
        'max_working_start_time'               => (string) ($row['max_working_start_time'] ?? '21:00:00'),
        'working_end_time'                     => (string) ($row['working_end_time'] ?? '19:00:00'),
        'second_half_time'                     => (string) ($row['second_half_time'] ?? '13:00:00'),
        'address'                              => (string) ($row['address'] ?? ''),
        'country_id'                           => (string) ($row['country_id'] ?? ''),
        'state_id'                             => (string) ($row['state_id'] ?? ''),
        'city_id'                              => (string) ($row['city_id'] ?? ''),
        'area_id'                              => (string) ($row['area_id'] ?? ''),
        'country_name'                         => (string) ($row['country_name'] ?? ''),
        'state_name'                           => (string) ($row['state_name'] ?? ''),
        'city_name'                            => (string) ($row['city_name'] ?? ''),
        'area_name'                            => (string) ($row['area_name'] ?? ''),
        'birth_date'                           => (string) ($row['birth_date'] ?? ($row['dob'] ?? '')),
        'designation_id'                       => (string) ($row['designation_id'] ?? ''),
        'designation_name'                     => (string) ($row['designation_name'] ?? ''),
        'team_role_id'                         => (string) ($row['role_id'] ?? ''),
        'team_role_name'                       => (string) ($row['team_role_name'] ?? ''),
        'app_version'                          => (string) ($row['app_version'] ?? ''),
        'status'                               => $statusStr,
        'gemini_api_key'                       => (string) ($row['gemini_api_key'] ?? ''),
        'punch_in_time'                        => $punchInTime,
        'token'                                => (string) ($auth['token'] ?? apiGetBearerToken()),
    ]);
}

function apiMobileUpdateProfile(array $input)
{
    $auth = apiMobileAuth(true);
    $uid = (int) ($auth['id'] ?? 0);
    $conn = getDBConnection();
    $fullName = trim((string) ($input['name'] ?? ($input['full_name'] ?? '')));
    $email = trim((string) ($input['email'] ?? ''));
    $phone = trim((string) ($input['mobile_no'] ?? ($input['phone'] ?? '')));
    $address = trim((string) ($input['address'] ?? ''));
    $countryId = (int) ($input['country_id'] ?? 0);
    $stateId = (int) ($input['state_id'] ?? 0);
    $cityId = (int) ($input['city_id'] ?? 0);
    $areaId = (int) ($input['area_id'] ?? 0);
    $birthDate = trim((string) ($input['birth_date'] ?? ''));
    $password = (string) ($input['password'] ?? '');
    if ($fullName === '') {
        apiJson(false, 'name is required.', null, 422);
    }

    $sets = [
        "full_name = '" . $conn->real_escape_string($fullName) . "'",
        "email = '" . $conn->real_escape_string($email) . "'",
        "phone = '" . $conn->real_escape_string($phone) . "'",
        "address = '" . $conn->real_escape_string($address) . "'",
        "country_id = " . $countryId,
        "state_id = " . $stateId,
        "city_id = " . $cityId,
        "area_id = " . $areaId,
        "updated_by = " . $uid,
    ];

    $userCols = function_exists('dbTableColumns') ? dbTableColumns($conn, 'users') : [];
    if ($birthDate !== '') {
        if (!in_array('birth_date', $userCols, true)) {
            @$conn->query("ALTER TABLE users ADD COLUMN birth_date DATE DEFAULT NULL");
        }
        $sets[] = "birth_date = '" . $conn->real_escape_string($birthDate) . "'";
    }
    if (trim($password) !== '') {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $sets[] = "password = '" . $conn->real_escape_string($hash) . "'";
    }

    // Optional profile image (form-data key: profile_image)
    $oldPhoto = '';
    $newPhoto = '';
    $photoFile = null;
    foreach (['profile_image', 'image'] as $fk) {
        if (!empty($_FILES[$fk]) && is_array($_FILES[$fk])) {
            $photoFile = $_FILES[$fk];
            break;
        }
    }
    $removePhoto = !empty($input['remove_profile_image']);
    if ($photoFile !== null || $removePhoto) {
        if (!function_exists('storeStaffProfileImageUpload')) {
            require_once __DIR__ . '/permission_helper.php';
        }
        if (!in_array('profile_image', $userCols, true)) {
            @$conn->query('ALTER TABLE users ADD COLUMN profile_image VARCHAR(255) DEFAULT NULL AFTER address');
            if (function_exists('dbTableColumnsCacheClear')) {
                dbTableColumnsCacheClear('users');
            }
        }
        $oldRes = $conn->query('SELECT profile_image FROM users WHERE id = ' . $uid . ' LIMIT 1');
        if ($oldRes && ($oldRow = $oldRes->fetch_assoc())) {
            $oldPhoto = trim((string) ($oldRow['profile_image'] ?? ''));
        }
        if ($photoFile !== null) {
            $up = storeStaffProfileImageUpload($photoFile);
            if (empty($up['ok'])) {
                apiJson(false, (string) ($up['error'] ?? 'Profile image upload failed.'), null, 422);
            }
            $newPhoto = (string) ($up['path'] ?? '');
        }
        if ($newPhoto !== '') {
            $sets[] = "profile_image = '" . $conn->real_escape_string($newPhoto) . "'";
        } elseif ($removePhoto) {
            $sets[] = 'profile_image = NULL';
        }
    }

    $ok = $conn->query("UPDATE users SET " . implode(', ', $sets) . " WHERE id = " . $uid);
    if (!$ok) {
        if ($newPhoto !== '') {
            deleteStaffProfileImageFile($newPhoto);
        }
        apiJson(false, 'Failed to update profile.', null, 500);
    }
    if ($oldPhoto !== '' && ($newPhoto !== '' || $removePhoto)) {
        deleteStaffProfileImageFile($oldPhoto);
    }
    apiMobileGetProfile($input, 'Update profile successfully.');
}

function apiMobileAddCurrentLocation(array $input)
{
    $auth = apiMobileAuth(true);
    $uid = (int) ($auth['id'] ?? 0);
    $lat = trim((string) ($input['tracking_latitude'] ?? ($input['latitude'] ?? '')));
    $lng = trim((string) ($input['tracking_longitude'] ?? ($input['longitude'] ?? '')));
    $address = trim((string) ($input['tracking_address'] ?? ($input['address'] ?? '')));
    $platform = strtolower(trim((string) ($input['platform'] ?? '')));
    if ($lat === '' || $lng === '') {
        apiJson(false, 'tracking_latitude and tracking_longitude are required.', null, 422);
    }
    if (!is_numeric($lat) || !is_numeric($lng)) {
        apiJson(false, 'tracking_latitude and tracking_longitude must be numeric.', null, 422);
    }
    if (strlen($address) > 500) {
        $address = substr($address, 0, 500);
    }
    if (strlen($platform) > 20) {
        $platform = substr($platform, 0, 20);
    }
    $conn = getDBConnection();
    if (!function_exists('dbTableColumns')) {
        require_once __DIR__ . '/dbsync.php';
    }
    $platformSql = '';
    if (in_array('last_location_platform', dbTableColumns($conn, 'users'), true)) {
        $platformSql = ", last_location_platform = '" . $conn->real_escape_string($platform) . "'";
    }
    $ok = $conn->query(
        "UPDATE users SET
            last_latitude = '" . $conn->real_escape_string($lat) . "',
            last_longitude = '" . $conn->real_escape_string($lng) . "',
            last_location_address = '" . $conn->real_escape_string($address) . "',
            last_location_at = NOW()" . $platformSql . ",
            updated_by = " . $uid . "
         WHERE id = " . $uid
    );
    if (!$ok) {
        apiJson(false, 'Failed to save location.', null, 500);
    }
    apiMobileLogUserTracking($uid, 25, $lat, $lng, $address, $input['current_datetime'] ?? '');
    apiJson(true, 'Location saved successfully.', [
        'tracking_latitude'  => $lat,
        'tracking_longitude' => $lng,
        'tracking_address'   => $address,
        'platform'           => $platform,
        'address'            => $address,
    ]);
}

/**
 * Insert a user_tracking row. $type values are listed in the user_tracking.type column comment.
 * $datetime is the device time (Y-m-d H:i:s); server time is used when missing or invalid.
 */
function apiMobileLogUserTracking($userId, $type, $lat = '', $lng = '', $address = '', $datetime = '')
{
    $userId = (int) $userId;
    if ($userId <= 0) {
        return false;
    }
    $conn = getDBConnection();
    if (!function_exists('dbTableExists')) {
        require_once __DIR__ . '/dbsync.php';
    }
    if (!dbTableExists($conn, 'user_tracking')) {
        return false;
    }
    $esc = static function ($v, $max) use ($conn) {
        $v = trim((string) $v);
        if ($v === '') {
            return 'NULL';
        }
        return "'" . $conn->real_escape_string(substr($v, 0, $max)) . "'";
    };
    $datetime = trim((string) $datetime);
    $ts = $datetime !== '' ? strtotime($datetime) : false;
    $dtSql = $ts ? ("'" . date('Y-m-d H:i:s', $ts) . "'") : 'NOW()';
    return (bool) $conn->query(
        'INSERT INTO user_tracking (user_id, type, latitude, longitude, address, current_datetime, status, created_by)
         VALUES (' . $userId . ', ' . (int) $type . ', ' . $esc($lat, 40) . ', ' . $esc($lng, 40) . ', '
        . $esc($address, 500) . ', ' . $dtSql . ", 'active', " . $userId . ')'
    );
}

function apiMobileRequireTrackingLocation(array $input, $label = 'tracking_latitude and tracking_longitude')
{
    $lat = trim((string) ($input['tracking_latitude'] ?? ($input['latitude'] ?? '')));
    $lng = trim((string) ($input['tracking_longitude'] ?? ($input['longitude'] ?? '')));
    if ($lat === '' || $lng === '') {
        apiJson(false, $label . ' are required.', null, 422);
    }
    if (!is_numeric($lat) || !is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
        apiJson(false, $label . ' must be valid coordinates.', null, 422);
    }
    return [$lat, $lng, trim((string) ($input['tracking_address'] ?? ''))];
}

function apiMobileVerifyAppKey(array $input)
{
    $key = trim((string) ($input['app_key'] ?? ''));
    $conn = getDBConnection();
    $expected = '';
    if (dbTableExists($conn, 'company_settings')) {
        $cols = dbTableColumns($conn, 'company_settings');
        if (in_array('app_key', $cols, true)) {
            $res = $conn->query('SELECT app_key FROM company_settings ORDER BY id ASC LIMIT 1');
            if ($res && ($row = $res->fetch_assoc())) {
                $expected = trim((string) ($row['app_key'] ?? ''));
            }
        }
    }
    if ($expected === '') {
        // No key configured → accept any non-empty for local/dev
        if ($key === '') {
            apiJson(false, 'app_key is required.', null, 422);
        }
        apiJson(true, 'App key verified.', ['valid' => true]);
    }
    if (!hash_equals($expected, $key)) {
        apiJson(false, 'Invalid app key.', null, 401);
    }
    apiJson(true, 'App key verified.', ['valid' => true]);
}

/* ===== Location masters ===== */

function apiMobileLocationList($type, array $input)
{
    // Public lookup (country → area). Used before login on registration / profile forms.
    require_once __DIR__ . '/master_helper.php';
    ensureMasterTables();
    $map = [
        'countries' => ['table' => 'countries', 'parent' => null],
        'states'    => ['table' => 'states', 'parent' => 'country_id'],
        'cities'    => ['table' => 'cities', 'parent' => 'state_id'],
        'areas'     => ['table' => 'areas', 'parent' => 'city_id'],
    ];
    if (!isset($map[$type])) {
        apiJson(false, 'Invalid location type.', null, 400);
    }
    $cfg = $map[$type];
    $parentCol = $cfg['parent'];
    $parentId = 0;
    if ($parentCol) {
        $parentId = (int) ($input[$parentCol] ?? 0);
        if ($parentId <= 0) {
            apiJson(true, ucfirst($type) . ' list fetched successfully.', []);
        }
        $items = getActiveMasterOptionsByParent($cfg['table'], $parentCol, $parentId, 'name ASC');
    } else {
        $items = [];
        foreach (getActiveMasterRows($cfg['table'], 'name ASC') as $r) {
            $items[] = ['id' => (int) $r['id'], 'name' => (string) ($r['name'] ?? '')];
        }
        apiJson(true, 'Country list fetched successfully.', $items);
    }
    $out = [];
    foreach ($items as $it) {
        $out[] = [
            'id'   => (int) ($it['id'] ?? 0),
            'name' => (string) ($it['name'] ?? ''),
        ];
    }
    apiJson(true, ucfirst($type) . ' list fetched successfully.', $out);
}

function apiMobileCountryShortName($iso2)
{
    static $map = [
        'AD' => 'AND', 'AE' => 'ARE', 'AF' => 'AFG', 'AG' => 'ATG', 'AI' => 'AIA', 'AL' => 'ALB', 'AM' => 'ARM', 'AN' => 'ANT',
        'AO' => 'AGO', 'AQ' => 'ATA', 'AR' => 'ARG', 'AS' => 'ASM', 'AT' => 'AUT', 'AU' => 'AUS', 'AW' => 'ABW', 'AZ' => 'AZE',
        'BA' => 'BIH', 'BB' => 'BRB', 'BD' => 'BGD', 'BE' => 'BEL', 'BF' => 'BFA', 'BG' => 'BGR', 'BH' => 'BHR', 'BI' => 'BDI',
        'BJ' => 'BEN', 'BM' => 'BMU', 'BN' => 'BRN', 'BO' => 'BOL', 'BR' => 'BRA', 'BS' => 'BHS', 'BT' => 'BTN', 'BV' => 'BVT',
        'BW' => 'BWA', 'BY' => 'BLR', 'BZ' => 'BLZ', 'CA' => 'CAN', 'CC' => 'CCK', 'CD' => 'COD', 'CF' => 'CAF', 'CG' => 'COG',
        'CH' => 'CHE', 'CI' => 'CIV', 'CK' => 'COK', 'CL' => 'CHL', 'CM' => 'CMR', 'CN' => 'CHN', 'CO' => 'COL', 'CR' => 'CRI',
        'CU' => 'CUB', 'CV' => 'CPV', 'CX' => 'CXR', 'CY' => 'CYP', 'CZ' => 'CZE', 'DE' => 'DEU', 'DJ' => 'DJI', 'DK' => 'DNK',
        'DM' => 'DMA', 'DO' => 'DOM', 'DZ' => 'DZA', 'EC' => 'ECU', 'EE' => 'EST', 'EG' => 'EGY', 'EH' => 'ESH', 'ER' => 'ERI',
        'ES' => 'ESP', 'ET' => 'ETH', 'FI' => 'FIN', 'FJ' => 'FJI', 'FK' => 'FLK', 'FM' => 'FSM', 'FO' => 'FRO', 'FR' => 'FRA',
        'GA' => 'GAB', 'GB' => 'GBR', 'GD' => 'GRD', 'GE' => 'GEO', 'GF' => 'GUF', 'GH' => 'GHA', 'GI' => 'GIB', 'GL' => 'GRL',
        'GM' => 'GMB', 'GN' => 'GIN', 'GP' => 'GLP', 'GQ' => 'GNQ', 'GR' => 'GRC', 'GS' => 'SGS', 'GT' => 'GTM', 'GU' => 'GUM',
        'GW' => 'GNB', 'GY' => 'GUY', 'HK' => 'HKG', 'HM' => 'HMD', 'HN' => 'HND', 'HR' => 'HRV', 'HT' => 'HTI', 'HU' => 'HUN',
        'ID' => 'IDN', 'IE' => 'IRL', 'IL' => 'ISR', 'IN' => 'IND', 'IO' => 'IOT', 'IQ' => 'IRQ', 'IR' => 'IRN', 'IS' => 'ISL',
        'IT' => 'ITA', 'JM' => 'JAM', 'JO' => 'JOR', 'JP' => 'JPN', 'KE' => 'KEN', 'KG' => 'KGZ', 'KH' => 'KHM', 'KI' => 'KIR',
        'KM' => 'COM', 'KN' => 'KNA', 'KP' => 'PRK', 'KR' => 'KOR', 'KW' => 'KWT', 'KY' => 'CYM', 'KZ' => 'KAZ', 'LA' => 'LAO',
        'LB' => 'LBN', 'LC' => 'LCA', 'LI' => 'LIE', 'LK' => 'LKA', 'LR' => 'LBR', 'LS' => 'LSO', 'LT' => 'LTU', 'LU' => 'LUX',
        'LV' => 'LVA', 'LY' => 'LBY', 'MA' => 'MAR', 'MC' => 'MCO', 'MD' => 'MDA', 'MG' => 'MDG', 'MH' => 'MHL', 'MK' => 'MKD',
        'ML' => 'MLI', 'MM' => 'MMR', 'MN' => 'MNG', 'MO' => 'MAC', 'MP' => 'MNP', 'MQ' => 'MTQ', 'MR' => 'MRT', 'MS' => 'MSR',
        'MT' => 'MLT', 'MU' => 'MUS', 'MV' => 'MDV', 'MW' => 'MWI', 'MX' => 'MEX', 'MY' => 'MYS', 'MZ' => 'MOZ', 'NA' => 'NAM',
        'NC' => 'NCL', 'NE' => 'NER', 'NF' => 'NFK', 'NG' => 'NGA', 'NI' => 'NIC', 'NL' => 'NLD', 'NO' => 'NOR', 'NP' => 'NPL',
        'NR' => 'NRU', 'NU' => 'NIU', 'NZ' => 'NZL', 'OM' => 'OMN', 'PA' => 'PAN', 'PE' => 'PER', 'PF' => 'PYF', 'PG' => 'PNG',
        'PH' => 'PHL', 'PK' => 'PAK', 'PL' => 'POL', 'PM' => 'SPM', 'PN' => 'PCN', 'PR' => 'PRI', 'PS' => 'PSE', 'PT' => 'PRT',
        'PW' => 'PLW', 'PY' => 'PRY', 'QA' => 'QAT', 'RE' => 'REU', 'RO' => 'ROU', 'RS' => 'SRB', 'RU' => 'RUS', 'RW' => 'RWA',
        'SA' => 'SAU', 'SB' => 'SLB', 'SC' => 'SYC', 'SD' => 'SDN', 'SE' => 'SWE', 'SG' => 'SGP', 'SH' => 'SHN', 'SI' => 'SVN',
        'SJ' => 'SJM', 'SK' => 'SVK', 'SL' => 'SLE', 'SM' => 'SMR', 'SN' => 'SEN', 'SO' => 'SOM', 'SR' => 'SUR', 'SS' => 'SSD',
        'ST' => 'STP', 'SV' => 'SLV', 'SY' => 'SYR', 'SZ' => 'SWZ', 'TC' => 'TCA', 'TD' => 'TCD', 'TF' => 'ATF', 'TG' => 'TGO',
        'TH' => 'THA', 'TJ' => 'TJK', 'TK' => 'TKL', 'TM' => 'TKM', 'TN' => 'TUN', 'TO' => 'TON', 'TP' => 'TLS', 'TR' => 'TUR',
        'TT' => 'TTO', 'TV' => 'TUV', 'TW' => 'TWN', 'TZ' => 'TZA', 'UA' => 'UKR', 'UG' => 'UGA', 'UM' => 'UMI', 'US' => 'USA',
        'UY' => 'URY', 'UZ' => 'UZB', 'VA' => 'VAT', 'VC' => 'VCT', 'VE' => 'VEN', 'VG' => 'VGB', 'VI' => 'VIR', 'VN' => 'VNM',
        'VU' => 'VUT', 'WF' => 'WLF', 'WS' => 'WSM', 'YE' => 'YEM', 'YT' => 'MYT', 'YU' => 'YUG', 'ZA' => 'ZAF', 'ZM' => 'ZMB',
        'ZW' => 'ZWE',
    ];
    $iso2 = strtoupper(trim((string) $iso2));
    if ($iso2 !== '' && isset($map[$iso2])) {
        return $map[$iso2];
    }
    return $iso2;
}

function apiMobileGetCountry(array $input)
{
    require_once __DIR__ . '/master_helper.php';
    ensureMasterTables();
    $items = [];
    foreach (getActiveMasterRows('countries', 'name ASC') as $r) {
        $items[] = [
            'id'         => (string) ($r['id'] ?? ''),
            'name'       => (string) ($r['name'] ?? ''),
            'code'       => '',
            'short_name' => apiMobileCountryShortName($r['code'] ?? ''),
        ];
    }
    apiJson(true, 'Country list.', $items);
}
function apiMobileGetState(array $input)
{
    require_once __DIR__ . '/master_helper.php';
    ensureMasterTables();
    $conn = getDBConnection();
    $stateTable = resolveMasterTableName('states');
    $countryTable = resolveMasterTableName('countries');
    $countryId = (int) ($input['country_id'] ?? 0);
    $where = "s.status = 'active'";
    if ($countryId > 0) {
        $where .= ' AND s.country_id = ' . $countryId;
    }
    $items = [];
    $res = $conn->query(
        "SELECT s.id, s.name, s.country_id, c.name AS country_name
         FROM `{$stateTable}` s
         LEFT JOIN `{$countryTable}` c ON c.id = s.country_id
         WHERE {$where}
         ORDER BY s.name ASC"
    );
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $items[] = [
                'id'           => (string) ($r['id'] ?? ''),
                'name'         => (string) ($r['name'] ?? ''),
                'country_id'   => (string) ($r['country_id'] ?? ''),
                'country_name' => (string) ($r['country_name'] ?? ''),
            ];
        }
    }
    apiJson(true, 'State list.', $items);
}
function apiMobileGetCity(array $input)
{
    require_once __DIR__ . '/master_helper.php';
    ensureMasterTables();
    $conn = getDBConnection();
    $cityTable = resolveMasterTableName('cities');
    $stateTable = resolveMasterTableName('states');
    $countryTable = resolveMasterTableName('countries');
    $countryId = (int) ($input['country_id'] ?? 0);
    $stateId = (int) ($input['state_id'] ?? 0);
    $where = ["ci.status = 'active'"];
    if ($stateId > 0) {
        $where[] = 'ci.state_id = ' . $stateId;
    }
    if ($countryId > 0) {
        $where[] = '(ci.country_id = ' . $countryId . ' OR s.country_id = ' . $countryId . ')';
    }
    $items = [];
    $res = $conn->query(
        "SELECT ci.id, ci.name, ci.state_id, s.name AS state_name,
                COALESCE(NULLIF(ci.country_id, 0), s.country_id, 0) AS country_id,
                c.name AS country_name
         FROM `{$cityTable}` ci
         LEFT JOIN `{$stateTable}` s ON s.id = ci.state_id
         LEFT JOIN `{$countryTable}` c ON c.id = COALESCE(NULLIF(ci.country_id, 0), s.country_id)
         WHERE " . implode(' AND ', $where) . "
         ORDER BY ci.name ASC"
    );
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $items[] = [
                'id'           => (string) ($r['id'] ?? ''),
                'name'         => (string) ($r['name'] ?? ''),
                'state_id'     => (string) ($r['state_id'] ?? ''),
                'state_name'   => (string) ($r['state_name'] ?? ''),
                'country_id'   => (string) ($r['country_id'] ?? ''),
                'country_name' => (string) ($r['country_name'] ?? ''),
            ];
        }
    }
    apiJson(true, 'City list.', $items);
}
function apiMobileGetArea(array $input)
{
    require_once __DIR__ . '/master_helper.php';
    if (!function_exists('getCompanySettings')) {
        require_once __DIR__ . '/settings.php';
    }
    ensureMasterTables();
    $conn = getDBConnection();
    $companyId = '1';
    $companyName = '';
    $co = $conn->query('SELECT id, company_name FROM company_settings ORDER BY id ASC LIMIT 1');
    if ($co && ($cr = $co->fetch_assoc())) {
        $companyId = (string) ($cr['id'] ?? '1');
        $companyName = (string) ($cr['company_name'] ?? '');
    }

    $areaTable = resolveMasterTableName('areas');
    $cityTable = resolveMasterTableName('cities');
    $stateTable = resolveMasterTableName('states');
    $countryTable = resolveMasterTableName('countries');
    $countryId = (int) ($input['country_id'] ?? 0);
    $stateId = (int) ($input['state_id'] ?? 0);
    $cityId = (int) ($input['city_id'] ?? 0);
    if ($countryId <= 0 && $stateId <= 0 && $cityId <= 0) {
        apiJson(true, 'Area list.', []);
    }
    $where = ["a.status = 'active'"];
    if ($cityId > 0) {
        $where[] = 'a.city_id = ' . $cityId;
    }
    if ($stateId > 0) {
        $where[] = '(a.state_id = ' . $stateId . ' OR ci.state_id = ' . $stateId . ')';
    }
    if ($countryId > 0) {
        $where[] = '(a.country_id = ' . $countryId . ' OR ci.country_id = ' . $countryId . ' OR s.country_id = ' . $countryId . ')';
    }
    $items = [];
    $res = $conn->query(
        "SELECT a.id, a.name AS area_name, a.city_id, ci.name AS city_name,
                COALESCE(NULLIF(a.state_id, 0), ci.state_id, 0) AS state_id,
                s.name AS state_name,
                COALESCE(NULLIF(a.country_id, 0), NULLIF(ci.country_id, 0), s.country_id, 0) AS country_id,
                c.name AS country_name
         FROM `{$areaTable}` a
         LEFT JOIN `{$cityTable}` ci ON ci.id = a.city_id
         LEFT JOIN `{$stateTable}` s ON s.id = COALESCE(NULLIF(a.state_id, 0), ci.state_id)
         LEFT JOIN `{$countryTable}` c ON c.id = COALESCE(NULLIF(a.country_id, 0), NULLIF(ci.country_id, 0), s.country_id)
         WHERE " . implode(' AND ', $where) . "
         ORDER BY a.name ASC"
    );
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $items[] = [
                'id'           => (string) ($r['id'] ?? ''),
                'area_name'    => (string) ($r['area_name'] ?? ''),
                'company_id'   => $companyId,
                'company_name' => $companyName,
                'city_id'      => (string) ($r['city_id'] ?? ''),
                'city_name'    => (string) ($r['city_name'] ?? ''),
                'state_id'     => (string) ($r['state_id'] ?? ''),
                'state_name'   => (string) ($r['state_name'] ?? ''),
                'country_id'   => (string) ($r['country_id'] ?? ''),
                'country_name' => (string) ($r['country_name'] ?? ''),
            ];
        }
    }
    apiJson(true, 'Area list.', $items);
}

/* ===== Punch / Attendance ===== */

function apiMobilePunchRowPayload(array $row)
{
    $inImg = (string) ($row['check_in_image'] ?? '');
    $outImg = (string) ($row['check_out_image'] ?? '');
    $workingTime = trim((string) ($row['working_time'] ?? ''));
    if ($workingTime === '' && function_exists('attendanceWorkingTimeDiff')) {
        $workingTime = attendanceWorkingTimeDiff(
            (string) ($row['check_in'] ?? ''),
            (string) ($row['check_out'] ?? '')
        );
    }
    $punchId = (int) ($row['id'] ?? 0);
    $attendanceId = (int) ($row['attendance_id'] ?? 0);
    // Day-level attendance rows have no attendance_id; punch sessions do
    if ($attendanceId <= 0 && !array_key_exists('attendance_id', $row)) {
        $attendanceId = $punchId;
        $punchId = 0;
    }
    return [
        'id'               => $punchId > 0 ? $punchId : $attendanceId,
        'punch_id'         => $punchId,
        'attendance_id'    => $attendanceId,
        'user_id'          => (int) ($row['user_id'] ?? 0),
        'attendance_date'  => (string) ($row['attendance_date'] ?? ''),
        'check_in'         => (string) ($row['check_in'] ?? ''),
        'check_out'        => (string) ($row['check_out'] ?? ''),
        'working_time'     => $workingTime,
        'attendance_status'=> (string) ($row['attendance_status'] ?? 'Present'),
        'remarks'          => (string) ($row['remarks'] ?? ''),
        'check_in_latitude'  => (string) ($row['check_in_latitude'] ?? ''),
        'check_in_longitude' => (string) ($row['check_in_longitude'] ?? ''),
        'check_in_address'   => (string) ($row['check_in_address'] ?? ''),
        'check_in_image'     => $inImg,
        'check_in_image_url' => function_exists('attendancePunchImageUrl') ? attendancePunchImageUrl($inImg) : '',
        'check_out_latitude' => (string) ($row['check_out_latitude'] ?? ''),
        'check_out_longitude'=> (string) ($row['check_out_longitude'] ?? ''),
        'check_out_address'  => (string) ($row['check_out_address'] ?? ''),
        'check_out_image'    => $outImg,
        'check_out_image_url'=> function_exists('attendancePunchImageUrl') ? attendancePunchImageUrl($outImg) : '',
        'is_active_punch'  => ($row['check_in'] ?? '') !== '' && trim((string) ($row['check_out'] ?? '')) === '',
    ];
}

/**
 * Ocean-style punch session payload (history / activePunchInRecords). No company_id.
 */
function apiMobilePunchSessionPayload(array $row)
{
    $date = trim((string) ($row['attendance_date'] ?? ''));
    $checkIn = trim((string) ($row['check_in'] ?? ''));
    $checkOut = trim((string) ($row['check_out'] ?? ''));
    if ($checkIn !== '' && preg_match('/^\d{2}:\d{2}$/', $checkIn)) {
        $checkIn .= ':00';
    }
    if ($checkOut !== '' && preg_match('/^\d{2}:\d{2}$/', $checkOut)) {
        $checkOut .= ':00';
    }
    $inImg = trim((string) ($row['check_in_image'] ?? ''));
    $outImg = trim((string) ($row['check_out_image'] ?? ''));
    $workingTime = trim((string) ($row['working_time'] ?? ''));
    if ($workingTime === '' && $checkIn !== '' && $checkOut !== '' && function_exists('attendanceWorkingTimeDiff')) {
        $workingTime = attendanceWorkingTimeDiff($checkIn, $checkOut);
    }

    $inPath = '';
    $outPath = '';
    if ($inImg !== '' && function_exists('attendancePunchImagePublicPath')) {
        $inPath = attendancePunchImagePublicPath($inImg);
    } elseif ($inImg !== '') {
        $inPath = $inImg;
    }
    if ($outImg !== '' && function_exists('attendancePunchImagePublicPath')) {
        $outPath = attendancePunchImagePublicPath($outImg);
    } elseif ($outImg !== '') {
        $outPath = $outImg;
    }
    $inPath = $inPath !== '' ? ('/' . ltrim(str_replace('\\', '/', $inPath), '/')) : null;
    $outPath = $outPath !== '' ? ('/' . ltrim(str_replace('\\', '/', $outPath), '/')) : null;

    $inUrl = ($inImg !== '' && function_exists('attendancePunchImageUrl')) ? attendancePunchImageUrl($inImg) : null;
    $outUrl = ($outImg !== '' && function_exists('attendancePunchImageUrl')) ? attendancePunchImageUrl($outImg) : null;
    if ($outUrl === null || $outUrl === '') {
        $outUrl = 'https://placehold.co/125x125?text=M';
    }

    $punchInTime = ($date !== '' && $checkIn !== '') ? ($date . ' ' . $checkIn) : null;
    $punchOutTime = ($date !== '' && $checkOut !== '') ? ($date . ' ' . $checkOut) : null;

    $latIn = trim((string) ($row['check_in_latitude'] ?? ''));
    $lngIn = trim((string) ($row['check_in_longitude'] ?? ''));
    $addrIn = trim((string) ($row['check_in_address'] ?? ''));
    $latOut = trim((string) ($row['check_out_latitude'] ?? ''));
    $lngOut = trim((string) ($row['check_out_longitude'] ?? ''));
    $addrOut = trim((string) ($row['check_out_address'] ?? ''));

    return [
        'team_person_id'       => (string) ((int) ($row['user_id'] ?? 0)),
        'punch_in_time'        => $punchInTime,
        'punch_in_image_path'  => $inPath,
        'punch_in_latitude'    => $latIn !== '' ? $latIn : null,
        'punch_in_longitude'   => $lngIn !== '' ? $lngIn : null,
        'punch_in_address'     => $addrIn !== '' ? $addrIn : null,
        'punch_out_time'       => $punchOutTime,
        'punch_out_image_path' => $outPath,
        'punch_out_latitude'   => $latOut !== '' ? $latOut : null,
        'punch_out_longitude'  => $lngOut !== '' ? $lngOut : null,
        'punch_out_address'    => $addrOut !== '' ? $addrOut : null,
        'working_time'         => $workingTime !== '' ? $workingTime : null,
        'punch_in_image_url'   => ($inUrl !== null && $inUrl !== '') ? $inUrl : null,
        'punch_out_image_url'  => $outUrl,
    ];
}

/** Combine date + time into sortable "Y-m-d H:i:s" (empty if incomplete). */
function apiMobilePunchDateTimeValue($date, $time)
{
    $date = trim((string) $date);
    $time = trim((string) $time);
    if ($date === '' || $time === '') {
        return '';
    }
    if (preg_match('/^\d{2}:\d{2}$/', $time)) {
        $time .= ':00';
    }
    return $date . ' ' . $time;
}

function apiMobilePunchInOut(array $input)
{
    $auth = apiMobileAuth(true);
    // App Rights attendance (add/view) OR CRM web attendance add/view
    $canPunch = false;
    if (function_exists('apiHasAppPermission')
        && (apiHasAppPermission($auth, 'attendance', 'add') || apiHasAppPermission($auth, 'attendance', 'view'))) {
        $canPunch = true;
    }
    if (!$canPunch && function_exists('canAccess')
        && (canAccess('attendance', 'add') || canAccess('attendance', 'view'))) {
        $canPunch = true;
    }
    if (!$canPunch && function_exists('isAdmin') && isAdmin()) {
        $canPunch = true;
    }
    if (!$canPunch) {
        apiJson(false, 'Permission denied.', null, 403);
    }
    require_once __DIR__ . '/attendance_helper.php';
    require_once __DIR__ . '/date_helper.php';
    ensureAttendanceTables();
    $uid = (int) ($auth['id'] ?? 0);

    // punch_type preferred (Postman/app); fallback: type
    $type = strtolower(trim((string) ($input['punch_type'] ?? ($input['type'] ?? 'in'))));
    if (!in_array($type, ['in', 'out'], true)) {
        apiJson(false, 'punch_type must be in or out.', null, 422);
    }

    $remark = trim((string) ($input['remark'] ?? ($input['remarks'] ?? '')));

    // Keys depend on punch_type: punch_in_* vs punch_out_* (legacy latitude/address also supported)
    if ($type === 'in') {
        $rawTime = trim((string) ($input['punch_in_time'] ?? ($input['check_in'] ?? '')));
        $lat = trim((string) ($input['punch_in_latitude'] ?? ($input['latitude'] ?? '')));
        $lng = trim((string) ($input['punch_in_longitude'] ?? ($input['longitude'] ?? '')));
        $address = trim((string) ($input['punch_in_address'] ?? ($input['address'] ?? '')));
        $timeKey = 'punch_in_time';
        $latKey = 'punch_in_latitude';
        $lngKey = 'punch_in_longitude';
    } else {
        $rawTime = trim((string) ($input['punch_out_time'] ?? ($input['check_out'] ?? '')));
        $lat = trim((string) ($input['punch_out_latitude'] ?? ($input['latitude'] ?? '')));
        $lng = trim((string) ($input['punch_out_longitude'] ?? ($input['longitude'] ?? '')));
        $address = trim((string) ($input['punch_out_address'] ?? ($input['address'] ?? '')));
        $timeKey = 'punch_out_time';
        $latKey = 'punch_out_latitude';
        $lngKey = 'punch_out_longitude';
    }

    if ($rawTime === '') {
        apiJson(false, $timeKey . ' is required.', null, 422);
    }
    if ($lat === '' || $lng === '') {
        apiJson(false, $latKey . ' and ' . $lngKey . ' are required.', null, 422);
    }
    if (!is_numeric($lat) || !is_numeric($lng)) {
        apiJson(false, $latKey . ' and ' . $lngKey . ' must be valid numbers.', null, 422);
    }
    $latNum = (float) $lat;
    $lngNum = (float) $lng;
    if ($latNum < -90 || $latNum > 90 || $lngNum < -180 || $lngNum > 180) {
        apiJson(false, $latKey . ' / ' . $lngKey . ' out of valid range.', null, 422);
    }

    // Must include a clock time (H:i or H:i:s), not date-only / empty fallback
    $hasClock = (bool) preg_match('/\d{1,2}:\d{2}(:\d{2})?/', $rawTime);
    if (!$hasClock
        || (
            !preg_match('/^(\d{4}-\d{2}-\d{2})[ T]\d{1,2}:\d{2}(:\d{2})?$/', $rawTime)
            && !preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $rawTime)
            && strtotime($rawTime) === false
        )
    ) {
        apiJson(false, $timeKey . ' must be a valid time (H:i:s or Y-m-d H:i:s).', null, 422);
    }

    $dt = parseAttendancePunchDateTime($rawTime, date('Y-m-d'), date('H:i:s'));
    $attDate = $dt['date'];
    $punchTime = $dt['time'];

    // Optional selfie / image (form-data key: image)
    $imagePath = '';
    $file = null;
    foreach (['image', 'punch_image', 'attachment'] as $fk) {
        if (!empty($_FILES[$fk]) && is_array($_FILES[$fk])) {
            $file = $_FILES[$fk];
            break;
        }
    }
    if ($file !== null) {
        $up = storeAttendancePunchImageUpload($file);
        if (empty($up['ok'])) {
            apiJson(false, (string) ($up['error'] ?? 'Image upload failed.'), null, 422);
        }
        $imagePath = (string) ($up['path'] ?? '');
    }

    $conn = getDBConnection();
    $open = getActiveAttendancePunch($uid, $attDate);

    if ($type === 'in') {
        if ($open) {
            apiJson(false, 'Already punched in. Punch out first.', apiMobilePunchRowPayload($open), 409);
        }
        // Max start-time rule only for first punch of the day
        $priorCount = 0;
        $pcRes = $conn->query(
            "SELECT COUNT(*) AS c FROM attendance_punches
             WHERE user_id = {$uid}
               AND attendance_date = '" . $conn->real_escape_string($attDate) . "'
               AND status = 'active'"
        );
        if ($pcRes && ($pc = $pcRes->fetch_assoc())) {
            $priorCount = (int) ($pc['c'] ?? 0);
        }
        if ($priorCount === 0) {
            $timeCheck = validateAttendanceCheckInTime($uid, $punchTime);
            if (empty($timeCheck['ok'])) {
                apiJson(false, (string) ($timeCheck['error'] ?? 'Check-in not allowed after max working start time.'), null, 422);
            }
        }
        if (attendanceUserRequiresGeofence($uid)) {
            $geoCheck = validateAttendancePunchInGeofence($uid, $lat, $lng);
            if (empty($geoCheck['ok'])) {
                apiJson(false, (string) ($geoCheck['error'] ?? 'You are outside branch area.'), [
                    'distance' => $geoCheck['distance'] ?? null,
                    'radiance' => $geoCheck['radiance'] ?? null,
                    'branch' => $geoCheck['branch'] ?? null,
                ], 422);
            }
        }
        $attendanceId = attendanceEnsureDayRow($uid, $attDate, $uid, $remark);
        if ($attendanceId <= 0) {
            apiJson(false, 'Could not create attendance day record.', null, 500);
        }
        $ok = $conn->query(
            "INSERT INTO attendance_punches
             (attendance_id, user_id, attendance_date, check_in, check_out, working_time, remarks,
              check_in_latitude, check_in_longitude, check_in_address, check_in_image,
              status, created_by, updated_by)
             VALUES (
                {$attendanceId}, {$uid}, '" . $conn->real_escape_string($attDate) . "',
                '" . $conn->real_escape_string($punchTime) . "', NULL, NULL,
                " . ($remark !== '' ? ("'" . $conn->real_escape_string($remark) . "'") : 'NULL') . ",
                '" . $conn->real_escape_string($lat) . "',
                '" . $conn->real_escape_string($lng) . "',
                '" . $conn->real_escape_string($address) . "',
                " . ($imagePath !== '' ? ("'" . $conn->real_escape_string($imagePath) . "'") : 'NULL') . ",
                'active', {$uid}, {$uid}
             )"
        );
        if (!$ok) {
            apiJson(false, 'Punch in failed.' . ($conn->error !== '' ? ' ' . $conn->error : ''), null, 500);
        }
        $punchId = (int) $conn->insert_id;
        attendanceSyncDayFromPunches($attendanceId);
        apiMobileLogUserTracking($uid, 3, $lat, $lng, $address, $attDate . ' ' . $punchTime);
        $fresh = getAttendancePunchRow($punchId);
        apiJson(true, 'Punched in successfully.', $fresh ? apiMobilePunchRowPayload($fresh) : null);
    }

    // out — close active open session (multiple sessions/day allowed)
    if (!$open) {
        apiJson(false, 'No active punch-in found. Punch in first.', null, 404);
    }
    $workDiff = attendanceWorkingTimeDiff((string) ($open['check_in'] ?? ''), $punchTime);
    $wtSql = $workDiff === '' ? 'NULL' : ("'" . $conn->real_escape_string($workDiff) . "'");
    $imgSql = $imagePath !== ''
        ? ", check_out_image = '" . $conn->real_escape_string($imagePath) . "'"
        : '';
    $ok = $conn->query(
        "UPDATE attendance_punches SET
            check_out = '" . $conn->real_escape_string($punchTime) . "',
            working_time = {$wtSql},
            check_out_latitude = '" . $conn->real_escape_string($lat) . "',
            check_out_longitude = '" . $conn->real_escape_string($lng) . "',
            check_out_address = '" . $conn->real_escape_string($address) . "',
            remarks = IF('" . $conn->real_escape_string($remark) . "' = '', remarks, '" . $conn->real_escape_string($remark) . "'),
            updated_by = {$uid}
            {$imgSql}
         WHERE id = " . (int) $open['id']
    );
    if (!$ok) {
        apiJson(false, 'Punch out failed.' . ($conn->error !== '' ? ' ' . $conn->error : ''), null, 500);
    }
    $attendanceId = (int) ($open['attendance_id'] ?? 0);
    if ($attendanceId <= 0) {
        $attendanceId = attendanceEnsureDayRow($uid, $attDate, $uid, $remark);
        if ($attendanceId > 0) {
            $conn->query(
                "UPDATE attendance_punches SET attendance_id = {$attendanceId} WHERE id = " . (int) $open['id']
            );
        }
    }
    if ($attendanceId > 0) {
        attendanceSyncDayFromPunches($attendanceId);
    }
    apiMobileLogUserTracking($uid, 4, $lat, $lng, $address, $attDate . ' ' . $punchTime);
    $fresh = getAttendancePunchRow((int) $open['id']);
    apiJson(true, 'Punched out successfully.', $fresh ? apiMobilePunchRowPayload($fresh) : null);
}

function apiMobilePunchHistory(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'attendance', 'view', 'attendance', 'view');
    require_once __DIR__ . '/attendance_helper.php';
    ensureAttendanceTables();
    list($page, $limit, $offset) = apiMobilePageLimit($input);
    $uid = (int) ($auth['id'] ?? 0);
    $conn = getDBConnection();
    $from = trim((string) ($input['from_date'] ?? $input['date_from'] ?? ''));
    $to = trim((string) ($input['to_date'] ?? $input['date_to'] ?? ''));

    // Personal history by default; optional user_id when all_data/admin
    $targetUser = $uid;
    $filterUser = (int) ($input['user_id'] ?? 0);
    if ($filterUser > 0) {
        $canOther = (function_exists('isAdmin') && isAdmin())
            || (function_exists('canAccess') && canAccess('attendance', 'all_data'))
            || $filterUser === $uid;
        if ($canOther) {
            $targetUser = $filterUser;
        }
    }

    $where = [
        "status = 'active'",
        'user_id = ' . (int) $targetUser,
    ];
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
        $where[] = "attendance_date >= '" . $conn->real_escape_string($from) . "'";
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
        $where[] = "attendance_date <= '" . $conn->real_escape_string($to) . "'";
    }
    $whereSql = implode(' AND ', $where);

    // Paginate by punch_date (day groups)
    $dates = [];
    $dres = $conn->query(
        "SELECT DISTINCT attendance_date
         FROM attendance_punches
         WHERE {$whereSql}
         ORDER BY attendance_date DESC
         LIMIT {$limit} OFFSET {$offset}"
    );
    if ($dres) {
        while ($d = $dres->fetch_assoc()) {
            $dates[] = (string) ($d['attendance_date'] ?? '');
        }
    }
    $dates = array_values(array_filter($dates));

    $dayMap = [];
    foreach ($dates as $d) {
        $dayMap[$d] = [
            'punch_date' => $d,
            'total_working_time' => '00:00:00',
            'punch_history' => [],
            '_work' => [],
        ];
    }

    if ($dates !== []) {
        $inList = [];
        foreach ($dates as $d) {
            $inList[] = "'" . $conn->real_escape_string($d) . "'";
        }
        $pres = $conn->query(
            "SELECT * FROM attendance_punches
             WHERE {$whereSql}
               AND attendance_date IN (" . implode(',', $inList) . ")
             ORDER BY attendance_date DESC, id DESC"
        );
        if ($pres) {
            while ($row = $pres->fetch_assoc()) {
                $d = (string) ($row['attendance_date'] ?? '');
                if (!isset($dayMap[$d])) {
                    continue;
                }
                // Open (active) punch stays out of day history — goes to extraData only
                $co = trim((string) ($row['check_out'] ?? ''));
                if ($co === '') {
                    continue;
                }
                $session = apiMobilePunchSessionPayload($row);
                $dayMap[$d]['punch_history'][] = $session;
                $wt = trim((string) ($session['working_time'] ?? ''));
                if ($wt !== '') {
                    $dayMap[$d]['_work'][] = $wt;
                }
            }
        }
    }

    $data = [];
    foreach ($dates as $d) {
        $block = $dayMap[$d];
        // Day with only an open punch (no completed session) — skip empty history group
        if ($block['punch_history'] === []) {
            continue;
        }
        $totalWork = function_exists('attendanceSumWorkingTimes')
            ? attendanceSumWorkingTimes($block['_work'])
            : '';
        $data[] = [
            'punch_date' => $block['punch_date'],
            'total_working_time' => $totalWork !== '' ? $totalWork : '00:00:00',
            'punch_history' => $block['punch_history'],
        ];
    }

    // Last punch row — if still open (no punch-out), put it in extraData.activePunchInRecords
    $extraData = [];
    $lastRow = null;
    $lres = $conn->query(
        "SELECT * FROM attendance_punches
         WHERE user_id = " . (int) $targetUser . " AND status = 'active'
         ORDER BY attendance_date DESC, id DESC
         LIMIT 1"
    );
    if ($lres) {
        $lastRow = $lres->fetch_assoc() ?: null;
    }
    if ($lastRow) {
        $lastOut = trim((string) ($lastRow['check_out'] ?? ''));
        $lastInDt = apiMobilePunchDateTimeValue($lastRow['attendance_date'] ?? '', $lastRow['check_in'] ?? '');
        $lastOutDt = apiMobilePunchDateTimeValue($lastRow['attendance_date'] ?? '', $lastRow['check_out'] ?? '');
        $lastPunchDt = $lastOutDt !== '' ? $lastOutDt : $lastInDt;
        if ($lastPunchDt !== '') {
            $extraData['last_punch_date_time'] = $lastPunchDt;
        }
        // Last punch is active (punched in, not out) → set session in extraData
        if ($lastOut === '') {
            $extraData['activePunchInRecords'] = apiMobilePunchSessionPayload($lastRow);
            if ($lastInDt !== '') {
                $extraData['last_punch_date_time'] = $lastInDt;
            }
        }
    }

    apiJson(
        true,
        'Attendance History.',
        $data,
        200,
        $extraData !== [] ? ['extraData' => $extraData] : []
    );
}
/* ===== Leave ===== */

function apiMobileLeaveList(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireWebAccess('leave_applications', 'view');
    require_once __DIR__ . '/leave_application_helper.php';
    ensureLeaveApplicationTables();
    list($page, $limit, $offset) = apiMobilePageLimit($input);
    $cpRaw = $input['check_permission'] ?? ($_REQUEST['check_permission'] ?? null);
    $hasCheckPerm = ($cpRaw === true || $cpRaw === 1 || $cpRaw === '1' || strtolower(trim((string) $cpRaw)) === 'true');
    if (!$hasCheckPerm) {
        apiJson(true, 'Your Leave Application List.', [
            'total' => '0',
            'perPage' => (string) $limit,
            'currentPage' => (string) $page,
            'totalPage' => '0',
            'items' => [],
        ]);
    }
    $conn = getDBConnection();
    $search = trim((string) ($input['search'] ?? $input['q'] ?? ''));
    $status = trim((string) ($input['status'] ?? ''));
    $filterFrom = substr(normalizeLeaveDateTime($input['fromdate_time'] ?? ''), 0, 10);
    $filterTo = substr(normalizeLeaveDateTime($input['todate_time'] ?? ''), 0, 10);
    $where = ["l.status = 'active'"];
    if ($filterFrom !== '') {
        $where[] = "l.to_date >= '" . $conn->real_escape_string($filterFrom) . "'";
    }
    if ($filterTo !== '') {
        $where[] = "l.from_date <= '" . $conn->real_escape_string($filterTo) . "'";
    }
    if (!isAdmin() && !canAccess('leave_applications', 'all_data')) {
        if (!function_exists('teamScopeSql')) {
            require_once __DIR__ . '/permission_helper.php';
        }
        $where[] = teamScopeSql('l.user_id');
    }
    if ($status !== '' && strtolower($status) !== 'all') {
        $where[] = "l.leave_status = '" . $conn->real_escape_string($status) . "'";
    }
    if ($search !== '') {
        $like = apiMobileEscLike($conn, $search);
        $where[] = "(l.leave_no LIKE '{$like}' OR l.reason LIKE '{$like}')";
    }
    $whereSql = implode(' AND ', $where);
    $total = 0;
    $tres = $conn->query("SELECT COUNT(*) AS c FROM leave_applications l WHERE {$whereSql}");
    if ($tres && ($t = $tres->fetch_assoc())) {
        $total = (int) $t['c'];
    }
    $items = [];
    $res = $conn->query(
        "SELECT l.*, lt.name AS leave_type_name
         FROM leave_applications l
         LEFT JOIN master_leave_types lt ON lt.id = l.leave_type_id
         WHERE {$whereSql}
         ORDER BY l.id DESC
         LIMIT {$limit} OFFSET {$offset}"
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $fromDt = trim((string) ($row['fromdate_time'] ?? ''));
            if ($fromDt === '' && (string) ($row['from_date'] ?? '') !== '') {
                $fromDt = $row['from_date'] . ' 00:00:00';
            }
            $toDt = trim((string) ($row['todate_time'] ?? ''));
            if ($toDt === '' && (string) ($row['to_date'] ?? '') !== '' && $row['to_date'] !== $row['from_date']) {
                $toDt = $row['to_date'] . ' 00:00:00';
            }
            $att = trim(str_replace('\\', '/', (string) ($row['attachment'] ?? '')));
            $reason = (string) ($row['reason'] ?? '');
            $items[] = [
                'id' => (string) $row['id'],
                'team_person_ids' => (string) ($row['user_id'] ?? ''),
                'leave_type_id' => (string) ($row['leave_type_id'] ?? ''),
                'leave_type_name' => (string) ($row['leave_type_name'] ?? ''),
                'fromdate_time' => $fromDt,
                'todate_time' => $toDt,
                'halfday_fullday' => (string) ($row['halfday_fullday'] ?? 'fullday'),
                'singleday_multipleday' => (string) ($row['singleday_multipleday'] ?? 'singleday'),
                'firsthalf_secondhalf' => (string) ($row['firsthalf_secondhalf'] ?? ''),
                'leave_reason' => $reason,
                'reason' => $reason,
                'attachment_url' => $att !== '' ? app_full_url($att) : '',
                'status' => strtolower((string) ($row['leave_status'] ?? 'pending')),
                'reject' => (string) ($row['reject_reason'] ?? ''),
            ];
        }
    }
    apiJson(true, 'Your Leave Application List.', [
        'total' => (string) $total,
        'perPage' => (string) $limit,
        'currentPage' => (string) $page,
        'totalPage' => (string) ($limit > 0 ? (int) ceil($total / $limit) : 0),
        'items' => $items,
    ]);
}

function apiMobileLeaveTypeList(array $input)
{
    apiMobileAuth(true);
    apiMobileRequireWebAccess('leave_applications', 'view');
    require_once __DIR__ . '/leave_application_helper.php';
    $rows = getLeaveTypeRows();
    $items = [];
    foreach ($rows as $r) {
        $items[] = [
            'id' => (int) ($r['id'] ?? 0),
            'name' => (string) ($r['name'] ?? ''),
        ];
    }
    apiJson(true, 'Leave type list fetched successfully.', $items);
}

function apiMobileLeaveAddEdit(array $input)
{
    $auth = apiMobileAuth(true);
    $id = (int) ($input['edit_id'] ?? 0);
    if ($id <= 0) {
        $id = (int) ($input['id'] ?? 0);
    }
    apiMobileRequireWebAccess('leave_applications', $id > 0 ? 'edit' : 'add');
    require_once __DIR__ . '/leave_application_helper.php';
    ensureLeaveApplicationTables();
    $existing = null;
    if ($id > 0) {
        $existing = getLeaveApplicationRow($id);
        if (!$existing || !canAccessLeaveRecord($existing) || !dbIsStatusActive($existing['status'] ?? 0)) {
            apiJson(false, 'Leave not found.', null, 404);
        }
    }
    $input['latitude'] = trim((string) ($input['latitude'] ?? ''));
    $input['longitude'] = trim((string) ($input['longitude'] ?? ''));
    if ($input['latitude'] === '' || $input['longitude'] === '') {
        apiJson(false, 'Latitude and longitude are required.', null, 400);
    }
    if (!is_numeric($input['latitude']) || abs((float) $input['latitude']) > 90
        || !is_numeric($input['longitude']) || abs((float) $input['longitude']) > 180) {
        apiJson(false, 'Invalid latitude or longitude.', null, 400);
    }
    $input['user_id'] = (int) ($input['user_id'] ?? ($existing['user_id'] ?? ($auth['id'] ?? 0)));
    unset($input['attachment']);
    if (!empty($_FILES['attachment']['tmp_name'])) {
        $up = storeLeaveAttachmentUpload($_FILES['attachment']);
        if (empty($up['ok'])) {
            apiJson(false, (string) ($up['error'] ?? 'Attachment upload failed.'), null, 400);
        }
        if (!empty($up['path'])) {
            $input['attachment'] = $up['path'];
        }
    }
    $result = saveLeaveApplication($input, $id, (int) ($auth['id'] ?? 0));
    if (empty($result['ok'])) {
        apiJson(false, (string) ($result['error'] ?? 'Save failed.'), null, 400);
    }
    if ($id <= 0) {
        apiMobileLogUserTracking((int) ($auth['id'] ?? 0), 8, $input['latitude'], $input['longitude'],
            $input['tracking_address'] ?? '', $input['current_datetime'] ?? '');
    }
    $row = getLeaveApplicationRow((int) ($result['id'] ?? 0)) ?: [];
    $isoTs = static function ($v) {
        $v = trim((string) $v);
        if ($v === '' || strpos($v, '0000-00-00') === 0) {
            return null;
        }
        $dt = new DateTime($v);
        $dt->setTimezone(new DateTimeZone('UTC'));
        return $dt->format('Y-m-d\TH:i:s.000000\Z');
    };
    $strOrNull = static function ($v) {
        $v = trim((string) $v);
        return $v === '' ? null : $v;
    };
    $att = trim(str_replace('\\', '/', (string) ($row['attachment'] ?? '')));
    $deletedBy = (int) ($row['deleted_by'] ?? 0);
    apiJson(true, $id > 0 ? 'Update Leave by company.' : 'Add Leave by company.', [
        'id' => (int) ($row['id'] ?? 0),
        'team_person_ids' => (string) ($row['user_id'] ?? ''),
        'leave_type_id' => (string) ($row['leave_type_id'] ?? ''),
        'fromdate_time' => $strOrNull($row['fromdate_time'] ?? ''),
        'todate_time' => $strOrNull($row['todate_time'] ?? ''),
        'halfday_fullday' => (string) ($row['halfday_fullday'] ?? 'fullday'),
        'singleday_multipleday' => (string) ($row['singleday_multipleday'] ?? 'singleday'),
        'firsthalf_secondhalf' => $strOrNull($row['firsthalf_secondhalf'] ?? ''),
        'leave_reason' => $strOrNull($row['reason'] ?? ''),
        'rejection_reason' => $strOrNull($row['reject_reason'] ?? ''),
        'attachment' => $att !== '' ? '/' . ltrim($att, '/') : null,
        'status' => strtolower((string) ($row['leave_status'] ?? 'pending')),
        'created_by' => (string) ($row['created_by'] ?? ''),
        'updated_by' => (string) ($row['updated_by'] ?? ''),
        'created_at' => $isoTs($row['created_at'] ?? ''),
        'updated_at' => $isoTs($row['updated_at'] ?? ''),
        'deleted_by' => $deletedBy > 0 ? (string) $deletedBy : null,
        'deleted_at' => $isoTs($row['deleted_at'] ?? ''),
        'attachment_url' => $att !== '' ? app_full_url($att) : null,
    ]);
}

function apiMobileLeaveDelete(array $input)
{
    apiMobileAuth(true);
    apiMobileRequireWebAccess('leave_applications', 'delete');
    require_once __DIR__ . '/leave_application_helper.php';
    $id = (int) ($input['leave_application_id'] ?? ($input['leavel_application_id'] ?? ($input['delete_id'] ?? ($input['id'] ?? 0))));
    if ($id <= 0) {
        apiJson(false, 'leave_application_id is required.', null, 422);
    }
    if (!softDeleteLeaveApplication($id)) {
        apiJson(false, 'Leave not found or already deleted.', null, 404);
    }
    apiJson(true, 'Leave deleted successfully.');
}

/* ===== Expense ===== */

function apiMobileExpenseList(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireWebAccess('expenses', 'view');
    require_once __DIR__ . '/expense_helper.php';
    ensureExpenseTables();
    list($page, $limit, $offset) = apiMobilePageLimit($input);
    $cpRaw = $input['check_permission'] ?? ($_REQUEST['check_permission'] ?? null);
    $hasCheckPerm = ($cpRaw === true || $cpRaw === 1 || $cpRaw === '1' || strtolower(trim((string) $cpRaw)) === 'true');
    if (!$hasCheckPerm) {
        apiJson(true, 'Your Expense List.', [
            'total' => '0',
            'perPage' => (string) $limit,
            'currentPage' => (string) $page,
            'totalPage' => '0',
            'items' => [],
        ]);
    }
    $uid = (int) ($auth['id'] ?? 0);
    $conn = getDBConnection();
    $search = trim((string) ($input['search'] ?? ''));
    $from = trim((string) ($input['from_date'] ?? ''));
    $to = trim((string) ($input['to_date'] ?? ''));
    $status = trim((string) ($input['status'] ?? ''));
    $where = ["e.status = 'active'"];
    if (!isAdmin() && !canAccess('expenses', 'all_data')) {
        if (!function_exists('teamScopeSql')) {
            require_once __DIR__ . '/permission_helper.php';
        }
        $where[] = teamScopeSql('e.user_id');
    }
    if ($status !== '' && strtolower($status) !== 'all') {
        $where[] = "e.expense_status = '" . $conn->real_escape_string($status) . "'";
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
        $where[] = "e.expense_date >= '" . $conn->real_escape_string($from) . "'";
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
        $where[] = "e.expense_date <= '" . $conn->real_escape_string($to) . "'";
    }
    if ($search !== '') {
        $like = apiMobileEscLike($conn, $search);
        $where[] = "(e.expense_no LIKE '{$like}' OR e.description LIKE '{$like}')";
    }
    $whereSql = implode(' AND ', $where);
    $total = 0;
    $tres = $conn->query("SELECT COUNT(*) AS c FROM expenses e WHERE {$whereSql}");
    if ($tres && ($t = $tres->fetch_assoc())) {
        $total = (int) $t['c'];
    }
    $items = [];
    $res = $conn->query(
        "SELECT e.*, c.name AS category_name, s.name AS subcategory_name, s.expense_type, u.full_name AS employee_name
         FROM expenses e
         LEFT JOIN master_expense_categories c ON c.id = e.category_id
         LEFT JOIN master_expense_subcategories s ON s.id = e.subcategory_id
         LEFT JOIN users u ON u.id = e.user_id
         WHERE {$whereSql}
         ORDER BY e.expense_date DESC, e.id DESC
         LIMIT {$limit} OFFSET {$offset}"
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $att = trim(str_replace('\\', '/', (string) ($row['attachment'] ?? '')));
            $items[] = [
                'id' => (string) $row['id'],
                'team_person_id' => (string) ($row['user_id'] ?? ''),
                'team_person_name' => (string) ($row['employee_name'] ?? ''),
                'expense_category_id' => (string) ($row['category_id'] ?? ''),
                'expense_category_name' => (string) ($row['category_name'] ?? ''),
                'expense_subcategory_id' => (string) ($row['subcategory_id'] ?? ''),
                'expense_subcategory_name' => (string) ($row['subcategory_name'] ?? ''),
                'expense_type' => (string) ($row['expense_type'] ?? ''),
                'date' => (string) ($row['expense_date'] ?? ''),
                'req_amount' => number_format((float) ($row['amount'] ?? 0), 2, '.', ''),
                'km_qty' => (string) (0 + (float) ($row['km_qty'] ?? 0)),
                'pass_amount' => '',
                'remark' => (string) ($row['description'] ?? ''),
                'reason' => '',
                'attachment' => $att !== '' ? '/' . ltrim($att, '/') : '',
                'attachment_url' => $att !== '' ? app_full_url($att) : '',
                'status' => strtolower((string) ($row['expense_status'] ?? '')),
                'created_by' => (string) ($row['created_by'] ?? ''),
            ];
        }
    }
    $totalPage = $limit > 0 ? (int) ceil($total / $limit) : 1;
    apiJson(true, 'Your Expense List.', [
        'total' => (string) $total,
        'perPage' => (string) $limit,
        'currentPage' => (string) $page,
        'totalPage' => (string) $totalPage,
        'items' => $items,
    ]);
}

function apiMobileExpenseCategoryList(array $input)
{
    apiMobileAuth(true);
    apiMobileRequireWebAccess('expenses', 'view');
    require_once __DIR__ . '/expense_helper.php';
    $opts = getExpenseCategoryOptions();
    $items = [];
    foreach ($opts as $id => $name) {
        $items[] = ['id' => (int) $id, 'name' => (string) $name];
    }
    apiJson(true, 'Expense category list fetched successfully.', $items);
}

function apiMobileExpenseSubCategoryList(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireWebAccess('expenses', 'view');
    require_once __DIR__ . '/expense_helper.php';
    ensureExpenseTables();
    $categoryId = (int) ($input['expense_category_id'] ?? $input['category_id'] ?? 0);
    $uid = (int) ($auth['id'] ?? 0);
    $rows = getExpenseSubcategoryRows();
    $items = [];
    foreach ($rows as $r) {
        if ($categoryId > 0 && (int) ($r['category_id'] ?? 0) !== $categoryId) {
            continue;
        }
        $empIds = $r['employee_ids'] ?? [];
        if (is_array($empIds) && $empIds !== [] && !in_array($uid, array_map('intval', $empIds), true)
            && !(function_exists('isAdmin') && isAdmin())
            && !canAccess('expenses', 'all_data')) {
            continue;
        }
        $items[] = [
            'id' => (int) ($r['id'] ?? 0),
            'name' => (string) ($r['name'] ?? ''),
            'category_id' => (int) ($r['category_id'] ?? 0),
            'expense_type' => (string) ($r['expense_type'] ?? 'general'),
            'min_amount' => (float) ($r['min_amount'] ?? 0),
            'max_amount' => (float) ($r['max_amount'] ?? 0),
            'per_km_rate' => (float) ($r['per_km_rate'] ?? 0),
            'fix_amount' => (float) ($r['fix_amount'] ?? 0),
            'is_image_required' => (int) ($r['is_image_required'] ?? 0),
        ];
    }
    apiJson(true, 'Expense subcategory list fetched successfully.', $items);
}

function apiMobileExpenseAddEdit(array $input)
{
    $auth = apiMobileAuth(true);
    $aliases = [
        'category_id' => ['expense_category_id'],
        'subcategory_id' => ['expense_subcategory_id', 'sub_category_id'],
        'expense_date' => ['date'],
        'amount' => ['req_amount'],
        'description' => ['remark'],
        'km_qty' => ['km', 'kilometer'],
    ];
    foreach ($aliases as $key => $alts) {
        if (isset($input[$key]) && trim((string) $input[$key]) !== '') {
            continue;
        }
        foreach ($alts as $alt) {
            if (isset($input[$alt]) && trim((string) $input[$alt]) !== '') {
                $input[$key] = $input[$alt];
                break;
            }
        }
    }
    $id = (int) ($input['edit_id'] ?? 0);
    if ($id <= 0) {
        $id = (int) ($input['id'] ?? 0);
    }
    apiMobileRequireWebAccess('expenses', $id > 0 ? 'edit' : 'add');
    require_once __DIR__ . '/expense_helper.php';
    ensureExpenseTables();
    if ($id > 0) {
        $existing = getExpenseRow($id);
        if (!$existing || !canAccessExpenseRecord($existing) || !dbIsStatusActive($existing['status'] ?? 0)) {
            apiJson(false, 'Expense not found.', null, 404);
        }
    }
    $input['latitude'] = trim((string) ($input['latitude'] ?? ''));
    $input['longitude'] = trim((string) ($input['longitude'] ?? ''));
    if ($id <= 0 || $input['latitude'] !== '' || $input['longitude'] !== '') {
        if ($input['latitude'] === '' || $input['longitude'] === '') {
            apiJson(false, 'Latitude and longitude are required.', null, 400);
        }
        if (!is_numeric($input['latitude']) || abs((float) $input['latitude']) > 90
            || !is_numeric($input['longitude']) || abs((float) $input['longitude']) > 180) {
            apiJson(false, 'Invalid latitude or longitude.', null, 400);
        }
    }
    $input['user_id'] = (int) ($input['user_id'] ?? $auth['id'] ?? 0);
    unset($input['attachment']);
    if (!empty($_FILES['attachment']['tmp_name'])) {
        $up = storeExpenseAttachmentUpload($_FILES['attachment']);
        if (!empty($up['ok']) && !empty($up['path'])) {
            $input['attachment'] = $up['path'];
        } elseif (!empty($up['error'])) {
            apiJson(false, (string) $up['error'], null, 400);
        }
    }
    $result = saveExpense($input, $id, (int) ($auth['id'] ?? 0));
    if (empty($result['ok'])) {
        apiJson(false, (string) ($result['error'] ?? 'Save failed.'), null, 400);
    }
    if ($id <= 0) {
        apiMobileLogUserTracking((int) ($auth['id'] ?? 0), 6, $input['latitude'], $input['longitude'],
            $input['tracking_address'] ?? '', $input['current_datetime'] ?? '');
    }
    $row = getExpenseRow((int) ($result['id'] ?? 0)) ?: [];
    $isoTs = static function ($v) {
        $v = trim((string) $v);
        if ($v === '' || strpos($v, '0000-00-00') === 0) {
            return '';
        }
        $dt = new DateTime($v);
        $dt->setTimezone(new DateTimeZone('UTC'));
        return $dt->format('Y-m-d\TH:i:s.000000\Z');
    };
    $att = trim(str_replace('\\', '/', (string) ($row['attachment'] ?? '')));
    apiJson(true, $id > 0 ? 'Expense update.' : 'Expense add.', [
        'expense_category_id' => (string) ($row['category_id'] ?? ''),
        'expense_subcategory_id' => (string) ($row['subcategory_id'] ?? ''),
        'date' => (string) ($row['expense_date'] ?? ''),
        'req_amount' => (string) (0 + (float) ($row['amount'] ?? 0)),
        'km_qty' => (string) (0 + (float) ($row['km_qty'] ?? 0)),
        'remark' => (string) ($row['description'] ?? ''),
        'latitude' => (string) ($row['latitude'] ?? ''),
        'longitude' => (string) ($row['longitude'] ?? ''),
        'attachment' => $att !== '' ? '/' . ltrim($att, '/') : '',
        'status' => strtolower((string) ($row['expense_status'] ?? 'pending')),
        'team_person_id' => (int) ($row['user_id'] ?? 0),
        'created_by' => (int) ($row['created_by'] ?? 0),
        'updated_at' => $isoTs($row['updated_at'] ?? ''),
        'created_at' => $isoTs($row['created_at'] ?? ''),
        'id' => (int) ($row['id'] ?? 0),
        'attachment_url' => $att !== '' ? app_full_url($att) : '',
    ]);
}

function apiMobileExpenseDelete(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireWebAccess('expenses', 'delete');
    require_once __DIR__ . '/expense_helper.php';
    $id = (int) ($input['expense_id'] ?? ($input['delete_id'] ?? ($input['id'] ?? 0)));
    $loginId = (int) ($input['login_id'] ?? 0);
    if ($id <= 0) {
        apiJson(false, 'expense_id is required.', null, 422);
    }
    if ($loginId <= 0) {
        apiJson(false, 'login_id is required.', null, 422);
    }
    if ($loginId !== (int) ($auth['id'] ?? 0)) {
        apiJson(false, 'Invalid login_id.', null, 403);
    }
    $row = getExpenseRow($id);
    if (!$row || !dbIsStatusActive($row['status'] ?? 0) || (int) ($row['user_id'] ?? 0) !== $loginId) {
        apiJson(false, 'Expense not found.', null, 404);
    }
    if (!softDeleteExpense($id)) {
        apiJson(false, 'Expense not found or already deleted.', null, 404);
    }
    apiJson(true, 'Expense deleted successfully.');
}

function apiMobileExpenseChart(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireWebAccess('expenses', 'view');
    require_once __DIR__ . '/expense_helper.php';
    ensureExpenseTables();
    $from = trim((string) ($input['from_date'] ?? ''));
    $to = trim((string) ($input['to_date'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || strtotime($from) === false) {
        $from = date('Y-m-01');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) || strtotime($to) === false) {
        $to = date('Y-m-t', strtotime($from));
    }
    if ($to < $from) {
        [$from, $to] = [$to, $from];
    }
    $monthBack = static function ($ymd) {
        $d = new DateTime($ymd);
        $day = (int) $d->format('j');
        $d->modify('first day of previous month');
        $d->setDate((int) $d->format('Y'), (int) $d->format('n'), min($day, (int) $d->format('t')));
        return $d->format('Y-m-d');
    };
    $prevFrom = $monthBack($from);
    $prevTo = $monthBack($to);

    $conn = getDBConnection();
    $scope = '';
    if (!isAdmin() && !canAccess('expenses', 'all_data')) {
        if (!function_exists('teamScopeSql')) {
            require_once __DIR__ . '/permission_helper.php';
        }
        $scope = ' AND ' . teamScopeSql('e.user_id');
    }
    $sums = static function ($f, $t) use ($conn, $scope) {
        $out = ['total' => 0.0, 'passed' => 0.0, 'pending' => 0.0];
        $res = $conn->query(
            "SELECT COALESCE(SUM(e.amount), 0) AS total,
                    COALESCE(SUM(CASE WHEN e.expense_status = 'Approved' THEN e.amount ELSE 0 END), 0) AS passed,
                    COALESCE(SUM(CASE WHEN e.expense_status = 'Pending' THEN e.amount ELSE 0 END), 0) AS pending
             FROM expenses e
             WHERE e.status = 'active'
               AND e.expense_date >= '" . $conn->real_escape_string($f) . "'
               AND e.expense_date <= '" . $conn->real_escape_string($t) . "'" . $scope
        );
        if ($res && ($r = $res->fetch_assoc())) {
            $out['total'] = round((float) $r['total'], 2);
            $out['passed'] = round((float) $r['passed'], 2);
            $out['pending'] = round((float) $r['pending'], 2);
        }
        return $out;
    };
    $num = static function ($v) {
        return (string) (0 + round((float) $v, 2));
    };
    $pct = static function ($part, $total) {
        return $total > 0 ? number_format($part * 100 / $total, 2, '.', '') : '0';
    };
    $cur = $sums($from, $to);
    $prev = $sums($prevFrom, $prevTo);

    apiJson(true, 'Your Expense Chart.', [
        'current_month_total_expence' => $num($cur['total']),
        'previous_month_total_expence' => $num($prev['total']),
        'current_month_total_expence_passed' => $num($cur['passed']),
        'previous_month_total_expence_passed' => $num($prev['passed']),
        'current_month_total_expence_pending' => $num($cur['pending']),
        'previous_month_total_expence_pending' => $num($prev['pending']),
        'current_month_passed_percent' => $pct($cur['passed'], $cur['total']),
        'current_month_pending_percent' => $pct($cur['pending'], $cur['total']),
        'previous_month_passed_percent' => $pct($prev['passed'], $prev['total']),
        'previous_month_pending_percent' => $pct($prev['pending'], $prev['total']),
    ]);
}
/* ===== Customer ===== */

function apiMobileCustomerList(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'customers', 'view', 'customers', 'view');
    require_once __DIR__ . '/customer_helper.php';
    ensureCustomerTables();

    if (!isset($input['per_page']) && !isset($input['limit'])) {
        $input['per_page'] = 10;
    }
    list($page, $limit, $offset) = apiMobilePageLimit($input);

    $cpRaw = $input['check_permission'] ?? ($_REQUEST['check_permission'] ?? null);
    $hasCheckPerm = ($cpRaw === true || $cpRaw === 1 || $cpRaw === '1' || strtolower(trim((string) $cpRaw)) === 'true');
    if (!$hasCheckPerm) {
        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status'    => true,
            'message'   => 'Cusotmer list by company.',
            'data'      => [
                'total'       => '0',
                'perPage'     => (string) $limit,
                'currentPage' => (string) $page,
                'totalPage'   => '0',
                'items'       => [],
            ],
            'extraData' => ['total_followup' => 0],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $conn = getDBConnection();
    $search = trim((string) ($input['filter_by_search'] ?? ($input['search'] ?? '')));
    $typeId = (int) ($input['customer_type_id'] ?? 0);
    $statusFilter = strtolower(trim((string) ($input['filter_by_status'] ?? 'active')));
    $fromDate = trim((string) ($input['filter_by_from_date'] ?? ''));
    $toDate = trim((string) ($input['filter_by_to_date'] ?? ''));
    $countryId = (int) ($input['country_id'] ?? 0);
    $stateId = (int) ($input['state_id'] ?? 0);
    $cityId = (int) ($input['city_id'] ?? 0);

    $where = [];
    $isAdm = function_exists('isAdmin') && isAdmin();
    if (!$isAdm) {
        $hasAll = function_exists('canAccess') && canAccess('customers', 'all_data');
        if (!$hasAll) {
            if (function_exists('teamScopeSql')) {
                $where[] = teamScopeSql('c.created_by');
            } else {
                $where[] = 'c.created_by = ' . (int) ($auth['id'] ?? 0);
            }
        }
    }
    if ($statusFilter === 'inactive') {
        $where[] = "c.status = 'inactive'";
    } elseif ($statusFilter === 'all') {
        $where[] = "c.status IN ('active', 'inactive')";
    } else {
        $where[] = "c.status = 'active'";
    }
    if ($typeId > 0) {
        $where[] = 'c.customer_type_id = ' . $typeId;
    }
    if ($fromDate !== '') {
        $where[] = "DATE(c.created_at) >= '" . $conn->real_escape_string($fromDate) . "'";
    }
    if ($toDate !== '') {
        $where[] = "DATE(c.created_at) <= '" . $conn->real_escape_string($toDate) . "'";
    }
    if ($countryId > 0) {
        $where[] = 'c.country_id = ' . $countryId;
    }
    if ($stateId > 0) {
        $where[] = 'c.state_id = ' . $stateId;
    }
    if ($cityId > 0) {
        $where[] = 'c.city_id = ' . $cityId;
    }
    if ($search !== '') {
        $like = apiMobileEscLike($conn, $search);
        $where[] = "(c.customer_name LIKE '{$like}' OR c.phone LIKE '{$like}' OR c.email LIKE '{$like}' OR c.customer_code LIKE '{$like}')";
    }
    $whereSql = implode(' AND ', $where);

    $allowedOrder = [
        'id'                  => 'c.id',
        'customer_name'       => 'c.customer_name',
        'contact_person_name' => 'c.contact_person',
        'mobile_number'       => 'c.phone',
        'whatsapp_number'     => 'c.whatsapp',
        'email'               => 'c.email',
        'gst_number'          => 'c.gstin',
        'client_code'         => 'c.customer_code',
        'status'              => 'c.status',
        'created_at'          => 'c.created_at',
    ];
    $orderByKey = trim((string) ($input['order_by'] ?? 'id'));
    $orderCol = $allowedOrder[$orderByKey] ?? 'c.id';
    $orderDir = strtoupper(trim((string) ($input['order_by_type'] ?? 'DESC'))) === 'ASC' ? 'ASC' : 'DESC';

    $total = 0;
    $tres = $conn->query("SELECT COUNT(*) AS c FROM customers c WHERE {$whereSql}");
    if ($tres && ($t = $tres->fetch_assoc())) {
        $total = (int) $t['c'];
    }
    $totalPage = $limit > 0 ? (int) ceil($total / $limit) : 1;

    $items = [];
    $res = $conn->query(
        "SELECT c.*,
                t.name AS customer_type_name,
                mc.name AS country_name,
                ms.name AS state_name,
                mci.name AS city_name,
                ma.name AS area_name
         FROM customers c
         LEFT JOIN master_customer_types t ON t.id = c.customer_type_id
         LEFT JOIN master_countries mc ON mc.id = c.country_id
         LEFT JOIN master_states ms ON ms.id = c.state_id
         LEFT JOIN master_cities mci ON mci.id = c.city_id
         LEFT JOIN master_areas ma ON ma.id = c.area_id
         WHERE {$whereSql}
         ORDER BY {$orderCol} {$orderDir}
         LIMIT {$limit} OFFSET {$offset}"
    );
    $idStr = static function ($v) {
        $n = (int) ($v ?? 0);
        return $n > 0 ? (string) $n : '';
    };
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $statusVal = $row['status'] ?? 'active';
            $statusStr = is_numeric($statusVal) ? ((int) $statusVal === 1 ? 'active' : 'inactive') : (string) $statusVal;
            $items[] = [
                'id'                  => (string) ($row['id'] ?? ''),
                'client_code'         => (string) ($row['customer_code'] ?? ''),
                'customer_name'       => (string) ($row['customer_name'] ?? ''),
                'contact_person_name' => (string) ($row['contact_person'] ?? ''),
                'parent_id'           => $idStr($row['parent_id'] ?? 0),
                'customer_type_id'    => $idStr($row['customer_type_id'] ?? 0),
                'customer_type_name'  => (string) ($row['customer_type_name'] ?? ''),
                'mobile_number'       => (string) ($row['phone'] ?? ''),
                'whatsapp_number'     => (string) ($row['whatsapp'] ?? ''),
                'price_list_id'       => $idStr($row['price_list_id'] ?? 0),
                'gst_number'          => (string) ($row['gstin'] ?? ''),
                'country_id'          => $idStr($row['country_id'] ?? 0),
                'country_name'        => (string) ($row['country_name'] ?? ''),
                'state_id'            => $idStr($row['state_id'] ?? 0),
                'state_name'          => (string) ($row['state_name'] ?? ''),
                'city_id'             => $idStr($row['city_id'] ?? 0),
                'city_name'           => (string) ($row['city_name'] ?? ''),
                'area_id'             => $idStr($row['area_id'] ?? 0),
                'area_name'           => (string) ($row['area_name'] ?? ''),
                'address'             => (string) ($row['address'] ?? ''),
                'pincode'             => (string) ($row['pincode'] ?? ''),
                'longitude'           => (string) ($row['longitude'] ?? ''),
                'latitude'            => (string) ($row['latitude'] ?? ''),
                'shipping_address'    => (string) ($row['shipping_address'] ?? ''),
                'billing_address'     => (string) ($row['billing_address'] ?? ''),
                'email'               => (string) ($row['email'] ?? ''),
                'birth_date'          => (string) ($row['birth_date'] ?? ''),
                'status'              => $statusStr,
                'platform'            => (string) ($row['platform'] ?? ''),
                'created_by'          => $idStr($row['created_by'] ?? 0),
                'created_at'          => (string) ($row['created_at'] ?? ''),
                'updated_by'          => $idStr($row['updated_by'] ?? 0),
                'updated_at'          => (string) ($row['updated_at'] ?? ''),
            ];
        }
    }

    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'status'    => true,
        'message'   => 'Cusotmer list by company.',
        'data'      => [
            'total'       => (string) $total,
            'perPage'     => (string) $limit,
            'currentPage' => (string) $page,
            'totalPage'   => (string) $totalPage,
            'items'       => $items,
        ],
        'extraData' => [
            'total_followup' => 0,
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function apiMobileCustomerTypeList(array $input)
{
    // Public master list. No Bearer token.
    require_once __DIR__ . '/customer_helper.php';
    $opts = getCustomerTypeOptions();
    $items = [];
    foreach ($opts as $id => $name) {
        $items[] = [
            'id'     => (string) $id,
            'name'   => (string) $name,
            'status' => 'active',
        ];
    }
    apiJson(true, 'Cusotmer Type list by company.', $items);
}

function apiMobileCustomerAddEdit(array $input)
{
    $auth = apiMobileAuth(true);
    $id = (int) ($input['edit_id'] ?? ($input['id'] ?? 0));
    apiMobileRequireAppOrWeb($auth, 'customers', $id > 0 ? 'update' : 'add', 'customers', $id > 0 ? 'edit' : 'add');
    require_once __DIR__ . '/customer_helper.php';
    ensureCustomerTables();

    $isPartially = strtolower(trim((string) ($input['is_partially'] ?? 'no')));
    $customerName = trim((string) ($input['customer_name'] ?? ''));
    $customerTypeId = (int) ($input['customer_type_id'] ?? 0);
    $contactPerson = trim((string) ($input['contact_person_name'] ?? ($input['contact_person'] ?? '')));
    $mobileNumber = trim((string) ($input['mobile_number'] ?? ($input['phone'] ?? '')));

    if ($customerName === '') {
        apiJson(false, 'customer_name is required.', null, 422);
    }
    if ($customerTypeId <= 0) {
        apiJson(false, 'customer_type_id is required.', null, 422);
    }
    if ($contactPerson === '') {
        apiJson(false, 'contact_person_name is required.', null, 422);
    }
    if ($mobileNumber === '') {
        apiJson(false, 'mobile_number is required.', null, 422);
    }
    $tracking = $id <= 0 ? apiMobileRequireTrackingLocation($input, 'latitude and longitude') : null;

    $countryId = (int) ($input['country_id'] ?? 0);
    $stateId = (int) ($input['state_id'] ?? 0);
    $cityId = (int) ($input['city_id'] ?? 0);
    $areaId = (int) ($input['area_id'] ?? 0);
    $address = trim((string) ($input['address'] ?? ''));

    $locationOptional = ($isPartially === 'yes');
    if (!$locationOptional) {
        if ($countryId <= 0) { apiJson(false, 'country_id is required.', null, 422); }
        if ($stateId <= 0)   { apiJson(false, 'state_id is required.', null, 422); }
        if ($cityId <= 0)    { apiJson(false, 'city_id is required.', null, 422); }
        if ($areaId <= 0)    { apiJson(false, 'area_id is required.', null, 422); }
        if ($address === '') { apiJson(false, 'address is required.', null, 422); }
    }

    $mapped = [
        'inquiry_id'       => (int) ($input['inquiry_id'] ?? 0),
        'customer_name'    => $customerName,
        'customer_type_id' => $customerTypeId,
        'contact_person'   => $contactPerson,
        'phone'            => $mobileNumber,
        'gstin'            => trim((string) ($input['gst_number'] ?? ($input['gstin'] ?? ''))),
        'whatsapp'         => trim((string) ($input['whatsapp_number'] ?? ($input['whatsapp'] ?? ''))),
        'country_id'       => $countryId,
        'state_id'         => $stateId,
        'city_id'          => $cityId,
        'area_id'          => $areaId,
        'address'          => $address,
        'location_optional'=> $locationOptional,
        'price_list_id'    => (int) ($input['price_list_id'] ?? 0),
        'shipping_address' => trim((string) ($input['shipping_address'] ?? '')),
        'billing_address'  => trim((string) ($input['billing_address'] ?? '')),
        'email'            => trim((string) ($input['email'] ?? '')),
        'remarks'          => trim((string) ($input['remark'] ?? ($input['remarks'] ?? ''))),
    ];

    $uid = (int) ($auth['id'] ?? 0);
    $result = saveCustomer($mapped, $id, $uid);
    if (empty($result['ok'])) {
        apiJson(false, (string) ($result['error'] ?? 'Save failed.'), null, 400);
    }
    $savedId = (int) ($result['id'] ?? 0);
    if ($tracking) {
        apiMobileLogUserTracking($uid, 18, $tracking[0], $tracking[1], $tracking[2], $input['current_datetime'] ?? '');
    }

    $conn = getDBConnection();
    $custCols = function_exists('dbTableColumns') ? dbTableColumns($conn, 'customers') : [];
    $extraCols = [
        'birth_date' => 'VARCHAR(20) DEFAULT NULL',
        'latitude'   => 'VARCHAR(50) DEFAULT NULL',
        'longitude'  => 'VARCHAR(50) DEFAULT NULL',
        'pincode'    => 'VARCHAR(20) DEFAULT NULL',
        'platform'   => 'VARCHAR(50) DEFAULT NULL',
    ];
    foreach ($extraCols as $col => $def) {
        if (!in_array($col, $custCols, true)) {
            @$conn->query("ALTER TABLE customers ADD COLUMN {$col} {$def}");
        }
    }

    $birthDate = trim((string) ($input['birth_date'] ?? ''));
    $latitude  = trim((string) ($input['latitude'] ?? ''));
    $longitude = trim((string) ($input['longitude'] ?? ''));
    $pincode   = trim((string) ($input['pincode'] ?? ''));
    $platform  = trim((string) ($input['platform'] ?? ''));
    @$conn->query(
        "UPDATE customers SET
            birth_date = '" . $conn->real_escape_string($birthDate) . "',
            latitude = '" . $conn->real_escape_string($latitude) . "',
            longitude = '" . $conn->real_escape_string($longitude) . "',
            pincode = '" . $conn->real_escape_string($pincode) . "',
            platform = '" . $conn->real_escape_string($platform) . "'
         WHERE id = " . $savedId
    );

    $res = $conn->query(
        "SELECT c.*,
                t.name AS customer_type_name,
                mc.name AS country_name,
                ms.name AS state_name,
                mci.name AS city_name,
                ma.name AS area_name
         FROM customers c
         LEFT JOIN master_customer_types t ON t.id = c.customer_type_id
         LEFT JOIN master_countries mc ON mc.id = c.country_id
         LEFT JOIN master_states ms ON ms.id = c.state_id
         LEFT JOIN master_cities mci ON mci.id = c.city_id
         LEFT JOIN master_areas ma ON ma.id = c.area_id
         WHERE c.id = {$savedId} LIMIT 1"
    );
    $row = ($res && ($r = $res->fetch_assoc())) ? $r : [];
    $idStr = static function ($v) {
        $n = (int) ($v ?? 0);
        return $n > 0 ? (string) $n : '';
    };
    $statusVal = $row['status'] ?? '';
    $statusStr = is_numeric($statusVal) ? ((int) $statusVal === 1 ? 'active' : 'inactive') : (string) $statusVal;

    apiJson(true, $id > 0 ? 'Update customer by company.' : 'Add customer by company.', [
        'id'                  => (string) ($row['id'] ?? $savedId),
        'client_code'         => (string) ($row['customer_code'] ?? ''),
        'customer_name'       => (string) ($row['customer_name'] ?? ''),
        'contact_person_name' => (string) ($row['contact_person'] ?? ''),
        'customer_type_id'    => $idStr($row['customer_type_id'] ?? 0),
        'customer_type_name'  => (string) ($row['customer_type_name'] ?? ''),
        'mobile_number'       => (string) ($row['phone'] ?? ''),
        'whatsapp_number'     => (string) ($row['whatsapp'] ?? ''),
        'price_list_id'       => $idStr($row['price_list_id'] ?? 0),
        'gst_number'          => (string) ($row['gstin'] ?? ''),
        'country_id'          => $idStr($row['country_id'] ?? 0),
        'country_name'        => (string) ($row['country_name'] ?? ''),
        'state_id'            => $idStr($row['state_id'] ?? 0),
        'state_name'          => (string) ($row['state_name'] ?? ''),
        'city_id'             => $idStr($row['city_id'] ?? 0),
        'city_name'           => (string) ($row['city_name'] ?? ''),
        'area_id'             => $idStr($row['area_id'] ?? 0),
        'area_name'           => (string) ($row['area_name'] ?? ''),
        'address'             => (string) ($row['address'] ?? ''),
        'pincode'             => (string) ($row['pincode'] ?? ''),
        'longitude'           => (string) ($row['longitude'] ?? ''),
        'latitude'            => (string) ($row['latitude'] ?? ''),
        'shipping_address'    => (string) ($row['shipping_address'] ?? ''),
        'billing_address'     => (string) ($row['billing_address'] ?? ''),
        'email'               => (string) ($row['email'] ?? ''),
        'birth_date'          => (string) ($row['birth_date'] ?? ''),
        'status'              => $statusStr,
        'platform'            => (string) ($row['platform'] ?? ''),
        'created_by'          => $idStr($row['created_by'] ?? 0),
        'created_at'          => (string) ($row['created_at'] ?? ''),
        'updated_by'          => $idStr($row['updated_by'] ?? 0),
        'updated_at'          => (string) ($row['updated_at'] ?? ''),
    ]);
}

function apiMobileCustomerDelete(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'customers', 'delete', 'customers', 'delete');
    require_once __DIR__ . '/customer_helper.php';
    $id = (int) ($input['delete_id'] ?? ($input['id'] ?? 0));
    if ($id <= 0) {
        apiJson(false, 'delete_id is required.', null, 422);
    }
    if (!softDeleteCustomer($id)) {
        apiJson(false, 'Customer not found or already deleted.', null, 404);
    }
    $conn = getDBConnection();
    $res = $conn->query("SELECT * FROM customers WHERE id = {$id} LIMIT 1");
    $row = ($res && ($r = $res->fetch_assoc())) ? $r : [];
    $strOrNull = static function ($v) {
        return ($v === null || $v === '') ? null : (string) $v;
    };
    $idStrOrNull = static function ($v) {
        $n = (int) ($v ?? 0);
        return $n > 0 ? (string) $n : null;
    };
    $uid = (int) ($auth['id'] ?? 0);
    apiJson(true, 'Your Customer Delete Successfully.', [
        'id'                  => (int) ($row['id'] ?? $id),
        'price_list_id'       => $idStrOrNull($row['price_list_id'] ?? 0),
        'gst_number'          => $strOrNull($row['gstin'] ?? null),
        'customer_name'       => $strOrNull($row['customer_name'] ?? null),
        'customer_type_id'    => $idStrOrNull($row['customer_type_id'] ?? 0),
        'contact_person_name' => $strOrNull($row['contact_person'] ?? null),
        'mobile_number'       => $strOrNull($row['phone'] ?? null),
        'whatsapp_number'     => $strOrNull($row['whatsapp'] ?? null),
        'client_code'         => $strOrNull($row['customer_code'] ?? null),
        'country_id'          => $idStrOrNull($row['country_id'] ?? 0),
        'state_id'            => $idStrOrNull($row['state_id'] ?? 0),
        'city_id'             => $idStrOrNull($row['city_id'] ?? 0),
        'area_id'             => $idStrOrNull($row['area_id'] ?? 0),
        'pincode'             => $strOrNull($row['pincode'] ?? null),
        'address'             => $strOrNull($row['address'] ?? null),
        'longitude'           => $strOrNull($row['longitude'] ?? null),
        'latitude'            => $strOrNull($row['latitude'] ?? null),
        'shipping_address'    => $strOrNull($row['shipping_address'] ?? null),
        'billing_address'     => $strOrNull($row['billing_address'] ?? null),
        'email'               => $strOrNull($row['email'] ?? null),
        'birth_date'          => $strOrNull($row['birth_date'] ?? null),
        'status'              => (string) ($row['status'] ?? 'inactive'),
        'session_id'          => null,
        'platform'            => $strOrNull($row['platform'] ?? null),
        'created_type'        => 'Team',
        'created_by'          => $idStrOrNull($row['created_by'] ?? 0),
        'updated_type'        => null,
        'updated_by'          => $idStrOrNull($row['updated_by'] ?? 0),
        'deleted_type'        => 'Team',
        'deleted_by'          => $uid,
        'created_at'          => $strOrNull($row['created_at'] ?? null),
        'updated_at'          => $strOrNull($row['updated_at'] ?? null),
        'deleted_at'          => $strOrNull($row['deleted_at'] ?? null),
    ]);
}

function apiMobileFollowupReasonList(array $input)
{
    // Public master list. No Bearer token. Returns every non-deleted row.
    require_once __DIR__ . '/master_helper.php';
    ensureMasterTables();
    $conn = getDBConnection();
    $table = resolveMasterTableName('follow_up_reasons');
    $res = $conn->query(
        "SELECT id, name FROM `{$table}` WHERE deleted_at IS NULL ORDER BY sort_order ASC, name ASC"
    );
    $items = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $items[] = [
                'id'              => (string) ((int) ($row['id'] ?? 0)),
                'followup_reason' => (string) ($row['name'] ?? ''),
            ];
        }
    }
    apiJson(true, 'Follow-up reason list fetched successfully.', $items);
}

function apiMobileTeamPersonList(array $input)
{
    apiMobileAuth(true);
    $conn = getDBConnection();
    $search = trim((string) ($input['search'] ?? ($input['q'] ?? ($input['filter_by_search'] ?? ''))));

    $where = ["status = 'active'"];
    if ($search !== '') {
        $like = apiMobileEscLike($conn, $search);
        $where[] = "(full_name LIKE '{$like}' OR username LIKE '{$like}' OR IFNULL(email,'') LIKE '{$like}'"
            . " OR IFNULL(phone,'') LIKE '{$like}' OR IFNULL(employee_code,'') LIKE '{$like}')";
    }
    $whereSql = implode(' AND ', $where);
    $items = [];
    $res = $conn->query(
        "SELECT id, full_name, email, phone, employee_code, username, reports_to
         FROM users
         WHERE {$whereSql}
         ORDER BY full_name ASC, username ASC"
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $name = trim((string) ($row['full_name'] ?? ''));
            $username = trim((string) ($row['username'] ?? ''));
            if ($name === '') {
                $name = $username;
            }
            $parentId = (int) ($row['reports_to'] ?? 0);
            $items[] = [
                'id'             => (string) ((int) ($row['id'] ?? 0)),
                'name'           => $name,
                'email'          => (string) ($row['email'] ?? ''),
                'parent_type_id' => $parentId > 0 ? (string) $parentId : '0',
                'mobile_no'      => (string) ($row['phone'] ?? ''),
                'employee_code'  => (string) ($row['employee_code'] ?? ''),
                'username'       => $username,
            ];
        }
    }
    apiJson(true, 'Team person list fetched successfully.', $items);
}

/* ===== Follow-up ===== */

function apiMobileFollowUpList(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'follow_ups', 'view', 'inquiry', 'view');

    $cpRaw = $input['check_permission'] ?? ($_REQUEST['check_permission'] ?? null);
    $hasCheckPerm = ($cpRaw === true || $cpRaw === 1 || $cpRaw === '1' || strtolower(trim((string) $cpRaw)) === 'true');
    if (!$hasCheckPerm) {
        apiJson(true, 'Follow-up list fetched.', [
            'items' => [],
            'total' => 0,
            'page'  => 1,
            'limit' => 10,
        ]);
    }
    require_once __DIR__ . '/followup_helper.php';
    require_once __DIR__ . '/inquiry_helper.php';
    require_once __DIR__ . '/master_helper.php';
    if (function_exists('ensureInquiryTables')) {
        ensureInquiryTables();
    }

    // Ocean default page size
    if (!isset($input['per_page']) && !isset($input['limit'])) {
        $input['per_page'] = 10;
    }
    list($page, $limit, $offset) = apiMobilePageLimit($input);
    $conn = getDBConnection();
    $isAdm = function_exists('isAdmin') && isAdmin();

    // Ocean / Flutter aliases
    $statusId = (int) ($input['followup_status_id'] ?? ($input['follow_up_status_id'] ?? 0));
    $inquiryId = (int) ($input['inquiry_id'] ?? 0);
    $customerId = (int) ($input['customer_id'] ?? 0);
    $assignTo = (int) ($input['assign_to'] ?? 0);
    $search = trim((string) ($input['filter_by_search'] ?? ($input['search'] ?? ($input['q'] ?? ''))));
    $fromDate = trim((string) ($input['from_date'] ?? ($input['date_from'] ?? '')));
    $toDate = trim((string) ($input['to_date'] ?? ($input['date_to'] ?? '')));
    $quickFilter = strtolower(trim((string) ($input['filter_by_followups'] ?? ($input['filter'] ?? ''))));
    $typeRaw = strtolower(trim((string) ($input['followup_type'] ?? ($input['follow_up_type'] ?? 'all'))));
    if (in_array($typeRaw, ['inquiries', 'inquiry'], true)) {
        $followupType = 'inquiry';
    } elseif (in_array($typeRaw, ['customers', 'customer'], true)) {
        $followupType = 'customer';
    } else {
        $followupType = 'all';
    }

    $typeExpr = "IFNULL(NULLIF(TRIM(f.followup_type), ''), 'inquiry')";
    $where = ["f.status = 'active'"];

    if ($followupType === 'inquiry') {
        $where[] = "{$typeExpr} = 'inquiry'";
    } elseif ($followupType === 'customer') {
        $where[] = "{$typeExpr} = 'customer'";
    }
    if ($inquiryId > 0) {
        $where[] = 'f.inquiry_id = ' . $inquiryId;
    }
    if ($customerId > 0) {
        $where[] = 'f.customer_id = ' . $customerId;
    }
    if ($statusId > 0) {
        $where[] = 'f.follow_up_status_id = ' . $statusId;
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
        $where[] = "f.follow_up_date >= '" . $conn->real_escape_string($fromDate) . "'";
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
        $where[] = "f.follow_up_date <= '" . $conn->real_escape_string($toDate) . "'";
    }

    $today = date('Y-m-d');
    $todayEsc = $conn->real_escape_string($today);
    if (in_array($quickFilter, ['today', 'todays', 'today_followups'], true)) {
        $where[] = "f.follow_up_date = '{$todayEsc}'";
    } elseif (in_array($quickFilter, ['upcoming', 'upcoming_followups'], true)) {
        $where[] = "f.follow_up_date >= '{$todayEsc}'";
    } elseif (in_array($quickFilter, ['overdue', 'due', 'due_followups'], true)) {
        $where[] = "f.follow_up_date < '{$todayEsc}'";
    }

    // Permission / team scope (check_permission ignored when admin / all_data)
    $canAllInq = $isAdm
        || (function_exists('canAccess') && canAccess('inquiry', 'all_data'))
        || (function_exists('apiHasAppPermission') && apiHasAppPermission($auth, 'inquiry', 'all_data'));
    $canAllCust = $isAdm
        || (function_exists('canAccess') && canAccess('customers', 'all_data'))
        || (function_exists('apiHasAppPermission') && apiHasAppPermission($auth, 'customers', 'all_data'));
    if (!function_exists('teamScopeSqlAny')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    if ($assignTo > 0) {
        $where[] = "(
            ({$typeExpr} = 'inquiry' AND i.assign_to = " . (int) $assignTo . ")
            OR ({$typeExpr} = 'customer' AND c.created_by = " . (int) $assignTo . ")
        )";
    } elseif (!$canAllInq || !$canAllCust) {
        $parts = [];
        if ($followupType !== 'customer') {
            if ($canAllInq) {
                $parts[] = "({$typeExpr} = 'inquiry')";
            } else {
                $parts[] = "({$typeExpr} = 'inquiry' AND " . teamScopeSqlAny(['i.assign_to', 'i.created_by', 'f.created_by']) . ')';
            }
        }
        if ($followupType !== 'inquiry') {
            if ($canAllCust) {
                $parts[] = "({$typeExpr} = 'customer')";
            } else {
                $parts[] = "({$typeExpr} = 'customer' AND " . teamScopeSqlAny(['c.created_by', 'f.created_by']) . ')';
            }
        }
        if ($parts !== []) {
            $where[] = '(' . implode(' OR ', $parts) . ')';
        }
    }

    if ($search !== '') {
        $like = apiMobileEscLike($conn, $search);
        $where[] = "(
            i.inquiry_no LIKE '{$like}'
            OR i.customer_name LIKE '{$like}'
            OR i.contact_person_name LIKE '{$like}'
            OR i.phone LIKE '{$like}'
            OR c.customer_name LIKE '{$like}'
            OR c.contact_person LIKE '{$like}'
            OR c.phone LIKE '{$like}'
            OR f.follow_up_details LIKE '{$like}'
            OR IFNULL(f.response, '') LIKE '{$like}'
        )";
    }

    $whereSql = implode(' AND ', $where);
    $from = "inquiry_follow_ups f
        LEFT JOIN inquiries i ON i.id = f.inquiry_id AND {$typeExpr} = 'inquiry'
        LEFT JOIN customers c ON c.id = f.customer_id AND {$typeExpr} = 'customer'
        LEFT JOIN master_follow_up_statuses fs ON fs.id = f.follow_up_status_id
        LEFT JOIN master_inquiry_statuses ins ON ins.id = COALESCE(NULLIF(f.inquiry_status_id, 0), i.inquiry_status_id)
        LEFT JOIN master_follow_up_through ft ON ft.id = f.follow_up_through_id
        LEFT JOIN users uc ON uc.id = f.created_by";

    $total = 0;
    $tres = $conn->query("SELECT COUNT(*) AS c FROM {$from} WHERE {$whereSql}");
    if ($tres && ($t = $tres->fetch_assoc())) {
        $total = (int) ($t['c'] ?? 0);
    }
    $totalPage = $limit > 0 ? (int) ceil($total / $limit) : 0;

    $fuCols = dbTableColumns($conn, 'inquiry_follow_ups');
    $hasFuPlatform = in_array('platform', $fuCols, true);

    $items = [];
    $res = $conn->query(
        "SELECT f.*,
                {$typeExpr} AS followup_type_norm,
                i.inquiry_no,
                i.inquiry_status_id AS parent_inquiry_status_id,
                i.requirement_details AS inq_requirement_details,
                i.whatsapp AS inq_whatsapp,
                i.contact_person_name AS inq_contact_person,
                i.customer_name AS inq_customer_name,
                i.phone AS inq_phone,
                i.company_name AS inq_company_name,
                c.customer_code,
                c.customer_name AS cust_customer_name,
                c.contact_person AS cust_contact_person,
                c.phone AS cust_phone,
                c.whatsapp AS cust_whatsapp,
                fs.name AS followup_status_name,
                fs.color AS followup_status_color,
                fs.text_color AS followup_text_color,
                ins.name AS inquiry_status_name,
                ins.color AS inquiry_status_color,
                COALESCE(NULLIF(f.follow_up_through, ''), ft.name, '') AS through_name,
                COALESCE(NULLIF(TRIM(uc.full_name), ''), NULLIF(TRIM(uc.username), ''), '') AS created_by_name
         FROM {$from}
         WHERE {$whereSql}
         ORDER BY f.follow_up_date DESC, f.id DESC
         LIMIT {$limit} OFFSET {$offset}"
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $typeNorm = strtolower(trim((string) ($row['followup_type_norm'] ?? 'inquiry')));
            $isCustomer = ($typeNorm === 'customer');
            $fuTypeOut = $isCustomer ? 'customers' : 'inquiries';

            $fuStatusId = (int) ($row['follow_up_status_id'] ?? 0);
            $fuDate = trim((string) ($row['follow_up_date'] ?? ''));
            $fuTime = trim((string) ($row['follow_up_time'] ?? ''));
            $dateTime = $fuDate;
            if ($fuDate !== '') {
                if ($fuTime !== '' && preg_match('/^\d{2}:\d{2}/', $fuTime)) {
                    $dateTime = $fuDate . ' ' . (strlen($fuTime) === 5 ? $fuTime . ':00' : $fuTime);
                } else {
                    $dateTime = $fuDate . ' 00:00:00';
                }
            }

            $respAt = trim((string) ($row['response_at'] ?? ''));
            $createdById = (int) ($row['created_by'] ?? 0);
            $updatedById = (int) ($row['updated_by'] ?? 0);
            $inqIdOut = (int) ($row['inquiry_id'] ?? 0);
            $custIdOut = (int) ($row['customer_id'] ?? 0);

            $platform = $hasFuPlatform
                ? normalizeApiPlatform($row['platform'] ?? 'web')
                : 'web';

            $inqStatusIdOut = '';
            $inqStatusName = '';
            $inqStatusColor = '';
            if (!$isCustomer) {
                $sid = (int) ($row['inquiry_status_id'] ?? 0);
                if ($sid <= 0) {
                    $sid = (int) ($row['parent_inquiry_status_id'] ?? 0);
                }
                $inqStatusIdOut = $sid > 0 ? (string) $sid : '';
                $inqStatusName = (string) ($row['inquiry_status_name'] ?? '');
                $inqStatusColor = (string) ($row['inquiry_status_color'] ?? '');
            }

            $mobileNo = $isCustomer
                ? (string) ($row['cust_phone'] ?? '')
                : (string) ($row['inq_phone'] ?? '');
            $whatsappNo = $isCustomer
                ? (string) ($row['cust_whatsapp'] ?? '')
                : (string) ($row['inq_whatsapp'] ?? '');

            $item = [
                'id'                      => (string) ((int) ($row['id'] ?? 0)),
                'inquiry_id'              => $inqIdOut > 0 ? (string) $inqIdOut : '',
                'quotation_id'            => '',
                'customer_id'             => $custIdOut > 0 ? (string) $custIdOut : '',
                'followup_type'           => $fuTypeOut,
                'inquiry_no'              => $isCustomer
                    ? (string) ($row['customer_code'] ?? '')
                    : (string) ($row['inquiry_no'] ?? ''),
                'client_code'             => $isCustomer ? (string) ($row['customer_code'] ?? '') : '',
                'customer_name'           => $isCustomer
                    ? (string) ($row['cust_customer_name'] ?? '')
                    : (string) ($row['inq_customer_name'] ?? ''),
                'contact_person_name'     => $isCustomer
                    ? (string) ($row['cust_contact_person'] ?? '')
                    : (string) ($row['inq_contact_person'] ?? ''),
                'mobile_no'               => $mobileNo,
                'whatsapp_no'             => $whatsappNo,
                'mobileNo'                => $mobileNo,
                'whatsappNo'              => $whatsappNo,
                'requirement_details'     => $isCustomer ? '' : (string) ($row['inq_requirement_details'] ?? ''),
                'followup_status_id'      => $fuStatusId > 0 ? (string) $fuStatusId : '',
                'followup_status_name'    => (string) ($row['followup_status_name'] ?? ''),
                'followup_status_color'   => (string) ($row['followup_status_color'] ?? ''),
                'followup_text_color'     => (string) ($row['followup_text_color'] ?? ''),
                'inquiry_status_id'       => $inqStatusIdOut,
                'inquiry_status_name'     => $inqStatusName,
                'inquiry_status_color'    => $inqStatusColor,
                'through'                 => (string) ($row['through_name'] ?? ''),
                'details'                 => (string) ($row['follow_up_details'] ?? ($row['notes'] ?? '')),
                'date_time'               => $dateTime,
                'response_details'        => (string) ($row['response'] ?? ''),
                'response_date_time'      => $respAt,
                'platform'                => $platform,
                'created_by'              => $createdById > 0 ? (string) $createdById : '',
                'created_by_name'         => (string) ($row['created_by_name'] ?? ''),
                'created_at'              => (string) ($row['created_at'] ?? ''),
                'updated_by'              => $updatedById > 0 ? (string) $updatedById : '',
                'updated_at'              => (string) ($row['updated_at'] ?? ''),
            ];
            // company_name only from inquiry (not company settings / customer)
            if (!$isCustomer) {
                $inqCompany = trim((string) ($row['inq_company_name'] ?? ''));
                if ($inqCompany !== '') {
                    $item['company_name'] = $inqCompany;
                }
            }
            $items[] = $item;
        }
    }

    apiJson(true, 'Follow Up list by company.', [
        'total'       => (string) $total,
        'perPage'     => (string) $limit,
        'currentPage' => (string) $page,
        'totalPage'   => (string) $totalPage,
        'items'       => $items,
    ]);
}

function apiMobileFollowUpIso($dt)
{
    $dt = trim((string) $dt);
    if ($dt === '' || $dt === '0000-00-00' || $dt === '0000-00-00 00:00:00') {
        return date('Y-m-d\TH:i:s.000000\Z');
    }
    $ts = strtotime($dt);
    if ($ts === false) {
        return date('Y-m-d\TH:i:s.000000\Z');
    }
    return date('Y-m-d\TH:i:s.000000\Z', $ts);
}

function apiMobileFollowUpResolveThrough(mysqli $conn, $throughRaw)
{
    $throughRaw = trim((string) $throughRaw);
    $throughId = 0;
    $throughName = $throughRaw;
    if ($throughRaw === '') {
        return [0, ''];
    }
    if (ctype_digit($throughRaw)) {
        $throughId = (int) $throughRaw;
        $res = @$conn->query(
            'SELECT id, name FROM master_follow_up_through WHERE id = ' . $throughId . " AND status = 'active' LIMIT 1"
        );
        if ($res && ($r = $res->fetch_assoc())) {
            return [(int) $r['id'], (string) ($r['name'] ?? '')];
        }
        return [$throughId, $throughName];
    }
    $esc = $conn->real_escape_string($throughRaw);
    $res = @$conn->query(
        "SELECT id, name FROM master_follow_up_through
         WHERE status = 'active' AND (name = '{$esc}' OR LOWER(name) = LOWER('{$esc}'))
         LIMIT 1"
    );
    if ($res && ($r = $res->fetch_assoc())) {
        return [(int) $r['id'], (string) ($r['name'] ?? $throughRaw)];
    }
    $opts = function_exists('getFollowUpThroughOptions') ? getFollowUpThroughOptions() : [];
    if (isset($opts[$throughRaw])) {
        $throughName = $opts[$throughRaw];
    }
    return [0, $throughName];
}

function apiMobileFollowUpOceanPayload(array $row, array $auth, $platformFallback = 'web')
{
    $typeNorm = strtolower(trim((string) ($row['followup_type'] ?? 'inquiry')));
    $isCustomer = ($typeNorm === 'customer');
    $inqId = (int) ($row['inquiry_id'] ?? 0);
    $custId = (int) ($row['customer_id'] ?? 0);
    $fuDate = trim((string) ($row['follow_up_date'] ?? ''));
    $fuTime = trim((string) ($row['follow_up_time'] ?? ''));
    $dateTime = $fuDate;
    if ($fuDate !== '') {
        if ($fuTime !== '' && preg_match('/^\d{2}:\d{2}/', $fuTime)) {
            $dateTime = $fuDate . ' ' . (strlen($fuTime) === 5 ? $fuTime . ':00' : $fuTime);
        } else {
            $dateTime = $fuDate . ' 00:00:00';
        }
    }
    $reasonId = (int) ($row['follow_up_reason_id'] ?? 0);
    $statusId = (int) ($row['follow_up_status_id'] ?? 0);
    $through = trim((string) ($row['through_name'] ?? ($row['follow_up_through'] ?? '')));
    $platform = function_exists('normalizeApiPlatform')
        ? normalizeApiPlatform($row['platform'] ?? $platformFallback)
        : (string) ($row['platform'] ?? $platformFallback);
    $createdBy = (int) ($row['created_by'] ?? ($auth['id'] ?? 0));
    $createdType = (function_exists('isAdmin') && isAdmin()) ? 'Admin' : 'Team';

    return [
        'customer_id'   => $custId > 0 ? (string) $custId : null,
        'inquiry_id'    => $inqId > 0 ? (string) $inqId : null,
        'platform'      => $platform,
        'date_time'     => $dateTime,
        'reason_id'     => $reasonId > 0 ? (string) $reasonId : '',
        'through'       => $through,
        'details'       => (string) ($row['follow_up_details'] ?? ($row['notes'] ?? '')),
        'status_id'     => $statusId > 0 ? (string) $statusId : '',
        'created_by'    => $createdBy,
        'created_type'  => $createdType,
        'updated_at'    => apiMobileFollowUpIso($row['updated_at'] ?? ''),
        'created_at'    => apiMobileFollowUpIso($row['created_at'] ?? ''),
        'id'            => (int) ($row['id'] ?? 0),
        'followup_type' => $isCustomer ? 'customers' : 'inquiries',
    ];
}

function apiMobileFollowUpAddEdit(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'follow_ups', 'add', 'inquiry', 'edit');
    require_once __DIR__ . '/followup_helper.php';
    require_once __DIR__ . '/inquiry_helper.php';
    if (function_exists('ensureInquiryTables')) {
        ensureInquiryTables();
    }
    if (!function_exists('normalizeApiPlatform')) {
        require_once __DIR__ . '/dbsync.php';
    }

    $conn = getDBConnection();
    $id = (int) ($input['edit_id'] ?? ($input['id'] ?? 0));
    $inquiryId = (int) ($input['inquiry_id'] ?? 0);
    $customerId = (int) ($input['customer_id'] ?? 0);
    $platform = normalizeApiPlatform($input['platform'] ?? 'web');
    $reasonId = (int) ($input['reason_id'] ?? ($input['follow_up_reason_id'] ?? 0));
    $statusId = (int) ($input['status_id'] ?? ($input['follow_up_status_id'] ?? 0));
    $inqStatusId = (int) ($input['inquiry_status_id'] ?? 0);
    $details = trim((string) ($input['details'] ?? ($input['follow_up_details'] ?? ($input['remarks'] ?? ''))));
    $throughRaw = trim((string) ($input['through'] ?? ($input['follow_up_through'] ?? '')));
    list($throughId, $throughName) = apiMobileFollowUpResolveThrough($conn, $throughRaw);

    // Ocean request: date_time → follow_up_date + follow_up_time
    $dateTime = trim((string) ($input['date_time'] ?? ''));
    if ($dateTime === '') {
        $dateTime = trim((string) ($input['next_follow_up_date'] ?? ''));
    }
    $fuDate = trim((string) ($input['follow_up_date'] ?? ''));
    $fuTime = trim((string) ($input['follow_up_time'] ?? ''));
    if ($dateTime !== '') {
        if (preg_match('/^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2}(?::\d{2})?)/', $dateTime, $m)) {
            $fuDate = $m[1];
            $fuTime = strlen($m[2]) === 5 ? $m[2] . ':00' : $m[2];
        } elseif (preg_match('/^(\d{4}-\d{2}-\d{2})$/', $dateTime, $m)) {
            $fuDate = $m[1];
            if ($fuTime === '') {
                $fuTime = '00:00:00';
            }
        }
    }
    if ($fuDate === '') {
        apiJson(false, 'date_time is required.', null, 422);
    }

    $followupType = 'inquiry';
    if ($inquiryId > 0) {
        $followupType = 'inquiry';
    } elseif ($customerId > 0) {
        $followupType = 'customer';
    } else {
        $typeRaw = strtolower(trim((string) ($input['followup_type'] ?? ($input['follow_up_type'] ?? ''))));
        if (in_array($typeRaw, ['customers', 'customer'], true)) {
            $followupType = 'customer';
        }
    }
    if ($followupType === 'inquiry' && $inquiryId <= 0) {
        apiJson(false, 'inquiry_id is required.', null, 422);
    }
    if ($followupType === 'customer' && $customerId <= 0) {
        apiJson(false, 'customer_id is required.', null, 422);
    }
    $tracking = $id <= 0 ? apiMobileRequireTrackingLocation($input) : null;

    $mapped = [
        'followup_type'        => $followupType,
        'inquiry_id'           => $inquiryId,
        'customer_id'          => $customerId,
        'follow_up_date'       => $fuDate,
        'follow_up_time'       => $fuTime,
        'follow_up_status_id'  => $statusId,
        'follow_up_reason_id'  => $reasonId,
        'follow_up_through_id' => $throughId,
        'follow_up_through'    => $throughName !== '' ? $throughName : $throughRaw,
        'follow_up_details'    => $details,
        'notes'                => $details,
        'inquiry_status_id'    => $inqStatusId,
        'platform'             => $platform,
        'created_by'           => (int) ($auth['id'] ?? 0),
    ];

    $fuCols = dbTableColumns($conn, 'inquiry_follow_ups');
    $hasPlatform = in_array('platform', $fuCols, true);

    if ($id > 0) {
        $exists = $conn->query(
            "SELECT id FROM inquiry_follow_ups WHERE id = {$id} AND status = 'active' LIMIT 1"
        );
        if (!$exists || !$exists->fetch_assoc()) {
            apiJson(false, 'Follow-up not found.', null, 404);
        }
        $sets = [
            "follow_up_date = '" . $conn->real_escape_string($fuDate) . "'",
            'follow_up_status_id = ' . (int) $statusId,
            'follow_up_reason_id = ' . (int) $reasonId,
            'follow_up_through_id = ' . (int) $throughId,
            "follow_up_through = '" . $conn->real_escape_string($mapped['follow_up_through']) . "'",
            "follow_up_details = '" . $conn->real_escape_string($details) . "'",
            "notes = '" . $conn->real_escape_string($details) . "'",
            'updated_by = ' . (int) ($auth['id'] ?? 0),
        ];
        if ($fuTime !== '') {
            $sets[] = "follow_up_time = '" . $conn->real_escape_string($fuTime) . "'";
        } else {
            $sets[] = 'follow_up_time = NULL';
        }
        if ($followupType === 'inquiry') {
            $sets[] = 'inquiry_id = ' . (int) $inquiryId;
            $sets[] = 'inquiry_status_id = ' . (int) $inqStatusId;
            if (in_array('followup_type', $fuCols, true)) {
                $sets[] = "followup_type = 'inquiry'";
            }
        } else {
            $sets[] = 'customer_id = ' . (int) $customerId;
            if (in_array('followup_type', $fuCols, true)) {
                $sets[] = "followup_type = 'customer'";
            }
        }
        if ($hasPlatform) {
            $sets[] = "platform = '" . $conn->real_escape_string($platform) . "'";
        }
        $ok = $conn->query('UPDATE inquiry_follow_ups SET ' . implode(', ', $sets) . ' WHERE id = ' . $id);
        if (!$ok) {
            apiJson(false, 'Update failed.', null, 400);
        }
        if ($followupType === 'inquiry' && $inquiryId > 0) {
            $fromStatusId = 0;
            if ($inqStatusId > 0) {
                $cur = $conn->query('SELECT inquiry_status_id FROM inquiries WHERE id = ' . (int) $inquiryId . ' LIMIT 1');
                if ($cur && ($cr = $cur->fetch_assoc())) {
                    $fromStatusId = (int) ($cr['inquiry_status_id'] ?? 0);
                }
            }
            $inqSets = [
                "follow_up_date = '" . $conn->real_escape_string($fuDate) . "'",
                'updated_by = ' . (int) ($auth['id'] ?? 0),
            ];
            if ($inqStatusId > 0) {
                $inqSets[] = 'inquiry_status_id = ' . (int) $inqStatusId;
            }
            if ($statusId > 0) {
                $inqSets[] = 'follow_up_status_id = ' . (int) $statusId;
            }
            $conn->query('UPDATE inquiries SET ' . implode(', ', $inqSets) . ' WHERE id = ' . (int) $inquiryId);
            if ($inqStatusId > 0) {
                if (!function_exists('logInquiryStatusHistory')) {
                    require_once __DIR__ . '/inquiry_helper.php';
                }
                logInquiryStatusHistory($inquiryId, $fromStatusId, $inqStatusId, (int) ($auth['id'] ?? 0), $conn);
            }
        }
        $savedId = $id;
        $msg = 'Update Follow successfully.';
    } else {
        $savedId = addFollowUp($mapped);
        if ($savedId <= 0) {
            apiJson(false, 'Failed to add follow-up. inquiry_id/customer_id and date_time are required.', null, 400);
        }
        $msg = 'Add Follow successfully.';
        apiMobileLogUserTracking((int) ($auth['id'] ?? 0), 21, $tracking[0], $tracking[1], $tracking[2],
            $input['current_datetime'] ?? '');
    }

    // Keep inquiry next follow-up date in sync with stored follow-up date
    if ($followupType === 'inquiry' && $inquiryId > 0 && $fuDate !== '') {
        $conn->query(
            "UPDATE inquiries SET follow_up_date = '" . $conn->real_escape_string($fuDate) . "'"
            . ($statusId > 0 ? ', follow_up_status_id = ' . (int) $statusId : '')
            . ' WHERE id = ' . (int) $inquiryId
        );
    }

    $res = $conn->query(
        "SELECT f.*,
                COALESCE(NULLIF(f.follow_up_through, ''), ft.name, '') AS through_name
         FROM inquiry_follow_ups f
         LEFT JOIN master_follow_up_through ft ON ft.id = f.follow_up_through_id
         WHERE f.id = " . (int) $savedId . ' LIMIT 1'
    );
    $row = ($res && ($r = $res->fetch_assoc())) ? $r : [];
    if ($row === []) {
        $row = [
            'id' => $savedId,
            'inquiry_id' => $inquiryId,
            'customer_id' => $customerId,
            'followup_type' => $followupType,
            'follow_up_date' => $fuDate,
            'follow_up_time' => $fuTime,
            'follow_up_reason_id' => $reasonId,
            'follow_up_status_id' => $statusId,
            'follow_up_through' => $throughName,
            'follow_up_details' => $details,
            'platform' => $platform,
            'created_by' => (int) ($auth['id'] ?? 0),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ];
    }
    if (!isset($row['platform']) || trim((string) $row['platform']) === '') {
        $row['platform'] = $platform;
    }

    apiJson(true, $msg, apiMobileFollowUpOceanPayload($row, $auth, $platform));
}

function apiMobileFollowUpResponsePayload(array $row, array $auth, $platformFallback = 'web')
{
    $typeNorm = strtolower(trim((string) ($row['followup_type'] ?? 'inquiry')));
    $isCustomer = ($typeNorm === 'customer');
    $inqId = (int) ($row['inquiry_id'] ?? 0);
    $custId = (int) ($row['customer_id'] ?? 0);
    $fuDate = trim((string) ($row['follow_up_date'] ?? ''));
    $fuTime = trim((string) ($row['follow_up_time'] ?? ''));
    $dateTime = $fuDate;
    if ($fuDate !== '') {
        if ($fuTime !== '' && preg_match('/^\d{2}:\d{2}/', $fuTime)) {
            $dateTime = $fuDate . ' ' . (strlen($fuTime) === 5 ? $fuTime . ':00' : $fuTime);
        } else {
            $dateTime = $fuDate . ' 00:00:00';
        }
    }
    $reasonId = (int) ($row['follow_up_reason_id'] ?? 0);
    $statusId = (int) ($row['follow_up_status_id'] ?? 0);
    $through = trim((string) ($row['through_name'] ?? ($row['follow_up_through'] ?? '')));
    $platform = function_exists('normalizeApiPlatform')
        ? normalizeApiPlatform($row['platform'] ?? $platformFallback)
        : (string) ($row['platform'] ?? $platformFallback);
    $createdBy = (int) ($row['created_by'] ?? 0);
    $updatedBy = (int) ($row['updated_by'] ?? ($auth['id'] ?? 0));
    $deletedBy = (int) ($row['deleted_by'] ?? 0);
    $createdType = (function_exists('isAdmin') && isAdmin()) ? 'Admin' : 'Team';
    $respAt = trim((string) ($row['response_at'] ?? ''));
    $respDetails = (string) ($row['response'] ?? '');
    $fuAction = (string) ($row['follow_up_action'] ?? '');

    return [
        'id'                 => (int) ($row['id'] ?? 0),
        'inquiry_id'         => $inqId > 0 ? (string) $inqId : null,
        'quotation_id'       => null,
        'customer_id'        => $custId > 0 ? (string) $custId : null,
        'assign_to_id'       => null,
        'date_time'          => $dateTime,
        'reason_id'          => $reasonId > 0 ? (string) $reasonId : '',
        'details'            => (string) ($row['follow_up_details'] ?? ($row['notes'] ?? '')),
        'through'            => $through,
        'status_id'          => $statusId > 0 ? (string) $statusId : '',
        'response_details'   => $respDetails,
        'response_date_time' => $respAt,
        'followup_action'    => $fuAction,
        'platform'           => $platform,
        'notified_at_15'     => 0,
        'notified_at_10'     => 0,
        'notified_at_5'      => 0,
        'created_type'       => $createdType,
        'created_by'         => $createdBy > 0 ? (string) $createdBy : '',
        'updated_by'         => $updatedBy > 0 ? $updatedBy : null,
        'deleted_by'         => $deletedBy > 0 ? $deletedBy : null,
        'created_at'         => apiMobileFollowUpIso($row['created_at'] ?? ''),
        'updated_at'         => apiMobileFollowUpIso($row['updated_at'] ?? ''),
        'deleted_at'         => !empty($row['deleted_at']) ? apiMobileFollowUpIso($row['deleted_at']) : null,
        'followup_type'      => $isCustomer ? 'customers' : 'inquiries',
    ];
}

function apiMobileFollowUpResponseAdd(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'follow_ups', 'update', 'inquiry', 'edit');
    require_once __DIR__ . '/followup_helper.php';
    if (!function_exists('normalizeApiPlatform')) {
        require_once __DIR__ . '/dbsync.php';
    }

    // Ocean: edit_id = follow-up id
    $followUpId = (int) ($input['edit_id'] ?? ($input['follow_up_id'] ?? ($input['id'] ?? 0)));
    if ($followUpId <= 0) {
        apiJson(false, 'edit_id is required.', null, 422);
    }

    $conn = getDBConnection();
    $res = $conn->query("SELECT * FROM inquiry_follow_ups WHERE id = {$followUpId} AND status = 'active' LIMIT 1");
    $row = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    if (!$row) {
        apiJson(false, 'Follow-up not found.', null, 404);
    }

    $platform = normalizeApiPlatform($input['platform'] ?? 'web');
    $responseDetails = trim((string) ($input['response_details'] ?? ($input['response'] ?? ($input['remarks'] ?? ''))));
    $followupAction = trim((string) ($input['followup_action'] ?? ($input['follow_up_action'] ?? '')));
    $statusId = (int) ($input['status_id'] ?? ($input['follow_up_status_id'] ?? 0));
    $responseDateTime = trim((string) ($input['response_date_time'] ?? ''));

    if ($responseDetails === '') {
        apiJson(false, 'response_details is required.', null, 422);
    }
    $actionKey = strtolower(preg_replace('/[\s_-]+/', ' ', $followupAction));
    $needsStatus = (strpos($actionKey, 'next') !== false || strpos($actionKey, 'end') !== false);
    if ($needsStatus && $statusId <= 0) {
        apiJson(false, 'status_id is required.', null, 422);
    }
    if ($statusId > 0) {
        if (!function_exists('getFollowUpStatusRows')) {
            require_once __DIR__ . '/inquiry_helper.php';
        }
        if (!isset(getFollowUpStatusRows()[$statusId])) {
            apiJson(false, 'Invalid status_id.', null, 422);
        }
    }

    // Parse response_date_time → DATETIME
    $respAtSql = 'NOW()';
    if ($responseDateTime !== '') {
        if (preg_match('/^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2}(?::\d{2})?)/', $responseDateTime, $m)) {
            $t = strlen($m[2]) === 5 ? $m[2] . ':00' : $m[2];
            $respAtSql = "'" . $conn->real_escape_string($m[1] . ' ' . $t) . "'";
        } elseif (preg_match('/^(\d{4}-\d{2}-\d{2})$/', $responseDateTime, $m)) {
            $respAtSql = "'" . $conn->real_escape_string($m[1] . ' ' . date('H:i:s')) . "'";
        }
    }

    $fuCols = dbTableColumns($conn, 'inquiry_follow_ups');
    $hasPlatform = in_array('platform', $fuCols, true);
    $userId = (int) ($auth['id'] ?? 0);

    $sets = [
        "response = '" . $conn->real_escape_string($responseDetails) . "'",
        "follow_up_action = '" . $conn->real_escape_string($followupAction) . "'",
        'response_at = ' . $respAtSql,
        'response_by = ' . $userId,
        'updated_by = ' . $userId,
    ];
    if ($statusId > 0) {
        $sets[] = 'follow_up_status_id = ' . $statusId;
    }
    if ($hasPlatform) {
        $sets[] = "platform = '" . $conn->real_escape_string($platform) . "'";
    }

    $ok = $conn->query('UPDATE inquiry_follow_ups SET ' . implode(', ', $sets) . ' WHERE id = ' . $followUpId);
    if (!$ok) {
        apiJson(false, 'Update failed.', null, 400);
    }

    $inqId = (int) ($row['inquiry_id'] ?? 0);
    if ($inqId > 0 && $statusId > 0) {
        $conn->query(
            'UPDATE inquiries SET follow_up_status_id = ' . $statusId
            . ', updated_by = ' . $userId
            . ' WHERE id = ' . $inqId
        );
    }

    $fresh = $conn->query(
        "SELECT f.*,
                COALESCE(NULLIF(f.follow_up_through, ''), ft.name, '') AS through_name
         FROM inquiry_follow_ups f
         LEFT JOIN master_follow_up_through ft ON ft.id = f.follow_up_through_id
         WHERE f.id = " . (int) $followUpId . ' LIMIT 1'
    );
    $outRow = ($fresh && ($fr = $fresh->fetch_assoc())) ? $fr : $row;
    if (!isset($outRow['platform']) || trim((string) $outRow['platform']) === '') {
        $outRow['platform'] = $platform;
    }
    if (empty($outRow['response'])) {
        $outRow['response'] = $responseDetails;
    }
    if (empty($outRow['follow_up_action'])) {
        $outRow['follow_up_action'] = $followupAction;
    }
    if (empty($outRow['response_at']) && $responseDateTime !== '') {
        $outRow['response_at'] = $responseDateTime;
    }

    apiJson(true, 'Update Follow successfully.', apiMobileFollowUpResponsePayload($outRow, $auth, $platform));
}

function apiMobileFollowUpUpdateStatus(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'follow_ups', 'update', 'inquiry', 'edit');
    $id = (int) ($input['edit_id'] ?? ($input['id'] ?? 0));
    $statusId = (int) ($input['status_id'] ?? ($input['follow_up_status_id'] ?? 0));
    if ($id <= 0 || $statusId <= 0) {
        apiJson(false, 'edit_id and status_id are required.', null, 422);
    }
    $conn = getDBConnection();
    $ok = $conn->query(
        'UPDATE inquiry_follow_ups SET follow_up_status_id = ' . $statusId
        . ', updated_by = ' . (int) ($auth['id'] ?? 0)
        . ' WHERE id = ' . $id . " AND status = 'active'"
    );
    if (!$ok || (int) $conn->affected_rows <= 0) {
        apiJson(false, 'Follow-up not found.', null, 404);
    }
    $res = $conn->query('SELECT inquiry_id FROM inquiry_follow_ups WHERE id = ' . $id . ' LIMIT 1');
    if ($res && ($row = $res->fetch_assoc())) {
        $conn->query(
            'UPDATE inquiries SET follow_up_status_id = ' . $statusId
            . ' WHERE id = ' . (int) $row['inquiry_id']
        );
    }
    apiJson(true, 'Follow-up status updated successfully.', ['id' => $id]);
}
/* ===== Visit ===== */

function apiMobileVisitPayload(array $row)
{
    return [
        'id' => (int) ($row['id'] ?? 0),
        'visit_no' => (string) ($row['visit_no'] ?? ''),
        'visit_date' => (string) ($row['visit_date'] ?? ''),
        'customer_id' => (int) ($row['customer_id'] ?? 0),
        'customer_name' => (string) ($row['customer_name'] ?? ''),
        'purpose' => (string) ($row['purpose'] ?? ''),
        'notes' => (string) ($row['notes'] ?? ''),
        'visited_by' => (int) ($row['visited_by'] ?? 0),
        'visit_status' => (string) ($row['visit_status'] ?? ''),
        'started_at' => (string) ($row['started_at'] ?? ''),
        'ended_at' => (string) ($row['ended_at'] ?? ''),
        'start_latitude' => (string) ($row['start_latitude'] ?? ''),
        'start_longitude' => (string) ($row['start_longitude'] ?? ''),
        'start_address' => (string) ($row['start_address'] ?? ''),
        'end_latitude' => (string) ($row['end_latitude'] ?? ''),
        'end_longitude' => (string) ($row['end_longitude'] ?? ''),
        'end_address' => (string) ($row['end_address'] ?? ''),
    ];
}

function apiMobileVisitList(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireWebAccess('visits', 'view');
    require_once __DIR__ . '/visit_helper.php';
    ensureVisitTables();
    list($page, $limit, $offset) = apiMobilePageLimit($input);
    $cpRaw = $input['check_permission'] ?? ($_REQUEST['check_permission'] ?? null);
    $hasCheckPerm = ($cpRaw === true || $cpRaw === 1 || $cpRaw === '1' || strtolower(trim((string) $cpRaw)) === 'true');
    if (!$hasCheckPerm) {
        apiJson(true, 'Visit list by company.', [
            'total' => '0',
            'perPage' => (string) $limit,
            'currentPage' => (string) $page,
            'totalPage' => '0',
            'items' => [],
        ]);
    }
    $conn = getDBConnection();
    $from = trim((string) ($input['from_date'] ?? ''));
    $to = trim((string) ($input['to_date'] ?? ''));
    $search = trim((string) ($input['search'] ?? ''));
    $modelRaw = strtolower(trim((string) ($input['model'] ?? '')));
    $model = in_array($modelRaw, ['customer', 'customers'], true) ? 'customers'
        : (in_array($modelRaw, ['inquiry', 'inquiries'], true) ? 'inquiries' : '');
    $where = ["v.status = 'active'"];
    if (!isAdmin() && !canAccess('visits', 'all_data')) {
        if (!function_exists('teamScopeSql')) {
            require_once __DIR__ . '/permission_helper.php';
        }
        $where[] = teamScopeSql('v.visited_by');
    }
    if ($model !== '') {
        $where[] = "v.model = '{$model}'";
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
        $where[] = "v.visit_date >= '" . $conn->real_escape_string($from) . "'";
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
        $where[] = "v.visit_date <= '" . $conn->real_escape_string($to) . "'";
    }
    if ($search !== '') {
        $like = apiMobileEscLike($conn, $search);
        $where[] = "(v.visit_no LIKE '{$like}' OR v.customer_name LIKE '{$like}' OR v.meet_person_name LIKE '{$like}')";
    }
    $whereSql = implode(' AND ', $where);
    $total = 0;
    $tres = $conn->query("SELECT COUNT(*) AS c FROM visits v WHERE {$whereSql}");
    if ($tres && ($t = $tres->fetch_assoc())) {
        $total = (int) $t['c'];
    }
    $rows = [];
    $ids = ['inquiries' => [], 'customers' => []];
    $res = $conn->query("SELECT * FROM visits v WHERE {$whereSql} ORDER BY v.id DESC LIMIT {$limit} OFFSET {$offset}");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
            $m = (string) ($row['model'] ?? '');
            if (isset($ids[$m]) && (int) ($row['model_id'] ?? 0) > 0) {
                $ids[$m][] = (int) $row['model_id'];
            }
        }
    }
    $records = ['inquiries' => [], 'customers' => []];
    foreach ($ids as $table => $list) {
        if ($list === []) {
            continue;
        }
        $r = $conn->query("SELECT * FROM {$table} WHERE id IN (" . implode(',', array_unique($list)) . ')');
        while ($r && ($rec = $r->fetch_assoc())) {
            $records[$table][(int) $rec['id']] = $rec;
        }
    }
    $items = [];
    foreach ($rows as $row) {
        $m = (string) ($row['model'] ?? '');
        $rec = $records[$m][(int) ($row['model_id'] ?? 0)] ?? null;
        $items[] = apiMobileVisitListItem($row, $m, $rec);
    }
    apiJson(true, 'Visit list by company.', [
        'total' => (string) $total,
        'perPage' => (string) $limit,
        'currentPage' => (string) $page,
        'totalPage' => (string) ($limit > 0 ? (int) ceil($total / $limit) : 0),
        'items' => $items,
    ], 200, ['_nested_int_id_keys' => [
        'model_data'   => ['id'],
        'extra_detail' => ['followup_id'],
    ]]);
}

function apiMobileVisitModelData($model, $rec)
{
    if (!is_array($rec)) {
        return null;
    }
    $intOrNull = static function ($v) {
        return (int) $v > 0 ? (string) (int) $v : null;
    };
    $strOrNull = static function ($v) {
        $v = trim((string) $v);
        return $v !== '' ? $v : null;
    };
    $common = [
        'country_id' => $intOrNull($rec['country_id'] ?? 0),
        'state_id'   => $intOrNull($rec['state_id'] ?? 0),
        'city_id'    => $intOrNull($rec['city_id'] ?? 0),
        'area_id'    => $intOrNull($rec['area_id'] ?? 0),
        'pincode'    => $strOrNull($rec['pincode'] ?? ''),
    ];
    $audit = [
        'status'     => ucfirst((string) ($rec['status'] ?? '')),
        'created_by' => $intOrNull($rec['created_by'] ?? 0),
        'updated_by' => $intOrNull($rec['updated_by'] ?? 0),
        'deleted_by' => $intOrNull($rec['deleted_by'] ?? 0),
        'created_at' => $strOrNull($rec['created_at'] ?? ''),
        'updated_at' => $strOrNull($rec['updated_at'] ?? ''),
        'deleted_at' => $strOrNull($rec['deleted_at'] ?? ''),
    ];
    if ($model === 'customers') {
        return ['id' => (int) $rec['id']] + [
            'client_code'      => (string) ($rec['customer_code'] ?? ''),
            'customer_name'    => (string) ($rec['customer_name'] ?? ''),
            'contact_person'   => $strOrNull($rec['contact_person'] ?? ''),
            'mobile_no'        => $strOrNull($rec['phone'] ?? ''),
            'whatsapp_no'      => $strOrNull($rec['whatsapp'] ?? ''),
            'email'            => $strOrNull($rec['email'] ?? ''),
            'gstin'            => $strOrNull($rec['gstin'] ?? ''),
            'address'          => $strOrNull($rec['address'] ?? ''),
            'billing_address'  => $strOrNull($rec['billing_address'] ?? ''),
            'shipping_address' => $strOrNull($rec['shipping_address'] ?? ''),
            'inquiry_id'       => $intOrNull($rec['inquiry_id'] ?? 0),
        ] + $common + $audit;
    }
    $att = trim(str_replace('\\', '/', (string) ($rec['attachment'] ?? '')));
    return ['id' => (int) $rec['id']] + [
        'inquiry_no'           => (string) ($rec['inquiry_no'] ?? ''),
        'customer_name'        => (string) ($rec['customer_name'] ?? ''),
        'contact_person_name'  => $strOrNull($rec['contact_person_name'] ?? ''),
        'mobile_no'            => $strOrNull($rec['phone'] ?? ''),
        'whatsapp_no'          => $strOrNull($rec['whatsapp'] ?? ''),
        'email'                => $strOrNull($rec['email'] ?? ''),
        'website'              => $strOrNull($rec['website'] ?? ''),
        'inquiry_status_id'    => $intOrNull($rec['inquiry_status_id'] ?? 0),
        'followup_status_id'   => $intOrNull($rec['follow_up_status_id'] ?? 0),
        'source_of_inquiry_id' => $intOrNull($rec['inquiry_source_id'] ?? 0),
        'requirement_details'  => $strOrNull($rec['requirement_details'] ?? ''),
        'address'              => $strOrNull($rec['address'] ?? ''),
        'inquiry_date'         => $strOrNull($rec['inquiry_date'] ?? ''),
    ] + $common + [
        'inquiry_created_by'   => $intOrNull($rec['created_by'] ?? 0),
        'inquiry_assigned_to'  => $intOrNull($rec['assign_to'] ?? 0),
        'attachment'           => $att !== '' ? ('/' . ltrim($att, '/')) : null,
        'followup_date'        => $strOrNull($rec['follow_up_date'] ?? ''),
        'followup_details'     => $strOrNull($rec['follow_up_details'] ?? ''),
        'platform'             => $strOrNull($rec['platform'] ?? ''),
        'customer_id'          => $intOrNull($rec['customer_id'] ?? 0),
        'platform_unique_id'   => $strOrNull($rec['integration_uid'] ?? ''),
        'created_type'         => 'Team',
    ] + $audit;
}

function apiMobileVisitListItem(array $row, $model, $rec)
{
    $str = static function ($key) use ($row) {
        return (string) ($row[$key] ?? '');
    };
    $img = static function ($p) {
        $p = trim(str_replace('\\', '/', (string) $p));
        return $p !== '' ? ('/' . ltrim($p, '/')) : '';
    };
    $inquiryName = '';
    $inquiryNo = '';
    $customerName = '';
    $clientCode = '';
    if ($model === 'inquiries' && is_array($rec)) {
        $inquiryName = implode(' ~ ', array_filter([
            trim((string) ($rec['customer_name'] ?? '')),
            trim((string) ($rec['contact_person_name'] ?? '')),
        ], 'strlen'));
        $inquiryNo = (string) ($rec['inquiry_no'] ?? '');
    } elseif ($model === 'customers') {
        $customerName = is_array($rec) ? (string) ($rec['customer_name'] ?? '') : $str('customer_name');
        $clientCode = is_array($rec) ? (string) ($rec['customer_code'] ?? '') : '';
    }
    $extra = json_decode($str('extra_detail'), true);
    return [
        'id'                    => $str('id'),
        'model'                 => $model,
        'model_id'              => (string) (int) ($row['model_id'] ?? 0),
        'inquiry_name'          => $inquiryName,
        'inquiry_no'            => $inquiryNo,
        'customer_name'         => $customerName,
        'client_code'           => $clientCode,
        'model_data'            => apiMobileVisitModelData($model, $rec),
        'meet_person_name'      => $str('meet_person_name'),
        'visit_start_date'      => $str('started_at'),
        'visit_start_remark'    => $str('start_remark'),
        'visit_start_latitude'  => $str('start_latitude'),
        'visit_start_longitude' => $str('start_longitude'),
        'visit_start_address'   => $str('start_address'),
        'start_image'           => $img($row['start_image'] ?? ''),
        'start_image_url'       => apiMobileVisitImageUrl($row['start_image'] ?? ''),
        'extra_detail'          => is_array($extra) ? $extra : (object) [],
        'visit_stop_date'       => $str('ended_at'),
        'visit_stop_remark'     => $str('end_remark'),
        'visit_stop_latitude'   => $str('end_latitude'),
        'visit_stop_longitude'  => $str('end_longitude'),
        'visit_stop_address'    => $str('end_address'),
        'stop_image'            => $img($row['stop_image'] ?? ''),
        'stop_image_url'        => apiMobileVisitImageUrl($row['stop_image'] ?? ''),
        'total_time_duration'   => apiMobileVisitStoredDuration($row),
        'platform'              => $str('platform'),
        'created_at'            => $str('created_at'),
        'updated_at'            => $str('updated_at'),
    ];
}

function apiMobileIsYes($value)
{
    if (is_bool($value)) {
        return $value;
    }
    return in_array(strtolower(trim((string) $value)), ['1', 'yes', 'true', 'y', 'on'], true);
}

function apiMobileIsoDateTime($value)
{
    $ts = strtotime((string) $value);
    if ($ts === false) {
        $ts = time();
    }
    return gmdate('Y-m-d\TH:i:s.000000\Z', $ts);
}

/**
 * Store visit start/stop image from $_FILES as uploads/visit/{Y-m}/{Ymd-His}-visit-{kind}-{uid}.webp.
 *
 * @return array{ok:bool,path:string,error:string}
 */
function apiMobileStoreVisitImage($kind, $userId, array $fileKeys)
{
    $file = null;
    foreach ($fileKeys as $fk) {
        if (!empty($_FILES[$fk]) && is_array($_FILES[$fk])) {
            $file = $_FILES[$fk];
            break;
        }
    }
    if ($file === null || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => '', 'error' => ''];
    }
    if ((int) ($file['error'] ?? 0) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => '', 'error' => 'Image upload failed.'];
    }
    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    if ($ext === '' || !in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
        return ['ok' => false, 'path' => '', 'error' => 'Image type not allowed. Use: jpg, jpeg, png, webp.'];
    }
    $month = date('Y-m');
    $dir = crmModuleUploadDir('visit') . $month . DIRECTORY_SEPARATOR;
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $baseName = date('Ymd-His') . '-visit-' . $kind . '-' . (int) $userId;
    $savedExt = crmSaveUploadedFileAsWebp((string) ($file['tmp_name'] ?? ''), $dir . $baseName, $ext);
    if ($savedExt === false) {
        return ['ok' => false, 'path' => '', 'error' => 'Could not save uploaded image.'];
    }
    return ['ok' => true, 'path' => crmModuleUploadRel('visit', $month . '/' . $baseName . $savedExt), 'error' => ''];
}

function apiMobileVisitImageUrl($path)
{
    $path = trim(str_replace('\\', '/', (string) $path));
    if ($path === '') {
        return 'https://placehold.co/125x125?text=Visit';
    }
    return function_exists('app_full_url') ? app_full_url($path) : ('/' . ltrim($path, '/'));
}

function apiMobileVisitStart(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireWebAccess('visits', 'add');
    require_once __DIR__ . '/visit_helper.php';
    ensureVisitTables();
    $uid = (int) ($auth['id'] ?? 0);
    $conn = getDBConnection();

    $platform = strtolower(trim((string) ($input['platform'] ?? '')));
    if (!in_array($platform, ['android', 'ios', 'web'], true)) {
        $platform = 'android';
    }
    $model = strtolower(trim((string) ($input['model'] ?? '')));
    $model = in_array($model, ['customer', 'customers'], true) ? 'customers' : 'inquiries';
    $modelId = (int) ($input['model_id'] ?? 0);
    $meetPerson = trim((string) ($input['meet_person_name'] ?? ''));
    $remark = trim((string) ($input['visit_start_remark'] ?? ''));
    $lat = trim((string) ($input['visit_start_latitude'] ?? ($input['latitude'] ?? '')));
    $lng = trim((string) ($input['visit_start_longitude'] ?? ($input['longitude'] ?? '')));
    $address = trim((string) ($input['visit_start_address'] ?? ($input['address'] ?? '')));
    $addFollowUp = apiMobileIsYes($input['add_as_followup'] ?? '');
    $updateAddress = apiMobileIsYes($input['update_customer_address'] ?? '');

    if ($modelId <= 0) {
        apiJson(false, 'model_id is required.', null, 422);
    }
    if ($lat === '' || $lng === '') {
        apiJson(false, 'visit_start_latitude and visit_start_longitude are required.', null, 422);
    }
    if (!is_numeric($lat) || !is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
        apiJson(false, 'visit_start_latitude and visit_start_longitude must be valid coordinates.', null, 422);
    }
    $startDate = apiMobileParseDateTime($input['visit_start_date'] ?? '');

    $customerId = 0;
    $customerName = '';
    if ($model === 'customers') {
        $res = $conn->query("SELECT id, customer_name FROM customers WHERE id = {$modelId} AND status = 'active' LIMIT 1");
        $rec = ($res && ($r = $res->fetch_assoc())) ? $r : null;
        if (!$rec) {
            apiJson(false, 'Customer not found.', null, 404);
        }
        $customerId = (int) $rec['id'];
        $customerName = (string) ($rec['customer_name'] ?? '');
    } else {
        $res = $conn->query(
            "SELECT id, customer_id, customer_name, company_name FROM inquiries WHERE id = {$modelId} AND status = 'active' LIMIT 1"
        );
        $rec = ($res && ($r = $res->fetch_assoc())) ? $r : null;
        if (!$rec) {
            apiJson(false, 'Inquiry not found.', null, 404);
        }
        $customerId = (int) ($rec['customer_id'] ?? 0);
        $customerName = trim((string) ($rec['customer_name'] ?? ''));
        if ($customerName === '') {
            $customerName = (string) ($rec['company_name'] ?? '');
        }
    }

    $up = apiMobileStoreVisitImage('start', $uid, ['start_image', 'visit_start_image', 'image']);
    if (empty($up['ok'])) {
        apiJson(false, (string) ($up['error'] ?? 'Image upload failed.'), null, 422);
    }
    $imagePath = (string) ($up['path'] ?? '');

    $extra = ['add_as_followup' => $addFollowUp ? 'yes' : 'no'];
    if ($addFollowUp) {
        require_once __DIR__ . '/followup_helper.php';
        list($throughId, $throughName) = apiMobileFollowUpResolveThrough($conn, 'Visit');
        $followUpId = addFollowUp([
            'followup_type'        => $model === 'customers' ? 'customer' : 'inquiry',
            'inquiry_id'           => $model === 'inquiries' ? $modelId : 0,
            'customer_id'          => $model === 'customers' ? $modelId : $customerId,
            'follow_up_date'       => substr($startDate, 0, 10),
            'follow_up_time'       => substr($startDate, 11, 8),
            'follow_up_through_id' => $throughId,
            'follow_up_through'    => $throughName !== '' ? $throughName : 'Visit',
            'follow_up_details'    => $remark,
            'notes'                => $remark,
            'platform'             => $platform,
            'created_by'           => $uid,
        ]);
        if ($followUpId > 0) {
            $extra['followup_id'] = $followUpId;
        }
    }
    if ($updateAddress && $address !== '') {
        $addrEsc = $conn->real_escape_string($address);
        $table = $model === 'customers' ? 'customers' : 'inquiries';
        $conn->query("UPDATE {$table} SET address = '{$addrEsc}', updated_by = {$uid} WHERE id = {$modelId}");
        $extra['update_customer_address'] = 'yes';
    }
    $extraJson = json_encode($extra);

    $esc = static function ($v) use ($conn) {
        $v = trim((string) $v);
        return $v === '' ? 'NULL' : ("'" . $conn->real_escape_string($v) . "'");
    };
    $visitNo = generateVisitNo($conn);
    $ok = $conn->query(
        "INSERT INTO visits
         (visit_no, visit_date, customer_id, customer_name, purpose, notes, visited_by,
          platform, model, model_id, meet_person_name, visit_status, started_at,
          start_latitude, start_longitude, start_address, start_remark, start_image, extra_detail,
          status, created_by, updated_by)
         VALUES (
            " . $esc($visitNo) . ", '" . substr($startDate, 0, 10) . "', {$customerId}, '"
            . $conn->real_escape_string($customerName) . "', NULL, " . $esc($remark) . ", {$uid},
            " . $esc($platform) . ", " . $esc($model) . ", {$modelId}, " . $esc($meetPerson) . ",
            'ongoing', '{$startDate}',
            " . $esc($lat) . ", " . $esc($lng) . ", " . $esc($address) . ", " . $esc($remark) . ", "
            . $esc($imagePath) . ", " . $esc($extraJson) . ",
            'active', {$uid}, {$uid}
         )"
    );
    if (!$ok) {
        apiJson(false, 'Failed to start visit.' . ($conn->error !== '' ? ' ' . $conn->error : ''), null, 500);
    }
    $id = (int) $conn->insert_id;

    apiMobileLogUserTracking($uid, 12, $lat, $lng, $address, $startDate);

    apiJson(true, 'Add Visit successfully.', apiMobileVisitResponsePayload(getVisitRow($id) ?: ['id' => $id], false));
}

/**
 * Device datetime → Y-m-d H:i:s. Accepts "Y-m-d H:i:s", "Y-m-d H-i-s" and a trailing comma; falls back to now.
 */
function apiMobileParseDateTime($raw)
{
    $raw = rtrim(trim((string) $raw), ',');
    if (preg_match('/^(\d{4}-\d{2}-\d{2})[ T](\d{2})[:\-](\d{2})(?:[:\-](\d{2}))?/', $raw, $m)) {
        $raw = $m[1] . ' ' . $m[2] . ':' . $m[3] . ':' . ($m[4] ?? '00');
    }
    $ts = $raw !== '' ? strtotime($raw) : false;
    return date('Y-m-d H:i:s', $ts !== false ? $ts : time());
}

function apiMobileVisitDuration($start, $end)
{
    $s = strtotime((string) $start);
    $e = strtotime((string) $end);
    if ($s === false || $e === false || trim((string) $end) === '' || $e < $s) {
        return '-';
    }
    $sec = $e - $s;
    return sprintf('%02d:%02d:%02d', intdiv($sec, 3600), intdiv($sec % 3600, 60), $sec % 60);
}

function apiMobileVisitStoredDuration(array $row)
{
    $stored = trim((string) ($row['visit_duration'] ?? ''));
    return $stored !== '' ? $stored : apiMobileVisitDuration($row['started_at'] ?? '', $row['ended_at'] ?? '');
}

function apiMobileVisitResponsePayload(array $row, $withStop = true)
{
    static $companyId = null;
    if ($companyId === null) {
        $companyId = 1;
        $co = getDBConnection()->query('SELECT id FROM company_settings ORDER BY id ASC LIMIT 1');
        if ($co && ($cr = $co->fetch_assoc())) {
            $companyId = (int) ($cr['id'] ?? 1);
        }
    }
    $str = static function ($key) use ($row) {
        return (string) ($row[$key] ?? '');
    };
    $imgPath = static function ($p) {
        $p = trim(str_replace('\\', '/', (string) $p));
        return $p !== '' ? ('/' . ltrim($p, '/')) : null;
    };
    $uid = (int) ($row['visited_by'] ?? 0);
    $out = [
        'platform'              => $str('platform'),
        'model'                 => $str('model'),
        'model_id'              => (string) (int) ($row['model_id'] ?? 0),
        'meet_person_name'      => $str('meet_person_name'),
        'visit_start_date'      => $str('started_at'),
        'visit_start_remark'    => $str('start_remark'),
        'visit_start_latitude'  => $str('start_latitude'),
        'visit_start_longitude' => $str('start_longitude'),
        'visit_start_address'   => $str('start_address'),
    ];
    if ($withStop) {
        $out += [
            'visit_stop_date'      => $str('ended_at'),
            'visit_stop_remark'    => $str('end_remark'),
            'visit_stop_latitude'  => $str('end_latitude'),
            'visit_stop_longitude' => $str('end_longitude'),
            'visit_stop_address'   => $str('end_address'),
        ];
    }
    $out += [
        'company_id'          => $companyId,
        'start_image'         => $imgPath($row['start_image'] ?? ''),
    ];
    if ($withStop) {
        $out['stop_image'] = $imgPath($row['stop_image'] ?? '');
    }
    $out += [
        'team_person_id'      => $uid,
        'created_by'          => (int) ($row['created_by'] ?? $uid),
        'extra_detail'        => $str('extra_detail'),
        'updated_at'          => apiMobileIsoDateTime($row['updated_at'] ?? ($row['created_at'] ?? '')),
        'created_at'          => apiMobileIsoDateTime($row['created_at'] ?? ''),
        'id'                  => (int) ($row['id'] ?? 0),
        'start_image_url'     => apiMobileVisitImageUrl($row['start_image'] ?? ''),
        'stop_image_url'      => apiMobileVisitImageUrl($row['stop_image'] ?? ''),
        'total_time_duration' => apiMobileVisitStoredDuration($row),
    ];
    return $out;
}

function apiMobileVisitEnd(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireWebAccess('visits', 'edit');
    require_once __DIR__ . '/visit_helper.php';
    ensureVisitTables();
    $id = (int) ($input['visit_id'] ?? ($input['id'] ?? 0));
    if ($id <= 0) {
        apiJson(false, 'visit_id is required.', null, 422);
    }
    $row = getVisitRow($id);
    if (!$row || !dbIsStatusActive($row['status'] ?? 0)) {
        apiJson(false, 'Visit not found.', null, 404);
    }
    if ((string) ($row['visit_status'] ?? '') === 'completed') {
        apiJson(false, 'Visit already ended.', null, 409);
    }
    $uid = (int) ($auth['id'] ?? 0);
    $lat = trim((string) ($input['visit_stop_latitude'] ?? ($input['latitude'] ?? '')));
    $lng = trim((string) ($input['visit_stop_longitude'] ?? ($input['longitude'] ?? '')));
    $address = trim((string) ($input['visit_stop_address'] ?? ($input['address'] ?? '')));
    $remark = trim((string) ($input['visit_stop_remark'] ?? ($input['remarks'] ?? '')));
    if ($lat === '' || $lng === '') {
        apiJson(false, 'visit_stop_latitude and visit_stop_longitude are required.', null, 422);
    }
    if (!is_numeric($lat) || !is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
        apiJson(false, 'visit_stop_latitude and visit_stop_longitude must be valid coordinates.', null, 422);
    }
    $stopDate = apiMobileParseDateTime($input['visit_stop_date'] ?? '');

    $up = apiMobileStoreVisitImage('stop', $uid, ['stop_image', 'visit_stop_image', 'image']);
    if (empty($up['ok'])) {
        apiJson(false, (string) ($up['error'] ?? 'Image upload failed.'), null, 422);
    }
    $imagePath = (string) ($up['path'] ?? '');

    $conn = getDBConnection();
    $esc = static function ($v) use ($conn) {
        $v = trim((string) $v);
        return $v === '' ? 'NULL' : ("'" . $conn->real_escape_string($v) . "'");
    };
    $sets = [
        "visit_status = 'completed'",
        "ended_at = '{$stopDate}'",
        'visit_duration = ' . $esc(str_replace('-', '', apiMobileVisitDuration($row['started_at'] ?? '', $stopDate))),
        'end_latitude = ' . $esc($lat),
        'end_longitude = ' . $esc($lng),
        'end_address = ' . $esc($address),
        'end_remark = ' . $esc($remark),
        'updated_by = ' . $uid,
    ];
    if ($imagePath !== '') {
        $sets[] = 'stop_image = ' . $esc($imagePath);
    }
    $ok = $conn->query('UPDATE visits SET ' . implode(', ', $sets) . ' WHERE id = ' . $id);
    if (!$ok) {
        apiJson(false, 'Failed to end visit.' . ($conn->error !== '' ? ' ' . $conn->error : ''), null, 500);
    }

    apiMobileLogUserTracking($uid, 13, $lat, $lng, $address, $stopDate);
    apiJson(true, 'Visit ended successfully.', apiMobileVisitResponsePayload(getVisitRow($id) ?: ['id' => $id]));
}

function apiMobileVisitDelete(array $input)
{
    apiMobileAuth(true);
    apiMobileRequireWebAccess('visits', 'delete');
    require_once __DIR__ . '/visit_helper.php';
    $id = (int) ($input['delete_id'] ?? ($input['id'] ?? 0));
    if ($id <= 0) {
        apiJson(false, 'delete_id is required.', null, 422);
    }
    if (!softDeleteVisit($id)) {
        apiJson(false, 'Visit not found or already deleted.', null, 404);
    }
    apiJson(true, 'Visit deleted successfully.');
}

/* ===== Product masters CRUD ===== */

function apiMobileProductCategoryRowPayload(array $row)
{
    $nullableInt = static function ($v) {
        $v = (int) ($v ?? 0);
        return $v > 0 ? $v : null;
    };
    $deletedAt = trim((string) ($row['deleted_at'] ?? ''));
    $payload = ['id' => (int) ($row['id'] ?? 0)];
    if (array_key_exists('product_category_id', $row)) {
        $payload['product_category_id'] = (string) (int) ($row['product_category_id'] ?? 0);
    }
    return $payload + [
        'name'       => (string) ($row['name'] ?? ''),
        'status'     => apiRecordStatusLabel($row['status'] ?? ''),
        'platform'   => (string) ($row['platform'] ?? 'web'),
        'created_by' => (string) (int) ($row['created_by'] ?? 0),
        'updated_by' => (int) ($row['updated_by'] ?? 0),
        'created_at' => apiMobileIsoDateTime($row['created_at'] ?? ''),
        'updated_at' => apiMobileIsoDateTime($row['updated_at'] ?? ''),
        'deleted_by' => $nullableInt($row['deleted_by'] ?? 0),
        'deleted_at' => ($deletedAt === '' || strpos($deletedAt, '0000-00-00') === 0)
            ? null
            : apiMobileIsoDateTime($deletedAt),
    ];
}

function apiMobileProductCategoryAddEdit(array $input)
{
    $auth = apiMobileAuth(true);
    $id = (int) ($input['edit_id'] ?? ($input['id'] ?? 0));
    apiMobileRequireAppOrWeb($auth, 'product_category', $id > 0 ? 'update' : 'add', 'masters', 'edit');
    require_once __DIR__ . '/master_helper.php';
    ensureMasterTables();
    $conn = getDBConnection();

    if ($id > 0) {
        $res = $conn->query('SELECT id FROM master_product_categories WHERE id = ' . $id . " AND status = 'active' LIMIT 1");
        if (!$res || !$res->fetch_assoc()) {
            apiJson(false, 'Product category not found.', null, 404);
        }
    }

    $name = trim((string) ($input['name'] ?? ''));
    if ($name === '') {
        apiJson(false, 'name is required.', null, 422);
    }
    require_once __DIR__ . '/masters_config.php';
    if (masterNameExists(getMasterConfig('product_categories'), $name, $id)) {
        apiJson(false, 'Product category name already exists.', null, 422);
    }

    $isEdit = $id > 0;
    $id = apiMobileMasterSaveByKey('product_categories', ['id' => $id, 'name' => $name]);

    $sets = [];
    if (array_key_exists('platform', $input)) {
        $sets[] = "platform = '" . $conn->real_escape_string(normalizeApiPlatform($input['platform'])) . "'";
    }
    if (array_key_exists('status', $input)) {
        $sets[] = "status = '" . $conn->real_escape_string(dbNormalizeRecordStatus($input['status'])) . "'";
    }
    if ($sets) {
        $conn->query('UPDATE master_product_categories SET ' . implode(', ', $sets) . ' WHERE id = ' . $id);
    }

    $res = $conn->query('SELECT * FROM master_product_categories WHERE id = ' . $id . ' LIMIT 1');
    $row = $res ? $res->fetch_assoc() : null;
    apiJson(
        true,
        $isEdit ? 'Update Product Category successfully.' : 'Add Product Category successfully.',
        apiMobileProductCategoryRowPayload($row ?: ['id' => $id])
    );
}

function apiMobileProductCategoryDelete(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'product_category', 'delete', 'masters', 'delete');
    apiMobileMasterDeleteTable('product_categories', $input);
    apiJson(true, 'Product category deleted successfully.');
}

function apiMobileProductSubCategoryAddEdit(array $input)
{
    $auth = apiMobileAuth(true);
    $id = (int) ($input['edit_id'] ?? ($input['id'] ?? 0));
    apiMobileRequireAppOrWeb($auth, 'product_subcategory', $id > 0 ? 'update' : 'add', 'masters', 'edit');
    require_once __DIR__ . '/master_helper.php';
    ensureMasterTables();
    $conn = getDBConnection();

    if ($id > 0) {
        $res = $conn->query('SELECT id FROM master_product_subcategories WHERE id = ' . $id . " AND status = 'active' LIMIT 1");
        if (!$res || !$res->fetch_assoc()) {
            apiJson(false, 'Product sub category not found.', null, 404);
        }
    }

    $categoryId = (int) ($input['product_category_id'] ?? 0);
    if ($categoryId <= 0) {
        apiJson(false, 'product_category_id is required.', null, 422);
    }
    $res = $conn->query('SELECT id FROM master_product_categories WHERE id = ' . $categoryId . " AND status = 'active' LIMIT 1");
    if (!$res || !$res->fetch_assoc()) {
        apiJson(false, 'Product category not found.', null, 404);
    }

    $name = trim((string) ($input['name'] ?? ''));
    if ($name === '') {
        apiJson(false, 'name is required.', null, 422);
    }
    require_once __DIR__ . '/masters_config.php';
    $data = ['product_category_id' => $categoryId, 'name' => $name];
    if (masterNameExists(getMasterConfig('product_subcategories'), $name, $id, $data)) {
        apiJson(false, 'Product sub category name already exists in this category.', null, 422);
    }

    $isEdit = $id > 0;
    $id = apiMobileMasterSaveByKey('product_subcategories', ['id' => $id] + $data);

    $sets = [];
    if (array_key_exists('platform', $input)) {
        $sets[] = "platform = '" . $conn->real_escape_string(normalizeApiPlatform($input['platform'])) . "'";
    }
    if (array_key_exists('status', $input)) {
        $sets[] = "status = '" . $conn->real_escape_string(dbNormalizeRecordStatus($input['status'])) . "'";
    }
    if ($sets) {
        $conn->query('UPDATE master_product_subcategories SET ' . implode(', ', $sets) . ' WHERE id = ' . $id);
    }

    $res = $conn->query('SELECT * FROM master_product_subcategories WHERE id = ' . $id . ' LIMIT 1');
    $row = $res ? $res->fetch_assoc() : null;
    apiJson(
        true,
        $isEdit ? 'Update Product Sub Category successfully.' : 'Add Product Sub Category successfully.',
        apiMobileProductCategoryRowPayload($row ?: ['id' => $id, 'product_category_id' => $categoryId])
    );
}

function apiMobileProductSubCategoryDelete(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'product_subcategory', 'delete', 'masters', 'delete');
    apiMobileMasterDeleteTable('product_subcategories', $input);
    apiJson(true, 'Product subcategory deleted successfully.');
}

function apiMobileProductVariantMasterList(array $input)
{
    apiMobileAuth(true);
    apiMobileRequireWebAccess('masters', 'view');
    require_once __DIR__ . '/master_helper.php';
    ensureMasterTables();
    $conn = getDBConnection();
    $table = resolveMasterTableName('product_variant_masters');
    $hasPlatform = in_array('platform', dbTableColumns($conn, $table), true);

    $search = trim((string) ($input['search'] ?? $input['q'] ?? ''));
    $status = function_exists('apiNormalizeRecordStatusFilter')
        ? apiNormalizeRecordStatusFilter($input['status'] ?? 'active')
        : 'active';
    $where = ['deleted_at IS NULL'];
    if ($status === 'active') {
        $where[] = "status = 'active'";
    } elseif ($status === 'inactive') {
        $where[] = "status = 'inactive'";
    }
    if ($search !== '') {
        $like = apiMobileEscLike($conn, $search);
        $where[] = "name LIKE '{$like}'";
    }
    $whereSql = implode(' AND ', $where);

    if (!isset($input['per_page']) && !isset($input['limit'])) {
        $input['per_page'] = 10;
    }
    list($page, $limit, $offset) = apiMobilePageLimit($input);
    $total = 0;
    $cRes = $conn->query("SELECT COUNT(*) AS cnt FROM `{$table}` WHERE {$whereSql}");
    if ($cRes && ($cRow = $cRes->fetch_assoc())) {
        $total = (int) $cRow['cnt'];
    }

    $items = [];
    $res = $conn->query(
        "SELECT * FROM `{$table}` WHERE {$whereSql} ORDER BY sort_order ASC, name ASC LIMIT {$offset}, {$limit}"
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $items[] = [
                'id'         => (string) ($row['id'] ?? ''),
                'name'       => (string) ($row['name'] ?? ''),
                'status'     => apiRecordStatusLabel($row['status'] ?? ''),
                'platform'   => $hasPlatform ? (string) ($row['platform'] ?? 'web') : 'web',
                'created_at' => (string) ($row['created_at'] ?? ''),
                'updated_at' => (string) ($row['updated_at'] ?? ''),
            ];
        }
    }

    apiJson(true, 'Product variant list by company.', [
        'total'       => (string) $total,
        'perPage'     => (string) $limit,
        'currentPage' => (string) $page,
        'totalPage'   => (string) ($limit > 0 ? (int) ceil($total / $limit) : 0),
        'items'       => $items,
    ]);
}

function apiMobileGetProductVariantList(array $input)
{
    apiMobileAuth(true);
    apiMobileRequireWebAccess('masters', 'view');
    $conn = getDBConnection();
    $items = [];
    if (!dbTableExists($conn, 'master_product_variants')) {
        apiJson(true, 'Product list.', $items);
    }

    $vCols = dbTableColumns($conn, 'master_product_variants');
    $hasMasterId = in_array('variant_id', $vCols, true);
    $hasWeight = in_array('weight', $vCols, true);
    $hasInc = in_array('including_gst', $vCols, true);
    $sel = 'v.id AS line_id, v.name AS variant_name, v.code AS variant_code, v.price AS variant_price';
    if ($hasMasterId) {
        $sel .= ', v.variant_id AS master_variant_id';
    }
    if ($hasWeight) {
        $sel .= ', v.weight AS product_weight';
    }
    if ($hasInc) {
        $sel .= ', v.including_gst';
    }

    $res = $conn->query(
        "SELECT {$sel},
                p.id AS product_id, p.name AS product_name, p.hsn AS hsn_code, p.code AS prod_code,
                c.name AS product_category, sc.name AS product_sub_category,
                pt.name AS product_tax_name, pt.rate AS tax_rate
         FROM master_product_variants v
         INNER JOIN master_products p ON p.id = v.product_id AND p.status = 'active'
         LEFT JOIN master_product_categories c ON c.id = p.product_category_id
         LEFT JOIN master_product_subcategories sc ON sc.id = p.product_subcategory_id
         LEFT JOIN master_product_tax pt ON pt.id = p.product_tax_id
         WHERE v.status = 'active'
         ORDER BY p.id DESC, v.id ASC"
    );
    $numStr = static function ($n) {
        $s = rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
        return $s === '' ? '0' : $s;
    };
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $lineId = (int) ($r['line_id'] ?? 0);
            if ($lineId <= 0) {
                continue;
            }
            $pId = (int) ($r['product_id'] ?? 0);
            $masterVariantId = (int) ($r['master_variant_id'] ?? 0);
            $pName = trim((string) ($r['product_name'] ?? ''));
            $vName = trim((string) ($r['variant_name'] ?? ''));
            $pCode = trim((string) (($r['variant_code'] ?? '') !== '' ? $r['variant_code'] : ($r['prod_code'] ?? '')));
            $price = (float) ($r['variant_price'] ?? 0);
            $fullProd = implode(' - ', array_filter([$pName, $vName, $pCode], static function ($x) {
                return $x !== '';
            }));

            $items[] = [
                'id'                       => (string) $lineId,
                'product_variant_id'       => $masterVariantId,
                'product_variant_price_id' => $lineId,
                'product_id'               => $pId,
                'product'                  => $fullProd !== '' ? $fullProd : $pName,
                'variant_name'             => $vName,
                'product_category'         => (string) ($r['product_category'] ?? ''),
                'product_sub_category'     => (string) ($r['product_sub_category'] ?? ''),
                'product_tax_name'         => (string) ($r['product_tax_name'] ?? ''),
                'product_tax_value'        => $numStr($r['tax_rate'] ?? 0),
                'hsn_code'                 => (string) ($r['hsn_code'] ?? ''),
                'price'                    => $price,
                'product_weight'           => $numStr($r['product_weight'] ?? 0),
                'product_code'             => $pCode,
                'including_gst'            => !empty($r['including_gst']) ? '1' : '0',
            ];
        }
    }
    apiJson(true, 'Product list.', $items);
}

function apiMobileProductVariantMasterAddEdit(array $input)
{
    $auth = apiMobileAuth(true);
    $id = (int) ($input['edit_id'] ?? ($input['id'] ?? 0));
    apiMobileRequireAppOrWeb($auth, 'product_variant', $id > 0 ? 'update' : 'add', 'masters', 'edit');
    require_once __DIR__ . '/master_helper.php';
    ensureMasterTables();
    $conn = getDBConnection();

    if ($id > 0) {
        $res = $conn->query('SELECT id FROM master_product_variant_masters WHERE id = ' . $id . " AND status = 'active' LIMIT 1");
        if (!$res || !$res->fetch_assoc()) {
            apiJson(false, 'Product variant not found.', null, 404);
        }
    }

    $name = trim((string) ($input['name'] ?? ''));
    if ($name === '') {
        apiJson(false, 'name is required.', null, 422);
    }
    require_once __DIR__ . '/masters_config.php';
    if (masterNameExists(getMasterConfig('product_variant_masters'), $name, $id)) {
        apiJson(false, 'Product variant name already exists.', null, 422);
    }

    $isEdit = $id > 0;
    $id = apiMobileMasterSaveByKey('product_variant_masters', ['id' => $id, 'name' => $name]);

    $sets = [];
    if (array_key_exists('platform', $input) && in_array('platform', dbTableColumns($conn, 'master_product_variant_masters'), true)) {
        $sets[] = "platform = '" . $conn->real_escape_string(normalizeApiPlatform($input['platform'])) . "'";
    }
    if (array_key_exists('status', $input)) {
        $sets[] = "status = '" . $conn->real_escape_string(dbNormalizeRecordStatus($input['status'])) . "'";
    }
    if ($sets) {
        $conn->query('UPDATE master_product_variant_masters SET ' . implode(', ', $sets) . ' WHERE id = ' . $id);
    }

    $res = $conn->query('SELECT * FROM master_product_variant_masters WHERE id = ' . $id . ' LIMIT 1');
    $row = $res ? $res->fetch_assoc() : null;
    apiJson(
        true,
        $isEdit ? 'Update Product successfully.' : 'Add Product successfully.',
        apiMobileProductCategoryRowPayload($row ?: ['id' => $id])
    );
}

function apiMobileProductVariantMasterDelete(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'product_variant', 'delete', 'masters', 'delete');
    apiMobileMasterDeleteTable('product_variant_masters', $input);
    apiJson(true, 'Product variant deleted successfully.');
}

function apiMobileTaxList(array $input)
{
    apiMobileAuth(true);
    apiMobileRequireWebAccess('masters', 'view');
    require_once __DIR__ . '/master_helper.php';
    ensureMasterTables();
    $conn = getDBConnection();
    $table = resolveMasterTableName('product_tax');

    $search = trim((string) ($input['search'] ?? $input['q'] ?? ''));
    $status = function_exists('apiNormalizeRecordStatusFilter')
        ? apiNormalizeRecordStatusFilter($input['status'] ?? 'active')
        : 'active';
    $where = ['deleted_at IS NULL'];
    if ($status === 'active') {
        $where[] = "status = 'active'";
    } elseif ($status === 'inactive') {
        $where[] = "status = 'inactive'";
    }
    if ($search !== '') {
        $like = apiMobileEscLike($conn, $search);
        $where[] = "name LIKE '{$like}'";
    }
    $whereSql = $where ? implode(' AND ', $where) : '1=1';

    $items = [];
    $res = $conn->query("SELECT * FROM `{$table}` WHERE {$whereSql} ORDER BY sort_order ASC, name ASC");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rate = (string) ($row['rate'] ?? '0');
            if (strpos($rate, '.') !== false) {
                $rate = rtrim(rtrim($rate, '0'), '.');
            }
            $items[] = [
                'id'         => (string) ($row['id'] ?? ''),
                'tax_name'   => (string) ($row['name'] ?? ''),
                'tax_value'  => $rate === '' ? '0' : $rate,
                'status'     => function_exists('apiRecordStatusLabel')
                    ? apiRecordStatusLabel($row['status'] ?? '')
                    : (string) ($row['status'] ?? ''),
                'created_at' => (string) ($row['created_at'] ?? ''),
                'updated_at' => (string) ($row['updated_at'] ?? ''),
            ];
        }
    }

    apiJson(true, 'Product Tax list by company.', [
        'total' => (string) count($items),
        'items' => $items,
    ]);
}

function apiMobileTaxRowPayload(array $row)
{
    $rate = (string) ($row['rate'] ?? '0');
    if (strpos($rate, '.') !== false) {
        $rate = rtrim(rtrim($rate, '0'), '.');
    }
    $deletedBy = (int) ($row['deleted_by'] ?? 0);
    $deletedAt = trim((string) ($row['deleted_at'] ?? ''));
    return [
        'id'         => (int) ($row['id'] ?? 0),
        'tax_name'   => (string) ($row['name'] ?? ''),
        'tax_value'  => $rate === '' ? '0' : $rate,
        'status'     => apiRecordStatusLabel($row['status'] ?? ''),
        'platform'   => (string) ($row['platform'] ?? 'web'),
        'created_by' => (string) (int) ($row['created_by'] ?? 0),
        'updated_by' => (int) ($row['updated_by'] ?? 0),
        'created_at' => apiMobileIsoDateTime($row['created_at'] ?? ''),
        'updated_at' => apiMobileIsoDateTime($row['updated_at'] ?? ''),
        'deleted_by' => $deletedBy > 0 ? $deletedBy : null,
        'deleted_at' => ($deletedAt === '' || strpos($deletedAt, '0000-00-00') === 0)
            ? null
            : apiMobileIsoDateTime($deletedAt),
    ];
}

function apiMobileTaxAddEdit(array $input)
{
    $auth = apiMobileAuth(true);
    $id = (int) ($input['edit_id'] ?? ($input['id'] ?? 0));
    apiMobileRequireAppOrWeb($auth, 'tax', $id > 0 ? 'update' : 'add', 'masters', 'edit');
    require_once __DIR__ . '/master_helper.php';
    ensureMasterTables();
    $conn = getDBConnection();

    if (!in_array('platform', dbTableColumns($conn, 'master_product_tax'), true)) {
        $log = [];
        dbAddColumnIfMissing($conn, 'master_product_tax', 'platform', "VARCHAR(20) NOT NULL DEFAULT 'web' AFTER status", $log);
    }

    if ($id > 0) {
        $res = $conn->query('SELECT id FROM master_product_tax WHERE id = ' . $id . ' AND deleted_at IS NULL LIMIT 1');
        if (!$res || !$res->fetch_assoc()) {
            apiJson(false, 'Product tax not found.', null, 404);
        }
    }

    $name = trim((string) ($input['tax_name'] ?? ($input['name'] ?? '')));
    if ($name === '') {
        apiJson(false, 'tax_name is required.', null, 422);
    }
    $rateRaw = $input['tax_value'] ?? ($input['rate'] ?? '');
    if (trim((string) $rateRaw) === '' || !is_numeric($rateRaw)) {
        apiJson(false, 'tax_value is required and must be numeric.', null, 422);
    }
    require_once __DIR__ . '/masters_config.php';
    if (masterNameExists(getMasterConfig('product_tax'), $name, $id)) {
        apiJson(false, 'Product tax name already exists.', null, 422);
    }

    $isEdit = $id > 0;
    $id = apiMobileMasterSaveByKey('product_tax', ['id' => $id, 'name' => $name, 'rate' => (float) $rateRaw]);

    $sets = [];
    if (array_key_exists('platform', $input)) {
        $sets[] = "platform = '" . $conn->real_escape_string(normalizeApiPlatform($input['platform'])) . "'";
    }
    if (array_key_exists('status', $input)) {
        $sets[] = "status = '" . $conn->real_escape_string(dbNormalizeRecordStatus($input['status'])) . "'";
    }
    if ($sets) {
        $conn->query('UPDATE master_product_tax SET ' . implode(', ', $sets) . ' WHERE id = ' . $id);
    }

    $res = $conn->query('SELECT * FROM master_product_tax WHERE id = ' . $id . ' LIMIT 1');
    $row = $res ? $res->fetch_assoc() : null;
    apiJson(
        true,
        $isEdit ? 'Update Product Tax successfully.' : 'Add Product Tax successfully.',
        apiMobileTaxRowPayload($row ?: ['id' => $id]),
        200,
        ['_top_int_id_keys' => ['id']]
    );
}

function apiMobileTaxDelete(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'tax', 'delete', 'masters', 'delete');
    apiMobileMasterDeleteTable('product_tax', $input);
    apiJson(true, 'Product tax deleted successfully.');
}

function apiMobileUnitList(array $input)
{
    apiMobileAuth(true);
    apiMobileRequireWebAccess('masters', 'view');
    require_once __DIR__ . '/master_helper.php';
    ensureMasterTables();
    $conn = getDBConnection();
    $table = resolveMasterTableName('units');

    $search = trim((string) ($input['search'] ?? $input['q'] ?? ''));
    $status = function_exists('apiNormalizeRecordStatusFilter')
        ? apiNormalizeRecordStatusFilter($input['status'] ?? 'active')
        : 'active';
    $where = ['deleted_at IS NULL'];
    if ($status === 'active') {
        $where[] = "status = 'active'";
    } elseif ($status === 'inactive') {
        $where[] = "status = 'inactive'";
    }
    if ($search !== '') {
        $like = apiMobileEscLike($conn, $search);
        $where[] = "name LIKE '{$like}'";
    }
    $whereSql = implode(' AND ', $where);

    $items = [];
    $res = $conn->query("SELECT * FROM `{$table}` WHERE {$whereSql} ORDER BY sort_order ASC, name ASC");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $items[] = [
                'id'         => (string) ($row['id'] ?? ''),
                'name'       => (string) ($row['name'] ?? ''),
                'status'     => function_exists('apiRecordStatusLabel')
                    ? apiRecordStatusLabel($row['status'] ?? '')
                    : (string) ($row['status'] ?? ''),
                'created_at' => (string) ($row['created_at'] ?? ''),
                'updated_at' => (string) ($row['updated_at'] ?? ''),
            ];
        }
    }

    apiJson(true, 'Product Master Unit list by company.', [
        'total' => (string) count($items),
        'items' => $items,
    ]);
}

function apiMobileUnitRowPayload(array $row)
{
    $deletedBy = (int) ($row['deleted_by'] ?? 0);
    $deletedAt = trim((string) ($row['deleted_at'] ?? ''));
    return [
        'id'         => (int) ($row['id'] ?? 0),
        'name'       => (string) ($row['name'] ?? ''),
        'status'     => apiRecordStatusLabel($row['status'] ?? ''),
        'platform'   => (string) ($row['platform'] ?? 'web'),
        'created_by' => (string) (int) ($row['created_by'] ?? 0),
        'updated_by' => (int) ($row['updated_by'] ?? 0),
        'created_at' => apiMobileIsoDateTime($row['created_at'] ?? ''),
        'updated_at' => apiMobileIsoDateTime($row['updated_at'] ?? ''),
        'deleted_by' => $deletedBy > 0 ? $deletedBy : null,
        'deleted_at' => ($deletedAt === '' || strpos($deletedAt, '0000-00-00') === 0)
            ? null
            : apiMobileIsoDateTime($deletedAt),
    ];
}

function apiMobileUnitAddEdit(array $input)
{
    apiMobileAuth(true);
    apiMobileRequireWebAccess('masters', 'edit');
    require_once __DIR__ . '/master_helper.php';
    ensureMasterTables();
    $conn = getDBConnection();

    if (!in_array('platform', dbTableColumns($conn, 'master_units'), true)) {
        $log = [];
        dbAddColumnIfMissing($conn, 'master_units', 'platform', "VARCHAR(20) NOT NULL DEFAULT 'web' AFTER status", $log);
    }

    $id = (int) ($input['edit_id'] ?? ($input['id'] ?? 0));
    if ($id > 0) {
        $res = $conn->query('SELECT id FROM master_units WHERE id = ' . $id . ' AND deleted_at IS NULL LIMIT 1');
        if (!$res || !$res->fetch_assoc()) {
            apiJson(false, 'Product unit not found.', null, 404);
        }
    }

    $name = trim((string) ($input['name'] ?? ''));
    if ($name === '') {
        apiJson(false, 'name is required.', null, 422);
    }
    require_once __DIR__ . '/masters_config.php';
    if (masterNameExists(getMasterConfig('units'), $name, $id)) {
        apiJson(false, 'Product unit name already exists.', null, 422);
    }

    $isEdit = $id > 0;
    $id = apiMobileMasterSaveByKey('units', ['id' => $id, 'name' => $name]);

    $sets = [];
    if (array_key_exists('platform', $input)) {
        $sets[] = "platform = '" . $conn->real_escape_string(normalizeApiPlatform($input['platform'])) . "'";
    }
    if (array_key_exists('status', $input)) {
        $sets[] = "status = '" . $conn->real_escape_string(dbNormalizeRecordStatus($input['status'])) . "'";
    }
    if ($sets) {
        $conn->query('UPDATE master_units SET ' . implode(', ', $sets) . ' WHERE id = ' . $id);
    }

    $res = $conn->query('SELECT * FROM master_units WHERE id = ' . $id . ' LIMIT 1');
    $row = $res ? $res->fetch_assoc() : null;
    apiJson(
        true,
        $isEdit ? 'Update Unit successfully.' : 'Add Unit successfully.',
        apiMobileUnitRowPayload($row ?: ['id' => $id]),
        200,
        ['_top_int_id_keys' => ['id']]
    );
}

function apiMobileUnitDelete(array $input)
{
    apiMobileAuth(true);
    apiMobileRequireWebAccess('masters', 'delete');
    apiMobileMasterDeleteTable('units', $input);
    apiJson(true, 'Unit deleted successfully.');
}

/**
 * Store product image from $_FILES['attachment'] (same folder/format as web master form).
 *
 * @return string relative path, '' when no file was sent
 */
function apiMobileStoreProductAttachment()
{
    $file = $_FILES['attachment'] ?? null;
    if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return '';
    }
    if ((int) ($file['error'] ?? 0) !== UPLOAD_ERR_OK) {
        apiJson(false, 'Attachment upload failed.', null, 422);
    }
    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        apiJson(false, 'Only image files allowed. Use: JPG, JPEG, PNG, WEBP', null, 422);
    }
    $dirRel = function_exists('crmModuleUploadRel') ? crmModuleUploadRel('products') : 'uploads/products';
    $dirAbs = function_exists('crmModuleUploadDir')
        ? rtrim(crmModuleUploadDir('products'), '/\\')
        : (dirname(__DIR__) . '/' . $dirRel);
    if (!is_dir($dirAbs)) {
        @mkdir($dirAbs, 0775, true);
    }
    $baseName = 'products_' . date('YmdHis') . '_' . bin2hex(random_bytes(4));
    $savedExt = crmSaveUploadedFileAsWebp((string) $file['tmp_name'], $dirAbs . '/' . $baseName, $ext);
    if ($savedExt === false) {
        apiJson(false, 'Could not save attachment.', null, 500);
    }
    return rtrim($dirRel, '/') . '/' . $baseName . $savedExt;
}

function apiMobileProductRowPayload(array $row)
{
    $attachment = trim(str_replace('\\', '/', (string) ($row['attachment'] ?? '')));
    $deletedBy = (int) ($row['deleted_by'] ?? 0);
    $deletedAt = trim((string) ($row['deleted_at'] ?? ''));
    return [
        'id'                      => (int) ($row['id'] ?? 0),
        'product_category_id'     => (string) (int) ($row['product_category_id'] ?? 0),
        'product_sub_category_id' => (string) (int) ($row['product_subcategory_id'] ?? 0),
        'product_name'            => (string) ($row['name'] ?? ''),
        'product_tax_id'          => (string) (int) ($row['product_tax_id'] ?? 0),
        'unit_id'                 => (string) (int) ($row['order_unit_id'] ?? 0),
        'hsn_code'                => (string) ($row['hsn'] ?? ''),
        'attachment'              => $attachment === '' ? '' : '/' . ltrim($attachment, '/'),
        'platform'                => (string) ($row['platform'] ?? ''),
        'status'                  => apiRecordStatusLabel($row['status'] ?? 'active'),
        'created_by'              => (string) (int) ($row['created_by'] ?? 0),
        'updated_by'              => (int) ($row['updated_by'] ?? 0),
        'deleted_by'              => $deletedBy > 0 ? $deletedBy : null,
        'created_at'              => apiMobileIsoDateTime($row['created_at'] ?? ''),
        'updated_at'              => apiMobileIsoDateTime($row['updated_at'] ?? ''),
        'deleted_at'              => ($deletedAt === '' || strpos($deletedAt, '0000-00-00') === 0)
            ? null
            : apiMobileIsoDateTime($deletedAt),
        'attachment_url'          => $attachment === '' ? '' : app_full_url($attachment),
    ];
}

function apiMobileProductAddEdit(array $input)
{
    $auth = apiMobileAuth(true);
    $id = (int) ($input['edit_id'] ?? ($input['id'] ?? 0));
    apiMobileRequireAppOrWeb($auth, 'product', $id > 0 ? 'update' : 'add', 'masters', 'edit');
    require_once __DIR__ . '/masters_config.php';
    require_once __DIR__ . '/master_helper.php';
    ensureMasterTables();
    $conn = getDBConnection();
    $cfg = getMasterConfig('products');

    $existing = null;
    if ($id > 0) {
        $res = $conn->query('SELECT * FROM master_products WHERE id = ' . $id . " AND status = 'active' LIMIT 1");
        $existing = $res ? $res->fetch_assoc() : null;
        if (!$existing) {
            apiJson(false, 'Product not found.', null, 404);
        }
    }

    $orderUnitId = (int) ($input['unit_id'] ?? ($input['order_unit_id'] ?? 0));
    $data = [
        'product_category_id'    => (int) ($input['product_category_id'] ?? 0),
        'product_subcategory_id' => (int) ($input['product_sub_category_id'] ?? ($input['product_subcategory_id'] ?? 0)),
        'name'                   => trim((string) ($input['product_name'] ?? ($input['name'] ?? ''))),
        'product_tax_id'         => (int) ($input['product_tax_id'] ?? 0),
        'order_unit_id'          => $orderUnitId,
        'display_unit_id'        => $orderUnitId,
        'hsn'                    => trim((string) ($input['hsn_code'] ?? ($input['hsn'] ?? ''))),
    ];
    $error = validateMasterData($cfg, $data, $id);
    if ($error !== '') {
        apiJson(false, $error, null, 422);
    }
    $subRes = $conn->query(
        'SELECT id FROM master_product_subcategories WHERE id = ' . $data['product_subcategory_id']
        . ' AND product_category_id = ' . $data['product_category_id'] . " AND status = 'active' LIMIT 1"
    );
    if (!$subRes || !$subRes->fetch_assoc()) {
        apiJson(false, 'Product sub category does not belong to this category.', null, 422);
    }

    $variantPost = apiMobileProductVariantsFromInput($conn, $input, $id);

    // SO/quotation still read the legacy `unit` text column
    $uRes = $conn->query('SELECT name FROM master_units WHERE id = ' . $orderUnitId . ' LIMIT 1');
    if ($uRes && ($uRow = $uRes->fetch_assoc())) {
        $data['unit'] = trim((string) ($uRow['name'] ?? ''));
    }

    $attachment = apiMobileStoreProductAttachment();
    if ($attachment !== '') {
        $data['attachment'] = $attachment;
    }

    $isEdit = $id > 0;
    $result = saveMasterRow($cfg, $data, $id);
    if (empty($result['ok'])) {
        if ($attachment !== '') {
            @unlink(dirname(__DIR__) . '/' . $attachment);
        }
        apiJson(false, (string) ($result['error'] ?? 'Save failed.'), null, 400);
    }
    $id = (int) ($result['id'] ?? $id);

    $oldAttachment = ltrim(trim((string) ($existing['attachment'] ?? '')), '/');
    if ($attachment !== '' && $oldAttachment !== '' && $oldAttachment !== $attachment) {
        $oldAbs = dirname(__DIR__) . '/' . $oldAttachment;
        if (is_file($oldAbs)) {
            @unlink($oldAbs);
        }
    }

    $cols = dbTableColumns($conn, 'master_products');
    $sets = [];
    if (array_key_exists('platform', $input) && in_array('platform', $cols, true)) {
        $sets[] = "platform = '" . $conn->real_escape_string(normalizeApiPlatform($input['platform'])) . "'";
    }
    if (array_key_exists('status', $input)) {
        $sets[] = "status = '" . $conn->real_escape_string(dbNormalizeRecordStatus($input['status'])) . "'";
    }
    if ($sets) {
        $conn->query('UPDATE master_products SET ' . implode(', ', $sets) . ' WHERE id = ' . $id);
    }

    if ($variantPost !== null) {
        saveProductVariantsGrid($conn, $id, $variantPost);
    }

    $res = $conn->query('SELECT * FROM master_products WHERE id = ' . $id . ' LIMIT 1');
    $row = $res ? $res->fetch_assoc() : null;
    $payload = apiMobileProductRowPayload($row ?: ['id' => $id]);
    if (array_key_exists('platform', $input) && !in_array('platform', $cols, true)) {
        $payload['platform'] = normalizeApiPlatform($input['platform']);
    }
    $payload['variants'] = apiMobileProductVariantRows($conn, $id);
    apiJson(true, $isEdit ? 'Update product successfully.' : 'Add product successfully.', $payload);
}

/**
 * Parse + validate `variants` from the request into the web grid format used by saveProductVariantsGrid().
 * Accepts a JSON array, a JSON string (multipart), or form arrays variants[0][name].
 * Returns null when `variants` was not sent or has no filled rows (edit keeps existing variants).
 */
function apiMobileProductVariantsFromInput(mysqli $conn, array $input, $productId)
{
    if (!array_key_exists('variants', $input)) {
        return null;
    }
    $variants = $input['variants'];
    if (is_string($variants)) {
        $variants = json_decode($variants, true);
        if (!is_array($variants)) {
            apiJson(false, 'variants must be a valid JSON array.', null, 422);
        }
    }
    if (!is_array($variants)) {
        apiJson(false, 'variants must be an array.', null, 422);
    }

    $masterNames = [];
    $mRes = $conn->query("SELECT id, name FROM master_product_variant_masters WHERE status = 'active'");
    if ($mRes) {
        while ($m = $mRes->fetch_assoc()) {
            $masterNames[(int) $m['id']] = trim((string) $m['name']);
        }
    }
    $ownIds = [];
    if ((int) $productId > 0) {
        $oRes = $conn->query('SELECT id FROM master_product_variants WHERE product_id = ' . (int) $productId);
        if ($oRes) {
            while ($o = $oRes->fetch_assoc()) {
                $ownIds[(int) $o['id']] = true;
            }
        }
    }

    $post = [
        'variant_id' => [], 'variant_master_id' => [], 'variant_name' => [], 'variant_code' => [],
        'variant_price' => [], 'variant_description' => [], 'variant_weight' => [],
        'variant_min_stock' => [], 'variant_max_stock' => [], 'variant_including_gst' => [],
    ];
    foreach (array_values($variants) as $i => $v) {
        if (!is_array($v)) {
            apiJson(false, 'variants[' . $i . '] must be an object.', null, 422);
        }
        $rowId = (int) ($v['id'] ?? ($v['product_variant_id'] ?? 0));
        if ($rowId > 0 && !isset($ownIds[$rowId])) {
            apiJson(false, 'variants[' . $i . '].id does not belong to this product.', null, 422);
        }
        $masterId = (int) ($v['variant_master_id'] ?? ($v['variant_id'] ?? 0));
        if ($masterId > 0 && !isset($masterNames[$masterId])) {
            apiJson(false, 'variants[' . $i . '].variant_master_id not found.', null, 422);
        }
        $name = trim((string) ($v['name'] ?? ($v['variant_name'] ?? '')));
        if ($name === '' && $masterId > 0) {
            $name = $masterNames[$masterId];
        }
        if ($name === '') {
            continue;
        }
        $price = $v['price'] ?? 0;
        if (!is_numeric($price) || (float) $price < 0) {
            apiJson(false, 'variants[' . $i . '].price must be a number >= 0.', null, 422);
        }
        $post['variant_id'][] = $rowId;
        $post['variant_master_id'][] = $masterId;
        $post['variant_name'][] = $name;
        $post['variant_code'][] = trim((string) ($v['code'] ?? ''));
        $post['variant_price'][] = (float) $price;
        $post['variant_description'][] = trim((string) ($v['description'] ?? ''));
        $post['variant_weight'][] = (float) ($v['weight'] ?? 0);
        $post['variant_min_stock'][] = (float) ($v['min_stock_qty'] ?? 0);
        $post['variant_max_stock'][] = (float) ($v['max_stock_qty'] ?? 0);
        $post['variant_including_gst'][] = apiMobileIsYes($v['including_gst'] ?? 0) ? 1 : 0;
    }
    if ($post['variant_name'] === []) {
        return null;
    }
    $dupError = validateProductVariantsGrid($post);
    if ($dupError !== '') {
        apiJson(false, $dupError, null, 422);
    }
    return $post;
}

function apiMobileProductVariantRows(mysqli $conn, $productId)
{
    $rows = [];
    $res = $conn->query(
        'SELECT * FROM master_product_variants WHERE product_id = ' . (int) $productId
        . " AND status = 'active' ORDER BY sort_order ASC, id ASC"
    );
    if ($res) {
        while ($v = $res->fetch_assoc()) {
            $rows[] = [
                'id'                => (int) $v['id'],
                'variant_master_id' => (int) ($v['variant_id'] ?? 0),
                'name'              => (string) ($v['name'] ?? ''),
                'code'              => (string) ($v['code'] ?? ''),
                'price'             => (float) ($v['price'] ?? 0),
                'description'       => (string) ($v['description'] ?? ''),
                'weight'            => (float) ($v['weight'] ?? 0),
                'min_stock_qty'     => (float) ($v['min_stock_qty'] ?? 0),
                'max_stock_qty'     => (float) ($v['max_stock_qty'] ?? 0),
                'including_gst'     => (int) ($v['including_gst'] ?? 0),
            ];
        }
    }
    return $rows;
}

function apiMobileGetProductAndVariant(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'product', 'view', 'sales_orders', 'view');
    require_once __DIR__ . '/sales_order_helper.php';
    require_once __DIR__ . '/price_list_helper.php';
    require_once __DIR__ . '/quotation_helper.php';
    ensureSalesOrderTables();
    $customerId = (int) ($input['customer_id'] ?? 0);
    $priceListId = (int) ($input['price_list_id'] ?? 0);
    if ($priceListId <= 0 && $customerId > 0) {
        $priceListId = getCustomerPriceListId($customerId);
    }
    $options = getSalesOrderProductOptions($priceListId);
    $conn = getDBConnection();
    $productMeta = [];
    if (dbTableExists($conn, 'master_products')) {
        $metaRes = $conn->query(
            "SELECT p.id,
                    p.product_category_id, p.product_subcategory_id, p.gst_rate,
                    c.name AS product_category,
                    sc.name AS product_sub_category,
                    pt.name AS product_tax_name, pt.rate AS tax_rate
             FROM master_products p
             LEFT JOIN master_product_categories c ON c.id = p.product_category_id
             LEFT JOIN master_product_subcategories sc ON sc.id = p.product_subcategory_id
             LEFT JOIN master_product_tax pt ON pt.id = p.product_tax_id
             WHERE p.status = 'active'"
        );
        if ($metaRes) {
            while ($mr = $metaRes->fetch_assoc()) {
                $taxRate = $mr['tax_rate'];
                if ($taxRate === null || $taxRate === '') {
                    $taxRate = $mr['gst_rate'] ?? 0;
                }
                $productMeta[(int) $mr['id']] = [
                    'product_category_id'    => (int) ($mr['product_category_id'] ?? 0),
                    'product_subcategory_id' => (int) ($mr['product_subcategory_id'] ?? 0),
                    'product_category'       => (string) ($mr['product_category'] ?? ''),
                    'product_sub_category'   => (string) ($mr['product_sub_category'] ?? ''),
                    'product_tax_name'       => (string) ($mr['product_tax_name'] ?? ''),
                    'product_tax_value'      => (float) $taxRate,
                ];
            }
        }
    }
    $variantRows = [];
    if (dbTableExists($conn, 'master_product_variants')) {
        $vCols = dbTableColumns($conn, 'master_product_variants');
        $vSel = 'id, name, code, price';
        if (in_array('variant_id', $vCols, true)) {
            $vSel .= ', variant_id';
        }
        if (in_array('weight', $vCols, true)) {
            $vSel .= ', weight';
        }
        if (in_array('including_gst', $vCols, true)) {
            $vSel .= ', including_gst';
        }
        $vRes = $conn->query(
            "SELECT {$vSel} FROM master_product_variants WHERE status = 'active'"
        );
        if ($vRes) {
            while ($vr = $vRes->fetch_assoc()) {
                $variantRows[(int) ($vr['id'] ?? 0)] = $vr;
            }
        }
    }
    $numStr = static function ($n) {
        $s = rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
        return $s === '' ? '0' : $s;
    };
    $catId = (int) ($input['product_category_id'] ?? 0);
    $subId = (int) ($input['product_subcategory_id'] ?? 0);
    $search = strtolower(trim((string) ($input['search'] ?? '')));
    $data = [];
    foreach ($options as $pid => $op) {
        $pid = (int) $pid;
        $meta = $productMeta[$pid] ?? [
            'product_category_id'    => (int) ($op['product_category_id'] ?? 0),
            'product_subcategory_id' => (int) ($op['product_subcategory_id'] ?? 0),
            'product_category'       => '',
            'product_sub_category'   => '',
            'product_tax_name'       => '',
            'product_tax_value'      => (float) ($op['gst_rate'] ?? 0),
        ];
        if ($catId > 0 && (int) $meta['product_category_id'] !== $catId) {
            continue;
        }
        if ($subId > 0 && (int) $meta['product_subcategory_id'] !== $subId) {
            continue;
        }
        $variants = !empty($op['variants']) && is_array($op['variants']) ? $op['variants'] : [];
        foreach ($variants as $v) {
            $lineId = (int) ($v['id'] ?? 0);
            if ($lineId <= 0) {
                continue;
            }
            $row = $variantRows[$lineId] ?? [];
            $pName = trim((string) ($op['name'] ?? ''));
            $vName = trim((string) ($row['name'] ?? ($v['name'] ?? '')));
            $pCode = trim((string) ($row['code'] ?? ($v['code'] ?? '')));
            if ($pCode === '') {
                $pCode = trim((string) ($op['code'] ?? ''));
            }
            $fullProd = implode(' - ', array_filter([$pName, $vName, $pCode], static function ($x) {
                return $x !== '';
            }));
            if ($search !== '') {
                $hay = strtolower($fullProd . ' ' . $pName . ' ' . $vName);
                if (strpos($hay, $search) === false) {
                    continue;
                }
            }
            $price = (float) ($v['price'] ?? 0);
            if ($price <= 0) {
                $price = (float) ($row['price'] ?? 0);
            }
            if ($price <= 0) {
                $price = (float) ($op['price'] ?? 0);
            }
            $data[] = [
                'id'                       => (string) $lineId,
                'product_variant_id'       => (int) ($row['variant_id'] ?? 0),
                'product_variant_price_id' => $lineId,
                'product_id'               => $pid,
                'product'                  => $fullProd !== '' ? $fullProd : $pName,
                'variant_name'             => $vName,
                'product_category'         => (string) $meta['product_category'],
                'product_sub_category'     => (string) $meta['product_sub_category'],
                'product_tax_name'         => (string) $meta['product_tax_name'],
                'product_tax_value'        => $numStr($meta['product_tax_value']),
                'hsn_code'                 => (string) ($op['hsn'] ?? ''),
                'price'                    => $price,
                'product_weight'           => $numStr($row['weight'] ?? 0),
                'product_code'             => $pCode,
                'including_gst'            => !empty($row['including_gst']) ? '1' : '0',
            ];
        }
    }
    apiJson(true, 'Products fetched successfully.', $data);
}

function apiMobileGetProductInfo(array $input)
{
    apiMobileAuth(true);
    require_once __DIR__ . '/master_helper.php';
    ensureMasterTables();
    $reqProductId = (int) ($input['product_id'] ?? 0);
    $customerId = (int) ($input['customer_id'] ?? 0);
    if ($reqProductId <= 0) {
        apiJson(false, 'product_id is required.', null, 422);
    }

    $conn = getDBConnection();
    $variant = null;
    $p = null;

    // Check if $reqProductId is a variant_id first, or a product_id
    $vres = @$conn->query("SELECT * FROM master_product_variants WHERE id = {$reqProductId} AND status = 'active' LIMIT 1");
    if ($vres && ($vr = $vres->fetch_assoc())) {
        $variant = $vr;
        $pRes = @$conn->query("SELECT * FROM master_products WHERE id = " . (int) $vr['product_id'] . " AND status = 'active' LIMIT 1");
        if ($pRes && ($pr = $pRes->fetch_assoc())) {
            $p = $pr;
        }
    }
    if (!$p) {
        $pRes = @$conn->query("SELECT * FROM master_products WHERE id = {$reqProductId} AND status = 'active' LIMIT 1");
        if ($pRes && ($pr = $pRes->fetch_assoc())) {
            $p = $pr;
        }
    }
    if (!$p) {
        apiJson(false, 'Product not found.', null, 404);
    }

    $pid = (int) $p['id'];
    $vid = $variant ? (int) $variant['id'] : (int) ($input['variant_id'] ?? 0);
    $basePrice = (float) ($variant && (float) ($variant['price'] ?? 0) > 0 ? $variant['price'] : ($p['price'] ?? 0));
    $sellingPrice = $basePrice;
    $discountPct = 0.0;
    $priceListProductId = '';
    $isIndia = true;

    if ($customerId > 0) {
        $cRes = @$conn->query(
            "SELECT c.price_list_id, mc.name AS country_name, mc.code AS country_code
             FROM customers c
             LEFT JOIN master_countries mc ON mc.id = c.country_id
             WHERE c.id = {$customerId} LIMIT 1"
        );
        if ($cRes && ($cr = $cRes->fetch_assoc())) {
            $cName = trim((string) ($cr['country_name'] ?? ''));
            $cCode = trim((string) ($cr['country_code'] ?? ''));
            if ($cName !== '' || $cCode !== '') {
                $isIndia = (strtolower($cName) === 'india' || strtoupper($cCode) === 'IN');
            }
            $plId = (int) ($cr['price_list_id'] ?? 0);
            if ($plId > 0) {
                $plRes = @$conn->query(
                    "SELECT * FROM price_list_items
                     WHERE price_list_id = {$plId}
                       AND (product_variant_id = {$reqProductId} OR variant_id = {$reqProductId} OR product_id = {$pid})
                     ORDER BY (product_variant_id = {$reqProductId} OR variant_id = {$reqProductId}) DESC, id ASC
                     LIMIT 1"
                );
                if ($plRes && ($plr = $plRes->fetch_assoc())) {
                    $priceListProductId = (string) ($plr['id'] ?? '');
                    if ((float) ($plr['rate'] ?? 0) > 0) {
                        $sellingPrice = (float) $plr['rate'];
                    }
                    if ((float) ($plr['base_price'] ?? 0) > 0) {
                        $basePrice = (float) $plr['base_price'];
                    }
                    $discountPct = (float) ($plr['discount_percent'] ?? 0);
                }
            }
        }
    }

    $gstRate = $isIndia ? (float) ($p['gst_rate'] ?? 0) : 0.0;
    $gstAmt = round($sellingPrice * ($gstRate / 100), 2);
    $subTotal = round($sellingPrice + $gstAmt, 2);

    $pName = (string) ($p['name'] ?? '');
    $vName = $variant ? (string) ($variant['name'] ?? '') : '';
    $pCode = (string) ($variant && ($variant['code'] ?? '') !== '' ? $variant['code'] : ($p['code'] ?? ''));
    $fullProd = implode(' - ', array_filter([$pName, $vName, $pCode], static function ($x) { return $x !== ''; }));

    $idStrOrNull = static function ($v) {
        $n = (int) ($v ?? 0);
        return $n > 0 ? (string) $n : null;
    };

    apiJson(true, 'Product info list.', [
        'product_id'               => $pid,
        'product_name'             => $pName,
        'hsn_code'                 => ($p['hsn'] ?? '') !== '' ? (string) $p['hsn'] : null,
        'product_category_id'      => $idStrOrNull($p['product_category_id'] ?? 0),
        'product_sub_category_id'  => $idStrOrNull($p['product_subcategory_id'] ?? 0),
        'product_tax_id'           => $idStrOrNull($p['product_tax_id'] ?? 0),
        'unit_id'                  => $idStrOrNull($p['order_unit_id'] ?? 0),
        'display_unit_id'          => $idStrOrNull($p['display_unit_id'] ?? 0),
        'attachment'               => ($p['attachment'] ?? '') !== '' ? (string) $p['attachment'] : null,
        'platform'                 => null,
        'status'                   => (string) ($p['status'] ?? 'active'),
        'created_by'               => $idStrOrNull($p['created_by'] ?? 0),
        'updated_by'               => $idStrOrNull($p['updated_by'] ?? 0),
        'deleted_by'               => null,
        'created_at'               => (string) ($p['created_at'] ?? ''),
        'updated_at'               => (string) ($p['updated_at'] ?? ''),
        'deleted_at'               => null,
        'id'                       => $vid > 0 ? $vid : $pid,
        'product_code'             => $pCode,
        'product_variant_id'       => $vid,
        'variant_name'             => $vName,
        'product_variant_price_id' => $vid,
        'price'                    => $basePrice,
        'product_weight'           => '0',
        'inner_pack_qty'           => 0,
        'outer_pack_qty'           => 0,
        'including_gst'            => 0,
        'display_unit_name'        => (string) ($p['unit'] ?? ''),
        'gst'                      => $gstRate,
        'description'              => '',
        'discount'                 => number_format($discountPct, 2, '.', ''),
        'price_list_product_id'    => (int) $priceListProductId,
        'quantity'                 => strtolower((string) ($p['unit'] ?? 'qty')),
        'tax_type'                 => 'product_wise',
        'is_quantity_decimal'      => 0,
        'original_price'           => $basePrice,
        'discounted_selling_price' => $sellingPrice,
        'price_gst_amount'         => 0,
        'gst_amount'               => $gstAmt,
        'rate_in_amount'           => $sellingPrice,
        'amount'                   => $sellingPrice,
        'taxable_amount'           => $sellingPrice,
        'subtotal'                 => $subTotal,
        'product'                  => $fullProd !== '' ? $fullProd : $pName,
    ], 200, [
        '_int_id_keys' => ['product_id', 'id', 'product_variant_id', 'product_variant_price_id', 'price_list_product_id'],
    ]);
}

function apiMobileGetPriceLists(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'price_list', 'view', 'price_list', 'view');
    require_once __DIR__ . '/price_list_helper.php';
    $opts = getPriceListSelectOptions();
    $items = [];
    foreach ($opts as $id => $name) {
        $items[] = ['id' => (int) $id, 'name' => (string) $name];
    }
    apiJson(true, 'Price list fetched successfully.', $items);
}
/* ===== Sales helpers ===== */

function apiMobileGetSalesStatus(array $input)
{
    apiMobileAuth(true);
    require_once __DIR__ . '/sales_order_helper.php';
    $rows = getSalesStatusRows();
    $items = [];
    foreach ($rows as $r) {
        $items[] = [
            'id' => (int) ($r['id'] ?? 0),
            'name' => (string) ($r['name'] ?? ''),
            'code' => (string) ($r['code'] ?? ''),
            'color' => (string) ($r['color'] ?? ''),
        ];
    }
    apiJson(true, 'Status list fetched successfully.', $items);
}

function apiMobileGetTransportBy(array $input)
{
    // Public master list. No Bearer token.
    require_once __DIR__ . '/master_helper.php';
    $items = [];
    foreach (getActiveMasterRows('transport_by', 'sort_order ASC, name ASC') as $r) {
        $items[] = [
            'id'   => (int) ($r['id'] ?? 0),
            'name' => (string) ($r['name'] ?? ''),
        ];
    }
    apiJson(true, 'Transport by list fetched successfully.', $items);
}

function apiMobileGetTransportDetails(array $input)
{
    // Public master list. No Bearer token. Optional transport_by_id filters the list.
    require_once __DIR__ . '/master_helper.php';
    $tbId = (int) ($input['transport_by_id'] ?? 0);
    $items = [];
    foreach (getActiveMasterRows('transporter_details', 'sort_order ASC, name ASC') as $r) {
        $rowTb = (int) ($r['transport_by_id'] ?? 0);
        if ($tbId > 0 && $rowTb !== $tbId) {
            continue;
        }
        $items[] = [
            'id'                => (string) ((int) ($r['id'] ?? 0)),
            'transport_details' => (string) ($r['name'] ?? ''),
        ];
    }
    apiJson(true, 'Transport details fetched successfully.', $items);
}

function apiMobileGetTerms(array $input)
{
    // Public master list. No Bearer token.
    require_once __DIR__ . '/master_helper.php';
    $items = [];
    foreach (getActiveMasterRows('terms_conditions', 'sort_order ASC, name ASC') as $r) {
        $items[] = [
            'id'         => (string) ((int) ($r['id'] ?? 0)),
            'terms_name' => (string) ($r['name'] ?? ''),
        ];
    }
    apiJson(true, 'Terms list.', $items);
}

function apiMobileGetTermsInfo(array $input)
{
    apiMobileAuth(true);
    require_once __DIR__ . '/master_helper.php';
    $id = (int) ($input['terms_id'] ?? 0);
    if ($id <= 0) {
        apiJson(false, 'terms_id is required.', null, 422);
    }
    $conn = getDBConnection();
    $res = $conn->query("SELECT * FROM master_terms_conditions WHERE id = {$id} LIMIT 1");
    $row = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    if (!$row) {
        apiJson(false, 'Terms not found.', null, 404);
    }
    $userIdOrNull = static function ($v) {
        $n = (int) ($v ?? 0);
        return $n > 0 ? (string) $n : null;
    };
    $isoUtc = static function ($v) {
        $v = trim((string) ($v ?? ''));
        if ($v === '' || strpos($v, '0000-00-00') === 0) {
            return null;
        }
        try {
            $dt = new DateTime($v);
        } catch (Exception $e) {
            return null;
        }
        return $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
    };
    apiJson(true, 'Terms list.', [
        'id'                         => (int) $row['id'],
        'title'                      => (string) ($row['name'] ?? ''),
        'terms_and_condition_detail' => (string) ($row['content'] ?? ''),
        'status'                     => (string) ($row['status'] ?? ''),
        'created_by'                 => $userIdOrNull($row['created_by'] ?? 0),
        'updated_by'                 => $userIdOrNull($row['updated_by'] ?? 0),
        'created_at'                 => $isoUtc($row['created_at'] ?? null),
        'updated_at'                 => $isoUtc($row['updated_at'] ?? null),
        'deleted_by'                 => $userIdOrNull($row['deleted_by'] ?? 0),
        'deleted_at'                 => $isoUtc($row['deleted_at'] ?? null),
    ], 200, ['_int_id_keys' => ['id']]);
}

/* ===== Quotation v2 ===== */

/**
 * Loads master_sales_statuses once: 'all' keyed by id, 'flow' = active quotation-type statuses in display order.
 */
function apiMobileQuotationStatusData($conn)
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $cache = ['all' => [], 'flow' => [], 'order_flow' => []];
    if (!function_exists('dbTableExists') || !dbTableExists($conn, 'master_sales_statuses')) {
        return $cache;
    }
    $cols = function_exists('dbTableColumns') ? dbTableColumns($conn, 'master_sales_statuses') : [];
    $hasType = in_array('sales_type', $cols, true);
    $hasText = in_array('text_color', $cols, true);
    $res = $conn->query(
        'SELECT id, name, color, status, sort_order'
        . ($hasType ? ', sales_type' : '')
        . ($hasText ? ', text_color' : '')
        . ' FROM master_sales_statuses ORDER BY sort_order ASC, id ASC'
    );
    if (!$res) {
        return $cache;
    }
    while ($r = $res->fetch_assoc()) {
        $id = (int) $r['id'];
        $cache['all'][$id] = $r;
        $type = strtolower(trim((string) ($r['sales_type'] ?? '')));
        $isQuotation = !$hasType || $type === 'quotation';
        $isOrder = !$hasType || $type === '' || $type === 'order';
        if (strtolower((string) ($r['status'] ?? '')) === 'active') {
            if ($isQuotation) {
                $cache['flow'][] = $id;
            }
            if ($isOrder) {
                $cache['order_flow'][] = $id;
            }
        }
    }
    return $cache;
}

function apiMobileSalesStatusTextColor(array $st)
{
    $c = trim((string) ($st['text_color'] ?? ''));
    return $c !== '' ? $c : '#ffffff';
}

function apiMobileQuotationStatusPayload(array $st)
{
    $name = (string) ($st['name'] ?? '');
    $slug = '';
    foreach (preg_split('/[^a-z0-9]+/i', $name, -1, PREG_SPLIT_NO_EMPTY) as $w) {
        $slug .= strtolower($w[0]);
    }
    return [
        'id'            => (string) ((int) ($st['id'] ?? 0)),
        'statusname'    => $name,
        'status_color'  => (string) (($st['color'] ?? '') !== '' ? $st['color'] : '#c19a9a'),
        'status_text_color' => apiMobileSalesStatusTextColor($st),
        'statusslug'    => $slug,
        'is_redirect'   => stripos($name, 'order generat') !== false,
        'display_order' => (string) ((int) ($st['sort_order'] ?? 0)),
    ];
}

/** Next quotation-type status after $currentId by sort_order, or empty object when none. */
function apiMobileQuotationNextStatus($conn, $currentId)
{
    $data = apiMobileQuotationStatusData($conn);
    $pos = array_search((int) $currentId, $data['flow'], true);
    if ($pos === false || !isset($data['flow'][$pos + 1])) {
        return (object) [];
    }
    return apiMobileQuotationStatusPayload($data['all'][$data['flow'][$pos + 1]]);
}

/** Next order-type status after $currentId by sort_order, or empty object when none. */
function apiMobileSalesOrderNextStatus($conn, $currentId)
{
    $data = apiMobileQuotationStatusData($conn);
    $pos = array_search((int) $currentId, $data['order_flow'], true);
    if ($pos === false || !isset($data['order_flow'][$pos + 1])) {
        return (object) [];
    }
    $payload = apiMobileQuotationStatusPayload($data['all'][$data['order_flow'][$pos + 1]]);
    $name = $payload['statusname'];
    $payload['is_redirect'] = stripos($name, 'dispatch') !== false || stripos($name, 'production') !== false;
    return $payload;
}

function apiMobileQuotationList(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'quotation', 'view', 'quotation', 'view');
    require_once __DIR__ . '/quotation_helper.php';
    ensureQuotationTables();
    if (!isset($input['per_page']) && !isset($input['limit'])) {
        $input['per_page'] = 10;
    }
    list($page, $limit, $offset) = apiMobilePageLimit($input);
    $conn = getDBConnection();

    $search = trim((string) ($input['search'] ?? ''));
    $from = trim((string) ($input['from_date'] ?? ''));
    $to = trim((string) ($input['to_date'] ?? ''));
    $filterStatus = (int) ($input['filter_by_status'] ?? 0);
    $filterQNo = trim((string) ($input['filter_by_quotation_no'] ?? ''));
    $filterQId = (int) ($input['filter_by_quotation_id'] ?? 0);
    $teamPersonId = (int) ($input['team_person_id'] ?? 0);

    $where = ["q.status = 'active'"];
    $isAdm = function_exists('isAdmin') && isAdmin();
    if (!$isAdm) {
        $hasAll = function_exists('canAccess') && canAccess('quotation', 'all_data');
        if (!$hasAll) {
            if (function_exists('teamScopeSql')) {
                $where[] = teamScopeSql('q.created_by');
            } else {
                $where[] = 'q.created_by = ' . (int) ($auth['id'] ?? 0);
            }
        }
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
        $where[] = "q.quotation_date >= '" . $conn->real_escape_string($from) . "'";
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
        $where[] = "q.quotation_date <= '" . $conn->real_escape_string($to) . "'";
    }
    if ($filterStatus > 0) {
        $where[] = 'q.sales_status_id = ' . $filterStatus;
    }
    if ($filterQNo !== '') {
        $where[] = "q.quotation_no LIKE '" . apiMobileEscLike($conn, $filterQNo) . "'";
    }
    if ($filterQId > 0) {
        $where[] = 'q.id = ' . $filterQId;
    }
    if ($teamPersonId > 0) {
        $where[] = 'q.created_by = ' . $teamPersonId;
    }
    if ($search !== '') {
        $like = apiMobileEscLike($conn, $search);
        $where[] = "(q.quotation_no LIKE '{$like}' OR q.customer_name LIKE '{$like}' OR q.company_name LIKE '{$like}' OR q.phone LIKE '{$like}')";
    }
    $whereSql = implode(' AND ', $where);

    $total = 0;
    $tres = $conn->query(
        "SELECT COUNT(*) AS c
         FROM quotation q
         LEFT JOIN customers c ON c.id = q.customer_id
         WHERE {$whereSql}"
    );
    if ($tres && ($t = $tres->fetch_assoc())) {
        $total = (int) $t['c'];
    }
    $totalPage = $limit > 0 ? (int) ceil($total / $limit) : 1;

    $items = [];
    $res = $conn->query(
        "SELECT q.*,
                c.contact_person AS cust_contact_person,
                c.phone AS cust_phone,
                mc.currency_symbol AS cust_currency_symbol,
                u.full_name AS team_person_name,
                (SELECT COUNT(*) FROM quotation_items qi WHERE qi.quotation_id = q.id) AS total_items
         FROM quotation q
         LEFT JOIN customers c ON c.id = q.customer_id
         LEFT JOIN master_countries mc ON mc.id = c.country_id
         LEFT JOIN users u ON u.id = q.created_by
         WHERE {$whereSql}
         ORDER BY q.id DESC
         LIMIT {$limit} OFFSET {$offset}"
    );
    $idStr = static function ($v) {
        $n = (int) ($v ?? 0);
        return $n > 0 ? (string) $n : '';
    };
    $statusData = apiMobileQuotationStatusData($conn);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $sym = trim((string) ($row['cust_currency_symbol'] ?? ''));
            if ($sym === '') {
                $sym = '₹';
            }
            $gt = round((float) ($row['grand_total'] ?? 0));
            $soId = (int) ($row['sales_order_id'] ?? 0);
            $stId = (int) ($row['sales_status_id'] ?? 0);
            $stRow = $statusData['all'][$stId] ?? [];
            $stName = (string) ($stRow['name'] ?? '');
            $stColor = (string) (($stRow['color'] ?? '') !== '' ? $stRow['color'] : '#c19a9a');
            $phone = (string) (($row['phone'] ?? '') !== '' ? $row['phone'] : ($row['cust_phone'] ?? ''));
            $items[] = [
                'id'                  => (string) ($row['id'] ?? ''),
                'company_name'        => (string) ($row['company_name'] ?? ''),
                'quotation_no'        => (string) ($row['quotation_no'] ?? ''),
                'quotation_date'      => (string) ($row['quotation_date'] ?? ''),
                'customer_id'         => $idStr($row['customer_id'] ?? 0),
                'customer_name'       => (string) ($row['customer_name'] ?? ''),
                'contact_person_name' => (string) (($row['contact_person'] ?? '') !== '' ? $row['contact_person'] : ($row['cust_contact_person'] ?? '')),
                'phone'               => $phone,
                'mobile_no'           => $phone,
                'team_person_name'    => (string) ($row['team_person_name'] ?? ''),
                'grand_total'         => $sym . ' ' . number_format($gt, 0, '.', ''),
                'sales_status_id'     => $idStr($row['sales_status_id'] ?? 0),
                'sales_status_name'   => $stName,
                'sales_status_color'  => $stColor,
                'sales_status_text_color' => apiMobileSalesStatusTextColor($stRow),
                'status_label'        => $stName,
                'total_items'         => (string) ((int) ($row['total_items'] ?? 0)),
                'sales_order_id'      => $idStr($soId),
                'is_edit'             => $soId > 0 ? 'false' : 'true',
                'is_revise'           => false,
                'is_repeat'           => false,
                'next_status'         => apiMobileQuotationNextStatus($conn, $stId),
                'pdf_url'             => getQuotationPdfUrl($row['pdf_url'] ?? ''),
            ];
        }
    }
    apiJson(true, 'Your Quotation List.', [
        'total'       => (string) $total,
        'perPage'     => (string) $limit,
        'currentPage' => (string) $page,
        'totalPage'   => (string) $totalPage,
        'items'       => $items,
    ]);
}

function apiMobileQuotationDetail(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'quotation', 'view', 'quotation', 'view');
    require_once __DIR__ . '/quotation_helper.php';
    $id = (int) ($input['id'] ?? 0);
    $row = getQuotationRow($id);
    if (!$row || !dbIsStatusActive($row['status'] ?? 0)) {
        apiJson(false, 'Quotation not found.', null, 404);
    }

    $conn = getDBConnection();
    $custId = (int) ($row['customer_id'] ?? 0);
    $cust = [];
    if ($custId > 0) {
        $cres = $conn->query(
            "SELECT c.*, mc.name AS country_name, mc.code AS country_code,
                    ms.name AS state_name, mci.name AS city_name
             FROM customers c
             LEFT JOIN master_countries mc ON mc.id = c.country_id
             LEFT JOIN master_states ms ON ms.id = c.state_id
             LEFT JOIN master_cities mci ON mci.id = c.city_id
             WHERE c.id = {$custId} LIMIT 1"
        );
        if ($cres && ($cr = $cres->fetch_assoc())) {
            $cust = $cr;
        }
    }

    $countryName = trim((string) ($cust['country_name'] ?? ''));
    $countryCode = trim((string) ($cust['country_code'] ?? ''));
    $isIndia = ($countryName === '' && $countryCode === '')
        ? true
        : (strtolower($countryName) === 'india' || strtoupper($countryCode) === 'IN');

    $idStr = static function ($v) {
        $n = (int) ($v ?? 0);
        return $n > 0 ? (string) $n : '';
    };

    $rawItems = getQuotationItems($id);
    $productMap = [];
    $productIds = array_values(array_unique(array_filter(array_map(static function ($it) {
        return (int) ($it['product_id'] ?? 0);
    }, $rawItems))));
    if ($productIds !== []) {
        $pres = $conn->query(
            'SELECT id, product_category_id, product_subcategory_id, product_tax_id,
                    order_unit_id, display_unit_id, attachment
             FROM master_products WHERE id IN (' . implode(',', $productIds) . ')'
        );
        if ($pres) {
            while ($pr = $pres->fetch_assoc()) {
                $productMap[(int) $pr['id']] = $pr;
            }
        }
    }
    $qItems = [];
    $totalQty = 0.0;
    $totalTaxable = 0.0;
    $totalGst = 0.0;
    $totalSub = 0.0;
    $dispOrder = 1;

    foreach ($rawItems as $it) {
        $qty = (float) ($it['qty'] ?? 0);
        $listPrice = (float) ($it['price'] ?? 0);
        $rate = (float) ($it['rate'] ?? 0);
        if ($listPrice <= 0) {
            $listPrice = $rate;
        }
        if ($rate <= 0) {
            $rate = $listPrice;
        }
        $discPct = (float) ($it['discount_percentage'] ?? ($it['discount_pct'] ?? 0));
        $discAmt = (float) ($it['discount_flat'] ?? ($it['discount_amount'] ?? 0));
        $taxable = (float) ($it['taxable_amount'] ?? 0);
        if ($taxable <= 0 && $listPrice <= 0) {
            $taxable = (float) ($it['amount'] ?? ($qty * $rate));
        }
        $gstPct = $isIndia ? (float) ($it['gst_rate'] ?? ($it['gst_pct'] ?? 0)) : 0.0;
        $gstAmt = $isIndia ? (float) ($it['tax_amount'] ?? ($it['gst_amount'] ?? 0)) : 0.0;
        $sub = $taxable + $gstAmt;

        $totalQty += $qty;
        $totalTaxable += $taxable;
        $totalGst += $gstAmt;
        $totalSub += $sub;

        $pName = (string) ($it['product_name'] ?? '');
        $vName = (string) ($it['variant_name'] ?? '');
        $pCode = (string) ($it['product_code'] ?? '');
        $fullProd = implode(' - ', array_filter([$pName, $vName, $pCode], static function ($x) { return $x !== ''; }));
        $prod = $productMap[(int) ($it['product_id'] ?? 0)] ?? [];

        $qItems[] = [
            'item_id'                   => (string) ($it['id'] ?? ''),
            'product_id'                => $idStr($it['product_id'] ?? 0),
            'product_name'              => $pName,
            'product_description'       => (string) ($it['description'] ?? ($it['product_description'] ?? '')),
            'hsn_code'                  => (string) ($it['hsn'] ?? ''),
            'product_category_id'       => $idStr($prod['product_category_id'] ?? 0),
            'product_sub_category_id'   => $idStr($prod['product_subcategory_id'] ?? 0),
            'product_tax_id'            => $idStr($prod['product_tax_id'] ?? 0),
            'unit_id'                   => $idStr($prod['order_unit_id'] ?? 0),
            'display_unit_id'           => $idStr($prod['display_unit_id'] ?? 0),
            'attachment'                => (string) ($prod['attachment'] ?? ''),
            'platform'                  => (string) ($it['platform'] ?? ''),
            'status'                    => 'active',
            'id'                        => (string) ($it['id'] ?? ''),
            'product_code'              => $pCode,
            'product_variant_id'        => $idStr($it['variant_id'] ?? ($it['product_variant_id'] ?? 0)),
            'variant_name'              => $vName,
            'product_variant_price_id'  => $idStr($it['product_variant_price_id'] ?? 0),
            'price'                     => (string) $listPrice,
            'product_weight'            => (string) ($it['product_weight'] ?? '0'),
            'inner_pack_qty'            => (string) ($it['inner_pack_qty'] ?? '0'),
            'outer_pack_qty'            => (string) ($it['outer_pack_qty'] ?? '0'),
            'including_gst'             => (string) ($it['including_gst'] ?? '0'),
            'display_unit_name'         => (string) ($it['unit'] ?? ''),
            'gst'                       => (string) $gstPct,
            'discount'                  => (string) $discPct,
            'price_list_product_id'     => $idStr($it['price_list_product_id'] ?? 0),
            'quantity'                  => (string) ($it['unit'] ?? ''),
            'tax_type'                  => 'product_wise',
            'is_quantity_decimal'       => '0',
            'base_price'                => (string) $rate,
            'original_price'            => (string) $rate,
            'discounted_selling_price'  => number_format($rate, 2, '.', ''),
            'price_gst_amount'          => '0',
            'gst_amount'                => number_format($gstAmt, 2, '.', ''),
            'rate_in_amount'            => number_format($rate, 2, '.', ''),
            'amount'                    => number_format($taxable, 2, '.', ''),
            'taxable_amount'            => number_format($taxable, 2, '.', ''),
            'sub_total'                 => number_format($sub, 2, '.', ''),
            'product'                   => $fullProd !== '' ? $fullProd : $pName,
            'quotation_item_id'         => (string) ($it['id'] ?? ''),
            'sales_order_item_id'       => '',
            'sales_order_id'            => '',
            'display_order'             => (string) ($dispOrder++),
            'outer_quantity'            => '1',
            'inner_quantity'            => '1',
            'loose_quantity'            => '0',
            'kg_quantity'               => '1',
            'unit'                      => (string) ($it['unit'] ?? ''),
            'item_quantity'             => number_format($qty, 2, '.', ''),
            'remaining_quantity'        => '0',
            'price_in_amount'           => (string) $rate,
            'discount_flat'             => (string) $discAmt,
            'discount_percentage'       => (string) $discPct,
            'gst_in_percentage'         => number_format($gstPct, 2, '.', ''),
        ];
    }

    $transportCharge = (float) ($row['transport_charges'] ?? 0);
    $packingCharge = (float) ($row['freight_charges'] ?? 0);
    $storedGrand = (float) ($row['grand_total'] ?? 0);
    $grandTotal = $storedGrand > 0
        ? $storedGrand
        : round($totalTaxable + $totalGst + $transportCharge + $packingCharge);
    $storedTaxable = (float) ($row['taxable_total'] ?? 0);
    if ($storedTaxable > 0) {
        $totalTaxable = $storedTaxable;
    }
    $storedGst = (float) ($row['tax_total'] ?? 0);
    if ($storedGst > 0) {
        $totalGst = $storedGst;
    }

    $tcId = (int) ($row['terms_condition_id'] ?? 0);
    $tcTitle = '';
    if ($tcId > 0) {
        $tcRes = @$conn->query("SELECT name FROM master_terms_conditions WHERE id = {$tcId} LIMIT 1");
        if ($tcRes && ($tcr = $tcRes->fetch_assoc())) {
            $tcTitle = (string) ($tcr['name'] ?? '');
        }
    }

    $plId = (int) ($cust['price_list_id'] ?? 0);
    $plTitle = '';
    if ($plId > 0) {
        $plRes = @$conn->query(
            "SELECT title, price_list_no FROM price_list WHERE id = {$plId} AND deleted_at IS NULL LIMIT 1"
        );
        if ($plRes && ($plr = $plRes->fetch_assoc())) {
            $plTitle = trim((string) ($plr['title'] ?? ''));
            if ($plTitle === '') {
                $plTitle = trim((string) ($plr['price_list_no'] ?? ''));
            }
        } else {
            $plId = 0;
        }
    }

    $tbId = (int) ($row['transport_by_id'] ?? 0);
    $tbName = (string) ($row['transport_by_name'] ?? '');
    $tdId = (int) ($row['transport_details_id'] ?? 0);
    $tdName = (string) ($row['transport_details_name'] ?? '');

    $statusId = (int) ($row['sales_status_id'] ?? 0);
    $statusRow = apiMobileQuotationStatusData($conn)['all'][$statusId] ?? [];
    $statusName = (string) ($statusRow['name'] ?? '');
    $statusColor = (string) (($statusRow['color'] ?? '') !== '' ? $statusRow['color'] : '#c19a9a');

    apiJson(true, 'Quotation detail retrieved successfully.', [
        'id'                             => (string) ($row['id'] ?? $id),
        'company_quantity'               => 'qty',
        'quotation_no'                   => (string) ($row['quotation_no'] ?? ''),
        'quotation_date'                 => (string) ($row['quotation_date'] ?? ''),
        'sales_order_id'                 => $idStr($row['sales_order_id'] ?? 0),
        'customer_id'                    => $idStr($custId),
        'customer'                       => [
            'id'                  => $idStr($custId),
            'customer_name'       => (string) ($cust['customer_name'] ?? ($row['customer_name'] ?? '')),
            'client_code'         => (string) ($cust['customer_code'] ?? ''),
            'contact_person_name' => (string) ($cust['contact_person'] ?? ($row['contact_person'] ?? '')),
            'email'               => (string) ($cust['email'] ?? ''),
            'mobile_number'       => (string) ($cust['phone'] ?? ($row['phone'] ?? '')),
            'address'             => (string) ($cust['address'] ?? ($row['address'] ?? '')),
            'country_id'          => $idStr($cust['country_id'] ?? 0),
            'country'             => $countryName,
            'state_id'            => $idStr($cust['state_id'] ?? 0),
            'state'               => (string) ($cust['state_name'] ?? ''),
            'city_id'             => $idStr($cust['city_id'] ?? 0),
            'city'                => (string) ($cust['city_name'] ?? ''),
            'gst_number'          => (string) ($cust['gstin'] ?? ($row['gstin'] ?? '')),
        ],
        'contact_person_name'            => (string) ($row['contact_person'] ?? ($cust['contact_person'] ?? '')),
        'phone'                          => (string) ($row['phone'] ?? ($cust['phone'] ?? '')),
        'state'                          => (string) ($cust['state_name'] ?? ''),
        'gst_no'                         => (string) ($row['gstin'] ?? ($cust['gstin'] ?? '')),
        'address'                        => (string) ($row['address'] ?? ($cust['address'] ?? '')),
        'shipping_address'               => (string) ($row['shipping_address'] ?? ''),
        'billing_address'                => (string) ($row['billing_address'] ?? ''),
        'term_condition_id'              => $idStr($tcId),
        'term_condition'                 => [
            'id'    => $idStr($tcId),
            'title' => $tcTitle,
        ],
        'term_and_condition'             => (string) ($row['terms_conditions'] ?? ''),
        'price_list_id'                  => $idStr($plId),
        'price_list'                     => [
            'id'   => $idStr($plId),
            'name' => $plTitle,
        ],
        'transport_by_id'                => $idStr($tbId),
        'transport_by'                   => [
            'id'   => $idStr($tbId),
            'name' => $tbName,
        ],
        'transport_details_id'           => $idStr($tdId),
        'transport_detail'               => [
            'id'   => $idStr($tdId),
            'name' => $tdName,
        ],
        'cash_discount_percentage'       => (string) ($row['cash_discount_percentage'] ?? '0'),
        'cash_discount_amount'           => number_format((float) ($row['cash_discount_amount'] ?? 0), 2, '.', ''),
        'additional_discount_percentage' => (string) ($row['additional_discount_percentage'] ?? '0'),
        'additional_discount_amount'     => number_format((float) ($row['additional_discount_amount'] ?? 0), 2, '.', ''),
        'packing_forwarding_charge'      => (string) $packingCharge,
        'transport_charge'               => (string) $transportCharge,
        'total_taxable'                  => number_format($totalTaxable, 2, '.', ''),
        'is_gst_applicable'              => $isIndia ? '1' : '0',
        'gst_amount'                     => number_format($totalGst, 2, '.', ''),
        'is_tcs_applicable'              => ((int) ($row['is_tcs_applicable'] ?? 0) === 1) ? '1' : '0',
        'tcs_amount'                     => number_format((float) ($row['tcs_amount'] ?? 0), 2, '.', ''),
        'round_off'                      => number_format((float) ($row['round_off'] ?? 0), 2, '.', ''),
        'grand_total'                    => number_format($grandTotal, 2, '.', ''),
        'master_quantity'                => number_format($totalQty, 2, '.', ''),
        'master_amount'                  => number_format($totalTaxable, 2, '.', ''),
        'master_taxable_amount'          => number_format($totalTaxable, 2, '.', ''),
        'master_gst_amount'              => number_format($totalGst, 2, '.', ''),
        'master_sub_total'               => number_format($totalSub, 2, '.', ''),
        'regards'                        => (string) ($row['regards'] ?? ''),
        'notes'                          => (string) ($row['remarks'] ?? ''),
        'latitude'                       => (string) ($row['latitude'] ?? ''),
        'longitude'                      => (string) ($row['longitude'] ?? ''),
        'sales_status_id'                => $idStr($statusId),
        'sales_status'                   => [
            'id'           => $idStr($statusId),
            'statusname'   => $statusName,
            'status_color' => $statusColor,
            'status_text_color' => apiMobileSalesStatusTextColor($statusRow),
            'is_revise'    => false,
            'is_repeat'    => false,
        ],
        'created_by'                     => $idStr($row['created_by'] ?? 0),
        'created_type'                   => 'team',
        'created_by_name'                => (string) ($row['created_by_name'] ?? ''),
        'updated_by'                     => $idStr($row['updated_by'] ?? 0),
        'updated_type'                   => 'team',
        'updated_by_name'                => (string) ($row['updated_by_name'] ?? ''),
        'quotation_items'                => $qItems,
        'next_status'                    => apiMobileQuotationNextStatus($conn, $statusId),
        'pdf_url'                        => getQuotationPdfUrl($row['pdf_url'] ?? ''),
    ]);
}

/**
 * App sends plain text with \n; the web editor expects HTML.
 */
function apiMobilePlainToHtml($text)
{
    $text = trim((string) $text);
    if ($text === '' || $text !== strip_tags($text)) {
        return $text;
    }
    return '<p>' . nl2br(htmlspecialchars($text), false) . '</p>';
}

function apiMobileQuotationAddEdit(array $input)
{
    $auth = apiMobileAuth(true);
    $id = (int) ($input['edit_id'] ?? ($input['id'] ?? 0));
    apiMobileRequireAppOrWeb($auth, 'quotation', $id > 0 ? 'update' : 'add', 'quotation', $id > 0 ? 'edit' : 'add');
    require_once __DIR__ . '/quotation_helper.php';

    if ($id > 0) {
        $existing = getQuotationRow($id);
        if (!$existing || !canAccessQuotationRecord($existing) || !dbIsStatusActive($existing['status'] ?? 0)) {
            apiJson(false, 'Quotation not found.', null, 404);
        }
        if (isQuotationExpired($existing)) {
            apiJson(false, 'Expired quotation cannot be edited.', null, 400);
        }
    }

    $tracking = $id <= 0 ? apiMobileRequireTrackingLocation($input) : null;

    $data = [
        'quotation_date'                 => (string) ($input['quotation_date'] ?? ''),
        'customer_id'                    => (int) ($input['customer_id'] ?? 0),
        'inquiry_id'                     => (int) ($input['inquiry_id'] ?? 0),
        'terms_condition_id'             => (int) ($input['term_condition_id'] ?? ($input['terms_condition_id'] ?? 0)),
        'transport_by_id'                => (int) ($input['transport_by_id'] ?? 0),
        'transport_details_id'           => (int) ($input['transport_details_id'] ?? 0),
        'gstin'                          => (string) ($input['gst_no'] ?? ''),
        'apply_gst'                      => (string) ($input['is_gst_applicable'] ?? '1') === '1' ? '1' : '0',
        'billing_address'                => (string) ($input['billing_address'] ?? ''),
        'shipping_address'               => (string) ($input['shipping_address'] ?? ''),
        'cash_discount_percentage'       => (float) ($input['cash_discount_percentage'] ?? 0),
        'cash_discount_amount'           => (float) ($input['cash_discount_amount'] ?? 0),
        'additional_discount_percentage' => (float) ($input['additional_discount_percentage'] ?? 0),
        'additional_discount_amount'     => (float) ($input['additional_discount_amount'] ?? 0),
        'freight_charges'                => (float) ($input['packing_forwarding_charge'] ?? 0),
        'transport_charges'              => (float) ($input['transport_charge'] ?? 0),
        'is_tcs_applicable'              => (string) ($input['is_tcs_applicable'] ?? '0') === '1' ? '1' : '0',
        'tcs_amount'                     => (float) ($input['tcs_amount'] ?? 0),
        'remarks'                        => apiMobilePlainToHtml($input['notes'] ?? ($input['remarks'] ?? '')),
        'regards'                        => apiMobilePlainToHtml($input['regards'] ?? ''),
        'product_id'                     => [],
        'variant_id'                     => [],
        'description'                    => [],
        'hsn'                            => [],
        'unit'                           => [],
        'qty'                            => [],
        'price'                          => [],
        'discount_flat'                  => [],
        'discount_percentage'            => [],
        'gst_rate'                       => [],
    ];
    if ($id > 0) {
        $data['quotation_no'] = (string) ($existing['quotation_no'] ?? '');
    }

    $products = $input['products'] ?? [];
    if (is_string($products)) {
        $products = json_decode($products, true);
    }
    foreach ((array) $products as $p) {
        $productId = is_array($p) ? (int) ($p['product_id'] ?? ($p['item_id'] ?? 0)) : 0;
        if ($productId <= 0) {
            continue;
        }
        $data['product_id'][]          = $productId;
        $data['variant_id'][]          = (int) ($p['product_variant_price_id'] ?? ($p['product_variant_id'] ?? ($p['variant_id'] ?? 0)));
        $data['description'][]         = (string) ($p['product_description'] ?? ($p['description'] ?? ''));
        $data['hsn'][]                 = (string) ($p['hsn_code'] ?? ($p['hsn'] ?? ''));
        $data['unit'][]                = (string) ($p['unit'] ?? '');
        $data['qty'][]                 = (float) ($p['quantity'] ?? ($p['qty'] ?? 1));
        $data['price'][]               = (float) ($p['price'] ?? 0);
        $data['discount_flat'][]       = (float) ($p['discount_flat'] ?? 0);
        $data['discount_percentage'][] = (float) ($p['discount_percentage'] ?? 0);
        $data['gst_rate'][]            = (float) ($p['gst_in_percentage'] ?? 0);
    }

    $result = saveQuotation($data, $id, (int) ($auth['id'] ?? 0));
    if (empty($result['ok'])) {
        apiJson(false, (string) ($result['error'] ?? 'Save failed.'), null, 400);
    }
    $savedId = (int) ($result['id'] ?? 0);

    $conn = getDBConnection();
    $esc = static function ($v) use ($conn) {
        $v = trim((string) ($v ?? ''));
        return $v === '' ? 'NULL' : ("'" . $conn->real_escape_string($v) . "'");
    };
    $conn->query(
        'UPDATE quotation SET latitude = ' . $esc($input['tracking_latitude'] ?? '')
        . ', longitude = ' . $esc($input['tracking_longitude'] ?? '')
        . ', tracking_address = ' . $esc($input['tracking_address'] ?? '')
        . ' WHERE id = ' . $savedId
    );
    if ($tracking) {
        apiMobileLogUserTracking((int) ($auth['id'] ?? 0), 30, $tracking[0], $tracking[1], $tracking[2],
            $input['current_datetime'] ?? '');
    }

    $saved = getQuotationRow($savedId);
    apiJson(true, $id > 0 ? 'Quotation updated successfully.' : 'Quotation created successfully.', [
        'id'             => $savedId,
        'quotation_no'   => (string) ($result['quotation_no'] ?? ''),
        'quotation_date' => (string) ($saved['quotation_date'] ?? ''),
        'pdf_url'        => getQuotationPdfUrl($saved['pdf_url'] ?? ''),
    ], 200, ['_int_id_keys' => ['id']]);
}

function apiMobileQuotationDelete(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'quotation', 'delete', 'quotation', 'delete');
    require_once __DIR__ . '/quotation_helper.php';
    $id = (int) ($input['delete_id'] ?? ($input['id'] ?? 0));
    if ($id <= 0) {
        apiJson(false, 'delete_id is required.', null, 422);
    }
    if (!softDeleteQuotation($id)) {
        apiJson(false, 'Quotation not found or already deleted.', null, 404);
    }
    apiJson(true, 'Quotation deleted successfully.', []);
}

function apiMobileQuotationApprove(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'quotation', 'update', 'quotation', 'edit');
    require_once __DIR__ . '/quotation_helper.php';
    $id = (int) ($input['id'] ?? 0);
    $nextStatusId = (int) ($input['next_status_id'] ?? 0);
    if ($id <= 0) {
        apiJson(false, 'id is required.', null, 422);
    }
    if ($nextStatusId <= 0) {
        apiJson(false, 'next_status_id is required.', null, 422);
    }
    $row = getQuotationRow($id);
    if (!$row || !canAccessQuotationRecord($row) || !dbIsStatusActive($row['status'] ?? 0)) {
        apiJson(false, 'Quotation not found.', null, 404);
    }
    if (isQuotationExpired($row)) {
        apiJson(false, 'Expired quotation status cannot be changed.', null, 400);
    }

    $conn = getDBConnection();
    $statusData = apiMobileQuotationStatusData($conn);
    if (!in_array($nextStatusId, $statusData['flow'], true)) {
        apiJson(false, 'Invalid next_status_id.', null, 422);
    }
    if ($nextStatusId === (int) ($row['sales_status_id'] ?? 0)) {
        apiJson(false, 'Quotation is already in this status.', null, 400);
    }
    $statusName = strtolower((string) ($statusData['all'][$nextStatusId]['name'] ?? ''));
    if (strpos($statusName, 'order generat') !== false) {
        apiJson(false, 'Create a sales order from this quotation to mark it as Order Generated.', null, 400);
    }

    $sets = [
        'sales_status_id = ' . $nextStatusId,
        'updated_by = ' . (int) ($auth['id'] ?? 0),
    ];
    if (strpos($statusName, 'approv') !== false) {
        $sets[] = 'is_approved = 1';
    }
    if (!$conn->query('UPDATE quotation SET ' . implode(', ', $sets) . ' WHERE id = ' . $id)) {
        apiJson(false, 'Failed to update quotation status.', null, 500);
    }

    $newStatus = $statusData['all'][$nextStatusId];
    apiJson(true, 'Quotation status updated successfully.', [
        'id'              => $id,
        'quotation_no'    => (string) ($row['quotation_no'] ?? ''),
        'sales_status_id' => (string) $nextStatusId,
        'sales_status'    => [
            'id'           => (string) $nextStatusId,
            'statusname'   => (string) ($newStatus['name'] ?? ''),
            'status_color' => (string) (($newStatus['color'] ?? '') !== '' ? $newStatus['color'] : '#c19a9a'),
            'status_text_color' => apiMobileSalesStatusTextColor($newStatus),
        ],
        'next_status'     => apiMobileQuotationNextStatus($conn, $nextStatusId),
    ], 200, ['_top_int_id_keys' => ['id']]);
}

/* ===== Sales Order v2 ===== */

function apiMobileSalesOrderList(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'sales_orders', 'view', 'sales_orders', 'view');
    require_once __DIR__ . '/sales_order_helper.php';
    ensureSalesOrderTables();
    if (!isset($input['per_page']) && !isset($input['limit'])) {
        $input['per_page'] = 10;
    }
    list($page, $limit, $offset) = apiMobilePageLimit($input);
    $conn = getDBConnection();
    $search = trim((string) ($input['search'] ?? ''));
    $from = trim((string) ($input['from_date'] ?? ''));
    $to = trim((string) ($input['to_date'] ?? ''));
    $statusId = (int) ($input['filter_by_status'] ?? $input['sales_status_id'] ?? $input['status_id'] ?? 0);
    $status = trim((string) ($input['status'] ?? ''));
    $teamPersonId = (int) ($input['team_person_id'] ?? 0);
    $where = ["s.status = 'active'"];
    $isProductionView = function_exists('isProductionRole') && isProductionRole();
    if ($isProductionView) {
        $pendingId = getPendingSalesStatusId();
        if ($pendingId <= 0) {
            $pendingId = getSalesStatusIdByName('Open');
        }
        $where[] = $pendingId > 0 ? 's.sales_status_id = ' . (int) $pendingId : '1=0';
    } elseif (!(function_exists('isAdmin') && isAdmin())) {
        if (!(function_exists('canAccess') && canAccess('sales_orders', 'all_data'))) {
            if (function_exists('teamScopeSql')) {
                $where[] = teamScopeSql('s.created_by');
            } else {
                $where[] = 's.created_by = ' . (int) ($auth['id'] ?? 0);
            }
        }
    }
    if ($teamPersonId > 0) {
        $where[] = 's.created_by = ' . $teamPersonId;
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
        $where[] = "s.sales_order_date >= '" . $conn->real_escape_string($from) . "'";
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
        $where[] = "s.sales_order_date <= '" . $conn->real_escape_string($to) . "'";
    }
    if ($search !== '') {
        $like = apiMobileEscLike($conn, $search);
        $where[] = "(s.sales_order_no LIKE '{$like}' OR s.customer_name LIKE '{$like}' OR s.phone LIKE '{$like}')";
    }
    $chartWhereSql = implode(' AND ', $where);
    if ($statusId > 0) {
        $where[] = 's.sales_status_id = ' . $statusId;
    } elseif ($status !== '' && strtolower($status) !== 'all' && ctype_digit($status)) {
        $where[] = 's.sales_status_id = ' . (int) $status;
    }
    $whereSql = implode(' AND ', $where);
    $total = 0;
    $tres = $conn->query("SELECT COUNT(*) AS c FROM sales_orders s WHERE {$whereSql}");
    if ($tres && ($t = $tres->fetch_assoc())) {
        $total = (int) $t['c'];
    }
    $totalPage = $limit > 0 ? (int) ceil($total / $limit) : 1;

    $items = [];
    $res = $conn->query(
        "SELECT s.*,
                quo.quotation_no,
                c.contact_person AS cust_contact_person,
                c.phone AS cust_phone,
                mc.currency_symbol AS cust_currency_symbol,
                u.full_name AS team_person_name,
                (SELECT d.expected_dispatch_date FROM dispatch d
                  WHERE d.sales_order_id = s.id AND d.status = 'active' AND d.expected_dispatch_date IS NOT NULL
                  ORDER BY d.id DESC LIMIT 1) AS expected_dispatch_date,
                (SELECT COUNT(*) FROM sales_order_items si WHERE si.sales_order_id = s.id) AS total_items
         FROM sales_orders s
         LEFT JOIN quotation quo ON quo.id = s.quotation_id
         LEFT JOIN customers c ON c.id = s.customer_id
         LEFT JOIN master_countries mc ON mc.id = c.country_id
         LEFT JOIN users u ON u.id = s.created_by
         WHERE {$whereSql}
         ORDER BY s.id DESC
         LIMIT {$limit} OFFSET {$offset}"
    );
    $idStr = static function ($v) {
        $n = (int) ($v ?? 0);
        return $n > 0 ? (string) $n : '';
    };
    $statusData = apiMobileQuotationStatusData($conn);
    $canEdit = !$isProductionView && function_exists('canAccess') && canAccess('sales_orders', 'edit');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $sym = trim((string) ($row['cust_currency_symbol'] ?? ''));
            if ($sym === '') {
                $sym = '₹';
            }
            $amount = $sym . ' ' . number_format(round((float) ($row['grand_total'] ?? 0)), 0, '.', '');
            $stId = (int) ($row['sales_status_id'] ?? 0);
            $stRow = $statusData['all'][$stId] ?? [];
            $stName = (string) ($stRow['name'] ?? '');
            $stColor = (string) (($stRow['color'] ?? '') !== '' ? $stRow['color'] : '#c19a9a');
            $phone = (string) (($row['phone'] ?? '') !== '' ? $row['phone'] : ($row['cust_phone'] ?? ''));
            $soDate = (string) ($row['sales_order_date'] ?? '');
            $teamName = (string) ($row['team_person_name'] ?? '');
            $items[] = [
                'id'                     => (string) ($row['id'] ?? ''),
                'quotation_id'           => $idStr($row['quotation_id'] ?? 0),
                'sales_order_no'         => (string) ($row['sales_order_no'] ?? ''),
                'sales_order_date'       => $soDate,
                'expected_dispatch_date' => (string) (($row['expected_dispatch_date'] ?? '') !== '' ? $row['expected_dispatch_date'] : $soDate),
                'quotation_no'           => (string) ($row['quotation_no'] ?? ''),
                'team_person_name'       => $teamName,
                'grand_total'            => $amount,
                'order_amount'           => $amount,
                'customer_id'            => $idStr($row['customer_id'] ?? 0),
                'customer_name'          => (string) ($row['customer_name'] ?? ''),
                'contact_person_name'    => (string) ($row['cust_contact_person'] ?? ''),
                'phone'                  => $phone,
                'mobile_no'              => $phone,
                'sales_status_id'        => $idStr($stId),
                'sales_status_name'      => $stName,
                'sales_status_color'     => $stColor,
                'sales_status_text_color' => apiMobileSalesStatusTextColor($stRow),
                'status_label'           => $stName,
                'total_items'            => (string) ((int) ($row['total_items'] ?? 0)),
                'status'                 => (string) ($row['status'] ?? ''),
                'created_by'             => $idStr($row['created_by'] ?? 0),
                'created_by_name'        => $teamName,
                'is_edit'                => $canEdit ? 'true' : 'false',
                'is_revise'              => false,
                'is_repeat'              => false,
                'next_status'            => apiMobileSalesOrderNextStatus($conn, $stId),
            ];
        }
    }
    $statusCounts = [];
    $cres = $conn->query(
        "SELECT s.sales_status_id, COUNT(*) AS c FROM sales_orders s
         WHERE {$chartWhereSql} GROUP BY s.sales_status_id"
    );
    if ($cres) {
        while ($cr = $cres->fetch_assoc()) {
            $statusCounts[(int) $cr['sales_status_id']] = (int) $cr['c'];
        }
    }
    $chartData = [];
    foreach ($statusData['order_flow'] as $flowId) {
        $st = $statusData['all'][$flowId] ?? [];
        $chartData[] = [
            'sales_status_id' => (string) $flowId,
            'status_name'     => (string) ($st['name'] ?? ''),
            'status_color'    => (string) (($st['color'] ?? '') !== '' ? $st['color'] : '#c19a9a'),
            'status_text_color' => apiMobileSalesStatusTextColor($st),
            'count'           => $statusCounts[$flowId] ?? 0,
        ];
    }

    apiJson(true, 'Your SalesOrder List.', [
        'total'       => (string) $total,
        'perPage'     => (string) $limit,
        'currentPage' => (string) $page,
        'totalPage'   => (string) $totalPage,
        'items'       => $items,
    ], 200, ['extraData' => ['chart_data' => $chartData]]);
}

function apiMobileSalesOrderDetail(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'sales_orders', 'view', 'sales_orders', 'view');
    require_once __DIR__ . '/sales_order_helper.php';
    $id = (int) ($input['id'] ?? ($input['sales_order_id'] ?? 0));
    $row = getSalesOrderRow($id);
    if (!$row || !dbIsStatusActive($row['status'] ?? 0) || !canAccessSalesOrderRecord($row)) {
        apiJson(false, 'Sales order not found.', null, 404);
    }

    $conn = getDBConnection();
    $idStr = static function ($v) {
        $n = (int) ($v ?? 0);
        return $n > 0 ? (string) $n : '';
    };
    $money = static function ($v) {
        return number_format((float) $v, 2, '.', '');
    };
    $num = static function ($v) {
        $s = rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
        return $s === '' || $s === '-0' ? '0' : $s;
    };

    $custId = (int) ($row['customer_id'] ?? 0);
    $cust = [];
    if ($custId > 0) {
        $cres = $conn->query(
            "SELECT c.*, mc.name AS country_name, mc.code AS country_code,
                    ms.name AS state_name, mci.name AS city_name
             FROM customers c
             LEFT JOIN master_countries mc ON mc.id = c.country_id
             LEFT JOIN master_states ms ON ms.id = c.state_id
             LEFT JOIN master_cities mci ON mci.id = c.city_id
             WHERE c.id = {$custId} LIMIT 1"
        );
        if ($cres && ($cr = $cres->fetch_assoc())) {
            $cust = $cr;
        }
    }
    $countryName = trim((string) ($cust['country_name'] ?? ''));
    $countryCode = trim((string) ($cust['country_code'] ?? ''));
    $isIndia = ($countryName === '' && $countryCode === '')
        ? true
        : (strtolower($countryName) === 'india' || strtoupper($countryCode) === 'IN');
    $applyGst = $isIndia && (int) ($row['apply_gst'] ?? 1) === 1;

    $quotationId = (int) ($row['quotation_id'] ?? 0);
    $quo = [];
    if ($quotationId > 0) {
        $qres = $conn->query("SELECT * FROM quotation WHERE id = {$quotationId} LIMIT 1");
        if ($qres && ($qr = $qres->fetch_assoc())) {
            $quo = $qr;
        }
    }

    $userNames = [];
    $userIds = array_values(array_unique(array_filter([
        (int) ($row['created_by'] ?? 0),
        (int) ($row['updated_by'] ?? 0),
    ])));
    if ($userIds !== []) {
        $ures = $conn->query('SELECT id, full_name FROM users WHERE id IN (' . implode(',', $userIds) . ')');
        if ($ures) {
            while ($ur = $ures->fetch_assoc()) {
                $userNames[(int) $ur['id']] = (string) ($ur['full_name'] ?? '');
            }
        }
    }

    $expectedDispatch = (string) ($row['sales_order_date'] ?? '');
    $dres = $conn->query(
        "SELECT expected_dispatch_date FROM dispatch
         WHERE sales_order_id = {$id} AND status = 'active' AND expected_dispatch_date IS NOT NULL
         ORDER BY id DESC LIMIT 1"
    );
    if ($dres && ($dr = $dres->fetch_assoc()) && !empty($dr['expected_dispatch_date'])) {
        $expectedDispatch = (string) $dr['expected_dispatch_date'];
    }

    $rawItems = getSalesOrderItems($id);
    if (!function_exists('getDispatchedQtyBySoItem')) {
        require_once __DIR__ . '/dispatch_helper.php';
    }
    $dispatched = getDispatchedQtyBySoItem($id);

    $productMap = [];
    $variantMap = [];
    $productIds = array_values(array_unique(array_filter(array_map(static function ($it) {
        return (int) ($it['product_id'] ?? 0);
    }, $rawItems))));
    $variantIds = array_values(array_unique(array_filter(array_map(static function ($it) {
        return (int) ($it['variant_id'] ?? 0);
    }, $rawItems))));
    if ($productIds !== []) {
        $pres = $conn->query(
            'SELECT id, name, code, product_category_id, product_subcategory_id, product_tax_id,
                    order_unit_id, display_unit_id, attachment
             FROM master_products WHERE id IN (' . implode(',', $productIds) . ')'
        );
        if ($pres) {
            while ($pr = $pres->fetch_assoc()) {
                $productMap[(int) $pr['id']] = $pr;
            }
        }
    }
    if ($variantIds !== []) {
        $vres = $conn->query(
            'SELECT id, name, code, weight, including_gst
             FROM master_product_variants WHERE id IN (' . implode(',', $variantIds) . ')'
        );
        if ($vres) {
            while ($vr = $vres->fetch_assoc()) {
                $variantMap[(int) $vr['id']] = $vr;
            }
        }
    }

    $soItems = [];
    $totalQty = 0.0;
    $totalAmount = 0.0;
    $totalTaxable = 0.0;
    $totalGst = 0.0;
    $totalSub = 0.0;
    $dispOrder = 1;
    foreach ($rawItems as $it) {
        $itemId = (int) ($it['id'] ?? 0);
        $qty = (float) ($it['qty'] ?? 0);
        $rate = (float) ($it['rate'] ?? 0);
        $taxable = (float) ($it['amount'] ?? ($qty * $rate));
        $gstPct = $applyGst ? (float) ($it['gst_rate'] ?? 0) : 0.0;
        $gstAmt = $applyGst ? (float) ($it['tax_amount'] ?? 0) : 0.0;
        $sub = $taxable + $gstAmt;
        $remaining = max(0, round($qty - (float) ($dispatched[$itemId] ?? 0), 2));

        $totalQty += $qty;
        $totalAmount += $rate;
        $totalTaxable += $taxable;
        $totalGst += $gstAmt;
        $totalSub += $sub;

        $prod = $productMap[(int) ($it['product_id'] ?? 0)] ?? [];
        $var = $variantMap[(int) ($it['variant_id'] ?? 0)] ?? [];
        $pName = (string) (($prod['name'] ?? '') !== '' ? $prod['name'] : ($it['product_name'] ?? ''));
        $vName = (string) ($var['name'] ?? '');
        $pCode = (string) (($var['code'] ?? '') !== '' ? $var['code'] : ($prod['code'] ?? ''));
        $fullProd = implode(' - ', array_filter([$pName, $vName, $pCode], static function ($x) {
            return $x !== '';
        }));
        $unit = (string) ($it['unit'] ?? '');

        $soItems[] = [
            'item_id'                  => (string) $itemId,
            'product_id'               => $idStr($it['product_id'] ?? 0),
            'product_name'             => $pName,
            'hsn_code'                 => (string) ($it['hsn'] ?? ''),
            'product_category_id'      => $idStr($prod['product_category_id'] ?? 0),
            'product_sub_category_id'  => $idStr($prod['product_subcategory_id'] ?? 0),
            'product_tax_id'           => $idStr($prod['product_tax_id'] ?? 0),
            'unit_id'                  => $idStr($prod['order_unit_id'] ?? 0),
            'display_unit_id'          => $idStr($prod['display_unit_id'] ?? 0),
            'attachment'               => ($prod['attachment'] ?? '') !== '' ? (string) $prod['attachment'] : null,
            'platform'                 => null,
            'status'                   => 'active',
            'id'                       => $idStr($it['variant_id'] ?? 0),
            'product_code'             => $pCode,
            'product_variant_id'       => $idStr($it['variant_id'] ?? 0),
            'variant_name'             => $vName,
            'product_variant_price_id' => $idStr($it['variant_id'] ?? 0),
            'price'                    => $num($rate),
            'product_weight'           => $num($var['weight'] ?? 0),
            'inner_pack_qty'           => '0',
            'outer_pack_qty'           => '0',
            'including_gst'            => (string) ((int) ($var['including_gst'] ?? 0)),
            'display_unit_name'        => $unit,
            'gst'                      => $num($gstPct),
            'description'              => '',
            'discount'                 => '0',
            'price_list_product_id'    => null,
            'quantity'                 => $unit !== '' ? strtolower($unit) : 'qty',
            'tax_type'                 => 'product_wise',
            'is_quantity_decimal'      => '0',
            'base_price'               => $num($rate),
            'original_price'           => $num($rate),
            'discounted_selling_price' => $num($rate),
            'price_gst_amount'         => '0',
            'gst_amount'               => $num($gstAmt),
            'rate_in_amount'           => $num($rate),
            'amount'                   => $num($rate),
            'taxable_amount'           => $num($taxable),
            'subtotal'                 => $num($sub),
            'product'                  => $fullProd !== '' ? $fullProd : $pName,
            'sales_order_item_id'      => (string) $itemId,
            'quotation_item_id'        => '',
            'sales_order_id'           => (string) $id,
            'display_order'            => (string) ($dispOrder++),
            'outer_quantity'           => '1',
            'inner_quantity'           => '1',
            'loose_quantity'           => '0',
            'kg_quantity'              => $num($qty),
            'item_quantity'            => $num($qty),
            'remaining_quantity'       => $num($remaining),
            'discount_flat'            => '0',
            'discount_percentage'      => '0',
            'gst_in_percentage'        => $money($gstPct),
        ];
    }

    $transportCharge = (float) ($row['transport_charges'] ?? 0);
    $packingCharge = (float) ($row['freight_charges'] ?? 0);
    $storedGrand = (float) ($row['grand_total'] ?? 0);
    $grandTotal = $storedGrand > 0 ? $storedGrand : round($totalSub + $transportCharge + $packingCharge);
    $roundOff = $grandTotal - ($totalSub + $transportCharge + $packingCharge);

    $tcId = (int) ($row['terms_condition_id'] ?? 0);
    $tcTitle = '';
    if ($tcId > 0) {
        $tcRes = $conn->query("SELECT name FROM master_terms_conditions WHERE id = {$tcId} LIMIT 1");
        if ($tcRes && ($tcr = $tcRes->fetch_assoc())) {
            $tcTitle = (string) ($tcr['name'] ?? '');
        }
    }

    $plId = (int) ($cust['price_list_id'] ?? 0);
    $plTitle = '';
    if ($plId > 0) {
        $plRes = $conn->query(
            "SELECT title, price_list_no FROM price_list WHERE id = {$plId} AND deleted_at IS NULL LIMIT 1"
        );
        if ($plRes && ($plr = $plRes->fetch_assoc())) {
            $plTitle = trim((string) ($plr['title'] ?? ''));
            if ($plTitle === '') {
                $plTitle = trim((string) ($plr['price_list_no'] ?? ''));
            }
        } else {
            $plId = 0;
        }
    }

    $masterIdByName = static function ($table, $name) use ($conn) {
        $name = trim((string) $name);
        if ($name === '') {
            return 0;
        }
        $res = $conn->query(
            'SELECT id FROM `' . $table . "` WHERE name = '" . $conn->real_escape_string($name) . "' LIMIT 1"
        );
        return ($res && ($r = $res->fetch_assoc())) ? (int) $r['id'] : 0;
    };
    $tbName = trim((string) ($row['transport_by'] ?? ''));
    $tdName = trim((string) ($row['transporter_detail'] ?? ''));
    $tbId = (int) ($quo['transport_by_id'] ?? 0);
    if ($tbId <= 0 || $tbName === '') {
        $tbId = $masterIdByName('master_transport_by', $tbName);
    }
    $tdId = (int) ($quo['transport_details_id'] ?? 0);
    if ($tdId <= 0 || $tdName === '') {
        $tdId = $masterIdByName('master_transporter_details', $tdName);
    }

    $statusId = (int) ($row['sales_status_id'] ?? 0);
    $statusRow = apiMobileQuotationStatusData($conn)['all'][$statusId] ?? [];
    $createdBy = (int) ($row['created_by'] ?? 0);
    $updatedBy = (int) ($row['updated_by'] ?? 0);
    $phone = (string) (($row['phone'] ?? '') !== '' ? $row['phone'] : ($cust['phone'] ?? ''));
    $gstNo = (string) (($row['gstin'] ?? '') !== '' ? $row['gstin'] : ($cust['gstin'] ?? ''));

    apiJson(true, 'Sales Order detail retrieved successfully.', [
        'id'                             => (string) $id,
        'quotation_id'                   => $idStr($quotationId),
        'quotation_no'                   => (string) ($quo['quotation_no'] ?? ''),
        'company_quantity'               => 'qty',
        'sales_order_no'                 => (string) ($row['sales_order_no'] ?? ''),
        'sales_order_date'               => (string) ($row['sales_order_date'] ?? ''),
        'expected_dispatch_date'         => $expectedDispatch,
        'customer_id'                    => $idStr($custId),
        'customer'                       => [
            'id'                  => $idStr($custId),
            'customer_name'       => (string) ($cust['customer_name'] ?? ($row['customer_name'] ?? '')),
            'client_code'         => (string) ($cust['customer_code'] ?? ''),
            'contact_person_name' => (string) ($cust['contact_person'] ?? ''),
            'email'               => (string) ($cust['email'] ?? ''),
            'mobile_number'       => (string) ($cust['phone'] ?? ''),
            'address'             => (string) ($cust['address'] ?? ''),
            'country_id'          => $idStr($cust['country_id'] ?? 0),
            'country'             => $countryName,
            'state_id'            => $idStr($cust['state_id'] ?? 0),
            'state'               => (string) ($cust['state_name'] ?? ''),
            'city_id'             => $idStr($cust['city_id'] ?? 0),
            'city'                => (string) ($cust['city_name'] ?? ''),
            'gst_number'          => (string) ($cust['gstin'] ?? ''),
        ],
        'contact_person_name'            => (string) ($cust['contact_person'] ?? ''),
        'phone'                          => $phone,
        'state'                          => (string) ($cust['state_name'] ?? ''),
        'gst_number'                     => $gstNo,
        'address'                        => (string) ($row['address'] ?? ''),
        'shipping_address'               => (string) ($row['shipping_address'] ?? ''),
        'billing_address'                => (string) ($row['billing_address'] ?? ''),
        'term_condition_id'              => $idStr($tcId),
        'term_condition'                 => [
            'id'    => $idStr($tcId),
            'title' => $tcTitle,
        ],
        'term_and_condition'             => (string) ($row['terms_conditions'] ?? ''),
        'price_list_id'                  => $idStr($plId),
        'price_list'                     => [
            'id'   => $idStr($plId),
            'name' => $plTitle,
        ],
        'transport_by_id'                => $idStr($tbId),
        'transport_by'                   => [
            'id'   => $idStr($tbId),
            'name' => $tbName,
        ],
        'transport_details_id'           => $idStr($tdId),
        'transport_detail'               => [
            'id'   => $idStr($tdId),
            'name' => $tdName,
        ],
        'cash_discount_percentage'       => $money($quo['cash_discount_percentage'] ?? 0),
        'cash_discount_amount'           => $money($quo['cash_discount_amount'] ?? 0),
        'additional_discount_percentage' => $money($quo['additional_discount_percentage'] ?? 0),
        'additional_discount_amount'     => $money($quo['additional_discount_amount'] ?? 0),
        'packing_forwarding_charge'      => $money($packingCharge),
        'transport_charge'               => $money($transportCharge),
        'total_taxable'                  => $money($totalTaxable + $transportCharge + $packingCharge),
        'is_gst_applicable'              => $applyGst ? '1' : '0',
        'gst_amount'                     => $money($totalGst),
        'is_tcs_applicable'              => ((int) ($quo['is_tcs_applicable'] ?? 0) === 1) ? '1' : '0',
        'tcs_amount'                     => $money($quo['tcs_amount'] ?? 0),
        'round_off'                      => $num($roundOff),
        'grand_total'                    => $money($grandTotal),
        'master_quantity'                => $money($totalQty),
        'master_amount'                  => $money($totalAmount),
        'master_taxable_amount'          => $money($totalTaxable + $transportCharge + $packingCharge),
        'master_gst_amount'              => $money($totalGst),
        'master_sub_total'               => $money($totalSub + $transportCharge + $packingCharge),
        'regards'                        => trim(strip_tags(str_ireplace(['<br>', '<br/>', '<br />', '</p><p>'], "\n", (string) ($quo['regards'] ?? '')))),
        'notes'                          => (string) ($row['remarks'] ?? ''),
        'latitude'                       => (string) ($quo['latitude'] ?? ''),
        'longitude'                      => (string) ($quo['longitude'] ?? ''),
        'sales_order_repeat'             => '',
        'sales_status_id'                => $idStr($statusId),
        'sales_status'                   => [
            'id'           => $idStr($statusId),
            'statusname'   => (string) ($statusRow['name'] ?? ''),
            'status_color' => (string) (($statusRow['color'] ?? '') !== '' ? $statusRow['color'] : '#c19a9a'),
            'status_text_color' => apiMobileSalesStatusTextColor($statusRow),
            'is_revise'    => false,
            'is_repeat'    => false,
        ],
        'status'                         => (string) ($row['status'] ?? ''),
        'created_by'                     => $idStr($createdBy),
        'created_type'                   => 'team',
        'created_by_name'                => (string) ($userNames[$createdBy] ?? ''),
        'updated_by'                     => $idStr($updatedBy),
        'updated_type'                   => 'team',
        'sales_order_items'              => $soItems,
        'next_status'                    => apiMobileSalesOrderNextStatus($conn, $statusId),
    ]);
}

function apiMobileSalesOrderAddEdit(array $input)
{
    $auth = apiMobileAuth(true);
    $id = (int) ($input['edit_id'] ?? ($input['id'] ?? 0));
    apiMobileRequireAppOrWeb($auth, 'sales_orders', $id > 0 ? 'update' : 'add', 'sales_orders', $id > 0 ? 'edit' : 'add');
    require_once __DIR__ . '/sales_order_helper.php';

    $existing = null;
    if ($id > 0) {
        $existing = getSalesOrderRow($id);
        if (!$existing || !canAccessSalesOrderRecord($existing) || !dbIsStatusActive($existing['status'] ?? 0)) {
            apiJson(false, 'Sales order not found.', null, 404);
        }
    }

    $trackLat = trim((string) ($input['tracking_latitude'] ?? ($input['latitude'] ?? '')));
    $trackLng = trim((string) ($input['tracking_longitude'] ?? ($input['longitude'] ?? '')));
    if ($id <= 0) {
        if ($trackLat === '' || $trackLng === '') {
            apiJson(false, 'tracking_latitude and tracking_longitude are required.', null, 422);
        }
        if (!is_numeric($trackLat) || !is_numeric($trackLng)
            || abs((float) $trackLat) > 90 || abs((float) $trackLng) > 180) {
            apiJson(false, 'tracking_latitude and tracking_longitude must be valid coordinates.', null, 422);
        }
    }

    $conn = getDBConnection();
    $masterName = static function ($table, $masterId) use ($conn) {
        $masterId = (int) $masterId;
        if ($masterId <= 0) {
            return '';
        }
        $res = $conn->query('SELECT name FROM `' . $table . '` WHERE id = ' . $masterId . ' LIMIT 1');
        return ($res && ($r = $res->fetch_assoc())) ? (string) ($r['name'] ?? '') : '';
    };
    $transportBy = $masterName('master_transport_by', $input['transport_by_id'] ?? 0);
    if ($transportBy === '' && !is_array($input['transport_by'] ?? null)) {
        $transportBy = (string) ($input['transport_by'] ?? '');
    }
    $transporterDetail = $masterName('master_transporter_details', $input['transport_details_id'] ?? 0);
    if ($transporterDetail === '' && !is_array($input['transporter_detail'] ?? null)) {
        $transporterDetail = (string) ($input['transporter_detail'] ?? '');
    }

    $data = [
        'sales_order_date'   => (string) ($input['sales_order_date'] ?? ''),
        'customer_id'        => (int) ($input['customer_id'] ?? 0),
        'quotation_id'       => (int) ($input['quotation_id'] ?? 0),
        'inquiry_id'         => (int) ($input['inquiry_id'] ?? 0),
        'terms_condition_id' => (int) ($input['term_condition_id'] ?? ($input['terms_condition_id'] ?? 0)),
        'transport_by'       => $transportBy,
        'transporter_detail' => $transporterDetail,
        'gstin'              => (string) ($input['gst_no'] ?? ($input['gst_number'] ?? ($input['gstin'] ?? ''))),
        'apply_gst'          => (string) ($input['is_gst_applicable'] ?? ($input['apply_gst'] ?? '1')) === '1' ? '1' : '0',
        'billing_address'    => (string) ($input['billing_address'] ?? ''),
        'shipping_address'   => (string) ($input['shipping_address'] ?? ''),
        'freight_charges'    => (float) ($input['packing_forwarding_charge'] ?? ($input['freight_charges'] ?? 0)),
        'transport_charges'  => (float) ($input['transport_charge'] ?? ($input['transport_charges'] ?? 0)),
        'remarks'            => apiMobilePlainToHtml($input['notes'] ?? ($input['remarks'] ?? '')),
        'product_id'         => [],
        'variant_id'         => [],
        'hsn'                => [],
        'unit'               => [],
        'qty'                => [],
        'rate'               => [],
    ];
    if ($existing) {
        $data['sales_order_no'] = (string) ($existing['sales_order_no'] ?? '');
        $data['quotation_id'] = (int) ($existing['quotation_id'] ?? 0);
    } elseif (!empty($input['sales_order_no'])) {
        $data['sales_order_no'] = (string) $input['sales_order_no'];
    }

    $products = $input['products'] ?? ($input['items'] ?? []);
    if (is_string($products)) {
        $products = json_decode($products, true);
    }
    foreach ((array) $products as $p) {
        if (!is_array($p)) {
            continue;
        }
        $productId = (int) ($p['product_id'] ?? 0);
        if ($productId <= 0) {
            continue;
        }
        $data['product_id'][] = $productId;
        $data['variant_id'][] = (int) ($p['product_variant_price_id'] ?? ($p['product_variant_id'] ?? ($p['variant_id'] ?? 0)));
        $data['hsn'][]        = (string) ($p['hsn_code'] ?? ($p['hsn'] ?? ''));
        $data['unit'][]       = (string) ($p['unit'] ?? '');
        $data['qty'][]        = (float) ($p['quantity'] ?? ($p['qty'] ?? ($p['item_quantity'] ?? 1)));
        $data['rate'][]       = (float) ($p['rate_in_amount'] ?? ($p['price'] ?? ($p['rate'] ?? 0)));
    }

    $result = saveSalesOrder($data, $id, (int) ($auth['id'] ?? 0));
    if (empty($result['ok'])) {
        apiJson(false, (string) ($result['error'] ?? 'Save failed.'), null, 400);
    }
    if ($id <= 0) {
        apiMobileLogUserTracking(
            (int) ($auth['id'] ?? 0),
            27,
            $trackLat,
            $trackLng,
            $input['tracking_address'] ?? '',
            $input['current_datetime'] ?? ''
        );
    }
    apiJson(true, $id > 0 ? 'Sales order updated successfully.' : 'Sales order added successfully.', [
        'id' => (int) ($result['id'] ?? 0),
        'sales_order_no' => (string) ($result['sales_order_no'] ?? ''),
    ]);
}

function apiMobileSalesOrderDelete(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'sales_orders', 'delete', 'sales_orders', 'delete');
    require_once __DIR__ . '/sales_order_helper.php';
    $id = (int) ($input['delete_id'] ?? ($input['id'] ?? 0));
    if ($id <= 0) {
        apiJson(false, 'delete_id is required.', null, 422);
    }
    $row = getSalesOrderRow($id);
    if (!$row || !dbIsStatusActive($row['status'] ?? 0)) {
        apiJson(false, 'Sales order not found or already deleted.', null, 404);
    }
    $isAdm = function_exists('isAdmin') && isAdmin();
    if (!$isAdm && (int) ($row['created_by'] ?? 0) !== (int) ($auth['id'] ?? 0)) {
        apiJson(false, 'You can delete only your own sales orders.', null, 403);
    }
    if (!softDeleteSalesOrder($id)) {
        apiJson(false, 'Sales order not found or already deleted.', null, 404);
    }
    apiJson(true, 'Sales order deleted successfully.');
}

function apiMobileSalesOrderApprove(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'sales_orders', 'update', 'sales_orders', 'edit');
    require_once __DIR__ . '/sales_order_helper.php';
    $id = (int) ($input['id'] ?? ($input['sales_order_id'] ?? 0));
    $nextStatusId = (int) ($input['next_status_id'] ?? 0);
    if ($id <= 0) {
        apiJson(false, 'id is required.', null, 422);
    }
    if ($nextStatusId <= 0) {
        apiJson(false, 'next_status_id is required.', null, 422);
    }
    $row = getSalesOrderRow($id);
    if (!$row || !canAccessSalesOrderRecord($row) || !dbIsStatusActive($row['status'] ?? 0)) {
        apiJson(false, 'Sales order not found.', null, 404);
    }

    $conn = getDBConnection();
    $statusData = apiMobileQuotationStatusData($conn);
    $currentId = (int) ($row['sales_status_id'] ?? 0);
    if ($nextStatusId === $currentId) {
        apiJson(false, 'Sales order is already in this status.', null, 400);
    }
    $pos = array_search($currentId, $statusData['order_flow'], true);
    $expectedNextId = ($pos !== false && isset($statusData['order_flow'][$pos + 1]))
        ? (int) $statusData['order_flow'][$pos + 1]
        : 0;
    if ($expectedNextId <= 0 || $nextStatusId !== $expectedNextId) {
        apiJson(false, 'Invalid next_status_id for this sales order.', null, 422);
    }
    if ($nextStatusId !== getApproveSalesStatusId()) {
        apiJson(false, 'Only Approve status can be set from here.', null, 400);
    }

    $result = approveSalesOrder($id);
    if (empty($result['ok'])) {
        apiJson(false, (string) ($result['message'] ?? 'Unable to approve sales order.'), null, 400);
    }

    $newStatus = $statusData['all'][$nextStatusId] ?? [];
    apiJson(true, 'Sales order approved successfully.', [
        'id'              => (string) $id,
        'sales_order_no'  => (string) ($row['sales_order_no'] ?? ''),
        'sales_status_id' => (string) $nextStatusId,
        'sales_status'    => [
            'id'           => (string) $nextStatusId,
            'statusname'   => (string) ($newStatus['name'] ?? ''),
            'status_color' => (string) (($newStatus['color'] ?? '') !== '' ? $newStatus['color'] : '#c19a9a'),
            'status_text_color' => apiMobileSalesStatusTextColor($newStatus),
        ],
        'next_status'     => apiMobileSalesOrderNextStatus($conn, $nextStatusId),
    ]);
}

function apiMobileSalesOrderPdf(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'sales_orders', 'view', 'sales_orders', 'view');
    $id = (int) ($input['id'] ?? ($input['sales_order_id'] ?? 0));
    if ($id <= 0) {
        apiJson(false, 'id is required.', null, 422);
    }
    require_once __DIR__ . '/sales_order_helper.php';
    $row = getSalesOrderRow($id);
    if (!$row || !dbIsStatusActive($row['status'] ?? 0) || !canAccessSalesOrderRecord($row)) {
        apiJson(false, 'Sales order not found.', null, 404);
    }
    $withoutPrice = (string) ($input['without_price'] ?? '0') === '1';
    $abs = apiMobileGenerateDocumentPdf('sales_order', $id, $withoutPrice);
    apiJson(true, 'PDF generated successfully.', $abs + [
        'sales_order_no' => (string) ($row['sales_order_no'] ?? ''),
        'sales_order_id' => $id,
    ], 200, ['_int_id_keys' => ['sales_order_id']]);
}

function apiMobileQuotationPdf(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'quotation', 'view', 'quotation', 'view');
    $id = (int) ($input['id'] ?? ($input['quotation_id'] ?? 0));
    if ($id <= 0) {
        apiJson(false, 'id is required.', null, 422);
    }
    require_once __DIR__ . '/quotation_helper.php';
    $row = getQuotationRow($id);
    if (!$row || !dbIsStatusActive($row['status'] ?? 0) || !canAccessQuotationRecord($row)) {
        apiJson(false, 'Quotation not found.', null, 404);
    }
    $withoutPrice = (string) ($input['without_price'] ?? '0') === '1';
    $abs = apiMobileGenerateDocumentPdf('quotation', $id, $withoutPrice);
    apiJson(true, 'PDF generated successfully.', $abs + [
        'quotation_no' => (string) ($row['quotation_no'] ?? ''),
        'quotation_id' => $id,
    ], 200, ['_int_id_keys' => ['quotation_id']]);
}

/**
 * Generates and stores the PDF, returning pdf_url / filename / file_path; responds with 500 on failure.
 *
 * @return array{pdf_url:string,filename:string,file_path:string}
 */
function apiMobileGenerateDocumentPdf($type, $id, $withoutPrice)
{
    require_once __DIR__ . '/settings.php';
    require_once __DIR__ . '/letterhead_helper.php';
    require_once __DIR__ . '/document_pdf_helper.php';
    try {
        $abs = crmDocumentPdfGenerate($type, $id, $withoutPrice);
    } catch (Throwable $e) {
        apiJson(false, 'PDF generation failed: ' . $e->getMessage(), null, 500);
    }
    $rel = $abs !== '' ? crmDocumentPdfRelPath($abs) : '';
    if ($rel === '') {
        apiJson(false, 'PDF was not saved.', null, 500);
    }
    return [
        'pdf_url'   => app_full_url($rel),
        'filename'  => basename($abs),
        'file_path' => '/' . $rel,
    ];
}
