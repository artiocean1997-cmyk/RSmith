<?php
/**
 * CRM Master Helper — tables + CRUD
 * Uses shared getDBConnection() — do not close mid-request.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/dbsync.php';
require_once __DIR__ . '/masters_config.php';
require_once __DIR__ . '/date_helper.php';

function ensureMasterTables($conn = null)
{
    static $ready = false;
    if ($ready) {
        return;
    }
    $ready = true;

    if ($conn === null) {
        $conn = getDBConnection();
    }

    // Schema only on page load — never re-seed (seed is slow with large location data)
    syncDatabase($conn, false);
}

/**
 * If a status/source master has rows but no is_default, mark the first active row.
 * Does not insert any static master data.
 */
function ensureStatusMasterDefaults($conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    foreach ([
        'master_inquiry_statuses',
        'master_follow_up_statuses',
        'master_inquiry_sources',
    ] as $table) {
        if (!dbTableExists($conn, $table)) {
            continue;
        }
        $cols = dbTableColumns($conn, $table);
        if (!in_array('is_default', $cols, true)) {
            continue;
        }
        $cnt = $conn->query("SELECT COUNT(*) AS c FROM `{$table}` WHERE status = 'active' AND is_default = 1");
        $has = $cnt ? (int) ($cnt->fetch_assoc()['c'] ?? 0) : 0;
        if ($has > 0) {
            continue;
        }
        $pick = $conn->query(
            "SELECT id FROM `{$table}` WHERE status = 'active' ORDER BY sort_order ASC, id ASC LIMIT 1"
        );
        $pickId = ($pick && ($pr = $pick->fetch_assoc())) ? (int) $pr['id'] : 0;
        if ($pickId > 0) {
            $conn->query("UPDATE `{$table}` SET is_default = 1 WHERE id = {$pickId}");
        }
    }
}

/**
 * Active India country id from master_countries (name India / code IN).
 */
function getIndiaCountryId($conn = null)
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    if ($conn === null) {
        $conn = getDBConnection();
    }
    $cached = 0;
    if (!dbTableExists($conn, 'master_countries')) {
        return $cached;
    }
    $res = $conn->query(
        "SELECT id FROM master_countries
         WHERE status = 'active'
           AND (LOWER(TRIM(name)) = 'india' OR UPPER(TRIM(code)) = 'IN')
         ORDER BY id ASC
         LIMIT 1"
    );
    if ($res && ($row = $res->fetch_assoc())) {
        $cached = (int) ($row['id'] ?? 0);
    }
    return $cached;
}

/**
 * True when country is India, or country is unset / India master missing (legacy rows).
 */
function isIndiaCountryId($countryId, $conn = null)
{
    $countryId = (int) $countryId;
    if ($countryId <= 0) {
        return true;
    }
    $indiaId = getIndiaCountryId($conn);
    if ($indiaId <= 0) {
        return true;
    }
    return $countryId === $indiaId;
}

/**
 * Currency symbol for a country (master_countries.currency_symbol). Defaults to ₹.
 */
function getCountryCurrencySymbol($countryId = 0, $conn = null)
{
    static $cache = [];
    $countryId = (int) $countryId;
    if ($countryId <= 0) {
        $indiaId = getIndiaCountryId($conn);
        if ($indiaId > 0) {
            return getCountryCurrencySymbol($indiaId, $conn);
        }
        return '₹';
    }
    if (array_key_exists($countryId, $cache)) {
        return $cache[$countryId];
    }
    if ($conn === null) {
        $conn = getDBConnection();
    }
    $sym = '';
    if (dbTableExists($conn, 'master_countries')) {
        $cols = dbTableColumns($conn, 'master_countries');
        if (in_array('currency_symbol', $cols, true)) {
            $res = $conn->query(
                'SELECT currency_symbol FROM master_countries WHERE id = ' . $countryId . ' LIMIT 1'
            );
            if ($res && ($row = $res->fetch_assoc())) {
                $sym = trim((string) ($row['currency_symbol'] ?? ''));
            }
        }
    }
    $cache[$countryId] = $sym !== '' ? $sym : '₹';
    return $cache[$countryId];
}

/**
 * Format amount with country currency symbol (HTML-safe text).
 */
function formatCrmMoney($amount, $countryId = 0, $withSymbol = true)
{
    $n = number_format((float) $amount, 2);
    if (!$withSymbol) {
        return $n;
    }
    return getCountryCurrencySymbol($countryId) . ' ' . $n;
}

/**
 * Active Gujarat state id (company home state for CGST/SGST vs IGST).
 */
function getGujaratStateId($conn = null)
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    if ($conn === null) {
        $conn = getDBConnection();
    }
    $cached = 0;
    if (!dbTableExists($conn, 'master_states')) {
        return $cached;
    }
    $indiaId = getIndiaCountryId($conn);
    $sql = "SELECT id FROM master_states
            WHERE status = 'active'
              AND LOWER(TRIM(name)) = 'gujarat'";
    if ($indiaId > 0) {
        $sql .= ' AND country_id = ' . (int) $indiaId;
    }
    $sql .= ' ORDER BY id ASC LIMIT 1';
    $res = $conn->query($sql);
    if ($res && ($row = $res->fetch_assoc())) {
        $cached = (int) ($row['id'] ?? 0);
    }
    return $cached;
}

/**
 * True when GST should be IGST (India customer whose state is not Gujarat).
 * Unset state → treat as CGST/SGST (same as Gujarat / home).
 */
function isIgstForCustomerState($stateId, $conn = null)
{
    $stateId = (int) $stateId;
    if ($stateId <= 0) {
        return false;
    }
    $gujaratId = getGujaratStateId($conn);
    if ($gujaratId <= 0) {
        return false;
    }
    return $stateId !== $gujaratId;
}

/**
 * Seed Inquiry Status / Follow-Up Status / Source of Inquiry (insert missing by name).
 *
 * @param array{force?:bool} $opts force unused for now — always fills missing names
 * @return array{ok:bool,message:string,counts:array<string,int>}
 */
if (!function_exists('crmLightenHexColor')) {
    /**
     * Lighten hex toward white by $ratio (0..1). Returns '' if invalid.
     */
    function crmLightenHexColor($hex, $ratio = 0.82)
    {
        $hex = preg_replace('/[^#0-9a-fA-F]/', '', (string) $hex);
        if ($hex === '') {
            return '';
        }
        if ($hex[0] !== '#') {
            $hex = '#' . $hex;
        }
        $raw = ltrim($hex, '#');
        if (strlen($raw) === 3) {
            $raw = $raw[0] . $raw[0] . $raw[1] . $raw[1] . $raw[2] . $raw[2];
        }
        if (strlen($raw) !== 6) {
            return '';
        }
        $ratio = max(0.0, min(1.0, (float) $ratio));
        $r = hexdec(substr($raw, 0, 2));
        $g = hexdec(substr($raw, 2, 2));
        $b = hexdec(substr($raw, 4, 2));
        $r = (int) round($r + ((255 - $r) * $ratio));
        $g = (int) round($g + ((255 - $g) * $ratio));
        $b = (int) round($b + ((255 - $b) * $ratio));
        return sprintf('#%02X%02X%02X', $r, $g, $b);
    }
}

function seedInquiryPipelineMasters($conn = null, array $opts = []): array
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    ensureMasterTables($conn);

    $sets = [
        'inquiry_statuses' => [
            'table' => 'master_inquiry_statuses',
            'rows' => [
                ['name' => 'New', 'code' => 'NEW', 'color' => '#ea5e20', 'is_default' => 1, 'sort' => 1],
                ['name' => 'In Progress', 'code' => 'IN_PROGRESS', 'color' => '#2563EB', 'is_default' => 0, 'sort' => 2],
                ['name' => 'Follow-Up', 'code' => 'FOLLOW_UP', 'color' => '#7C3AED', 'is_default' => 0, 'sort' => 3],
                ['name' => 'Quotation Sent', 'code' => 'QUOTATION', 'color' => '#0891B2', 'is_default' => 0, 'sort' => 4],
                ['name' => 'Converted', 'code' => 'CONVERTED', 'color' => '#16A34A', 'is_default' => 0, 'sort' => 5],
                ['name' => 'Closed', 'code' => 'CLOSED', 'color' => '#64748B', 'is_default' => 0, 'sort' => 6],
                ['name' => 'Lost', 'code' => 'LOST', 'color' => '#DC2626', 'is_default' => 0, 'sort' => 7],
            ],
        ],
        'follow_up_statuses' => [
            'table' => 'master_follow_up_statuses',
            'rows' => [
                ['name' => 'Pending', 'code' => 'PENDING', 'color' => '#ea5e20', 'is_default' => 1, 'sort' => 1],
                ['name' => 'Scheduled', 'code' => 'SCHEDULED', 'color' => '#2563EB', 'is_default' => 0, 'sort' => 2],
                ['name' => 'Done', 'code' => 'DONE', 'color' => '#16A34A', 'is_default' => 0, 'sort' => 3],
                ['name' => 'No Response', 'code' => 'NO_RESPONSE', 'color' => '#DC2626', 'is_default' => 0, 'sort' => 4],
                ['name' => 'Callback', 'code' => 'CALLBACK', 'color' => '#7C3AED', 'is_default' => 0, 'sort' => 5],
            ],
        ],
        'inquiry_sources' => [
            'table' => 'master_inquiry_sources',
            'rows' => [
                ['name' => 'Website', 'code' => 'WEB', 'color' => '#2563EB', 'is_default' => 1, 'sort' => 1],
                ['name' => 'Phone Call', 'code' => 'PHONE', 'color' => '#16A34A', 'is_default' => 0, 'sort' => 2],
                ['name' => 'WhatsApp', 'code' => 'WHATSAPP', 'color' => '#22C55E', 'is_default' => 0, 'sort' => 3],
                ['name' => 'Email', 'code' => 'EMAIL', 'color' => '#0891B2', 'is_default' => 0, 'sort' => 4],
                ['name' => 'Walk-in', 'code' => 'WALKIN', 'color' => '#ea5e20', 'is_default' => 0, 'sort' => 5],
                ['name' => 'Referral', 'code' => 'REFERRAL', 'color' => '#7C3AED', 'is_default' => 0, 'sort' => 6],
                ['name' => 'IndiaMart', 'code' => 'INDIAMART', 'color' => '#2E7D32', 'is_default' => 0, 'sort' => 7],
                ['name' => 'TradeIndia', 'code' => 'TRADEINDIA', 'color' => '#C62828', 'is_default' => 0, 'sort' => 8],
                ['name' => 'Facebook', 'code' => 'FACEBOOK', 'color' => '#1877F2', 'is_default' => 0, 'sort' => 9],
            ],
        ],
    ];

    $counts = ['inquiry_statuses' => 0, 'follow_up_statuses' => 0, 'inquiry_sources' => 0];

    foreach ($sets as $key => $cfg) {
        $table = $cfg['table'];
        if (!dbTableExists($conn, $table)) {
            continue;
        }
        foreach ($cfg['rows'] as $row) {
            $name = trim((string) $row['name']);
            if ($name === '') {
                continue;
            }
            $nameEsc = $conn->real_escape_string($name);
            $exists = $conn->query(
                "SELECT id FROM `{$table}` WHERE name = '{$nameEsc}' LIMIT 1"
            );
            if ($exists && $exists->num_rows > 0) {
                continue;
            }
            $codeEsc = $conn->real_escape_string((string) ($row['code'] ?? ''));
            $textColor = trim((string) ($row['text_color'] ?? ($row['color'] ?? '')));
            if ($textColor !== '' && $textColor[0] !== '#') {
                $textColor = '#' . $textColor;
            }
            $bgColor = trim((string) ($row['bg_color'] ?? ''));
            if ($bgColor === '' && $textColor !== '' && function_exists('crmLightenHexColor')) {
                $bgColor = crmLightenHexColor($textColor, 0.82);
            }
            if ($bgColor === '') {
                $bgColor = $textColor;
            }
            $colorEsc = $conn->real_escape_string($bgColor);
            $textEsc = $conn->real_escape_string($textColor);
            $hasTextColor = function_exists('dbTableColumns')
                && in_array('text_color', dbTableColumns($conn, $table), true);
            $isDefault = !empty($row['is_default']) ? 1 : 0;
            $sort = (int) ($row['sort'] ?? 0);
            if ($hasTextColor) {
                $ok = $conn->query(
                    "INSERT INTO `{$table}` (name, code, color, text_color, is_default, sort_order, status)
                     VALUES (
                        '{$nameEsc}',
                        " . ($codeEsc !== '' ? "'{$codeEsc}'" : 'NULL') . ",
                        " . ($colorEsc !== '' ? "'{$colorEsc}'" : 'NULL') . ",
                        " . ($textEsc !== '' ? "'{$textEsc}'" : 'NULL') . ",
                        {$isDefault},
                        {$sort},
                        'active'
                     )"
                );
            } else {
                $ok = $conn->query(
                    "INSERT INTO `{$table}` (name, code, color, is_default, sort_order, status)
                     VALUES (
                        '{$nameEsc}',
                        " . ($codeEsc !== '' ? "'{$codeEsc}'" : 'NULL') . ",
                        " . ($colorEsc !== '' ? "'{$colorEsc}'" : 'NULL') . ",
                        {$isDefault},
                        {$sort},
                        'active'
                     )"
                );
            }
            if ($ok) {
                $counts[$key]++;
                if ($isDefault === 1) {
                    enforceSingleStatusDefault($table, (int) $conn->insert_id);
                }
            }
        }
    }

    ensureStatusMasterDefaults($conn);

    $total = array_sum($counts);
    return [
        'ok' => true,
        'message' => $total > 0
            ? "Inquiry masters seeded — statuses {$counts['inquiry_statuses']}, follow-up {$counts['follow_up_statuses']}, sources {$counts['inquiry_sources']}."
            : 'Inquiry masters already present. Nothing new inserted.',
        'counts' => $counts,
    ];
}

