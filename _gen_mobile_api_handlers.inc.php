/* ===== Profile / App ===== */

function apiMobileGetProfile(array $input)
{
    $auth = apiMobileAuth(true);
    $uid = (int) ($auth['id'] ?? 0);
    $conn = getDBConnection();
    $res = $conn->query(
        "SELECT u.*, d.name AS department_name, ds.name AS designation_name
         FROM users u
         LEFT JOIN master_departments d ON d.id = u.department_id
         LEFT JOIN master_designations ds ON ds.id = u.designation_id
         WHERE u.id = " . $uid . " LIMIT 1"
    );
    $row = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    if (!$row) {
        apiJson(false, 'Profile not found.', null, 404);
    }
    apiJson(true, 'Profile fetched successfully.', [
        'id'               => (int) $row['id'],
        'username'         => (string) ($row['username'] ?? ''),
        'full_name'        => (string) ($row['full_name'] ?? ''),
        'employee_code'    => (string) ($row['employee_code'] ?? ''),
        'email'            => (string) ($row['email'] ?? ''),
        'phone'            => (string) ($row['phone'] ?? ''),
        'address'          => (string) ($row['address'] ?? ''),
        'country_id'       => (int) ($row['country_id'] ?? 0),
        'state_id'         => (int) ($row['state_id'] ?? 0),
        'city_id'          => (int) ($row['city_id'] ?? 0),
        'area_id'          => (int) ($row['area_id'] ?? 0),
        'department_id'    => (int) ($row['department_id'] ?? 0),
        'department_name'  => (string) ($row['department_name'] ?? ''),
        'designation_id'   => (int) ($row['designation_id'] ?? 0),
        'designation_name' => (string) ($row['designation_name'] ?? ''),
        'latitude'         => (string) ($row['last_latitude'] ?? ''),
        'longitude'        => (string) ($row['last_longitude'] ?? ''),
        'location_address' => (string) ($row['last_location_address'] ?? ''),
    ]);
}

function apiMobileUpdateProfile(array $input)
{
    $auth = apiMobileAuth(true);
    $uid = (int) ($auth['id'] ?? 0);
    $conn = getDBConnection();
    $fullName = trim((string) ($input['full_name'] ?? ''));
    $email = trim((string) ($input['email'] ?? ''));
    $phone = trim((string) ($input['phone'] ?? ''));
    $address = trim((string) ($input['address'] ?? ''));
    $countryId = (int) ($input['country_id'] ?? 0);
    $stateId = (int) ($input['state_id'] ?? 0);
    $cityId = (int) ($input['city_id'] ?? 0);
    $areaId = (int) ($input['area_id'] ?? 0);
    if ($fullName === '') {
        apiJson(false, 'full_name is required.', null, 422);
    }
    $ok = $conn->query(
        "UPDATE users SET
            full_name = '" . $conn->real_escape_string($fullName) . "',
            email = '" . $conn->real_escape_string($email) . "',
            phone = '" . $conn->real_escape_string($phone) . "',
            address = '" . $conn->real_escape_string($address) . "',
            country_id = " . $countryId . ",
            state_id = " . $stateId . ",
            city_id = " . $cityId . ",
            area_id = " . $areaId . ",
            updated_by = " . $uid . "
         WHERE id = " . $uid
    );
    if (!$ok) {
        apiJson(false, 'Failed to update profile.', null, 500);
    }
    apiMobileGetProfile($input);
}

function apiMobileAddCurrentLocation(array $input)
{
    $auth = apiMobileAuth(true);
    $uid = (int) ($auth['id'] ?? 0);
    $lat = trim((string) ($input['latitude'] ?? ''));
    $lng = trim((string) ($input['longitude'] ?? ''));
    $address = trim((string) ($input['address'] ?? ''));
    if ($lat === '' || $lng === '') {
        apiJson(false, 'latitude and longitude are required.', null, 422);
    }
    $conn = getDBConnection();
    $ok = $conn->query(
        "UPDATE users SET
            last_latitude = '" . $conn->real_escape_string($lat) . "',
            last_longitude = '" . $conn->real_escape_string($lng) . "',
            last_location_address = '" . $conn->real_escape_string($address) . "',
            last_location_at = NOW(),
            updated_by = " . $uid . "
         WHERE id = " . $uid
    );
    if (!$ok) {
        apiJson(false, 'Failed to save location.', null, 500);
    }
    apiJson(true, 'Location saved successfully.', [
        'latitude'  => $lat,
        'longitude' => $lng,
        'address'   => $address,
    ]);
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
    return [
        'id'               => (int) ($row['id'] ?? 0),
        'user_id'          => (int) ($row['user_id'] ?? 0),
        'attendance_date'  => (string) ($row['attendance_date'] ?? ''),
        'check_in'         => (string) ($row['check_in'] ?? ''),
        'check_out'        => (string) ($row['check_out'] ?? ''),
        'attendance_status'=> (string) ($row['attendance_status'] ?? ''),
        'remarks'          => (string) ($row['remarks'] ?? ''),
        'check_in_latitude'  => (string) ($row['check_in_latitude'] ?? ''),
        'check_in_longitude' => (string) ($row['check_in_longitude'] ?? ''),
        'check_in_address'   => (string) ($row['check_in_address'] ?? ''),
        'check_out_latitude' => (string) ($row['check_out_latitude'] ?? ''),
        'check_out_longitude'=> (string) ($row['check_out_longitude'] ?? ''),
        'check_out_address'  => (string) ($row['check_out_address'] ?? ''),
        'is_active_punch'  => ($row['check_in'] ?? '') !== '' && ($row['check_out'] ?? '') === '',
    ];
}

function apiMobileActivePunch(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireWebAccess('attendance', 'view');
    require_once __DIR__ . '/attendance_helper.php';
    ensureAttendanceTables();
    $uid = (int) ($auth['id'] ?? 0);
    $conn = getDBConnection();
    $today = date('Y-m-d');
    $res = $conn->query(
        "SELECT * FROM attendance
         WHERE user_id = {$uid} AND attendance_date = '" . $conn->real_escape_string($today) . "'
           AND status = 'active'
           AND check_in IS NOT NULL AND check_in <> ''
           AND (check_out IS NULL OR check_out = '')
         LIMIT 1"
    );
    $row = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    apiJson(true, 'Active punch fetched successfully.', $row ? apiMobilePunchRowPayload($row) : null);
}