/**
 * Seed Sales Status + Packing Type masters (missing names only).
 */
function seedSalesDocumentMasters($conn = null): array
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    ensureMasterTables($conn);
    $counts = ['sales_statuses' => 0, 'packing_types' => 0];
    $salesRows = [
        ['name' => 'Pending', 'color' => '#E2E8F0', 'text_color' => '#0f172a', 'is_default' => 1, 'sort' => 1],
        ['name' => 'Approve', 'color' => '#FFE4E6', 'text_color' => '#e11d48', 'is_default' => 0, 'sort' => 2],
        ['name' => 'In Production', 'color' => '#DBEAFE', 'text_color' => '#1D4ED8', 'is_default' => 0, 'sort' => 3],
        ['name' => 'Partial Dispatch', 'color' => '#FFEDD5', 'text_color' => '#ea5e20', 'is_default' => 0, 'sort' => 4],
        ['name' => 'Full Dispatched', 'color' => '#CFFAFE', 'text_color' => '#0891B2', 'is_default' => 0, 'sort' => 5],
        ['name' => 'Closed', 'color' => '#F1F5F9', 'text_color' => '#64748B', 'is_default' => 0, 'sort' => 6],
    ];
    if (dbTableExists($conn, 'master_sales_statuses')) {
        $hasSalesTextColor = function_exists('dbTableColumns')
            && in_array('text_color', dbTableColumns($conn, 'master_sales_statuses'), true);
        // Migrate legacy names → new workflow statuses
        $renames = [
            'Open' => 'Pending',
            'Confirmed' => 'Approve',
            'Dispatched' => 'Full Dispatched',
            'Full Dispatch' => 'Full Dispatched',
        ];
        foreach ($renames as $from => $to) {
            $fromEsc = $conn->real_escape_string($from);
            $toEsc = $conn->real_escape_string($to);
            $hasTo = $conn->query("SELECT id FROM master_sales_statuses WHERE name = '{$toEsc}' LIMIT 1");
            $hasFrom = $conn->query("SELECT id FROM master_sales_statuses WHERE name = '{$fromEsc}' LIMIT 1");
            if ($hasFrom && $hasFrom->num_rows > 0) {
                if ($hasTo && $hasTo->num_rows > 0) {
                    $toId = (int) $hasTo->fetch_assoc()['id'];
                    $fromId = (int) $hasFrom->fetch_assoc()['id'];
                    if ($toId > 0 && $fromId > 0 && $toId !== $fromId && dbTableExists($conn, 'sales_orders')) {
                        $conn->query("UPDATE sales_orders SET sales_status_id = {$toId} WHERE sales_status_id = {$fromId}");
                    }
                    $conn->query("UPDATE master_sales_statuses SET status = 'inactive', deleted_at = NOW() WHERE id = {$fromId}");
                } else {
                    $conn->query("UPDATE master_sales_statuses SET name = '{$toEsc}' WHERE name = '{$fromEsc}'");
                }
            }
        }
        $conn->query("UPDATE master_sales_statuses SET is_default = 0 WHERE status = 'active'");
        foreach ($salesRows as $row) {
            $nameEsc = $conn->real_escape_string((string) $row['name']);
            $colorEsc = $conn->real_escape_string((string) $row['color']);
            $textEsc = $conn->real_escape_string((string) ($row['text_color'] ?? $row['color']));
            $ex = $conn->query("SELECT id FROM master_sales_statuses WHERE name = '{$nameEsc}' LIMIT 1");
            if ($ex && ($er = $ex->fetch_assoc())) {
                $setText = $hasSalesTextColor
                    ? ", text_color = '{$textEsc}'"
                    : '';
                $conn->query(
                    "UPDATE master_sales_statuses SET
                        color = '{$colorEsc}'{$setText},
                        is_default = " . (!empty($row['is_default']) ? 1 : 0) . ",
                        sort_order = " . (int) $row['sort'] . ",
                        status = 'active', deleted_at = NULL, deleted_by = 0
                     WHERE id = " . (int) $er['id']
                );
                continue;
            }
            if ($hasSalesTextColor) {
                $ok = $conn->query(
                    "INSERT INTO master_sales_statuses (name, color, text_color, is_default, sort_order, status)
                     VALUES ('{$nameEsc}', '{$colorEsc}', '{$textEsc}', "
                    . (!empty($row['is_default']) ? 1 : 0) . ', ' . (int) $row['sort'] . ", 'active')"
                );
            } else {
                $ok = $conn->query(
                    "INSERT INTO master_sales_statuses (name, color, is_default, sort_order, status)
                     VALUES ('{$nameEsc}', '{$colorEsc}', "
                    . (!empty($row['is_default']) ? 1 : 0) . ', ' . (int) $row['sort'] . ", 'active')"
                );
            }
            if ($ok) {
                $counts['sales_statuses']++;
            }
        }
    }
    $packRows = [
        ['name' => 'Carton', 'code' => 'CARTON', 'sort' => 1],
        ['name' => 'Wooden Box', 'code' => 'WOODEN', 'sort' => 2],
        ['name' => 'Pallet', 'code' => 'PALLET', 'sort' => 3],
    ];
    if (dbTableExists($conn, 'master_packing_types')) {
        foreach ($packRows as $row) {
            $nameEsc = $conn->real_escape_string((string) $row['name']);
            $ex = $conn->query("SELECT id FROM master_packing_types WHERE name = '{$nameEsc}' LIMIT 1");
            if ($ex && $ex->num_rows > 0) {
                continue;
            }
            $ok = $conn->query(
                "INSERT INTO master_packing_types (name, code, sort_order, status)
                 VALUES ('{$nameEsc}', '" . $conn->real_escape_string((string) $row['code']) . "', "
                . (int) $row['sort'] . ", 'active')"
            );
            if ($ok) {
                $counts['packing_types']++;
            }
        }
    }
    return ['ok' => true, 'counts' => $counts];
}

/**
 * Empty-table seed used by sync / ensureInquiryTables (once per request).
 */
function ensureInquiryPipelineDefaults($conn = null): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    if ($conn === null) {
        $conn = getDBConnection();
    }
    $need = false;
    foreach (['master_inquiry_statuses', 'master_follow_up_statuses', 'master_inquiry_sources'] as $table) {
        if (!dbTableExists($conn, $table)) {
            continue;
        }
        $cnt = $conn->query("SELECT COUNT(*) AS c FROM `{$table}` WHERE status = 'active'");
        $has = $cnt ? (int) ($cnt->fetch_assoc()['c'] ?? 0) : 0;
        if ($has <= 0) {
            $need = true;
            break;
        }
    }
    if ($need) {
        seedInquiryPipelineMasters($conn, []);
    }
}

/**
 * Seed Transport By / Transporter Detail defaults if empty.
 */
function ensureTransportMasterDefaults($conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    if (dbTableExists($conn, 'master_transport_by')) {
        $cnt = $conn->query('SELECT COUNT(*) AS c FROM master_transport_by');
        $has = $cnt ? (int) ($cnt->fetch_assoc()['c'] ?? 0) : 0;
        if ($has === 0) {
            $defaults = [
                ['By Road', 1],
                ['By Rail', 2],
                ['By Air', 3],
                ['Courier', 4],
                ['Self', 5],
            ];
            foreach ($defaults as [$name, $sort]) {
                $nameEsc = $conn->real_escape_string($name);
                $conn->query(
                    "INSERT INTO master_transport_by (name, sort_order, status)
                     VALUES ('{$nameEsc}', " . (int) $sort . ", 'active')"
                );
            }
        }
    }
    if (dbTableExists($conn, 'master_transporter_details')) {
        $cnt = $conn->query('SELECT COUNT(*) AS c FROM master_transporter_details');
        $has = $cnt ? (int) ($cnt->fetch_assoc()['c'] ?? 0) : 0;
        if ($has === 0) {
            $tbId = 0;
            $tbCols = dbTableColumns($conn, 'master_transporter_details');
            $hasTb = in_array('transport_by_id', $tbCols, true);
            if ($hasTb && dbTableExists($conn, 'master_transport_by')) {
                $tbRes = $conn->query(
                    "SELECT id FROM master_transport_by
                     WHERE status = 'active' AND LOWER(TRIM(name)) IN ('self', 'by road')
                     ORDER BY CASE WHEN LOWER(TRIM(name)) = 'self' THEN 0 ELSE 1 END, id ASC
                     LIMIT 1"
                );
                if ($tbRes && ($tbRow = $tbRes->fetch_assoc())) {
                    $tbId = (int) ($tbRow['id'] ?? 0);
                }
            }
            $nameEsc = $conn->real_escape_string('Own Transport');
            if ($hasTb) {
                $conn->query(
                    "INSERT INTO master_transporter_details (transport_by_id, name, sort_order, status)
                     VALUES (" . (int) $tbId . ", '{$nameEsc}', 1, 'active')"
                );
            } else {
                $conn->query(
                    "INSERT INTO master_transporter_details (name, sort_order, status)
                     VALUES ('{$nameEsc}', 1, 'active')"
                );
            }
        }
    }
}

/**
 * Seed one default Terms & Conditions template if the table is empty.
 */
function ensureTermsConditionsDefaults($conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    if (!dbTableExists($conn, 'master_terms_conditions')) {
        return;
    }
    $cnt = $conn->query('SELECT COUNT(*) AS c FROM master_terms_conditions');
    $has = $cnt ? (int) ($cnt->fetch_assoc()['c'] ?? 0) : 0;
    if ($has > 0) {
        return;
    }
    $name = 'Standard Terms & Conditions';
    $content = '<ol>'
        . '<li>Payment: 50% advance with order confirmation and balance before dispatch.</li>'
        . '<li>Delivery: As per agreed schedule from the date of advance receipt.</li>'
        . '<li>Prices: Quoted prices are exclusive of GST unless stated otherwise.</li>'
        . '<li>Warranty: As per manufacturer / company policy for the supplied products.</li>'
        . '<li>Cancellation: Orders once confirmed cannot be cancelled without written approval.</li>'
        . '<li>Jurisdiction: All disputes are subject to local jurisdiction only.</li>'
        . '</ol>';
    $nameEsc = $conn->real_escape_string($name);
    $contentEsc = $conn->real_escape_string($content);
    $conn->query(
        "INSERT INTO master_terms_conditions (name, content, sort_order, status)
         VALUES ('{$nameEsc}', '{$contentEsc}', 1, 'active')"
    );
}

/**
 * Seed default Follow-Up Reasons once if the table is completely empty.
 */
function ensureFollowUpReasonDefaults($conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    if (!dbTableExists($conn, 'master_follow_up_reasons')) {
        return;
    }
    $cnt = $conn->query('SELECT COUNT(*) AS c FROM master_follow_up_reasons');
    $has = $cnt ? (int) ($cnt->fetch_assoc()['c'] ?? 0) : 0;
    if ($has > 0) {
        return;
    }
    $defaults = [
        ['Price Discussion', 1],
        ['Quotation Follow-Up', 2],
        ['Product Details / Demo', 3],
        ['Callback Requested', 4],
        ['Not Reachable / No Response', 5],
        ['Order / Payment Confirmation', 6],
        ['General Follow-Up', 7],
    ];
    foreach ($defaults as [$name, $sort]) {
        $nameEsc = $conn->real_escape_string($name);
        $conn->query(
            "INSERT INTO master_follow_up_reasons (name, sort_order, status) VALUES ('{$nameEsc}', "
            . (int) $sort . ", 'active')"
        );
    }
}

/**
 * Keep only one is_default=1 per status master table
 */
function enforceSingleStatusDefault($table, $keepId)
{
    $table = resolveMasterTableName($table);
    $keepId = (int) $keepId;
    if ($table === '' || $keepId <= 0) {
        return;
    }
    if (!in_array($table, [
        'master_inquiry_statuses',
        'master_follow_up_statuses',
        'master_inquiry_sources',
    ], true)) {
        return;
    }
    $conn = getDBConnection();
    $cols = dbTableColumns($conn, $table);
    if (!in_array('is_default', $cols, true)) {
        return;
    }
    $conn->query("UPDATE `{$table}` SET is_default = 0 WHERE id <> {$keepId} AND is_default = 1");
}

/**
 * Map legacy inquiries.inquiry_status text → inquiry_status_id, then drop text column
 */
function migrateInquiryStatusIds($conn = null, array &$log = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    if ($log === null) {
        $log = [];
    }
    if (!dbTableExists($conn, 'inquiries') || !dbTableExists($conn, 'master_inquiry_statuses')) {
        return;
    }

    $cols = dbTableColumns($conn, 'inquiries');
    if (!in_array('inquiry_status_id', $cols, true)) {
        return;
    }

    // Map by legacy text column if present
    if (in_array('inquiry_status', $cols, true)) {
        $conn->query(
            "UPDATE inquiries i
             INNER JOIN master_inquiry_statuses s ON s.name = i.inquiry_status AND s.status = 'active'
             SET i.inquiry_status_id = s.id
             WHERE (i.inquiry_status_id IS NULL OR i.inquiry_status_id = 0)
               AND i.inquiry_status IS NOT NULL AND i.inquiry_status <> ''"
        );
        $log[] = ['type' => 'ok', 'msg' => 'Migrated inquiry_status text → inquiry_status_id'];

        if (function_exists('dbDropColumnIfExists')) {
            dbDropColumnIfExists($conn, 'inquiries', 'inquiry_status', $log);
        }
    }

    // Default remaining blanks to master default / first active status
    $defaultId = 0;
    $res = $conn->query(
        "SELECT id FROM master_inquiry_statuses WHERE status = 'active' ORDER BY is_default DESC, sort_order ASC, id ASC LIMIT 1"
    );
    if ($res && ($row = $res->fetch_assoc())) {
        $defaultId = (int) $row['id'];
    }
    if ($defaultId > 0) {
        $conn->query(
            'UPDATE inquiries SET inquiry_status_id = ' . (int) $defaultId
            . ' WHERE inquiry_status_id IS NULL OR inquiry_status_id = 0'
        );
    }
}

/**
 * Resolve master module key / legacy table → actual DB table (master_*)
 */
function resolveMasterTableName($keyOrTable)
{
    $keyOrTable = preg_replace('/[^a-z0-9_]/', '', (string) $keyOrTable);
    if ($keyOrTable === '') {
        return '';
    }
    if (strpos($keyOrTable, 'master_') === 0) {
        return $keyOrTable;
    }
    if (!function_exists('getMasterConfig')) {
        require_once __DIR__ . '/masters_config.php';
    }
    $cfg = getMasterConfig($keyOrTable);
    if ($cfg && !empty($cfg['table'])) {
        return preg_replace('/[^a-z0-9_]/', '', (string) $cfg['table']);
    }
    // Known bare master names → prefix
    static $bare = [
        'departments' => 1, 'designations' => 1, 'countries' => 1, 'states' => 1,
        'cities' => 1, 'areas' => 1, 'branches' => 1, 'inquiry_statuses' => 1, 'follow_up_statuses' => 1,
        'follow_up_reasons' => 1, 'follow_up_through' => 1,
        'inquiry_sources' => 1, 'customer_types' => 1,
        'terms_conditions' => 1, 'transport_by' => 1, 'transporter_details' => 1,
        'product_categories' => 1,
        'product_subcategories' => 1, 'products' => 1, 'product_variants' => 1,
        'product_variant_masters' => 1,
        'expense_categories' => 1, 'expense_subcategories' => 1, 'leave_types' => 1,
        'units' => 1, 'order_units' => 1, 'product_tax' => 1, 'sales_statuses' => 1,
    ];
    if (isset($bare[$keyOrTable])) {
        return 'master_' . $keyOrTable;
    }
    return $keyOrTable;
}

function countMasterRows($table)
{
    $conn = getDBConnection();
    ensureMasterTables($conn);
    $table = resolveMasterTableName($table);
    if ($table === '') {
        return 0;
    }
    $res = $conn->query("SELECT COUNT(*) AS c FROM `{$table}` WHERE status = 'active'");
    return $res ? (int) $res->fetch_assoc()['c'] : 0;
}

function getMasterRow($table, $id)
{
    $conn = getDBConnection();
    ensureMasterTables($conn);
    $table = resolveMasterTableName($table);
    $id = (int) $id;
    $res = $conn->query("SELECT * FROM `{$table}` WHERE id = " . (int) $id . ' LIMIT 1');
    return ($res && ($row = $res->fetch_assoc())) ? $row : null;
}

function getActiveMasterRows($table, $orderBy = 'id ASC')
{
    $conn = getDBConnection();
    ensureMasterTables($conn);
    $table = resolveMasterTableName($table);
    $orderBy = preg_replace('/[^a-z0-9_, ]/', '', $orderBy);
    if ($orderBy === '') {
        $orderBy = 'id ASC';
    }
    $rows = [];
    $res = $conn->query("SELECT * FROM `{$table}` WHERE status = 'active' ORDER BY {$orderBy}");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    return $rows;
}

/**
 * Lightweight active options filtered by parent (for location cascade AJAX).
 * Returns [{id, name, <parentCol>?}, ...] — never SELECT *.
 *
 * @param string $table short or master_* table
 * @param string $parentColumn e.g. country_id / state_id / city_id
 * @param int $parentId
 * @return array<int, array{id:int,name:string}>
 */
function getActiveMasterOptionsByParent($table, $parentColumn, $parentId, $orderBy = 'name ASC')
{
    $conn = getDBConnection();
    ensureMasterTables($conn);
    $table = resolveMasterTableName($table);
    $parentColumn = preg_replace('/[^a-z0-9_]/', '', (string) $parentColumn);
    $parentId = (int) $parentId;
    if ($table === '' || $parentColumn === '' || $parentId <= 0) {
        return [];
    }
    $orderBy = preg_replace('/[^a-z0-9_, ]/', '', (string) $orderBy);
    if ($orderBy === '') {
        $orderBy = 'name ASC';
    }
    $rows = [];
    $sql = "SELECT id, name, `{$parentColumn}` AS parent_id
            FROM `{$table}`
            WHERE status = 'active' AND `{$parentColumn}` = " . (int) $parentId . "
            ORDER BY {$orderBy}";
    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = [
                'id' => (int) $row['id'],
                'name' => (string) ($row['name'] ?? ''),
                $parentColumn => (int) ($row['parent_id'] ?? 0),
            ];
        }
    }
    return $rows;
}