function apiMobilePunchInOut(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireWebAccess('attendance', 'add');
    require_once __DIR__ . '/attendance_helper.php';
    require_once __DIR__ . '/date_helper.php';
    ensureAttendanceTables();
    $uid = (int) ($auth['id'] ?? 0);
    $type = strtolower(trim((string) ($input['type'] ?? 'in')));
    if (!in_array($type, ['in', 'out'], true)) {
        apiJson(false, 'type must be in or out.', null, 422);
    }
    $lat = trim((string) ($input['latitude'] ?? ''));
    $lng = trim((string) ($input['longitude'] ?? ''));
    $address = trim((string) ($input['address'] ?? ''));
    $remark = trim((string) ($input['remark'] ?? ($input['remarks'] ?? '')));
    $conn = getDBConnection();
    $today = date('Y-m-d');
    $now = date('H:i:s');
    $res = $conn->query(
        "SELECT * FROM attendance WHERE user_id = {$uid}
         AND attendance_date = '" . $conn->real_escape_string($today) . "'
         AND status = 'active' LIMIT 1"
    );
    $row = ($res && ($r = $res->fetch_assoc())) ? $r : null;

    if ($type === 'in') {
        if ($row && ($row['check_in'] ?? '') !== '' && ($row['check_out'] ?? '') === '') {
            apiJson(false, 'Already punched in.', apiMobilePunchRowPayload($row), 409);
        }
        if ($row && ($row['check_out'] ?? '') !== '') {
            apiJson(false, 'Attendance already completed for today.', apiMobilePunchRowPayload($row), 409);
        }
        if ($row) {
            $ok = $conn->query(
                "UPDATE attendance SET
                    check_in = '" . $conn->real_escape_string($now) . "',
                    check_in_latitude = '" . $conn->real_escape_string($lat) . "',
                    check_in_longitude = '" . $conn->real_escape_string($lng) . "',
                    check_in_address = '" . $conn->real_escape_string($address) . "',
                    remarks = '" . $conn->real_escape_string($remark) . "',
                    attendance_status = 'Present',
                    updated_by = {$uid}
                 WHERE id = " . (int) $row['id']
            );
            $id = (int) $row['id'];
        } else {
            $ok = $conn->query(
                "INSERT INTO attendance
                 (user_id, attendance_date, check_in, check_out, attendance_status, remarks,
                  check_in_latitude, check_in_longitude, check_in_address, status, created_by, updated_by)
                 VALUES (
                    {$uid}, '" . $conn->real_escape_string($today) . "',
                    '" . $conn->real_escape_string($now) . "', NULL, 'Present',
                    '" . $conn->real_escape_string($remark) . "',
                    '" . $conn->real_escape_string($lat) . "',
                    '" . $conn->real_escape_string($lng) . "',
                    '" . $conn->real_escape_string($address) . "',
                    'active', {$uid}, {$uid}
                 )"
            );
            $id = (int) $conn->insert_id;
        }
        if (!$ok) {
            apiJson(false, 'Punch in failed.', null, 500);
        }
        $fresh = getAttendanceRow($id);
        apiJson(true, 'Punched in successfully.', $fresh ? apiMobilePunchRowPayload($fresh) : null);
    }

    // out
    if (!$row || ($row['check_in'] ?? '') === '') {
        apiJson(false, 'No active punch-in found.', null, 404);
    }
    if (($row['check_out'] ?? '') !== '') {
        apiJson(false, 'Already punched out.', apiMobilePunchRowPayload($row), 409);
    }
    $ok = $conn->query(
        "UPDATE attendance SET
            check_out = '" . $conn->real_escape_string($now) . "',
            check_out_latitude = '" . $conn->real_escape_string($lat) . "',
            check_out_longitude = '" . $conn->real_escape_string($lng) . "',
            check_out_address = '" . $conn->real_escape_string($address) . "',
            remarks = IF('" . $conn->real_escape_string($remark) . "' = '', remarks, '" . $conn->real_escape_string($remark) . "'),
            updated_by = {$uid}
         WHERE id = " . (int) $row['id']
    );
    if (!$ok) {
        apiJson(false, 'Punch out failed.', null, 500);
    }
    $fresh = getAttendanceRow((int) $row['id']);
    apiJson(true, 'Punched out successfully.', $fresh ? apiMobilePunchRowPayload($fresh) : null);
}