/**
 * Resolve id => name for a small set of IDs (avoids loading full master tables).
 *
 * @param int[] $ids
 * @return array<int, string>
 */
function getMasterNamesByIds($table, array $ids)
{
    $conn = getDBConnection();
    ensureMasterTables($conn);
    $table = resolveMasterTableName($table);
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static function ($v) {
        return $v > 0;
    })));
    if ($table === '' || $ids === []) {
        return [];
    }
    $in = implode(',', $ids);
    $map = [];
    $res = $conn->query("SELECT id, name FROM `{$table}` WHERE id IN ({$in})");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $map[(int) $row['id']] = (string) ($row['name'] ?? '');
        }
    }
    return $map;
}

function softDeleteMasterRow($table, $id)
{
    $conn = getDBConnection();
    ensureMasterTables($conn);
    $table = resolveMasterTableName($table);
    $id = (int) $id;
    $deletedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE `{$table}`
         SET status = 'inactive', deleted_at = NOW(), deleted_by = " . (int) $deletedBy . "
         WHERE id = " . (int) $id . " AND status = 'active'"
    );
    $affected = (int) $conn->affected_rows;
    if (!$ok || $affected <= 0) {
        return false;
    }

    // Cascade soft-delete: category → subcategory → product → variant
    if ($table === 'master_product_categories') {
        foreach (getMasterIdsByParent('product_subcategories', 'product_category_id', $id, true) as $cid) {
            softDeleteMasterRow('product_subcategories', $cid);
        }
        foreach (getMasterIdsByParent('products', 'product_category_id', $id, true) as $pid) {
            softDeleteMasterRow('products', $pid);
        }
    } elseif ($table === 'master_product_subcategories') {
        foreach (getMasterIdsByParent('products', 'product_subcategory_id', $id, true) as $pid) {
            softDeleteMasterRow('products', $pid);
        }
    } elseif ($table === 'master_products') {
        foreach (getMasterIdsByParent('product_variants', 'product_id', $id, true) as $vid) {
            softDeleteMasterRow('product_variants', $vid);
        }
    }

    return true;
}

/**
 * Restore soft-deleted master row (inactive → active)
 */
function restoreMasterRow($table, $id)
{
    $conn = getDBConnection();
    ensureMasterTables($conn);
    $table = resolveMasterTableName($table);
    $id = (int) $id;
    $updatedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE `{$table}`
         SET status = 'active', deleted_at = NULL, deleted_by = 0, updated_by = " . (int) $updatedBy . "
         WHERE id = " . (int) $id . " AND status = 'inactive'"
    );
    $affected = (int) $conn->affected_rows;
    if (!$ok || $affected <= 0) {
        return false;
    }

    // Cascade restore children under this parent
    if ($table === 'master_product_categories') {
        foreach (getMasterIdsByParent('product_subcategories', 'product_category_id', $id, false) as $cid) {
            restoreMasterRow('product_subcategories', $cid);
        }
        foreach (getMasterIdsByParent('products', 'product_category_id', $id, false) as $pid) {
            restoreMasterRow('products', $pid);
        }
    } elseif ($table === 'master_product_subcategories') {
        foreach (getMasterIdsByParent('products', 'product_subcategory_id', $id, false) as $pid) {
            restoreMasterRow('products', $pid);
        }
    } elseif ($table === 'master_products') {
        foreach (getMasterIdsByParent('product_variants', 'product_id', $id, false) as $vid) {
            restoreMasterRow('product_variants', $vid);
        }
    }

    return true;
}

/**
 * Whether this master supports list drag-drop sort_order.
 */
function masterConfigIsSortable(array $config)
{
    return !empty($config['sortable']);
}

/**
 * Next sort_order value for a master table insert.
 */
function masterNextSortOrder($table)
{
    $table = preg_replace('/[^a-z0-9_]/', '', (string) $table);
    if ($table === '') {
        return 1;
    }
    $conn = getDBConnection();
    $cols = dbTableColumns($conn, $table);
    if (!in_array('sort_order', $cols, true)) {
        return 1;
    }
    $res = $conn->query("SELECT COALESCE(MAX(sort_order), 0) AS m FROM `{$table}`");
    $max = $res ? (int) ($res->fetch_assoc()['m'] ?? 0) : 0;
    return $max + 1;
}

/**
 * Persist drag-drop order: ids[] get sort_order 1..n.
 *
 * @param int[] $ids
 */
function reorderMasterRows(array $config, array $ids)
{
    if (!masterConfigIsSortable($config)) {
        return ['ok' => false, 'message' => 'This master does not support sorting.'];
    }
    $table = preg_replace('/[^a-z0-9_]/', '', (string) ($config['table'] ?? ''));
    if ($table === '') {
        return ['ok' => false, 'message' => 'Invalid master table.'];
    }
    $conn = getDBConnection();
    ensureMasterTables($conn);
    $cols = dbTableColumns($conn, $table);
    if (!in_array('sort_order', $cols, true)) {
        return ['ok' => false, 'message' => 'sort_order column missing.'];
    }

    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static function ($v) {
        return $v > 0;
    })));
    if ($ids === []) {
        return ['ok' => false, 'message' => 'No rows to reorder.'];
    }

    $uid = function_exists('auditUserId') ? (int) auditUserId() : 0;
    $hasUpdatedBy = in_array('updated_by', $cols, true);
    $okAll = true;
    $error = '';
    $sort = 1;
    foreach ($ids as $id) {
        $sql = "UPDATE `{$table}` SET sort_order = " . (int) $sort;
        if ($hasUpdatedBy) {
            $sql .= ', updated_by = ' . (int) $uid;
        }
        $sql .= ' WHERE id = ' . (int) $id . " AND status = 'active'";
        if (!$conn->query($sql)) {
            $okAll = false;
            $error = $conn->error;
            break;
        }
        $sort++;
    }

    return $okAll
        ? ['ok' => true, 'message' => 'Order updated.']
        : ['ok' => false, 'message' => 'Reorder failed: ' . $error];
}

/**
 * Normalize URL input to http(s). Empty stays empty.
 */
function normalizeMasterUrl($url)
{
    $url = trim((string) $url);
    if ($url === '') {
        return '';
    }
    if (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
        $url = 'https://' . $url;
    }
    return $url;
}

/**
 * True when empty or valid http/https URL with a host.
 */
function isValidMasterUrl($url)
{
    $url = normalizeMasterUrl($url);
    if ($url === '') {
        return true;
    }
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return false;
    }
    $parts = parse_url($url);
    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    $host = trim((string) ($parts['host'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true)) {
        return false;
    }
    if ($host === '' || strpos($host, '.') === false) {
        return false;
    }
    return (bool) preg_match('/^[a-z0-9.-]+$/i', $host);
}

function collectMasterPostData(array $config, array $post)
{
    $data = [];
    foreach ($config['fields'] as $field) {
        if (!empty($field['virtual'])) {
            continue;
        }
        $name = $field['name'];
        $raw = $post[$name] ?? ($field['default'] ?? '');
        if (is_string($raw)) {
            $raw = trim($raw);
        }
        $type = $field['type'];
        $isFk = !empty($field['options_from']) || substr($name, -3) === '_id';
        if ($type === 'file') {
            // Path string set by upload handler in save.php; keep existing if no new file
            $existing = trim((string) ($post[$name . '_existing'] ?? ''));
            $data[$name] = $existing;
        } elseif ($type === 'checkbox') {
            // Last posted value wins (hidden 0 + checkbox 1)
            if (is_array($post[$name] ?? null)) {
                $arr = $post[$name];
                $raw = end($arr);
            }
            $data[$name] = ((string) $raw === '1' || (int) $raw === 1) ? 1 : 0;
        } elseif ($type === 'ckeditor') {
            if (!function_exists('sanitizeQuotationHtml')) {
                require_once __DIR__ . '/quotation_helper.php';
            }
            $data[$name] = sanitizeQuotationHtml((string) $raw);
        } elseif ($type === 'number' || ($type === 'select' && $isFk) || (!empty($field['bind']) && $field['bind'] === 'int')) {
            if ($raw === '' || $raw === null) {
                $data[$name] = isset($field['default']) ? (int) $field['default'] : 0;
            } else {
                $data[$name] = (strpos((string) ($field['step'] ?? ''), '.') !== false)
                    || (!empty($field['bind']) && $field['bind'] === 'float')
                    ? (float) $raw
                    : (int) $raw;
            }
        } elseif ($type === 'date') {
            $data[$name] = ($raw === '' || $raw === null) ? null : parseDateInput($raw);
        } elseif ($type === 'time') {
            $data[$name] = ($raw === '') ? null : $raw;
        } else {
            $val = $raw;
            if (($field['validate'] ?? '') === 'url' && is_string($val) && $val !== '') {
                $val = normalizeMasterUrl($val);
            }
            $data[$name] = $val;
        }
    }
    return $data;
}

/**
 * Parent FK columns that scope name uniqueness (child masters).
 *
 * @return string[]
 */
function masterNameUniqueScopeColumns(array $config)
{
    $map = [
        'designations'           => ['department_id'],
        'states'                 => ['country_id'],
        'cities'                 => ['state_id'],
        'areas'                  => ['city_id'],
        'product_subcategories'  => ['product_category_id'],
        'expense_subcategories'  => ['category_id', 'expense_type'],
        'product_variants'       => ['product_id'],
        'products'               => ['product_category_id', 'product_subcategory_id'],
        'transporter_details'    => ['transport_by_id'],
    ];
    return $map[$config['key'] ?? ''] ?? [];
}

/**
 * True when an active row already uses this name (case-insensitive).
 */
function masterNameExists(array $config, $name, $excludeId = 0, array $data = [])
{
    $table = preg_replace('/[^a-z0-9_]/', '', (string) ($config['table'] ?? ''));
    $nameField = preg_replace('/[^a-z0-9_]/', '', (string) ($config['name_field'] ?? 'name'));
    $name = trim((string) $name);
    if ($table === '' || $nameField === '' || $name === '') {
        return false;
    }

    $conn = getDBConnection();
    ensureMasterTables($conn);
    $cols = dbTableColumns($conn, $table);
    if (!in_array($nameField, $cols, true)) {
        return false;
    }

    $nameEsc = $conn->real_escape_string($name);
    $where = [
        "t.status = 'active'",
        "LOWER(TRIM(t.`{$nameField}`)) = LOWER(TRIM('{$nameEsc}'))",
    ];
    $excludeId = (int) $excludeId;
    if ($excludeId > 0) {
        $where[] = 't.id <> ' . $excludeId;
    }
    if (($config['key'] ?? '') === 'sales_statuses' && in_array('sales_type', $cols, true)) {
        $st = trim((string) ($data['sales_type'] ?? 'order'));
        $where[] = "IFNULL(t.sales_type, 'order') = '" . $conn->real_escape_string($st) . "'";
    }

    foreach (masterNameUniqueScopeColumns($config) as $scopeCol) {
        $scopeCol = preg_replace('/[^a-z0-9_]/', '', (string) $scopeCol);
        if ($scopeCol === '' || !in_array($scopeCol, $cols, true)) {
            continue;
        }
        $rawScope = $data[$scopeCol] ?? '';
        // Int FK scopes (category_id, …)
        if (substr($scopeCol, -3) === '_id' || is_numeric($rawScope)) {
            $scopeVal = (int) $rawScope;
            if ($scopeVal > 0) {
                $where[] = "t.`{$scopeCol}` = " . $scopeVal;
            }
            continue;
        }
        // String scopes (e.g. expense_type)
        $scopeStr = strtolower(trim((string) $rawScope));
        if ($scopeStr !== '') {
            $where[] = "LOWER(TRIM(t.`{$scopeCol}`)) = '" . $conn->real_escape_string($scopeStr) . "'";
        }
    }

    $sql = "SELECT t.id FROM `{$table}` t WHERE " . implode(' AND ', $where) . ' LIMIT 1';
    $res = $conn->query($sql);
    return $res && $res->fetch_assoc();
}

/**
 * Expense subcategory: same Category + Name + Type must not reuse the same employee.
 *
 * @param int[] $userIds
 * @return string error message or ''
 */
function validateExpenseSubcategoryEmployees(array $data, array $userIds, $excludeId = 0)
{
    $conn = getDBConnection();
    if (!dbTableExists($conn, 'expense_subcategory_employees')
        || !dbTableExists($conn, 'master_expense_subcategories')
    ) {
        return '';
    }

    $categoryId = (int) ($data['category_id'] ?? 0);
    $name = trim((string) ($data['name'] ?? ''));
    $etype = strtolower(trim((string) ($data['expense_type'] ?? '')));
    $excludeId = (int) $excludeId;

    $ids = [];
    foreach ($userIds as $uid) {
        $uid = (int) $uid;
        if ($uid > 0) {
            $ids[$uid] = true;
        }
    }
    $ids = array_keys($ids);
    if ($ids === [] || $categoryId <= 0 || $name === '' || $etype === '') {
        return '';
    }

    if (!function_exists('getInquiryUserOptions')) {
        require_once __DIR__ . '/inquiry_helper.php';
    }
    $userOpts = getInquiryUserOptions();

    $nameEsc = $conn->real_escape_string($name);
    $typeEsc = $conn->real_escape_string($etype);
    $idList = implode(',', array_map('intval', $ids));

    $sql = 'SELECT e.user_id, s.name AS sub_name
            FROM expense_subcategory_employees e
            INNER JOIN master_expense_subcategories s ON s.id = e.subcategory_id
            WHERE e.user_id IN (' . $idList . ')
              AND s.category_id = ' . $categoryId . "
              AND LOWER(TRIM(s.name)) = LOWER(TRIM('{$nameEsc}'))
              AND LOWER(TRIM(s.expense_type)) = '{$typeEsc}'
              AND s.status = 'active'
              AND e.subcategory_id <> " . $excludeId . '
            LIMIT 1';
    $res = $conn->query($sql);
    if ($res && ($row = $res->fetch_assoc())) {
        $uid = (int) ($row['user_id'] ?? 0);
        $empLabel = trim((string) ($userOpts[$uid] ?? ''));
        if ($empLabel === '') {
            $empLabel = '#' . $uid;
        }
        return 'Employee "' . $empLabel . '" is already assigned for this Category + Subcategory + Type. Same employee cannot be added again.';
    }

    return '';
}

/**
 * @param int $excludeId Current row id on edit (0 for add)
 */