function apiMobilePunchHistory(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireWebAccess('attendance', 'view');
    require_once __DIR__ . '/attendance_helper.php';
    ensureAttendanceTables();
    list($page, $limit, $offset) = apiMobilePageLimit($input);
    $uid = (int) ($auth['id'] ?? 0);
    $conn = getDBConnection();
    $from = trim((string) ($input['from_date'] ?? $input['date_from'] ?? ''));
    $to = trim((string) ($input['to_date'] ?? $input['date_to'] ?? ''));
    $where = ["status = 'active'", 'user_id = ' . $uid];
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
        $where[] = "attendance_date >= '" . $conn->real_escape_string($from) . "'";
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
        $where[] = "attendance_date <= '" . $conn->real_escape_string($to) . "'";
    }
    $whereSql = implode(' AND ', $where);
    $total = 0;
    $tres = $conn->query("SELECT COUNT(*) AS c FROM attendance WHERE {$whereSql}");
    if ($tres && ($t = $tres->fetch_assoc())) {
        $total = (int) $t['c'];
    }
    $items = [];
    $res = $conn->query(
        "SELECT * FROM attendance WHERE {$whereSql}
         ORDER BY attendance_date DESC, id DESC
         LIMIT {$limit} OFFSET {$offset}"
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $items[] = apiMobilePunchRowPayload($row);
        }
    }
    apiJson(true, 'Punch history fetched successfully.', [
        'items' => $items,
        'pagination' => apiMobilePaginationPayload($total, $page, $limit),
    ]);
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
    $uid = (int) ($auth['id'] ?? 0);
    $conn = getDBConnection();
    $search = trim((string) ($input['search'] ?? ''));
    $from = trim((string) ($input['from_date'] ?? ''));
    $to = trim((string) ($input['to_date'] ?? ''));
    $status = trim((string) ($input['status'] ?? ''));
    $where = ["e.status = 'active'"];
    if (!isAdmin() && !canAccess('expenses', 'all_data')) {
        $where[] = 'e.user_id = ' . $uid;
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
        "SELECT e.*, c.name AS category_name, s.name AS subcategory_name, u.full_name AS employee_name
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
            $att = trim((string) ($row['attachment'] ?? ''));
            $items[] = [
                'id' => (int) $row['id'],
                'expense_no' => (string) ($row['expense_no'] ?? ''),
                'expense_date' => (string) ($row['expense_date'] ?? ''),
                'user_id' => (int) ($row['user_id'] ?? 0),
                'employee_name' => (string) ($row['employee_name'] ?? ''),
                'category_id' => (int) ($row['category_id'] ?? 0),
                'category_name' => (string) ($row['category_name'] ?? ''),
                'sub_category_id' => (int) ($row['subcategory_id'] ?? 0),
                'subcategory_id' => (int) ($row['subcategory_id'] ?? 0),
                'subcategory_name' => (string) ($row['subcategory_name'] ?? ''),
                'amount' => (float) ($row['amount'] ?? 0),
                'km_qty' => (float) ($row['km_qty'] ?? 0),
                'remark' => (string) ($row['description'] ?? ''),
                'description' => (string) ($row['description'] ?? ''),
                'attachment' => $att,
                'attachment_url' => $att !== '' ? app_url($att) : '',
                'expense_status' => (string) ($row['expense_status'] ?? ''),
            ];
        }
    }
    apiJson(true, 'Expense list fetched successfully.', [
        'items' => $items,
        'pagination' => apiMobilePaginationPayload($total, $page, $limit),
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
    $rows = getExpenseSubcategoryRows($categoryId > 0 ? $categoryId : null);
    $items = [];
    foreach ($rows as $r) {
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
    $id = (int) ($input['id'] ?? 0);
    apiMobileRequireWebAccess('expenses', $id > 0 ? 'edit' : 'add');
    require_once __DIR__ . '/expense_helper.php';
    if (!isset($input['subcategory_id']) && isset($input['sub_category_id'])) {
        $input['subcategory_id'] = $input['sub_category_id'];
    }
    if (!isset($input['description']) && isset($input['remark'])) {
        $input['description'] = $input['remark'];
    }
    $input['user_id'] = (int) ($input['user_id'] ?? $auth['id'] ?? 0);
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
    apiJson(true, $id > 0 ? 'Expense updated successfully.' : 'Expense added successfully.', [
        'id' => (int) ($result['id'] ?? 0),
        'expense_no' => (string) ($result['expense_no'] ?? ''),
    ]);
}

function apiMobileExpenseDelete(array $input)
{
    apiMobileAuth(true);
    apiMobileRequireWebAccess('expenses', 'delete');
    require_once __DIR__ . '/expense_helper.php';
    $id = (int) ($input['id'] ?? 0);
    if ($id <= 0) {
        apiJson(false, 'id is required.', null, 422);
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
    $uid = (int) ($auth['id'] ?? 0);
    $month = (int) ($input['month'] ?? (int) date('n'));
    $year = (int) ($input['year'] ?? (int) date('Y'));
    if ($month < 1 || $month > 12) {
        $month = (int) date('n');
    }
    $conn = getDBConnection();
    $where = ["e.status = 'active'", "YEAR(e.expense_date) = {$year}", "MONTH(e.expense_date) = {$month}"];
    if (!isAdmin() && !canAccess('expenses', 'all_data')) {
        $where[] = 'e.user_id = ' . $uid;
    }
    $whereSql = implode(' AND ', $where);
    $items = [];
    $res = $conn->query(
        "SELECT e.category_id, c.name AS category_name, SUM(e.amount) AS total_amount, COUNT(*) AS total_count
         FROM expenses e
         LEFT JOIN master_expense_categories c ON c.id = e.category_id
         WHERE {$whereSql}
         GROUP BY e.category_id, c.name
         ORDER BY total_amount DESC"
    );
    $grand = 0.0;
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $amt = (float) ($row['total_amount'] ?? 0);
            $grand += $amt;
            $items[] = [
                'category_id' => (int) ($row['category_id'] ?? 0),
                'category_name' => (string) ($row['category_name'] ?? ''),
                'total_amount' => $amt,
                'total_count' => (int) ($row['total_count'] ?? 0),
            ];
        }
    }
    apiJson(true, 'Expense chart fetched successfully.', [
        'month' => $month,
        'year' => $year,
        'total_amount' => $grand,
        'categories' => $items,
    ]);
}
/* ===== Customer ===== */

function apiMobileCustomerList(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'customers', 'view', 'customers', 'view');
    require_once __DIR__ . '/customer_helper.php';
    ensureCustomerTables();
    list($page, $limit, $offset) = apiMobilePageLimit($input);
    $conn = getDBConnection();
    $search = trim((string) ($input['search'] ?? ''));
    $typeId = (int) ($input['customer_type_id'] ?? 0);
    $where = ["c.status = 'active'"];
    if ($typeId > 0) {
        $where[] = 'c.customer_type_id = ' . $typeId;
    }
    if ($search !== '') {
        $like = apiMobileEscLike($conn, $search);
        $where[] = "(c.customer_name LIKE '{$like}' OR c.phone LIKE '{$like}' OR c.email LIKE '{$like}' OR c.customer_code LIKE '{$like}')";
    }
    $whereSql = implode(' AND ', $where);
    $total = 0;
    $tres = $conn->query("SELECT COUNT(*) AS c FROM customers c WHERE {$whereSql}");
    if ($tres && ($t = $tres->fetch_assoc())) {
        $total = (int) $t['c'];
    }
    $items = [];
    $res = $conn->query(
        "SELECT c.*, t.name AS customer_type_name
         FROM customers c
         LEFT JOIN master_customer_types t ON t.id = c.customer_type_id
         WHERE {$whereSql}
         ORDER BY c.id DESC
         LIMIT {$limit} OFFSET {$offset}"
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $items[] = [
                'id' => (int) $row['id'],
                'customer_code' => (string) ($row['customer_code'] ?? ''),
                'customer_name' => (string) ($row['customer_name'] ?? ''),
                'email' => (string) ($row['email'] ?? ''),
                'phone' => (string) ($row['phone'] ?? ''),
                'whatsapp' => (string) ($row['whatsapp'] ?? ''),
                'gstin' => (string) ($row['gstin'] ?? ''),
                'customer_type_id' => (int) ($row['customer_type_id'] ?? 0),
                'customer_type_name' => (string) ($row['customer_type_name'] ?? ''),
                'price_list_id' => (int) ($row['price_list_id'] ?? 0),
                'country_id' => (int) ($row['country_id'] ?? 0),
                'state_id' => (int) ($row['state_id'] ?? 0),
                'city_id' => (int) ($row['city_id'] ?? 0),
                'area_id' => (int) ($row['area_id'] ?? 0),
                'address' => (string) ($row['address'] ?? ''),
            ];
        }
    }
    apiJson(true, 'Customer list fetched successfully.', [
        'items' => $items,
        'pagination' => apiMobilePaginationPayload($total, $page, $limit),
    ]);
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
    $id = (int) ($input['id'] ?? 0);
    apiMobileRequireAppOrWeb($auth, 'customers', $id > 0 ? 'update' : 'add', 'customers', $id > 0 ? 'edit' : 'add');
    require_once __DIR__ . '/customer_helper.php';
    $result = saveCustomer($input, $id, (int) ($auth['id'] ?? 0));
    if (empty($result['ok'])) {
        apiJson(false, (string) ($result['error'] ?? 'Save failed.'), null, 400);
    }
    apiJson(true, $id > 0 ? 'Customer updated successfully.' : 'Customer added successfully.', [
        'id' => (int) ($result['id'] ?? 0),
    ]);
}