function validateMasterData(array $config, array $data, $excludeId = 0)
{
    $nameField = (string) ($config['name_field'] ?? 'name');
    $nameLabel = 'Name';
    foreach ($config['fields'] as $field) {
        if (!empty($field['virtual'])) {
            continue;
        }
        if (($field['name'] ?? '') === $nameField && !empty($field['label'])) {
            $nameLabel = (string) $field['label'];
        }
        if (!masterFieldRequiredForData($field, $data)) {
            continue;
        }
        $v = $data[$field['name']] ?? '';
        if (($field['type'] ?? '') === 'ckeditor') {
            $plain = trim(html_entity_decode(strip_tags((string) $v), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($plain === '') {
                return $field['label'] . ' is required.';
            }
            continue;
        }
        $type = (string) ($field['type'] ?? '');
        if ($type === 'number' || (!empty($field['bind']) && in_array($field['bind'], ['float', 'int'], true))) {
            if ($v === '' || $v === null || (is_numeric($v) && (float) $v <= 0)) {
                return $field['label'] . ' is required.';
            }
            continue;
        }
        if ($v === '' || $v === null || $v === 0 || $v === '0') {
            return $field['label'] . ' is required.';
        }
    }

    // Optional URL fields (expo_url, link_url, etc.)
    foreach ($config['fields'] as $field) {
        if (!empty($field['virtual']) || ($field['validate'] ?? '') !== 'url') {
            continue;
        }
        $fname = (string) ($field['name'] ?? '');
        if ($fname === '' || !array_key_exists($fname, $data)) {
            continue;
        }
        $urlVal = trim((string) ($data[$fname] ?? ''));
        if ($urlVal === '') {
            continue;
        }
        if (!isValidMasterUrl($urlVal)) {
            $label = (string) ($field['label'] ?? 'URL');
            return $label . ' must be a valid URL (e.g. https://example.com).';
        }
        $data[$fname] = normalizeMasterUrl($urlVal);
    }

    // Expense subcategory: max >= min for General
    if (($config['key'] ?? '') === 'expense_subcategories'
        && strtolower((string) ($data['expense_type'] ?? '')) === 'general'
    ) {
        $minA = (float) ($data['min_amount'] ?? 0);
        $maxA = (float) ($data['max_amount'] ?? 0);
        if ($maxA < $minA) {
            return 'Max Amount must be greater than or equal to Min Amount.';
        }
    }

    // Branch: latitude + longitude must be unique among active rows
    if (($config['key'] ?? '') === 'branches') {
        $lat = isset($data['latitude']) ? (float) $data['latitude'] : 0.0;
        $lng = isset($data['longitude']) ? (float) $data['longitude'] : 0.0;
        if ($lat != 0.0 || $lng != 0.0) {
            $conn = getDBConnection();
            ensureMasterTables($conn);
            $latSql = number_format($lat, 7, '.', '');
            $lngSql = number_format($lng, 7, '.', '');
            $sql = "SELECT id, name FROM master_branches
                    WHERE status = 'active'
                      AND ROUND(latitude, 7) = ROUND({$latSql}, 7)
                      AND ROUND(longitude, 7) = ROUND({$lngSql}, 7)
                      AND id <> " . (int) $excludeId . '
                    LIMIT 1';
            $res = $conn->query($sql);
            if ($res && ($dup = $res->fetch_assoc())) {
                $dupName = trim((string) ($dup['name'] ?? ''));
                if ($dupName === '') {
                    $dupName = '#' . (int) ($dup['id'] ?? 0);
                }
                return 'This Latitude & Longitude already used by branch "' . $dupName . '". Location must be unique.';
            }
        }
    }

    if ($nameField !== '' && array_key_exists($nameField, $data)) {
        $nameVal = trim((string) ($data[$nameField] ?? ''));
        if ($nameVal !== '' && masterNameExists($config, $nameVal, (int) $excludeId, $data)) {
            if (($config['key'] ?? '') === 'expense_subcategories') {
                return $nameLabel . ' already exists for this Category and Type.';
            }
            if (($config['key'] ?? '') === 'products') {
                return $nameLabel . ' already exists for this Category and Sub Category.';
            }
            return $nameLabel . ' already exists.';
        }
    }

    return '';
}

/**
 * Active options for FK select fields: [id => name]
 */
function getMasterSelectOptions($table, $orderBy = 'name ASC')
{
    $table = resolveMasterTableName($table);
    if ($table === '') {
        return [];
    }
    $rows = getActiveMasterRows($table, $orderBy);
    $opts = [];
    if ($table === 'master_products') {
        if (!function_exists('formatCrmProductLabel')) {
            require_once __DIR__ . '/quotation_helper.php';
        }
        foreach ($rows as $r) {
            $opts[(int) $r['id']] = formatCrmProductLabel(
                (string) ($r['name'] ?? ''),
                '',
                (string) ($r['code'] ?? '')
            );
        }
        return $opts;
    }
    if ($table === 'master_product_variants') {
        if (!function_exists('formatCrmProductLabel')) {
            require_once __DIR__ . '/quotation_helper.php';
        }
        $productNames = [];
        foreach (getActiveMasterRows('products', 'name ASC') as $p) {
            $productNames[(int) $p['id']] = [
                'name' => (string) ($p['name'] ?? ''),
                'code' => (string) ($p['code'] ?? ''),
            ];
        }
        foreach ($rows as $r) {
            $pid = (int) ($r['product_id'] ?? 0);
            $p = $productNames[$pid] ?? ['name' => '', 'code' => ''];
            $vCode = trim((string) ($r['code'] ?? ''));
            if ($vCode === '') {
                $vCode = (string) ($p['code'] ?? '');
            }
            $opts[(int) $r['id']] = formatCrmProductLabel(
                (string) ($p['name'] ?? ''),
                (string) ($r['name'] ?? ''),
                $vCode
            );
        }
        return $opts;
    }
    foreach ($rows as $r) {
        $opts[(int) $r['id']] = (string) ($r['name'] ?? ('#' . $r['id']));
    }
    return $opts;
}

/**
 * id => name map (cached per request).
 * Huge tables (cities/areas) stay lazy — pass $primeIds to load only needed rows.
 *
 * @param string $table
 * @param int[]|null $primeIds When set, fetch/merge these ids into the cache (no full table load).
 * @return array<int,string>
 */
function getMasterNameMap($table, array $primeIds = null)
{
    static $cache = [];
    static $loadedFull = [];
    $table = resolveMasterTableName($table);
    if ($table === '') {
        return [];
    }

    $huge = ($table === 'master_cities' || $table === 'master_areas');

    if ($primeIds !== null) {
        if (!isset($cache[$table])) {
            $cache[$table] = [];
        }
        $need = [];
        foreach ($primeIds as $id) {
            $id = (int) $id;
            if ($id > 0 && !array_key_exists($id, $cache[$table])) {
                $need[] = $id;
            }
        }
        if ($need !== []) {
            $conn = getDBConnection();
            ensureMasterTables($conn);
            $idList = implode(',', array_values(array_unique($need)));
            $res = $conn->query("SELECT id, name FROM `{$table}` WHERE id IN ({$idList})");
            if ($res) {
                while ($r = $res->fetch_assoc()) {
                    $cache[$table][(int) $r['id']] = (string) ($r['name'] ?? ('#' . $r['id']));
                }
            }
            // Mark missing ids so we don't re-query every cell
            foreach ($need as $id) {
                if (!array_key_exists($id, $cache[$table])) {
                    $cache[$table][$id] = '';
                }
            }
        }
        return $cache[$table];
    }

    if ($huge) {
        if (!isset($cache[$table])) {
            $cache[$table] = [];
        }
        return $cache[$table];
    }

    if (empty($loadedFull[$table])) {
        $cache[$table] = getMasterSelectOptions($table);
        $loadedFull[$table] = true;
    }
    return $cache[$table];
}

/**
 * Child IDs by parent column / parent ID list (no JOIN on main list query)
 * @param int|int[] $parentId
 * @return int[]
 */
function getMasterIdsByParent($table, $parentColumn, $parentId, $activeOnly = true)
{
    $table = resolveMasterTableName($table);
    $parentColumn = preg_replace('/[^a-z0-9_]/', '', (string) $parentColumn);
    $parentIds = is_array($parentId) ? $parentId : [(int) $parentId];
    $parentIds = array_values(array_unique(array_filter(array_map('intval', $parentIds), static function ($v) {
        return $v > 0;
    })));
    if ($table === '' || $parentColumn === '' || $parentIds === []) {
        return [];
    }

    $conn = getDBConnection();
    ensureMasterTables($conn);
    $idList = implode(',', $parentIds);
    $sql = "SELECT id FROM `{$table}` WHERE `{$parentColumn}` IN ({$idList})" . ($activeOnly ? " AND status = 'active'" : '');
    $res = $conn->query($sql);
    $ids = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $ids[] = (int) $row['id'];
        }
    }
    return $ids;
}

/**
 * Build col IN (1,2,3); empty IDs → false filter (1=0)
 * @param int[] $ids
 * @return string SQL fragment (e.g. col IN (1,2,3)) or 1=0 when no IDs
 */
function masterInClause($column, array $ids)
{
    $column = preg_replace('/[^a-z0-9_.]/', '', (string) $column);
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static function ($v) {
        return $v > 0;
    })));
    if ($ids === []) {
        return '1=0';
    }
    $idList = implode(',', $ids);
    return "{$column} IN ({$idList})";
}

/**
 * Resolve select options for a field (static or options_from table)
 */
function resolveMasterFieldOptions(array $field)
{
    if (!empty($field['options']) && is_array($field['options'])) {
        return $field['options'];
    }
    if (!empty($field['options_from'])) {
        $from = $field['options_from'];
        $table = is_array($from) ? ($from['table'] ?? '') : $from;
        if ($table === 'users') {
            if (!function_exists('getInquiryUserOptions')) {
                require_once __DIR__ . '/inquiry_helper.php';
            }
            return getInquiryUserOptions();
        }
        return getMasterSelectOptions($table);
    }
    return [];
}

/**
 * Whether field should be required for current posted/saved data (required_when).
 */
function masterFieldRequiredForData(array $field, array $data)
{
    if (!empty($field['required_when']) && is_array($field['required_when'])) {
        foreach ($field['required_when'] as $dep => $want) {
            $got = (string) ($data[$dep] ?? '');
            if (is_array($want)) {
                if (!in_array($got, array_map('strval', $want), true)) {
                    return false;
                }
            } elseif ($got !== (string) $want) {
                return false;
            }
        }
        return true;
    }
    return !empty($field['required']);
}

/**
 * Selected employee IDs for expense subcategory.
 *
 * @return int[]
 */
function getExpenseSubcategoryEmployeeIds($subcategoryId)
{
    $conn = getDBConnection();
    $subcategoryId = (int) $subcategoryId;
    if ($subcategoryId <= 0 || !dbTableExists($conn, 'expense_subcategory_employees')) {
        return [];
    }
    $ids = [];
    $res = $conn->query(
        'SELECT user_id FROM expense_subcategory_employees WHERE subcategory_id = ' . $subcategoryId
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $uid = (int) ($row['user_id'] ?? 0);
            if ($uid > 0) {
                $ids[] = $uid;
            }
        }
    }
    return $ids;
}

/**
 * Replace expense subcategory ↔ employee links.
 *
 * @param int[] $userIds
 */
function saveExpenseSubcategoryEmployees($subcategoryId, array $userIds)
{
    $conn = getDBConnection();
    $subcategoryId = (int) $subcategoryId;
    if ($subcategoryId <= 0 || !dbTableExists($conn, 'expense_subcategory_employees')) {
        return;
    }
    $conn->query('DELETE FROM expense_subcategory_employees WHERE subcategory_id = ' . $subcategoryId);
    $seen = [];
    foreach ($userIds as $uid) {
        $uid = (int) $uid;
        if ($uid <= 0 || isset($seen[$uid])) {
            continue;
        }
        $seen[$uid] = true;
        $conn->query(
            'INSERT INTO expense_subcategory_employees (subcategory_id, user_id) VALUES ('
            . $subcategoryId . ', ' . $uid . ')'
        );
    }
}