function apiMobileCustomerDelete(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'customers', 'delete', 'customers', 'delete');
    require_once __DIR__ . '/customer_helper.php';
    $id = (int) ($input['id'] ?? 0);
    if ($id <= 0) {
        apiJson(false, 'id is required.', null, 422);
    }
    if (!softDeleteCustomer($id)) {
        apiJson(false, 'Customer not found or already deleted.', null, 404);
    }
    apiJson(true, 'Customer deleted successfully.');
}

function apiMobileFollowupReasonList(array $input)
{
    apiMobileAuth(true);
    apiMobileRequireWebAccess('inquiry', 'view');
    $items = apiMobileMasterSimpleList('follow_up_reasons', $input);
    apiJson(true, 'Follow-up reason list fetched successfully.', $items);
}

function apiMobileTeamPersonList(array $input)
{
    apiMobileAuth(true);
    require_once __DIR__ . '/inquiry_helper.php';
    $opts = getInquiryUserOptions();
    $items = [];
    foreach ($opts as $id => $name) {
        $items[] = ['id' => (int) $id, 'name' => (string) $name];
    }
    apiJson(true, 'Team person list fetched successfully.', $items);
}

/* ===== Follow-up ===== */

function apiMobileFollowUpList(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'follow_ups', 'view', 'inquiry', 'view');
    require_once __DIR__ . '/followup_helper.php';
    list($page, $limit, $offset) = apiMobilePageLimit($input);
    $conn = getDBConnection();
    $uid = (int) ($auth['id'] ?? 0);
    $statusId = (int) ($input['follow_up_status_id'] ?? 0);
    $assignTo = (int) ($input['assign_to'] ?? 0);
    $inquiryId = (int) ($input['inquiry_id'] ?? 0);
    $search = trim((string) ($input['search'] ?? ''));
    $where = ["f.status = 'active'"];
    if ($inquiryId > 0) {
        $where[] = 'f.inquiry_id = ' . $inquiryId;
    }
    if ($statusId > 0) {
        $where[] = 'f.follow_up_status_id = ' . $statusId;
    }
    if ($assignTo > 0) {
        $where[] = 'i.assign_to = ' . $assignTo;
    } elseif (!isAdmin() && !canAccess('inquiry', 'all_data') && function_exists('apiHasAppPermission') && !apiHasAppPermission($auth, 'inquiry', 'all_data')) {
        $where[] = '(i.assign_to = ' . $uid . ' OR i.created_by = ' . $uid . ' OR f.created_by = ' . $uid . ')';
    }
    if ($search !== '') {
        $like = apiMobileEscLike($conn, $search);
        $where[] = "(i.inquiry_no LIKE '{$like}' OR i.customer_name LIKE '{$like}' OR f.follow_up_details LIKE '{$like}')";
    }
    $whereSql = implode(' AND ', $where);
    $from = "inquiry_follow_ups f INNER JOIN inquiries i ON i.id = f.inquiry_id";
    $total = 0;
    $tres = $conn->query("SELECT COUNT(*) AS c FROM {$from} WHERE {$whereSql}");
    if ($tres && ($t = $tres->fetch_assoc())) {
        $total = (int) $t['c'];
    }
    $items = [];
    $res = $conn->query(
        "SELECT f.*, i.inquiry_no, i.customer_name, i.phone,
                fs.name AS follow_up_status_name, fr.name AS follow_up_reason_name
         FROM {$from}
         LEFT JOIN master_follow_up_statuses fs ON fs.id = f.follow_up_status_id
         LEFT JOIN master_follow_up_reasons fr ON fr.id = f.follow_up_reason_id
         WHERE {$whereSql}
         ORDER BY f.follow_up_date DESC, f.id DESC
         LIMIT {$limit} OFFSET {$offset}"
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $items[] = [
                'id' => (int) $row['id'],
                'inquiry_id' => (int) ($row['inquiry_id'] ?? 0),
                'inquiry_no' => (string) ($row['inquiry_no'] ?? ''),
                'customer_name' => (string) ($row['customer_name'] ?? ''),
                'phone' => (string) ($row['phone'] ?? ''),
                'follow_up_date' => (string) ($row['follow_up_date'] ?? ''),
                'follow_up_time' => (string) ($row['follow_up_time'] ?? ''),
                'follow_up_status_id' => (int) ($row['follow_up_status_id'] ?? 0),
                'follow_up_status_name' => (string) ($row['follow_up_status_name'] ?? ''),
                'follow_up_reason_id' => (int) ($row['follow_up_reason_id'] ?? 0),
                'follow_up_reason_name' => (string) ($row['follow_up_reason_name'] ?? ''),
                'remarks' => (string) ($row['follow_up_details'] ?? ($row['notes'] ?? '')),
                'notes' => (string) ($row['notes'] ?? ''),
            ];
        }
    }
    apiJson(true, 'Follow-up list fetched successfully.', [
        'items' => $items,
        'pagination' => apiMobilePaginationPayload($total, $page, $limit),
    ]);
}

function apiMobileFollowUpAddEdit(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'follow_ups', 'add', 'inquiry', 'edit');
    require_once __DIR__ . '/followup_helper.php';
    $id = (int) ($input['id'] ?? 0);
    if (!isset($input['follow_up_details']) && isset($input['remarks'])) {
        $input['follow_up_details'] = $input['remarks'];
        $input['notes'] = $input['remarks'];
    }
    $input['created_by'] = (int) ($auth['id'] ?? 0);
    if ($id > 0) {
        $conn = getDBConnection();
        $sets = [];
        foreach ([
            'follow_up_date' => 'str',
            'follow_up_time' => 'str',
            'follow_up_status_id' => 'int',
            'follow_up_reason_id' => 'int',
            'follow_up_details' => 'str',
            'notes' => 'str',
            'inquiry_status_id' => 'int',
        ] as $k => $t) {
            if (!array_key_exists($k, $input)) {
                continue;
            }
            if ($t === 'int') {
                $sets[] = "{$k} = " . (int) $input[$k];
            } else {
                $sets[] = "{$k} = '" . $conn->real_escape_string(trim((string) $input[$k])) . "'";
            }
        }
        $sets[] = 'updated_by = ' . (int) ($auth['id'] ?? 0);
        if ($sets === []) {
            apiJson(false, 'Nothing to update.', null, 422);
        }
        $ok = $conn->query('UPDATE inquiry_follow_ups SET ' . implode(', ', $sets) . ' WHERE id = ' . $id . " AND status = 'active'");
        if (!$ok || $conn->affected_rows < 0) {
            apiJson(false, 'Update failed.', null, 400);
        }
        apiJson(true, 'Follow-up updated successfully.', ['id' => $id]);
    }
    $newId = addFollowUp($input);
    if ($newId <= 0) {
        apiJson(false, 'Failed to add follow-up. inquiry_id and follow_up_date are required.', null, 400);
    }
    // optional next follow-up date on inquiry
    $next = trim((string) ($input['next_follow_up_date'] ?? ''));
    if ($next !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $next)) {
        $conn = getDBConnection();
        $inqId = (int) ($input['inquiry_id'] ?? 0);
        $conn->query(
            "UPDATE inquiries SET follow_up_date = '" . $conn->real_escape_string($next) . "' WHERE id = " . $inqId
        );
    }
    apiJson(true, 'Follow-up added successfully.', ['id' => $newId]);
}

function apiMobileFollowUpResponseAdd(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'follow_ups', 'update', 'inquiry', 'edit');
    require_once __DIR__ . '/followup_helper.php';
    $followUpId = (int) ($input['follow_up_id'] ?? $input['id'] ?? 0);
    if ($followUpId <= 0) {
        apiJson(false, 'follow_up_id is required.', null, 422);
    }
    $conn = getDBConnection();
    $res = $conn->query("SELECT * FROM inquiry_follow_ups WHERE id = {$followUpId} AND status = 'active' LIMIT 1");
    $row = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    if (!$row) {
        apiJson(false, 'Follow-up not found.', null, 404);
    }
    $response = trim((string) ($input['response'] ?? $input['remarks'] ?? ''));
    $statusId = (int) ($input['follow_up_status_id'] ?? 0);
    $next = trim((string) ($input['next_follow_up_date'] ?? ''));
    $notes = trim((string) ($row['notes'] ?? ''));
    if ($response !== '') {
        $notes = trim($notes . ($notes !== '' ? "\\n" : '') . $response);
    }
    $sets = [
        "notes = '" . $conn->real_escape_string($notes) . "'",
        "follow_up_details = '" . $conn->real_escape_string($response !== '' ? $response : (string) ($row['follow_up_details'] ?? '')) . "'",
        'updated_by = ' . (int) ($auth['id'] ?? 0),
    ];
    if ($statusId > 0) {
        $sets[] = 'follow_up_status_id = ' . $statusId;
    }
    $conn->query('UPDATE inquiry_follow_ups SET ' . implode(', ', $sets) . ' WHERE id = ' . $followUpId);
    if ($next !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $next)) {
        $inqSets = ["follow_up_date = '" . $conn->real_escape_string($next) . "'"];
        if ($statusId > 0) {
            $inqSets[] = 'follow_up_status_id = ' . $statusId;
        }
        $conn->query('UPDATE inquiries SET ' . implode(', ', $inqSets) . ' WHERE id = ' . (int) $row['inquiry_id']);
    }
    apiJson(true, 'Follow-up response saved successfully.', ['id' => $followUpId]);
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
    $uid = (int) ($auth['id'] ?? 0);
    $conn = getDBConnection();
    $from = trim((string) ($input['from_date'] ?? ''));
    $to = trim((string) ($input['to_date'] ?? ''));
    $search = trim((string) ($input['search'] ?? ''));
    $where = ["v.status = 'active'"];
    if (!isAdmin() && !canAccess('visits', 'all_data')) {
        $where[] = 'v.visited_by = ' . $uid;
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
        $where[] = "v.visit_date >= '" . $conn->real_escape_string($from) . "'";
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
        $where[] = "v.visit_date <= '" . $conn->real_escape_string($to) . "'";
    }
    if ($search !== '') {
        $like = apiMobileEscLike($conn, $search);
        $where[] = "(v.visit_no LIKE '{$like}' OR v.customer_name LIKE '{$like}' OR v.purpose LIKE '{$like}')";
    }
    $whereSql = implode(' AND ', $where);
    $total = 0;
    $tres = $conn->query("SELECT COUNT(*) AS c FROM visits v WHERE {$whereSql}");
    if ($tres && ($t = $tres->fetch_assoc())) {
        $total = (int) $t['c'];
    }
    $items = [];
    $res = $conn->query("SELECT * FROM visits v WHERE {$whereSql} ORDER BY v.id DESC LIMIT {$limit} OFFSET {$offset}");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $items[] = apiMobileVisitPayload($row);
        }
    }
    apiJson(true, 'Visit list fetched successfully.', [
        'items' => $items,
        'pagination' => apiMobilePaginationPayload($total, $page, $limit),
    ]);
}

function apiMobileVisitStart(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireWebAccess('visits', 'add');
    require_once __DIR__ . '/visit_helper.php';
    ensureVisitTables();
    $uid = (int) ($auth['id'] ?? 0);
    $data = [
        'customer_id' => (int) ($input['customer_id'] ?? 0),
        'purpose' => trim((string) ($input['purpose'] ?? '')),
        'notes' => trim((string) ($input['notes'] ?? $input['remarks'] ?? '')),
        'visited_by' => $uid,
        'visit_date' => date('Y-m-d'),
    ];
    $result = saveVisit($data, 0, $uid);
    if (empty($result['ok'])) {
        apiJson(false, (string) ($result['error'] ?? 'Failed to start visit.'), null, 400);
    }
    $id = (int) ($result['id'] ?? 0);
    $lat = trim((string) ($input['latitude'] ?? ''));
    $lng = trim((string) ($input['longitude'] ?? ''));
    $address = trim((string) ($input['address'] ?? ''));
    $conn = getDBConnection();
    $conn->query(
        "UPDATE visits SET
            visit_status = 'ongoing',
            started_at = NOW(),
            start_latitude = '" . $conn->real_escape_string($lat) . "',
            start_longitude = '" . $conn->real_escape_string($lng) . "',
            start_address = '" . $conn->real_escape_string($address) . "',
            updated_by = {$uid}
         WHERE id = {$id}"
    );
    $row = getVisitRow($id);
    apiJson(true, 'Visit started successfully.', $row ? apiMobileVisitPayload($row) : ['id' => $id]);
}

function apiMobileVisitEnd(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireWebAccess('visits', 'edit');
    require_once __DIR__ . '/visit_helper.php';
    ensureVisitTables();
    $id = (int) ($input['id'] ?? 0);
    if ($id <= 0) {
        apiJson(false, 'id is required.', null, 422);
    }
    $row = getVisitRow($id);
    if (!$row || !dbIsStatusActive($row['status'] ?? 0)) {
        apiJson(false, 'Visit not found.', null, 404);
    }
    $uid = (int) ($auth['id'] ?? 0);
    $lat = trim((string) ($input['latitude'] ?? ''));
    $lng = trim((string) ($input['longitude'] ?? ''));
    $address = trim((string) ($input['address'] ?? ''));
    $remarks = trim((string) ($input['remarks'] ?? $input['notes'] ?? ''));
    $conn = getDBConnection();
    $notes = (string) ($row['notes'] ?? '');
    if ($remarks !== '') {
        $notes = trim($notes . ($notes !== '' ? "\\n" : '') . $remarks);
    }
    $ok = $conn->query(
        "UPDATE visits SET
            visit_status = 'completed',
            ended_at = NOW(),
            end_latitude = '" . $conn->real_escape_string($lat) . "',
            end_longitude = '" . $conn->real_escape_string($lng) . "',
            end_address = '" . $conn->real_escape_string($address) . "',
            notes = '" . $conn->real_escape_string($notes) . "',
            updated_by = {$uid}
         WHERE id = {$id}"
    );
    if (!$ok) {
        apiJson(false, 'Failed to end visit.', null, 500);
    }
    $fresh = getVisitRow($id);
    apiJson(true, 'Visit ended successfully.', $fresh ? apiMobileVisitPayload($fresh) : ['id' => $id]);
}