function saveMasterRow(array $config, array $data, $id = 0)
{
    $conn = getDBConnection();
    ensureMasterTables($conn);

    $table = preg_replace('/[^a-z0-9_]/', '', $config['table']);
    // City: keep country_id in sync with selected state when missing/mismatched
    if ($table === 'master_cities' && in_array('country_id', dbTableColumns($conn, $table), true)) {
        $stateId = (int) ($data['state_id'] ?? 0);
        $countryId = (int) ($data['country_id'] ?? 0);
        if ($stateId > 0) {
            $sRes = $conn->query(
                'SELECT country_id FROM master_states WHERE id = ' . $stateId . ' LIMIT 1'
            );
            $stateCountry = 0;
            if ($sRes && ($sRow = $sRes->fetch_assoc())) {
                $stateCountry = (int) ($sRow['country_id'] ?? 0);
            }
            if ($stateCountry > 0 && ($countryId <= 0 || $countryId !== $stateCountry)) {
                $data['country_id'] = $stateCountry;
            }
        }
    }
    // Area: keep country_id / state_id in sync with selected city
    if ($table === 'master_areas') {
        $areaCols = dbTableColumns($conn, $table);
        $cityId = (int) ($data['city_id'] ?? 0);
        if ($cityId > 0 && dbTableExists($conn, 'master_cities')) {
            $cityHasCountry = in_array('country_id', dbTableColumns($conn, 'master_cities'), true);
            $cSql = $cityHasCountry
                ? 'SELECT state_id, country_id FROM master_cities WHERE id = ' . $cityId . ' LIMIT 1'
                : 'SELECT state_id FROM master_cities WHERE id = ' . $cityId . ' LIMIT 1';
            $cRes = $conn->query($cSql);
            if ($cRes && ($cRow = $cRes->fetch_assoc())) {
                $cityState = (int) ($cRow['state_id'] ?? 0);
                $cityCountry = (int) ($cRow['country_id'] ?? 0);
                if ($cityCountry <= 0 && $cityState > 0) {
                    $sRes = $conn->query(
                        'SELECT country_id FROM master_states WHERE id = ' . $cityState . ' LIMIT 1'
                    );
                    if ($sRes && ($sRow = $sRes->fetch_assoc())) {
                        $cityCountry = (int) ($sRow['country_id'] ?? 0);
                    }
                }
                if (in_array('state_id', $areaCols, true) && $cityState > 0) {
                    $data['state_id'] = $cityState;
                }
                if (in_array('country_id', $areaCols, true) && $cityCountry > 0) {
                    $data['country_id'] = $cityCountry;
                }
            }
        }
    }
    if ($table === 'master_products' && array_key_exists('product_tax_id', $data)) {
        $taxId = (int) $data['product_tax_id'];
        $taxRate = 0.0;
        if ($taxId > 0) {
            $tRes = $conn->query("SELECT rate FROM master_product_tax WHERE id = {$taxId} AND status = 'active' LIMIT 1");
            if ($tRes && ($tRow = $tRes->fetch_assoc())) {
                $taxRate = (float) ($tRow['rate'] ?? 0);
            }
        }
        $data['gst_rate'] = $taxRate;
    }
    $cols = array_keys($data);
    $id = (int) $id;

    foreach ($cols as $c) {
        if ($data[$c] === null) {
            $data[$c] = '';
        }
    }

    if ($id > 0) {
        $sets = [];
        foreach ($cols as $c) {
            if ($data[$c] === '' && isMasterDateTimeField($config, $c)) {
                $sets[] = "`{$c}` = NULL";
            } else {
                $sets[] = "`{$c}` = " . masterSqlValue($conn, $data[$c]);
            }
        }
        $updatedBy = auditUserId();
        $sets[] = '`updated_by` = ' . (int) $updatedBy;
        $sql = "UPDATE `{$table}` SET " . implode(', ', $sets) . ' WHERE id = ' . (int) $id;
        $ok = $conn->query($sql);
        $error = $conn->error;
        if ($ok && !empty($data['is_default'])) {
            enforceSingleStatusDefault($table, $id);
        }
        return ['ok' => $ok, 'id' => $id, 'error' => $error];
    }

    // Web panel create → platform = web (Android/API can pass platform in $data)
    $tableCols = dbTableColumns($conn, $table);
    if (in_array('platform', $tableCols, true) && !array_key_exists('platform', $data)) {
        $data['platform'] = 'web';
        $cols[] = 'platform';
    } elseif (array_key_exists('platform', $data)) {
        $data['platform'] = normalizeApiPlatform($data['platform']);
    }

    // Auto sort_order on create when column exists and form no longer posts it
    if (in_array('sort_order', $tableCols, true) && !array_key_exists('sort_order', $data)) {
        $data['sort_order'] = masterNextSortOrder($table);
        $cols[] = 'sort_order';
    }

    $colParts = [];
    $valParts = [];
    foreach ($cols as $c) {
        $colParts[] = "`{$c}`";
        if ($data[$c] === '' && isMasterDateTimeField($config, $c)) {
            $valParts[] = 'NULL';
        } else {
            $valParts[] = masterSqlValue($conn, $data[$c]);
        }
    }
    $createdBy = auditUserId();
    $colParts[] = '`created_by`';
    $colParts[] = '`updated_by`';
    $valParts[] = (string) (int) $createdBy;
    $valParts[] = (string) (int) $createdBy;
    $sql = "INSERT INTO `{$table}` (" . implode(', ', $colParts) . ", status) VALUES (" . implode(', ', $valParts) . ", 'active')";
    $ok = $conn->query($sql);
    $error = $conn->error;
    $newId = (int) $conn->insert_id;
    if ($ok && $newId > 0 && !empty($data['is_default'])) {
        enforceSingleStatusDefault($table, $newId);
    }
    return ['ok' => $ok, 'id' => $newId, 'error' => $error];
}

/**
 * Validate Product Variants grid for duplicate names in the same submit.
 */
function validateProductVariantsGrid(array $post)
{
    $names = is_array($post['variant_name'] ?? null) ? $post['variant_name'] : [];
    $seen = [];
    foreach ($names as $rawName) {
        $name = trim((string) $rawName);
        if ($name === '') {
            continue;
        }
        $key = strtolower($name);
        if (isset($seen[$key])) {
            return 'Variant name "' . $name . '" already exists.';
        }
        $seen[$key] = true;
    }
    return '';
}

/**
 * Save inline Product Variants grid rows submitted from the Product add/edit form.
 */
function saveProductVariantsGrid($conn, $productId, array $post)
{
    $productId = (int) $productId;
    if ($productId <= 0 || !dbTableExists($conn, 'master_product_variants')) {
        return;
    }
    $cols = dbTableColumns($conn, 'master_product_variants');
    $hasDesc = in_array('description', $cols, true);
    $hasWeight = in_array('weight', $cols, true);
    $hasMin = in_array('min_stock_qty', $cols, true);
    $hasMax = in_array('max_stock_qty', $cols, true);
    $hasInc = in_array('including_gst', $cols, true);
    $hasMasterId = in_array('variant_id', $cols, true);

    $ids    = is_array($post['variant_id'] ?? null) ? $post['variant_id'] : [];
    $masterIds = is_array($post['variant_master_id'] ?? null) ? $post['variant_master_id'] : [];
    $names  = is_array($post['variant_name'] ?? null) ? $post['variant_name'] : [];
    $codes  = is_array($post['variant_code'] ?? null) ? $post['variant_code'] : [];
    $prices = is_array($post['variant_price'] ?? null) ? $post['variant_price'] : [];
    $descs  = is_array($post['variant_description'] ?? null) ? $post['variant_description'] : [];
    $weights = is_array($post['variant_weight'] ?? null) ? $post['variant_weight'] : [];
    $mins = is_array($post['variant_min_stock'] ?? null) ? $post['variant_min_stock'] : [];
    $maxs = is_array($post['variant_max_stock'] ?? null) ? $post['variant_max_stock'] : [];
    $incs = is_array($post['variant_including_gst'] ?? null) ? $post['variant_including_gst'] : [];

    $uid = auditUserId();
    $keptIds = [];
    $rowsToSave = [];
    $sortPos = 1;
    $firstPrice = null;
    $firstCode = '';
    $nameToMasterId = [];
    $idToMasterName = [];
    if ($hasMasterId && dbTableExists($conn, 'master_product_variant_masters')) {
        $mRes = $conn->query(
            "SELECT id, name FROM master_product_variant_masters WHERE status = 'active'"
        );
        if ($mRes) {
            while ($mr = $mRes->fetch_assoc()) {
                $mid = (int) ($mr['id'] ?? 0);
                $mname = trim((string) ($mr['name'] ?? ''));
                if ($mid <= 0 || $mname === '') {
                    continue;
                }
                $idToMasterName[$mid] = $mname;
                $mkey = strtolower($mname);
                if (!isset($nameToMasterId[$mkey])) {
                    $nameToMasterId[$mkey] = $mid;
                }
            }
        }
    }

    foreach ($names as $i => $rawName) {
        $name = trim((string) $rawName);
        if ($name === '') {
            continue;
        }
        $vid   = isset($ids[$i]) ? (int) $ids[$i] : 0;
        $postedMaster = isset($masterIds[$i]) ? (int) $masterIds[$i] : 0;
        $masterId = $nameToMasterId[strtolower($name)] ?? 0;
        if ($masterId <= 0 && $postedMaster > 0) {
            $postedName = $idToMasterName[$postedMaster] ?? '';
            if ($postedName !== '' && strtolower($postedName) === strtolower($name)) {
                $masterId = $postedMaster;
            }
        }
        $code  = isset($codes[$i]) ? trim((string) $codes[$i]) : '';
        $price = isset($prices[$i]) ? (float) $prices[$i] : 0.0;
        if ($price < 0) {
            $price = 0.0;
        }
        $desc = isset($descs[$i]) ? trim((string) $descs[$i]) : '';
        $weight = isset($weights[$i]) ? (float) $weights[$i] : 0.0;
        $minQty = isset($mins[$i]) ? (float) $mins[$i] : 0.0;
        $maxQty = isset($maxs[$i]) ? (float) $maxs[$i] : 0.0;
        $incGst = isset($incs[$i]) && ((string) $incs[$i] === '1' || (int) $incs[$i] === 1) ? 1 : 0;
        if ($vid > 0) {
            $keptIds[] = $vid;
        }
        if ($firstPrice === null) {
            $firstPrice = $price;
            $firstCode = $code;
        }
        $rowsToSave[] = [
            'id' => $vid,
            'variant_id' => $masterId,
            'name' => $name,
            'code' => $code,
            'price' => $price,
            'description' => $desc,
            'weight' => $weight,
            'min_stock_qty' => $minQty,
            'max_stock_qty' => $maxQty,
            'including_gst' => $incGst,
            'sort' => $sortPos++,
        ];
    }

    // Soft-delete removed variants
    if ($keptIds !== []) {
        $inList = implode(',', array_map('intval', $keptIds));
        $conn->query(
            "UPDATE master_product_variants
             SET status = 'inactive', deleted_at = NOW(), deleted_by = " . (int) $uid . "
             WHERE product_id = {$productId} AND status = 'active' AND id NOT IN ({$inList})"
        );
    } else {
        $conn->query(
            "UPDATE master_product_variants
             SET status = 'inactive', deleted_at = NOW(), deleted_by = " . (int) $uid . "
             WHERE product_id = {$productId} AND status = 'active'"
        );
    }

    foreach ($rowsToSave as $r) {
        $nameEsc = $conn->real_escape_string($r['name']);
        $codeEsc = $conn->real_escape_string($r['code']);
        $descEsc = $conn->real_escape_string($r['description']);
        $priceSql = number_format((float) $r['price'], 2, '.', '');
        $weightSql = number_format((float) $r['weight'], 3, '.', '');
        $minSql = number_format((float) $r['min_stock_qty'], 3, '.', '');
        $maxSql = number_format((float) $r['max_stock_qty'], 3, '.', '');
        $incSql = (int) $r['including_gst'];
        $sortSql = (int) $r['sort'];
        if ($r['id'] > 0) {
            $sets = [
                "name = '{$nameEsc}'",
                "code = '{$codeEsc}'",
                "price = {$priceSql}",
                "sort_order = {$sortSql}",
                "status = 'active'",
                'deleted_at = NULL',
                'deleted_by = 0',
                'updated_by = ' . (int) $uid,
            ];
            if ($hasDesc) {
                $sets[] = "description = '{$descEsc}'";
            }
            if ($hasWeight) {
                $sets[] = "weight = {$weightSql}";
            }
            if ($hasMin) {
                $sets[] = "min_stock_qty = {$minSql}";
            }
            if ($hasMax) {
                $sets[] = "max_stock_qty = {$maxSql}";
            }
            if ($hasInc) {
                $sets[] = "including_gst = {$incSql}";
            }
            if ($hasMasterId) {
                $sets[] = 'variant_id = ' . (int) $r['variant_id'];
            }
            $conn->query(
                'UPDATE master_product_variants SET ' . implode(', ', $sets)
                . ' WHERE id = ' . (int) $r['id'] . " AND product_id = {$productId}"
            );
        } else {
            $insCols = ['product_id', 'name', 'code', 'price', 'sort_order', 'status', 'created_by', 'updated_by'];
            $insVals = [
                (string) $productId,
                "'{$nameEsc}'",
                "'{$codeEsc}'",
                $priceSql,
                (string) $sortSql,
                "'active'",
                (string) (int) $uid,
                (string) (int) $uid,
            ];
            if ($hasDesc) {
                array_splice($insCols, 3, 0, ['description']);
                array_splice($insVals, 3, 0, ["'{$descEsc}'"]);
            }
            if ($hasWeight) {
                $pos = array_search('price', $insCols, true);
                $pos = $pos === false ? count($insCols) - 4 : $pos;
                array_splice($insCols, $pos, 0, ['weight']);
                array_splice($insVals, $pos, 0, [$weightSql]);
            }
            if ($hasMin) {
                $pos = array_search('price', $insCols, true);
                $pos = $pos === false ? count($insCols) - 4 : $pos + 1;
                array_splice($insCols, $pos, 0, ['min_stock_qty']);
                array_splice($insVals, $pos, 0, [$minSql]);
            }
            if ($hasMax) {
                $pos = array_search('min_stock_qty', $insCols, true);
                $pos = $pos === false ? count($insCols) - 4 : $pos + 1;
                array_splice($insCols, $pos, 0, ['max_stock_qty']);
                array_splice($insVals, $pos, 0, [$maxSql]);
            }
            if ($hasInc) {
                $pos = array_search('max_stock_qty', $insCols, true);
                if ($pos === false) {
                    $pos = array_search('price', $insCols, true);
                    $pos = $pos === false ? count($insCols) - 4 : $pos + 1;
                } else {
                    $pos++;
                }
                array_splice($insCols, $pos, 0, ['including_gst']);
                array_splice($insVals, $pos, 0, [(string) $incSql]);
            }
            if ($hasMasterId) {
                $pos = array_search('product_id', $insCols, true);
                $pos = $pos === false ? 1 : $pos + 1;
                array_splice($insCols, $pos, 0, ['variant_id']);
                array_splice($insVals, $pos, 0, [(string) (int) $r['variant_id']]);
            }
            $conn->query(
                'INSERT INTO master_product_variants (' . implode(', ', $insCols) . ') VALUES (' . implode(', ', $insVals) . ')'
            );
        }
    }
}

function isMasterDateTimeField(array $config, $fieldName)
{
    foreach ($config['fields'] as $f) {
        if ($f['name'] === $fieldName && in_array($f['type'], ['date', 'time'], true)) {
            return true;
        }
    }
    return false;
}

function masterBindType($value)
{
    if (is_int($value)) {
        return 'i';
    }
    if (is_float($value)) {
        return 'd';
    }
    return 's';
}

function masterSqlValue($conn, $value)
{
    if (is_int($value)) {
        return (string) (int) $value;
    }
    if (is_float($value)) {
        return (string) (float) $value;
    }
    return "'" . $conn->real_escape_string((string) $value) . "'";
}

function formatMasterCell($key, $value, array $col = [])
{
    if (!empty($col['fk_table'])) {
        if ($value === null || $value === '' || (int) $value <= 0) {
            return '<span class="crm-cell-empty">—</span>';
        }
        $map = getMasterNameMap($col['fk_table']);
        $name = $map[(int) $value] ?? '';
        if ($name === '') {
            return '<span class="crm-cell-empty">—</span>';
        }
        return '<span class="crm-name-cell">' . htmlspecialchars($name) . '</span>';
    }

    if ($value === null || $value === '') {
        return '<span class="crm-cell-empty">—</span>';
    }

    if ($key === 'color' || $key === 'text_color' || $key === 'icon_color') {
        $c = htmlspecialchars((string) $value);
        return '<span class="crm-color-cell">'
            . '<span class="color-swatch" style="--swatch-bg:' . $c . '"></span>'
            . '<code class="crm-color-hex">' . $c . '</code>'
            . '</span>';
    }

    if ($key === 'price' || $key === 'default_value') {
        return '<span class="crm-price">₹&nbsp;' . number_format((float) $value, 2) . '</span>';
    }

    if ($key === 'gst_rate') {
        return '<span class="crm-gst-cell">' . number_format((float) $value, 2) . '</span>';
    }

    if ($key === 'expense_type') {
        $map = [
            'general' => 'General',
            'kilometer' => 'KiloMeter',
            'food' => 'Food',
        ];
        $k = strtolower(trim((string) $value));
        $label = $map[$k] ?? (string) $value;
        return '<span class="crm-badge">' . htmlspecialchars($label) . '</span>';
    }

    if ($key === 'is_image_required') {
        $on = ((int) $value === 1);
        return $on
            ? '<span class="inq-status-badge is-converted">Required</span>'
            : '<span class="crm-cell-empty">Optional</span>';
    }

    if ($key === 'unit' || $key === 'hsn') {
        $txt = trim((string) $value);
        if ($txt === '') {
            return '<span class="crm-cell-empty">—</span>';
        }
        return '<span class="crm-meta-cell">' . htmlspecialchars($txt) . '</span>';
    }

    if ($key === 'type') {
        $t = strtolower(trim((string) $value));
        $cls = $t === 'product' ? 'is-product' : 'is-service';
        return '<span class="crm-type-badge ' . $cls . '">' . htmlspecialchars((string) $value) . '</span>';
    }

    if ($key === 'code') {
        return '<span class="code-badge">' . htmlspecialchars((string) $value) . '</span>';
    }

    if ($key === 'is_default') {
        if ((int) $value === 1) {
            return '<span class="inq-status-badge is-converted">Default</span>';
        }
        return '<span class="crm-cell-empty">—</span>';
    }

    if ($key === 'sort_order') {
        return '<span class="crm-sort-pill">' . (int) $value . '</span>';
    }

    if ($key === 'name' || $key === 'title') {
        return '<span class="crm-name-cell">' . htmlspecialchars((string) $value) . '</span>';
    }

    return htmlspecialchars((string) $value);
}