function apiMobileVisitDelete(array $input)
{
    apiMobileAuth(true);
    apiMobileRequireWebAccess('visits', 'delete');
    require_once __DIR__ . '/visit_helper.php';
    $id = (int) ($input['id'] ?? 0);
    if ($id <= 0) {
        apiJson(false, 'id is required.', null, 422);
    }
    if (!softDeleteVisit($id)) {
        apiJson(false, 'Visit not found or already deleted.', null, 404);
    }
    apiJson(true, 'Visit deleted successfully.');
}

/* ===== Product masters CRUD ===== */

function apiMobileProductCategoryAddEdit(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'product_category', !empty($input['id']) ? 'update' : 'add', 'masters', 'edit');
    $id = apiMobileMasterSaveByKey('product_categories', $input);
    apiJson(true, 'Product category saved successfully.', ['id' => $id]);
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
    apiMobileRequireAppOrWeb($auth, 'product_subcategory', !empty($input['id']) ? 'update' : 'add', 'masters', 'edit');
    $id = apiMobileMasterSaveByKey('product_subcategories', $input);
    apiJson(true, 'Product subcategory saved successfully.', ['id' => $id]);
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
    apiJson(true, 'Product variant list fetched successfully.', apiMobileMasterSimpleList('product_variant_masters', $input));
}

function apiMobileProductVariantMasterAddEdit(array $input)
{
    apiMobileAuth(true);
    apiMobileRequireWebAccess('masters', 'edit');
    $id = apiMobileMasterSaveByKey('product_variant_masters', $input);
    apiJson(true, 'Product variant saved successfully.', ['id' => $id]);
}

function apiMobileProductVariantMasterDelete(array $input)
{
    apiMobileAuth(true);
    apiMobileRequireWebAccess('masters', 'delete');
    apiMobileMasterDeleteTable('product_variant_masters', $input);
    apiJson(true, 'Product variant deleted successfully.');
}

function apiMobileTaxList(array $input)
{
    apiMobileAuth(true);
    apiMobileRequireWebAccess('masters', 'view');
    apiJson(true, 'Tax list fetched successfully.', apiMobileMasterSimpleList('product_tax', $input));
}

function apiMobileTaxAddEdit(array $input)
{
    apiMobileAuth(true);
    apiMobileRequireWebAccess('masters', 'edit');
    $id = apiMobileMasterSaveByKey('product_tax', $input);
    apiJson(true, 'Tax saved successfully.', ['id' => $id]);
}

function apiMobileTaxDelete(array $input)
{
    apiMobileAuth(true);
    apiMobileRequireWebAccess('masters', 'delete');
    apiMobileMasterDeleteTable('product_tax', $input);
    apiJson(true, 'Tax deleted successfully.');
}

function apiMobileUnitList(array $input)
{
    apiMobileAuth(true);
    apiMobileRequireWebAccess('masters', 'view');
    apiJson(true, 'Unit list fetched successfully.', apiMobileMasterSimpleList('units', $input));
}

function apiMobileUnitAddEdit(array $input)
{
    apiMobileAuth(true);
    apiMobileRequireWebAccess('masters', 'edit');
    $id = apiMobileMasterSaveByKey('units', $input);
    apiJson(true, 'Unit saved successfully.', ['id' => $id]);
}

function apiMobileUnitDelete(array $input)
{
    apiMobileAuth(true);
    apiMobileRequireWebAccess('masters', 'delete');
    apiMobileMasterDeleteTable('units', $input);
    apiJson(true, 'Unit deleted successfully.');
}

function apiMobileProductAddEdit(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'product', !empty($input['id']) ? 'update' : 'add', 'masters', 'edit');
    require_once __DIR__ . '/masters_config.php';
    require_once __DIR__ . '/master_helper.php';
    $id = apiMobileMasterSaveByKey('products', $input);
    if (!empty($input['variants']) && is_array($input['variants']) && function_exists('saveProductVariantsGrid')) {
        saveProductVariantsGrid($id, $input['variants']);
    }
    apiJson(true, 'Product saved successfully.', ['id' => $id]);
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
    $catId = (int) ($input['product_category_id'] ?? 0);
    $subId = (int) ($input['product_subcategory_id'] ?? 0);
    $search = strtolower(trim((string) ($input['search'] ?? '')));
    $data = [];
    foreach ($options as $pid => $op) {
        if ($catId > 0 && (int) ($op['product_category_id'] ?? 0) !== $catId) {
            continue;
        }
        if ($subId > 0 && (int) ($op['product_subcategory_id'] ?? 0) !== $subId) {
            continue;
        }
        if ($search !== '') {
            $hay = strtolower((string) ($op['label'] ?? $op['name'] ?? ''));
            if (strpos($hay, $search) === false) {
                continue;
            }
        }
        $variants = !empty($op['variants']) && is_array($op['variants']) ? $op['variants'] : [];
        if ($variants !== []) {
            foreach ($variants as $v) {
                $vPrice = (float) ($v['price'] ?? 0);
                if ($vPrice <= 0) {
                    $vPrice = (float) ($op['price'] ?? 0);
                }
                $data[] = [
                    'product_id' => (int) $pid,
                    'variant_id' => (int) ($v['id'] ?? 0),
                    'label' => (string) ($v['label'] ?? ''),
                    'name' => (string) ($op['name'] ?? ''),
                    'hsn' => (string) ($op['hsn'] ?? ''),
                    'unit' => (string) ($op['unit'] ?? ''),
                    'price' => $vPrice,
                    'gst_rate' => (float) ($op['gst_rate'] ?? 0),
                ];
            }
        } else {
            $data[] = [
                'product_id' => (int) $pid,
                'variant_id' => 0,
                'label' => (string) ($op['label'] ?? ''),
                'name' => (string) ($op['name'] ?? ''),
                'hsn' => (string) ($op['hsn'] ?? ''),
                'unit' => (string) ($op['unit'] ?? ''),
                'price' => (float) ($op['price'] ?? 0),
                'gst_rate' => (float) ($op['gst_rate'] ?? 0),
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
    $productId = (int) ($input['product_id'] ?? 0);
    $variantId = (int) ($input['variant_id'] ?? 0);
    if ($productId <= 0) {
        apiJson(false, 'product_id is required.', null, 422);
    }
    $conn = getDBConnection();
    $res = $conn->query("SELECT * FROM master_products WHERE id = {$productId} AND status = 'active' LIMIT 1");
    $p = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    if (!$p) {
        apiJson(false, 'Product not found.', null, 404);
    }
    $price = (float) ($p['price'] ?? 0);
    $variant = null;
    if ($variantId > 0) {
        $vres = $conn->query("SELECT * FROM master_product_variants WHERE id = {$variantId} AND product_id = {$productId} AND status = 'active' LIMIT 1");
        $variant = ($vres && ($vr = $vres->fetch_assoc())) ? $vr : null;
        if ($variant) {
            $vp = (float) ($variant['price'] ?? 0);
            if ($vp > 0) {
                $price = $vp;
            }
        }
    }
    apiJson(true, 'Product info fetched successfully.', [
        'product_id' => $productId,
        'variant_id' => $variantId,
        'name' => (string) ($p['name'] ?? ''),
        'code' => (string) ($p['code'] ?? ''),
        'hsn' => (string) ($p['hsn'] ?? ''),
        'gst_rate' => (float) ($p['gst_rate'] ?? 0),
        'price' => $price,
        'unit' => (string) ($p['unit'] ?? ''),
        'variant_name' => $variant ? (string) ($variant['name'] ?? '') : '',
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
            'id'              => (int) ($r['id'] ?? 0),
            'name'            => (string) ($r['name'] ?? ''),
            'transport_by_id' => $rowTb,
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
        $name = (string) ($r['name'] ?? '');
        $items[] = [
            'id'      => (int) ($r['id'] ?? 0),
            'title'   => $name,
            'name'    => $name,
            'content' => (string) ($r['content'] ?? ''),
        ];
    }
    apiJson(true, 'Terms list fetched successfully.', $items);
}

function apiMobileGetTermsInfo(array $input)
{
    apiMobileAuth(true);
    require_once __DIR__ . '/master_helper.php';
    $id = (int) ($input['id'] ?? 0);
    if ($id <= 0) {
        apiJson(false, 'id is required.', null, 422);
    }
    $conn = getDBConnection();
    $table = resolveMasterTableName('terms_conditions');
    $res = $conn->query("SELECT * FROM `{$table}` WHERE id = {$id} LIMIT 1");
    $row = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    if (!$row) {
        apiJson(false, 'Terms not found.', null, 404);
    }
    apiJson(true, 'Terms info fetched successfully.', [
        'id' => (int) $row['id'],
        'name' => (string) ($row['name'] ?? ''),
        'details' => (string) ($row['details'] ?? ($row['description'] ?? ($row['content'] ?? ''))),
    ]);
}

/* ===== Quotation v2 ===== */

function apiMobileQuotationList(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'quotation', 'view', 'quotation', 'view');
    require_once __DIR__ . '/quotation_helper.php';
    ensureQuotationTables();
    list($page, $limit, $offset) = apiMobilePageLimit($input);
    $conn = getDBConnection();
    $search = trim((string) ($input['search'] ?? ''));
    $from = trim((string) ($input['from_date'] ?? ''));
    $to = trim((string) ($input['to_date'] ?? ''));
    $status = trim((string) ($input['status'] ?? ''));
    $where = ["q.status = 'active'"];
    if ($status !== '' && strtolower($status) !== 'all') {
        $where[] = "q.quotation_status = '" . $conn->real_escape_string($status) . "'";
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
        $where[] = "q.quotation_date >= '" . $conn->real_escape_string($from) . "'";
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
        $where[] = "q.quotation_date <= '" . $conn->real_escape_string($to) . "'";
    }
    if ($search !== '') {
        $like = apiMobileEscLike($conn, $search);
        $where[] = "(q.quotation_no LIKE '{$like}' OR q.customer_name LIKE '{$like}')";
    }
    $whereSql = implode(' AND ', $where);
    $total = 0;
    $tres = $conn->query("SELECT COUNT(*) AS c FROM quotation q WHERE {$whereSql}");
    if ($tres && ($t = $tres->fetch_assoc())) {
        $total = (int) $t['c'];
    }
    $items = [];
    $res = $conn->query(
        "SELECT q.* FROM quotation q WHERE {$whereSql} ORDER BY q.id DESC LIMIT {$limit} OFFSET {$offset}"
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $items[] = [
                'id' => (int) $row['id'],
                'quotation_no' => (string) ($row['quotation_no'] ?? ''),
                'quotation_date' => (string) ($row['quotation_date'] ?? ''),
                'customer_id' => (int) ($row['customer_id'] ?? 0),
                'customer_name' => (string) ($row['customer_name'] ?? ''),
                'grand_total' => (float) ($row['grand_total'] ?? 0),
                'quotation_status' => (string) ($row['quotation_status'] ?? ''),
            ];
        }
    }
    apiJson(true, 'Quotation list fetched successfully.', [
        'items' => $items,
        'pagination' => apiMobilePaginationPayload($total, $page, $limit),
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
    $row['items'] = getQuotationItems($id);
    apiJson(true, 'Quotation detail fetched successfully.', $row);
}

function apiMobileQuotationAddEdit(array $input)
{
    $auth = apiMobileAuth(true);
    $id = (int) ($input['id'] ?? 0);
    apiMobileRequireAppOrWeb($auth, 'quotation', $id > 0 ? 'update' : 'add', 'quotation', $id > 0 ? 'edit' : 'add');
    require_once __DIR__ . '/quotation_helper.php';
    $result = saveQuotation($input, $id, (int) ($auth['id'] ?? 0));
    if (empty($result['ok'])) {
        apiJson(false, (string) ($result['error'] ?? 'Save failed.'), null, 400);
    }
    apiJson(true, $id > 0 ? 'Quotation updated successfully.' : 'Quotation added successfully.', [
        'id' => (int) ($result['id'] ?? 0),
        'quotation_no' => (string) ($result['quotation_no'] ?? ''),
    ]);
}

function apiMobileQuotationDelete(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'quotation', 'delete', 'quotation', 'delete');
    require_once __DIR__ . '/quotation_helper.php';
    $id = (int) ($input['id'] ?? 0);
    if ($id <= 0) {
        apiJson(false, 'id is required.', null, 422);
    }
    if (!softDeleteQuotation($id)) {
        apiJson(false, 'Quotation not found or already deleted.', null, 404);
    }
    apiJson(true, 'Quotation deleted successfully.');
}

function apiMobileQuotationApprove(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'quotation', 'update', 'quotation', 'edit');
    require_once __DIR__ . '/quotation_helper.php';
    $id = (int) ($input['id'] ?? 0);
    $status = strtolower(trim((string) ($input['status'] ?? 'approve')));
    if ($id <= 0) {
        apiJson(false, 'id is required.', null, 422);
    }
    $row = getQuotationRow($id);
    if (!$row || !dbIsStatusActive($row['status'] ?? 0)) {
        apiJson(false, 'Quotation not found.', null, 404);
    }
    $conn = getDBConnection();
    $newStatus = in_array($status, ['approve', 'approved'], true) ? 'Approved' : ucfirst($status);
    $ok = $conn->query(
        "UPDATE quotation SET quotation_status = '" . $conn->real_escape_string($newStatus) . "',
         updated_by = " . (int) ($auth['id'] ?? 0) . " WHERE id = {$id}"
    );
    if (!$ok) {
        apiJson(false, 'Failed to update status.', null, 500);
    }
    apiJson(true, 'Quotation status updated successfully.', [
        'id' => $id,
        'quotation_status' => $newStatus,
    ]);
}

/* ===== Sales Order v2 ===== */

function apiMobileSalesOrderList(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'sales_orders', 'view', 'sales_orders', 'view');
    require_once __DIR__ . '/sales_order_helper.php';
    ensureSalesOrderTables();
    list($page, $limit, $offset) = apiMobilePageLimit($input);
    $conn = getDBConnection();
    $search = trim((string) ($input['search'] ?? ''));
    $from = trim((string) ($input['from_date'] ?? ''));
    $to = trim((string) ($input['to_date'] ?? ''));
    $status = trim((string) ($input['status'] ?? ''));
    $where = ["s.status = 'active'"];
    if ($status !== '' && strtolower($status) !== 'all') {
        $where[] = "s.sales_status = '" . $conn->real_escape_string($status) . "'";
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
        $where[] = "s.sales_order_date >= '" . $conn->real_escape_string($from) . "'";
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
        $where[] = "s.sales_order_date <= '" . $conn->real_escape_string($to) . "'";
    }
    if ($search !== '') {
        $like = apiMobileEscLike($conn, $search);
        $where[] = "(s.sales_order_no LIKE '{$like}' OR s.customer_name LIKE '{$like}')";
    }
    $whereSql = implode(' AND ', $where);
    $total = 0;
    $tres = $conn->query("SELECT COUNT(*) AS c FROM sales_orders s WHERE {$whereSql}");
    if ($tres && ($t = $tres->fetch_assoc())) {
        $total = (int) $t['c'];
    }
    $items = [];
    $res = $conn->query(
        "SELECT s.* FROM sales_orders s WHERE {$whereSql} ORDER BY s.id DESC LIMIT {$limit} OFFSET {$offset}"
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $items[] = [
                'id' => (int) $row['id'],
                'sales_order_no' => (string) ($row['sales_order_no'] ?? ''),
                'sales_order_date' => (string) ($row['sales_order_date'] ?? ''),
                'customer_id' => (int) ($row['customer_id'] ?? 0),
                'customer_name' => (string) ($row['customer_name'] ?? ''),
                'grand_total' => (float) ($row['grand_total'] ?? 0),
                'sales_status' => (string) ($row['sales_status'] ?? ''),
            ];
        }
    }
    apiJson(true, 'Sales order list fetched successfully.', [
        'items' => $items,
        'pagination' => apiMobilePaginationPayload($total, $page, $limit),
    ]);
}