function masterAjaxListJson(array $config)
{
    $table = preg_replace('/[^a-z0-9_]/', '', $config['table']);
    $nameField = $config['name_field'];
    $listCols = $config['list_columns'];
    $folder = $config['folder'];
    $key = $config['key'] ?? $folder;

    $conn = getDBConnection();
    ensureMasterTables($conn);

    $countryId    = (int) ($_POST['country_id'] ?? 0);
    $stateId      = (int) ($_POST['state_id'] ?? 0);
    $cityId       = (int) ($_POST['city_id'] ?? 0);
    $departmentId = (int) ($_POST['department_id'] ?? 0);
    $dt = crmDtParams(100);
    $q = $dt['search'];
    $recordStatus = apiNormalizeRecordStatusFilter($_POST['record_status'] ?? 'active');
    $clientSide = in_array(
        strtolower(trim((string) ($_POST['client_side'] ?? ''))),
        ['1', 'true', 'yes', 'on'],
        true
    );
    // Client-side mode for small sortable masters (full list + drag reorder)
    $serverSide = !$clientSide;
    $draw = $dt['draw'];
    $start = $dt['start'];
    $length = $dt['length'];

    // Only users with delete right can browse inactive / restore
    if (!function_exists('canAccessMaster')) {
        require_once __DIR__ . '/permission_modules.php';
    }
    $canDelete = function_exists('canAccessMaster')
        ? canAccessMaster($key, 'delete')
        : (function_exists('canAccess') && canAccess('masters', 'delete'));
    if (!$canDelete && $recordStatus !== 'active') {
        $recordStatus = 'active';
    }

    $where = [];
    if ($recordStatus === 'active') {
        $where[] = "t.status = 'active'";
    } elseif ($recordStatus === 'inactive') {
        $where[] = "t.status = 'inactive'";
    }
    // 'all' → no status filter

    $productCategoryId = (int) ($_POST['product_category_id'] ?? 0);
    $likeEsc = $q !== '' ? $conn->real_escape_string('%' . $q . '%') : '';

    if ($key === 'states') {
        if ($countryId > 0) {
            $where[] = 't.country_id = ' . (int) $countryId;
        }
        if ($q !== '') {
            $where[] = "t.name LIKE '{$likeEsc}'";
        }
    } elseif ($key === 'cities') {
        // Prefer stored country_id; fall back to state→country resolution for older rows
        $cityCols = dbTableColumns($conn, $table);
        $hasCityCountry = in_array('country_id', $cityCols, true);
        if ($stateId > 0) {
            $where[] = 't.state_id = ' . (int) $stateId;
        } elseif ($countryId > 0) {
            if ($hasCityCountry) {
                $where[] = 't.country_id = ' . (int) $countryId;
            } else {
                $where[] = masterInClause('t.state_id', getMasterIdsByParent('states', 'country_id', $countryId));
            }
        }
        if ($q !== '') {
            $where[] = "t.name LIKE '{$likeEsc}'";
        }
    } elseif ($key === 'areas') {
        $areaCols = dbTableColumns($conn, $table);
        $hasAreaCountry = in_array('country_id', $areaCols, true);
        $hasAreaState = in_array('state_id', $areaCols, true);
        if ($cityId > 0) {
            $where[] = 't.city_id = ' . (int) $cityId;
        } elseif ($stateId > 0) {
            if ($hasAreaState) {
                $where[] = 't.state_id = ' . (int) $stateId;
            } else {
                $where[] = masterInClause('t.city_id', getMasterIdsByParent('cities', 'state_id', $stateId));
            }
        } elseif ($countryId > 0) {
            if ($hasAreaCountry) {
                $where[] = 't.country_id = ' . (int) $countryId;
            } else {
                $stateIds = getMasterIdsByParent('states', 'country_id', $countryId);
                $cityIds = getMasterIdsByParent('cities', 'state_id', $stateIds);
                $where[] = masterInClause('t.city_id', $cityIds);
            }
        }
        if ($q !== '') {
            $where[] = "t.name LIKE '{$likeEsc}'";
        }
    } elseif ($key === 'branches') {
        if ($q !== '') {
            $where[] = "(t.name LIKE '{$likeEsc}' OR IFNULL(t.address, '') LIKE '{$likeEsc}')";
        }
    } elseif ($key === 'designations') {
        if ($departmentId > 0) {
            $where[] = 't.department_id = ' . (int) $departmentId;
        }
        if ($q !== '') {
            $where[] = "t.name LIKE '{$likeEsc}'";
        }
    } elseif ($key === 'transporter_details') {
        $transportById = (int) ($_POST['transport_by_id'] ?? 0);
        if ($transportById > 0) {
            $where[] = 't.transport_by_id = ' . (int) $transportById;
        }
        if ($q !== '') {
            $where[] = "t.name LIKE '{$likeEsc}'";
        }
    } elseif ($key === 'expense_subcategories') {
        $expenseCategoryId = (int) ($_POST['category_id'] ?? 0);
        if ($expenseCategoryId > 0) {
            $where[] = 't.category_id = ' . (int) $expenseCategoryId;
        }
        if ($q !== '') {
            $where[] = "(t.name LIKE '{$likeEsc}' OR IFNULL(t.code, '') LIKE '{$likeEsc}')";
        }
    } elseif ($key === 'product_subcategories') {
        if ($productCategoryId > 0) {
            $where[] = 't.product_category_id = ' . (int) $productCategoryId;
        }
        if ($q !== '') {
            $where[] = "t.name LIKE '{$likeEsc}'";
        }
    } elseif ($key === 'products') {
        $productSubcategoryId = (int) ($_POST['product_subcategory_id'] ?? 0);
        if ($productSubcategoryId > 0) {
            $where[] = 't.product_subcategory_id = ' . (int) $productSubcategoryId;
        } elseif ($productCategoryId > 0) {
            $where[] = 't.product_category_id = ' . (int) $productCategoryId;
        }
        if ($q !== '') {
            $where[] = "(t.name LIKE '{$likeEsc}' OR IFNULL(t.code, '') LIKE '{$likeEsc}')";
        }
    } elseif ($key === 'product_variants') {
        $productId = (int) ($_POST['product_id'] ?? 0);
        if ($productId > 0) {
            $where[] = 't.product_id = ' . (int) $productId;
        } elseif ($productCategoryId > 0) {
            $prodIds = getMasterIdsByParent('products', 'product_category_id', $productCategoryId);
            $where[] = masterInClause('t.product_id', $prodIds);
        }
        if ($q !== '') {
            $where[] = "(t.name LIKE '{$likeEsc}' OR IFNULL(t.code, '') LIKE '{$likeEsc}')";
        }
    } elseif ($key === 'product_categories') {
        if ($q !== '') {
            $where[] = "t.name LIKE '{$likeEsc}'";
        }
    } elseif ($key === 'countries') {
        if ($q !== '') {
            $where[] = "(t.name LIKE '{$likeEsc}' OR IFNULL(t.code, '') LIKE '{$likeEsc}' OR IFNULL(t.currency_symbol, '') LIKE '{$likeEsc}')";
        }
    } elseif ($key === 'departments') {
        if ($q !== '') {
            $where[] = "(t.name LIKE '{$likeEsc}' OR IFNULL(t.code, '') LIKE '{$likeEsc}')";
        }
    } elseif ($key === 'expo_management') {
        $expoCategoryId = (int) ($_POST['expo_category_id'] ?? 0);
        if ($expoCategoryId > 0) {
            $where[] = 't.expo_category_id = ' . $expoCategoryId;
        }
        if ($q !== '') {
            $where[] = "(t.name LIKE '{$likeEsc}' OR IFNULL(t.venue, '') LIKE '{$likeEsc}')";
        }
    } elseif ($key === 'expo_marketing_slider') {
        if ($q !== '') {
            $where[] = "(t.title LIKE '{$likeEsc}' OR IFNULL(t.link_url, '') LIKE '{$likeEsc}')";
        }
    } else {
        if ($q !== '') {
            $nf = preg_replace('/[^a-z0-9_]/', '', (string) ($config['name_field'] ?? 'name'));
            if ($nf === '') {
                $nf = 'name';
            }
            $colsQ = dbTableColumns($conn, $table);
            $parts = [];
            if (in_array($nf, $colsQ, true)) {
                $parts[] = "t.`{$nf}` LIKE '{$likeEsc}'";
            }
            if ($nf !== 'name' && in_array('name', $colsQ, true)) {
                $parts[] = "t.name LIKE '{$likeEsc}'";
            }
            if (in_array('code', $colsQ, true)) {
                $parts[] = "IFNULL(t.code, '') LIKE '{$likeEsc}'";
            }
            if ($parts !== []) {
                $where[] = '(' . implode(' OR ', $parts) . ')';
            }
        }
    }

    $sortable = masterConfigIsSortable($config);
    $tableCols = dbTableColumns($conn, $table);
    $hasSortCol = in_array('sort_order', $tableCols, true);

    if ($sortable && $hasSortCol) {
        // Manual drag order first; newest ids first within same sort_order
        $orderSql = 't.sort_order ASC, t.id DESC';
    } else {
        // Newest record first (last added → top)
        $orderSql = 't.id DESC';
    }

    if ($where === []) {
        $where[] = '1=1';
    }
    $whereSql = implode(' AND ', $where);

    $recordsTotal = 0;
    $recordsFiltered = 0;
    if ($serverSide) {
        $statusWhere = ['1=1'];
        if ($recordStatus === 'active') {
            $statusWhere = ["t.status = 'active'"];
        } elseif ($recordStatus === 'inactive') {
            $statusWhere = ["t.status = 'inactive'"];
        }
        $totalRes = $conn->query(
            "SELECT COUNT(*) AS c FROM `{$table}` t WHERE " . implode(' AND ', $statusWhere)
        );
        if ($totalRes && ($tr = $totalRes->fetch_assoc())) {
            $recordsTotal = (int) ($tr['c'] ?? 0);
        }
        $filteredRes = $conn->query(
            "SELECT COUNT(*) AS c FROM `{$table}` t WHERE {$whereSql}"
        );
        if ($filteredRes && ($fr = $filteredRes->fetch_assoc())) {
            $recordsFiltered = (int) ($fr['c'] ?? 0);
        }
    }

    // Single-table SELECT — FK labels resolved via getMasterNameMap (no JOIN)
    $sql = "SELECT t.* FROM `{$table}` t WHERE {$whereSql}"
         . ' ORDER BY ' . $orderSql;
    if ($serverSide) {
        $sql .= ' LIMIT ' . (int) $length . ' OFFSET ' . (int) $start;
    }

    $result = $conn->query($sql);

    // Pre-fetch product variants for products list
    $variantsByProduct = [];
    if ($key === 'products') {
        $vRes = $conn->query(
            "SELECT product_id, name, code, price FROM master_product_variants WHERE status = 'active' ORDER BY sort_order ASC, id ASC"
        );
        if ($vRes) {
            while ($vr = $vRes->fetch_assoc()) {
                $pid = (int) $vr['product_id'];
                $variantsByProduct[$pid][] = $vr;
            }
        }
    }

    // Pre-fetch employees linked to expense subcategories
    $employeesBySub = [];
    if ($key === 'expense_subcategories' && dbTableExists($conn, 'expense_subcategory_employees')) {
        if (!function_exists('getInquiryUserOptions')) {
            require_once __DIR__ . '/inquiry_helper.php';
        }
        $userOpts = getInquiryUserOptions();
        $eRes = $conn->query(
            'SELECT subcategory_id, user_id FROM expense_subcategory_employees ORDER BY id ASC'
        );
        if ($eRes) {
            while ($er = $eRes->fetch_assoc()) {
                $sid = (int) ($er['subcategory_id'] ?? 0);
                $uid = (int) ($er['user_id'] ?? 0);
                if ($sid <= 0 || $uid <= 0) {
                    continue;
                }
                $label = trim((string) ($userOpts[$uid] ?? ''));
                if ($label === '') {
                    $label = '#' . $uid;
                }
                $employeesBySub[$sid][] = $label;
            }
        }
    }

    $pageRows = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $pageRows[] = $row;
        }
    }

    // Cities/areas: prime FK name maps for this page only (avoid loading 30k–50k labels)
    if ($key === 'cities' || $key === 'areas') {
        $fkIdsByTable = [];
        foreach ($listCols as $c) {
            $fkTable = (string) ($c['fk_table'] ?? '');
            $colKey = (string) ($c['key'] ?? '');
            if ($fkTable === '' || $colKey === '') {
                continue;
            }
            foreach ($pageRows as $row) {
                $fid = (int) ($row[$colKey] ?? 0);
                if ($fid > 0) {
                    $fkIdsByTable[$fkTable][$fid] = $fid;
                }
            }
        }
        foreach ($fkIdsByTable as $fkTable => $ids) {
            getMasterNameMap($fkTable, array_values($ids));
        }
    }

    $data = [];
    $sr = $serverSide ? ($start + 1) : 1;
    foreach ($pageRows as $row) {
            $id = (int) $row['id'];
            $editUrl = app_url("masters/{$folder}/edit.php?id={$id}");
            $delUrl  = app_url("masters/{$folder}/delete.php?id={$id}");
            $label   = $row[$nameField] ?? ('#' . $id);

            $isActive = dbIsStatusActive($row['status'] ?? 1);

            if ($isActive) {
                $item = [
                    '<span class="crm-sr-cell" data-id="' . $id . '">'
                    . '<i class="fa-solid fa-arrows-up-down-left-right crm-drag-handle" title="Drag to reorder" aria-hidden="true"></i>'
                    . '<span class="crm-sr">' . ($sr++) . '</span>'
                    . '</span>',
                ];
            } else {
                $item = [
                    '<span class="crm-sr-cell" data-id="' . $id . '">'
                    . '<span class="crm-sr">' . ($sr++) . '</span>'
                    . '</span>',
                ];
            }
            foreach ($listCols as $c) {
                if (($c['key'] ?? '') === 'name' && $key === 'products') {
                    $pName = htmlspecialchars(trim((string) ($row['name'] ?? '')));
                    $att = ltrim(trim((string) ($row['attachment'] ?? '')), '/');
                    $ext = strtolower(pathinfo($att, PATHINFO_EXTENSION));
                    if ($att !== '' && in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                        $imgUrl = htmlspecialchars(app_url($att));
                        $item[] = '<div style="display:flex;align-items:center;gap:10px;">'
                            . '<img src="' . $imgUrl . '" alt="' . $pName . '" style="width:36px;height:36px;object-fit:cover;border-radius:6px;border:1px solid #e2e8f0;flex-shrink:0;">'
                            . '<span>' . $pName . '</span>'
                            . '</div>';
                    } else {
                        $item[] = $pName;
                    }
                } elseif (($c['key'] ?? '') === '_variants' && $key === 'products') {
                    $variants = $variantsByProduct[$id] ?? [];
                    if (empty($variants)) {
                        $item[] = '<span class="crm-cell-empty">—</span>';
                    } else {
                        $lines = [];
                        foreach ($variants as $v) {
                            $vName = htmlspecialchars(trim((string) ($v['name'] ?? '')));
                            $vCode = htmlspecialchars(trim((string) ($v['code'] ?? '')));
                            $vPrice = number_format((float) ($v['price'] ?? 0), 2);
                            $meta = '';
                            if ($vCode !== '') {
                                $meta .= '<span class="prod-var-code">' . $vCode . '</span>';
                            }
                            $meta .= '<span class="prod-var-price">₹' . $vPrice . '</span>';
                            $lines[] = '<div class="prod-var-item">'
                                . '<div class="prod-var-name">' . $vName . '</div>'
                                . '<div class="prod-var-meta">' . $meta . '</div>'
                                . '</div>';
                        }
                        $item[] = '<div class="prod-var-stack">' . implode('', $lines) . '</div>';
                    }
                } elseif (($c['key'] ?? '') === '_employees' && $key === 'expense_subcategories') {
                    $names = $employeesBySub[$id] ?? [];
                    if ($names === []) {
                        $item[] = '<span class="crm-cell-empty">—</span>';
                    } else {
                        $chips = [];
                        foreach ($names as $n) {
                            $chips[] = '<span class="crm-badge exp-emp-chip">' . htmlspecialchars((string) $n) . '</span>';
                        }
                        $item[] = '<div class="exp-emp-stack">' . implode(' ', $chips) . '</div>';
                    }
                } elseif (($c['key'] ?? '') === '_amount' && $key === 'expense_subcategories') {
                    $etype = strtolower(trim((string) ($row['expense_type'] ?? 'general')));
                    if ($etype === 'general') {
                        $minA = number_format((float) ($row['min_amount'] ?? 0), 2);
                        $maxA = number_format((float) ($row['max_amount'] ?? 0), 2);
                        $item[] = '<span class="crm-meta-cell">₹' . htmlspecialchars($minA) . ' – ₹' . htmlspecialchars($maxA) . '</span>';
                    } elseif ($etype === 'kilometer') {
                        $rate = number_format((float) ($row['per_km_rate'] ?? 0), 2);
                        $item[] = '<span class="crm-meta-cell">₹' . htmlspecialchars($rate) . ' / km</span>';
                    } elseif ($etype === 'food') {
                        $fix = number_format((float) ($row['fix_amount'] ?? 0), 2);
                        $item[] = '<span class="crm-meta-cell">₹' . htmlspecialchars($fix) . '</span>';
                    } else {
                        $item[] = '<span class="crm-cell-empty">—</span>';
                    }
                } elseif (($c['key'] ?? '') === 'image') {
                    $imgRel = ltrim(trim((string) ($row['image'] ?? '')), '/');
                    $imgExt = strtolower(pathinfo($imgRel, PATHINFO_EXTENSION));
                    if ($imgRel !== '' && in_array($imgExt, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                        $imgUrl = htmlspecialchars(app_url($imgRel));
                        $item[] = '<img src="' . $imgUrl . '" alt="" style="width:48px;height:32px;object-fit:cover;border-radius:6px;border:1px solid #e2e8f0;">';
                    } else {
                        $item[] = '<span class="crm-cell-empty">—</span>';
                    }
                } else {
                    $item[] = formatMasterCell($c['key'], $row[$c['key']] ?? null, $c);
                }
            }

            if (!function_exists('crmRecordStatusToggleHtml')) {
                require_once __DIR__ . '/record_status_helper.php';
            }
            $statusUrl = app_url('masters/ajax_status.php?key=' . rawurlencode((string) $key));
            $statusCell = crmRecordStatusToggleHtml($id, $isActive, [
                'can_toggle' => $canDelete,
                'status_url' => $statusUrl,
            ]);
            $item[] = $statusCell;

            if ($key === 'products') {
                $videoLink = trim((string) ($row['video_link'] ?? ''));
                if ($videoLink !== '') {
                    if (!preg_match('#^https?://#i', $videoLink) && !preg_match('#^//#', $videoLink)) {
                        $videoLink = 'https://' . $videoLink;
                    }
                    $safeUrl = htmlspecialchars($videoLink, ENT_QUOTES);
                    $item[] = '<a href="' . $safeUrl . '" class="btn-sm btn-secondary js-product-video-view" target="_blank" rel="noopener noreferrer" title="View video">'
                        . '<i class="fa-solid fa-eye"></i> View</a>';
                } else {
                    $item[] = '<span class="crm-cell-empty">—</span>';
                }
            }

            if (!function_exists('crmActionMenuHtml')) {
                require_once __DIR__ . '/list_filter_ui.php';
            }
            $menuItems = '';
            if ($isActive) {
                $menuItems .= crmActionItemLink($editUrl, 'fa-pen', 'Edit');
                if ($canDelete) {
                    $menuItems .= crmActionItemLink(
                        $delUrl,
                        'fa-trash',
                        'Delete',
                        'is-danger btn-delete',
                        'data-ajax="1" data-name="' . htmlspecialchars((string) $label, ENT_QUOTES) . '"'
                    );
                }
            }
            $item[] = crmActionMenuHtml($menuItems);

            $data[] = $item;
    }

    if ($serverSide) {
        return [
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
        ];
    }

    return ['data' => $data];
}