function apiMobileSalesOrderDetail(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'sales_orders', 'view', 'sales_orders', 'view');
    require_once __DIR__ . '/sales_order_helper.php';
    $id = (int) ($input['id'] ?? 0);
    $row = getSalesOrderRow($id);
    if (!$row || !dbIsStatusActive($row['status'] ?? 0)) {
        apiJson(false, 'Sales order not found.', null, 404);
    }
    $row['items'] = getSalesOrderItems($id);
    apiJson(true, 'Sales order detail fetched successfully.', $row);
}

function apiMobileSalesOrderAddEdit(array $input)
{
    $auth = apiMobileAuth(true);
    $id = (int) ($input['id'] ?? 0);
    apiMobileRequireAppOrWeb($auth, 'sales_orders', $id > 0 ? 'update' : 'add', 'sales_orders', $id > 0 ? 'edit' : 'add');
    require_once __DIR__ . '/sales_order_helper.php';
    $result = saveSalesOrder($input, $id, (int) ($auth['id'] ?? 0));
    if (empty($result['ok'])) {
        apiJson(false, (string) ($result['error'] ?? 'Save failed.'), null, 400);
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
    $id = (int) ($input['id'] ?? 0);
    if ($id <= 0) {
        apiJson(false, 'id is required.', null, 422);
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
    $id = (int) ($input['id'] ?? 0);
    if ($id <= 0) {
        apiJson(false, 'id is required.', null, 422);
    }
    $status = strtolower(trim((string) ($input['status'] ?? 'approve')));
    if (in_array($status, ['approve', 'approved'], true) && function_exists('approveSalesOrder')) {
        $ok = approveSalesOrder($id);
        if (!$ok) {
            apiJson(false, 'Unable to approve sales order.', null, 400);
        }
        apiJson(true, 'Sales order approved successfully.', ['id' => $id]);
    }
    $conn = getDBConnection();
    $newStatus = ucfirst($status);
    $ok = $conn->query(
        "UPDATE sales_orders SET sales_status = '" . $conn->real_escape_string($newStatus) . "',
         updated_by = " . (int) ($auth['id'] ?? 0) . " WHERE id = {$id} AND status = 'active'"
    );
    if (!$ok || (int) $conn->affected_rows <= 0) {
        apiJson(false, 'Sales order not found.', null, 404);
    }
    apiJson(true, 'Sales order status updated successfully.', ['id' => $id, 'sales_status' => $newStatus]);
}

function apiMobileSalesOrderPdf(array $input)
{
    $auth = apiMobileAuth(true);
    apiMobileRequireAppOrWeb($auth, 'sales_orders', 'view', 'sales_orders', 'view');
    $id = (int) ($input['id'] ?? 0);
    if ($id <= 0) {
        apiJson(false, 'id is required.', null, 422);
    }
    require_once __DIR__ . '/sales_order_helper.php';
    $row = getSalesOrderRow($id);
    if (!$row || !dbIsStatusActive($row['status'] ?? 0)) {
        apiJson(false, 'Sales order not found.', null, 404);
    }
    $printUrl = app_url('sales_orders/print.php?id=' . $id);
    $pdfUrl = app_url('sales_orders/print.php?id=' . $id . '&download=1');
    apiJson(true, 'Sales order PDF ready.', [
        'id' => $id,
        'pdf_url' => $pdfUrl,
        'print_url' => $printUrl,
        'note' => 'pdf_url downloads mPDF file; print_url opens HTML print view.',
    ]);
}
