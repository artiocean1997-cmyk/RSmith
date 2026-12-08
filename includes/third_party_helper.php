<?php
/**
 * Third-party lead integrations — IndiaMart, TradeIndia, Facebook.
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/dbsync.php';
require_once __DIR__ . '/inquiry_helper.php';

const TP_MIN_INTERVAL_MIN = 5;
const TP_CRON_PLATFORM = '_cron';

function thirdPartyCatalog(): array
{
    return [
        'indiamart' => [
            'key' => 'indiamart',
            'label' => 'IndiaMart',
            'icon' => 'fa-industry',
            'color' => '#0f766e',
            'mode' => 'pull',
            'source_name' => 'IndiaMart',
            'source_code' => 'indiamart',
            'blurb' => 'Pull API leads from IndiaMart Lead Manager.',
        ],
        'tradeindia' => [
            'key' => 'tradeindia',
            'label' => 'TradeIndia',
            'icon' => 'fa-globe',
            'color' => '#1d4ed8',
            'mode' => 'pull',
            'source_name' => 'TradeIndia',
            'source_code' => 'tradeindia',
            'blurb' => 'Pull buyer inquiries via TradeIndia My Inquiry API.',
        ],
        'facebook' => [
            'key' => 'facebook',
            'label' => 'Facebook',
            'icon' => 'fa-facebook',
            'color' => '#2563eb',
            'mode' => 'push',
            'source_name' => 'Facebook',
            'source_code' => 'facebook',
            'blurb' => 'Coming soon — Facebook Lead Ads API integration.',
            'coming_soon' => true,
        ],
    ];
}

function thirdPartyIsValid(string $platform): bool
{
    return isset(thirdPartyCatalog()[$platform]);
}

function thirdPartyParseExtra($raw): array
{
    if (is_array($raw)) {
        return $raw;
    }
    $raw = trim((string) $raw);
    if ($raw === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function thirdPartyEnsureRow(mysqli $conn, string $platform): array
{
    $platform = preg_replace('/[^a-z0-9_]/', '', strtolower($platform));
    $res = $conn->query(
        "SELECT * FROM third_party_integrations
         WHERE platform = '" . $conn->real_escape_string($platform) . "'
         LIMIT 1"
    );
    if ($res && ($row = $res->fetch_assoc())) {
        return $row;
    }
    $conn->query(
        "INSERT INTO third_party_integrations (platform, import_interval)
         VALUES ('" . $conn->real_escape_string($platform) . "', 15)"
    );
    $res = $conn->query(
        "SELECT * FROM third_party_integrations
         WHERE platform = '" . $conn->real_escape_string($platform) . "'
         LIMIT 1"
    );
    return $res ? ($res->fetch_assoc() ?: []) : [];
}

function thirdPartyGetSettings(string $platform, mysqli $conn = null): array
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    syncDatabase($conn, false);
    return thirdPartyEnsureRow($conn, $platform);
}

function thirdPartySaveExtra(mysqli $conn, string $platform, array $extra): bool
{
    $json = $conn->real_escape_string(json_encode($extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    return (bool) $conn->query(
        "UPDATE third_party_integrations
         SET extra_config = '{$json}'
         WHERE platform = '" . $conn->real_escape_string($platform) . "'"
    );
}

function thirdPartyRandomToken(): string
{
    try {
        return bin2hex(random_bytes(24));
    } catch (Throwable $e) {
        return sha1(uniqid('tp', true) . microtime(true));
    }
}

function thirdPartyEnsureCronToken(mysqli $conn = null): string
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    $row = thirdPartyEnsureRow($conn, TP_CRON_PLATFORM);
    $extra = thirdPartyParseExtra($row['extra_config'] ?? '');
    $token = trim((string) ($extra['cron_token'] ?? ''));
    if ($token !== '' && strlen($token) >= 24) {
        return $token;
    }
    $token = thirdPartyRandomToken();
    $extra['cron_token'] = $token;
    thirdPartySaveExtra($conn, TP_CRON_PLATFORM, $extra);
    return $token;
}

function thirdPartyRotateCronToken(mysqli $conn = null): string
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    thirdPartyEnsureRow($conn, TP_CRON_PLATFORM);
    $token = thirdPartyRandomToken();
    thirdPartySaveExtra($conn, TP_CRON_PLATFORM, ['cron_token' => $token]);
    return $token;
}

function thirdPartyEnsureSourceId(string $platform, mysqli $conn = null): int
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    ensureInquiryTables($conn);
    $meta = thirdPartyCatalog()[$platform] ?? null;
    if (!$meta) {
        return getDefaultInquirySourceId();
    }
    $code = $conn->real_escape_string($meta['source_code']);
    $name = $conn->real_escape_string($meta['source_name']);
    $res = $conn->query(
        "SELECT id FROM master_inquiry_sources
         WHERE LOWER(code) = LOWER('{$code}') OR LOWER(name) = LOWER('{$name}')
         ORDER BY id ASC LIMIT 1"
    );
    if ($res && ($row = $res->fetch_assoc())) {
        return (int) $row['id'];
    }
    $uid = (int) ($_SESSION['user_id'] ?? 0);
    $color = $conn->real_escape_string((string) ($meta['color'] ?? '#64748b'));
    $ok = $conn->query(
        "INSERT INTO master_inquiry_sources
         (name, code, color, is_default, sort_order, status, created_by, updated_by)
         VALUES ('{$name}', '{$code}', '{$color}', 0, 50, 'active', {$uid}, {$uid})"
    );
    return $ok ? (int) $conn->insert_id : getDefaultInquirySourceId();
}

function thirdPartyHttpGet(string $url, array $headers = []): array
{
    $body = '';
    $httpCode = 0;
    $err = '';
    $headerLines = '';
    foreach ($headers as $h) {
        $headerLines .= $h . "\r\n";
    }
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER => array_merge(['Accept: application/json, application/xml, text/xml, */*'], $headers),
            CURLOPT_USERAGENT => 'OceanCRM-Integrations/1.0',
        ]);
        $body = (string) curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($body === '' && curl_errno($ch)) {
            $err = curl_error($ch);
        }
        curl_close($ch);
    } else {
        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 60,
                'header' => "Accept: application/json\r\nUser-Agent: OceanCRM-Integrations/1.0\r\n" . $headerLines,
            ],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $body = (string) @file_get_contents($url, false, $ctx);
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $httpCode = (int) $m[1];
        }
        if ($body === '' && $httpCode === 0) {
            $err = 'HTTP request failed';
        }
    }
    $json = json_decode($body, true);
    return [
        'http_code' => $httpCode,
        'raw' => $body,
        'json' => is_array($json) ? $json : null,
        'error' => $err,
    ];
}

function thirdPartyIntegrationUid(string $platform, string $externalId): string
{
    return strtolower(trim($platform)) . ':' . trim($externalId);
}

function thirdPartyAlreadyImported(mysqli $conn, string $platform, string $externalId): bool
{
    $uid = $conn->real_escape_string(thirdPartyIntegrationUid($platform, $externalId));
    if (!in_array('integration_uid', dbTableColumns($conn, 'inquiries'), true)) {
        return false;
    }
    $res = $conn->query(
        "SELECT id FROM inquiries
         WHERE integration_uid = '{$uid}'
         LIMIT 1"
    );
    return $res && $res->num_rows > 0;
}

function thirdPartyMarkImported(mysqli $conn, string $platform, string $externalId, int $inquiryId): void
{
    if ($inquiryId <= 0) {
        return;
    }
    if (!in_array('integration_uid', dbTableColumns($conn, 'inquiries'), true)) {
        return;
    }
    $uid = $conn->real_escape_string(thirdPartyIntegrationUid($platform, $externalId));
    $conn->query(
        "UPDATE inquiries
         SET integration_uid = '{$uid}'
         WHERE id = " . (int) $inquiryId . "
         LIMIT 1"
    );
}

function thirdPartyCreateInquiryFromLead(string $platform, array $lead, mysqli $conn = null): array
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    $externalId = trim((string) ($lead['external_id'] ?? ''));
    if ($externalId === '') {
        return ['ok' => false, 'skipped' => true, 'reason' => 'missing external_id'];
    }
    if (thirdPartyAlreadyImported($conn, $platform, $externalId)) {
        return ['ok' => true, 'skipped' => true, 'reason' => 'duplicate', 'external_id' => $externalId];
    }

    $sourceId = thirdPartyEnsureSourceId($platform, $conn);
    $name = trim((string) ($lead['customer_name'] ?? ''));
    if ($name === '') {
        $name = thirdPartyCatalog()[$platform]['label'] . ' Lead';
    }
    $phone = preg_replace('/[^\d+]/', '', (string) ($lead['phone'] ?? ''));
    $data = [
        'inquiry_date' => (string) ($lead['inquiry_date'] ?? date('Y-m-d')),
        'customer_name' => $name,
        'company_name' => trim((string) ($lead['company_name'] ?? '')),
        'email' => trim((string) ($lead['email'] ?? '')),
        'phone' => $phone,
        'whatsapp' => $phone,
        'address' => substr(trim((string) ($lead['address'] ?? '')), 0, 255),
        'requirement_details' => trim((string) ($lead['requirement_details'] ?? '')),
        'inquiry_source_id' => $sourceId,
        'inquiry_status_id' => getDefaultInquiryStatusId(),
        'follow_up_status_id' => getDefaultFollowUpStatusId(),
        'platform' => 'web',
        'created_by' => 0,
        'assign_to' => 0,
    ];
    $result = saveInquiry($data, 0, 0);
    if (empty($result['ok']) || (int) ($result['id'] ?? 0) <= 0) {
        return [
            'ok' => false,
            'skipped' => false,
            'reason' => (string) ($result['error'] ?? 'saveInquiry failed'),
            'external_id' => $externalId,
        ];
    }
    $inquiryId = (int) $result['id'];
    thirdPartyMarkImported($conn, $platform, $externalId, $inquiryId);
    return [
        'ok' => true,
        'skipped' => false,
        'inquiry_id' => $inquiryId,
        'inquiry_no' => (string) ($result['inquiry_no'] ?? ''),
        'external_id' => $externalId,
    ];
}

function thirdPartySetLastImport(mysqli $conn, string $platform, ?string $error = null): void
{
    $errSql = $error === null
        ? 'NULL'
        : "'" . $conn->real_escape_string(substr($error, 0, 2000)) . "'";
    $conn->query(
        "UPDATE third_party_integrations
         SET last_imported_at = NOW(), last_error = {$errSql}
         WHERE platform = '" . $conn->real_escape_string($platform) . "'"
    );
}

function thirdPartyNewRunId(): string
{
    try {
        return date('YmdHis') . '-' . bin2hex(random_bytes(4));
    } catch (Throwable $e) {
        return date('YmdHis') . '-' . substr(sha1(uniqid('', true)), 0, 8);
    }
}

/**
 * Write sync log to storage/logs/integrations.log only (no DB table).
 */
function thirdPartyLog(
    string $platform,
    string $step,
    string $message,
    string $level = 'info',
    array $context = [],
    string $runId = '',
    mysqli $conn = null
): void {
    $level = strtolower($level);
    if (!in_array($level, ['debug', 'info', 'warning', 'error', 'success'], true)) {
        $level = 'info';
    }
    $platform = preg_replace('/[^a-z0-9_]/', '', strtolower($platform));
    $step = substr(preg_replace('/[^a-z0-9_\-]/', '', strtolower($step)), 0, 60);
    $message = substr(trim($message), 0, 500);
    if ($runId === '') {
        $runId = thirdPartyNewRunId();
    }

    $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $line = sprintf(
        "[%s] [%s] %s %s/%s — %s %s\n",
        date('Y-m-d H:i:s'),
        $runId,
        strtoupper($level),
        $platform !== '' ? $platform : '-',
        $step !== '' ? $step : '-',
        $message,
        $context ? json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : ''
    );
    @file_put_contents($dir . DIRECTORY_SEPARATOR . 'integrations.log', $line, FILE_APPEND);
}

function thirdPartyFormatImTime(int $ts): string
{
    return date('d-m-Y', $ts) . date('H:i:s', $ts);
}

function thirdPartyFetchIndiaMart(array $settings, ?int $startTs, ?int $endTs): array
{
    $apiKey = trim((string) ($settings['api_key'] ?? ''));
    if ($apiKey === '') {
        return ['ok' => false, 'message' => 'IndiaMart API key missing.', 'leads' => []];
    }
    $params = ['glusr_crm_key' => $apiKey];
    if ($startTs !== null && $endTs !== null) {
        $params['start_time'] = thirdPartyFormatImTime($startTs);
        $params['end_time'] = thirdPartyFormatImTime($endTs);
    }
    $url = 'https://mapi.indiamart.com/wservce/crm/crmListing/v2/?' . http_build_query($params);
    $resp = thirdPartyHttpGet($url);
    $json = $resp['json'];
    if (!is_array($json)) {
        return ['ok' => false, 'message' => $resp['error'] ?: 'Invalid IndiaMart response', 'leads' => []];
    }
    $code = (int) ($json['CODE'] ?? 0);
    $status = strtoupper((string) ($json['STATUS'] ?? ''));
    $message = (string) ($json['MESSAGE'] ?? '');
    $records = is_array($json['RESPONSE'] ?? null) ? $json['RESPONSE'] : [];
    if ($code === 204) {
        return ['ok' => true, 'message' => $message ?: 'No leads', 'leads' => []];
    }
    $ok = ($status === 'SUCCESS') || ($code === 200) || (!empty($records) && $code === 0);
    if (!$ok) {
        return ['ok' => false, 'message' => $message ?: 'IndiaMart API failure', 'leads' => []];
    }
    $leads = [];
    foreach ($records as $row) {
        if (!is_array($row)) {
            continue;
        }
        $ext = trim((string) ($row['UNIQUE_QUERY_ID'] ?? ''));
        if ($ext === '') {
            continue;
        }
        $mobile = trim((string) ($row['SENDER_MOBILE'] ?? $row['SENDER_MOBILE_ALT'] ?? ''));
        $city = trim((string) ($row['SENDER_CITY'] ?? ''));
        $state = trim((string) ($row['SENDER_STATE'] ?? ''));
        $country = trim((string) ($row['SENDER_COUNTRY_ISO'] ?? $row['SENDER_COUNTRY'] ?? ''));
        $addr = array_filter([
            trim((string) ($row['SENDER_ADDRESS'] ?? '')),
            $city,
            $state,
            $country,
        ]);
        $product = trim((string) ($row['QUERY_PRODUCT_NAME'] ?? $row['PRODUCT_NAME'] ?? ''));
        $msg = trim((string) ($row['QUERY_MESSAGE'] ?? $row['ENQ_MESSAGE'] ?? ''));
        $qType = trim((string) ($row['QUERY_TYPE'] ?? ''));
        $req = [];
        if ($product !== '') {
            $req[] = 'Product: ' . $product;
        }
        if ($msg !== '') {
            $req[] = $msg;
        }
        if ($qType !== '') {
            $req[] = 'Lead type: ' . $qType;
        }
        $req[] = 'Imported from IndiaMart (ID: ' . $ext . ')';
        $qTimeRaw = trim((string) ($row['QUERY_TIME'] ?? ''));
        $qTs = $qTimeRaw !== '' ? strtotime($qTimeRaw) : false;
        $leads[] = [
            'external_id' => $ext,
            'customer_name' => trim((string) ($row['SENDER_NAME'] ?? '')) ?: 'IndiaMART Buyer',
            'company_name' => trim((string) ($row['SENDER_COMPANY'] ?? $row['GLUSR_USR_COMPANY'] ?? '')),
            'email' => trim((string) ($row['SENDER_EMAIL'] ?? '')),
            'phone' => $mobile,
            'address' => implode(', ', $addr),
            'requirement_details' => implode("\n\n", $req),
            'inquiry_date' => $qTs ? date('Y-m-d', $qTs) : date('Y-m-d'),
            'query_time' => $qTs ? date('Y-m-d H:i:s', $qTs) : '',
            'query_type' => $qType,
            'raw' => $row,
        ];
    }
    return ['ok' => true, 'message' => $message ?: 'OK', 'leads' => $leads];
}

function thirdPartyFetchTradeIndia(array $settings, ?int $startTs, ?int $endTs): array
{
    $apiKey = trim((string) ($settings['api_key'] ?? ''));
    $extra = thirdPartyParseExtra($settings['extra_config'] ?? '');
    $userId = trim((string) ($extra['userid'] ?? $settings['api_secret'] ?? ''));
    $profileId = trim((string) ($extra['profile_id'] ?? ''));
    if ($apiKey === '' || $userId === '' || $profileId === '') {
        return ['ok' => false, 'message' => 'TradeIndia userid, profile_id and key are required.', 'leads' => []];
    }
    $from = date('Y-m-d', $startTs ?: strtotime('-1 day'));
    $to = date('Y-m-d', $endTs ?: time());
    $url = 'https://www.tradeindia.com/utils/my_inquiry.html?' . http_build_query([
        'userid' => $userId,
        'profile_id' => $profileId,
        'key' => $apiKey,
        'from_date' => $from,
        'to_date' => $to,
    ]);
    $resp = thirdPartyHttpGet($url);
    $rows = [];
    if (is_array($resp['json'])) {
        // Possible shapes: list, {inquiries:[]}, {RESPONSE:[]}
        $json = $resp['json'];
        if (isset($json[0]) && is_array($json[0])) {
            $rows = $json;
        } elseif (isset($json['inquiries']) && is_array($json['inquiries'])) {
            $rows = $json['inquiries'];
        } elseif (isset($json['RESPONSE']) && is_array($json['RESPONSE'])) {
            $rows = $json['RESPONSE'];
        } elseif (isset($json['data']) && is_array($json['data'])) {
            $rows = $json['data'];
        }
    } else {
        $raw = trim((string) $resp['raw']);
        if ($raw !== '' && $raw[0] === '<') {
            $xml = @simplexml_load_string($raw);
            if ($xml !== false) {
                $json = json_decode(json_encode($xml), true);
                if (isset($json['inquiry']) && is_array($json['inquiry'])) {
                    $rows = isset($json['inquiry'][0]) ? $json['inquiry'] : [$json['inquiry']];
                } elseif (is_array($json)) {
                    $rows = isset($json[0]) ? $json : [$json];
                }
            }
        }
    }
    if ($resp['error'] !== '' && empty($rows)) {
        return ['ok' => false, 'message' => $resp['error'], 'leads' => []];
    }
    $leads = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $ext = trim((string) ($row['rfi_id'] ?? $row['RFI_ID'] ?? $row['inquiry_id'] ?? $row['id'] ?? ''));
        if ($ext === '') {
            continue;
        }
        $mobile = trim((string) ($row['sender_mobile'] ?? $row['mobile'] ?? ''));
        $product = trim((string) ($row['product_name'] ?? $row['product'] ?? ''));
        $subject = trim((string) ($row['subject'] ?? ''));
        $message = trim((string) ($row['message'] ?? $row['inquiry_message'] ?? ''));
        $req = [];
        if ($product !== '') {
            $req[] = 'Product: ' . $product;
        }
        if ($subject !== '') {
            $req[] = 'Subject: ' . $subject;
        }
        if ($message !== '') {
            $req[] = $message;
        }
        $req[] = 'Imported from TradeIndia (ID: ' . $ext . ')';
        $addr = array_filter([
            trim((string) ($row['sender_city'] ?? $row['city'] ?? '')),
            trim((string) ($row['sender_state'] ?? $row['state'] ?? '')),
        ]);
        $dateRaw = trim((string) ($row['generated_date'] ?? $row['inquiry_date'] ?? $row['date'] ?? ''));
        $qTs = $dateRaw !== '' ? strtotime($dateRaw) : false;
        $leads[] = [
            'external_id' => $ext,
            'customer_name' => trim((string) ($row['sender_name'] ?? $row['name'] ?? '')) ?: 'TradeIndia Buyer',
            'company_name' => trim((string) ($row['sender_co'] ?? $row['company'] ?? '')),
            'email' => trim((string) ($row['sender_email'] ?? $row['email'] ?? '')),
            'phone' => $mobile,
            'address' => implode(', ', $addr),
            'requirement_details' => implode("\n\n", $req),
            'inquiry_date' => $qTs ? date('Y-m-d', $qTs) : date('Y-m-d'),
            'query_time' => $qTs ? date('Y-m-d H:i:s', $qTs) : '',
            'query_type' => 'inquiry',
            'raw' => $row,
        ];
    }
    return ['ok' => true, 'message' => 'OK', 'leads' => $leads];
}

function thirdPartyFetchFacebookLeads(array $settings): array
{
    // Facebook is primarily webhook/push. Optional Graph pull if page token + form ids configured.
    $extra = thirdPartyParseExtra($settings['extra_config'] ?? '');
    $token = trim((string) ($settings['access_token'] ?? $extra['page_access_token'] ?? ''));
    $formIds = trim((string) ($extra['lead_form_ids'] ?? ''));
    if ($token === '' || $formIds === '') {
        return [
            'ok' => true,
            'message' => 'Facebook uses webhook push. Configure webhook for real-time leads. Optional pull needs page token + lead form ids.',
            'leads' => [],
        ];
    }
    $leads = [];
    foreach (preg_split('/[\s,]+/', $formIds) as $formId) {
        $formId = trim($formId);
        if ($formId === '') {
            continue;
        }
        $url = 'https://graph.facebook.com/v19.0/' . rawurlencode($formId)
            . '/leads?limit=50&access_token=' . rawurlencode($token);
        $resp = thirdPartyHttpGet($url);
        $data = is_array($resp['json']['data'] ?? null) ? $resp['json']['data'] : [];
        foreach ($data as $row) {
            if (!is_array($row)) {
                continue;
            }
            $ext = trim((string) ($row['id'] ?? ''));
            if ($ext === '') {
                continue;
            }
            $fields = [];
            foreach (($row['field_data'] ?? []) as $f) {
                if (!is_array($f)) {
                    continue;
                }
                $n = strtolower((string) ($f['name'] ?? ''));
                $v = '';
                if (isset($f['values'][0])) {
                    $v = (string) $f['values'][0];
                }
                $fields[$n] = $v;
            }
            $name = $fields['full_name'] ?? $fields['name'] ?? trim(($fields['first_name'] ?? '') . ' ' . ($fields['last_name'] ?? ''));
            $phone = $fields['phone_number'] ?? $fields['phone'] ?? $fields['mobile'] ?? '';
            $email = $fields['email'] ?? '';
            $created = trim((string) ($row['created_time'] ?? ''));
            $qTs = $created !== '' ? strtotime($created) : false;
            $leads[] = [
                'external_id' => $ext,
                'customer_name' => trim((string) $name) ?: 'Facebook Lead',
                'company_name' => (string) ($fields['company_name'] ?? $fields['company'] ?? ''),
                'email' => trim((string) $email),
                'phone' => (string) $phone,
                'address' => (string) ($fields['city'] ?? ''),
                'requirement_details' => "Imported from Facebook Lead Ads (ID: {$ext})",
                'inquiry_date' => $qTs ? date('Y-m-d', $qTs) : date('Y-m-d'),
                'query_time' => $qTs ? date('Y-m-d H:i:s', $qTs) : '',
                'query_type' => 'lead_ad',
                'raw' => $row,
            ];
        }
    }
    return ['ok' => true, 'message' => 'OK', 'leads' => $leads];
}

/**
 * @param array $opts force?, from_webhook?
 */
function thirdPartyRunImport(string $platform, array $opts = []): array
{
    $conn = getDBConnection();
    syncDatabase($conn, false);
    $runId = thirdPartyNewRunId();
    $trigger = !empty($opts['force']) ? 'manual' : (!empty($opts['from_webhook']) ? 'webhook' : 'cron');

    if (!thirdPartyIsValid($platform)) {
        thirdPartyLog($platform, 'validate', 'Unknown platform.', 'error', [], $runId, $conn);
        return ['ok' => false, 'message' => 'Unknown platform.', 'imported' => 0, 'skipped' => 0, 'run_id' => $runId];
    }

    thirdPartyLog($platform, 'start', 'Import started (' . $trigger . ').', 'info', [
        'trigger' => $trigger,
        'force' => !empty($opts['force']),
    ], $runId, $conn);

    $force = !empty($opts['force']);
    $settings = thirdPartyGetSettings($platform, $conn);
    $enabled = !empty($settings['is_enabled']);
    $autoImport = !empty($settings['auto_import']);
    $interval = max(TP_MIN_INTERVAL_MIN, (int) ($settings['import_interval'] ?? 15));

    if ($platform === 'indiamart' && trim((string) ($settings['api_key'] ?? '')) === '') {
        $msg = 'API key not configured.';
        thirdPartyLog($platform, 'validate', $msg, 'error', [], $runId, $conn);
        return ['ok' => false, 'message' => $msg, 'imported' => 0, 'skipped' => 0, 'run_id' => $runId];
    }
    if ($platform === 'tradeindia') {
        $extra = thirdPartyParseExtra($settings['extra_config'] ?? '');
        if (trim((string) ($settings['api_key'] ?? '')) === ''
            || trim((string) ($extra['userid'] ?? '')) === ''
            || trim((string) ($extra['profile_id'] ?? '')) === '') {
            $msg = 'TradeIndia credentials incomplete.';
            thirdPartyLog($platform, 'validate', $msg, 'error', [], $runId, $conn);
            return ['ok' => false, 'message' => $msg, 'imported' => 0, 'skipped' => 0, 'run_id' => $runId];
        }
    }
    if (!$force && !$enabled) {
        $msg = 'Integration is disabled.';
        thirdPartyLog($platform, 'validate', $msg, 'warning', [], $runId, $conn);
        return ['ok' => false, 'message' => $msg, 'imported' => 0, 'skipped' => 0, 'run_id' => $runId];
    }
    if (!$force && !$autoImport && ($platform !== 'facebook' || empty($opts['from_webhook']))) {
        $msg = 'Auto import is off.';
        thirdPartyLog($platform, 'validate', $msg, 'warning', [], $runId, $conn);
        return ['ok' => false, 'message' => $msg, 'imported' => 0, 'skipped' => 0, 'run_id' => $runId];
    }

    $lastAt = trim((string) ($settings['last_imported_at'] ?? ''));
    if (!$force && empty($opts['from_webhook']) && $lastAt !== '') {
        $lastTs = strtotime($lastAt);
        if ($lastTs !== false && ((time() - $lastTs) / 60) < $interval) {
            $wait = max(1, (int) ceil($interval - ((time() - $lastTs) / 60)));
            $msg = "Skipped — next run after {$wait} minute(s).";
            thirdPartyLog($platform, 'interval_skip', $msg, 'info', [
                'interval' => $interval,
                'last_imported_at' => $lastAt,
            ], $runId, $conn);
            return [
                'ok' => true,
                'skipped_run' => true,
                'message' => $msg,
                'imported' => 0,
                'skipped' => 0,
                'run_id' => $runId,
            ];
        }
    }

    $endTs = time();
    $startTs = null;
    if ($lastAt !== '') {
        $base = strtotime($lastAt);
        if ($base === false) {
            $base = $endTs - ($interval * 60);
        }
        $startTs = max(0, $base - (TP_MIN_INTERVAL_MIN * 60));
        if (($endTs - $startTs) > (7 * 86400)) {
            $startTs = $endTs - (7 * 86400);
        }
    } else {
        $startTs = $endTs - (2 * 86400);
    }

    thirdPartyLog($platform, 'fetch_start', 'Calling platform API.', 'info', [
        'start' => $startTs ? date('Y-m-d H:i:s', $startTs) : null,
        'end' => date('Y-m-d H:i:s', $endTs),
    ], $runId, $conn);

    if ($platform === 'indiamart') {
        $fetch = thirdPartyFetchIndiaMart($settings, $startTs, $endTs);
    } elseif ($platform === 'tradeindia') {
        $fetch = thirdPartyFetchTradeIndia($settings, $startTs, $endTs);
    } else {
        $fetch = thirdPartyFetchFacebookLeads($settings);
    }

    if (empty($fetch['ok'])) {
        $msg = (string) ($fetch['message'] ?? 'Fetch failed');
        thirdPartyLog($platform, 'fetch_fail', $msg, 'error', [], $runId, $conn);
        thirdPartySetLastImport($conn, $platform, $msg);
        return [
            'ok' => false,
            'message' => $msg,
            'imported' => 0,
            'skipped' => 0,
            'run_id' => $runId,
        ];
    }

    $leadCount = count($fetch['leads'] ?? []);
    thirdPartyLog($platform, 'fetch_ok', 'API response received.', 'success', [
        'fetched' => $leadCount,
        'api_message' => (string) ($fetch['message'] ?? ''),
    ], $runId, $conn);

    $imported = 0;
    $skipped = 0;
    $errors = [];
    $created = [];
    foreach (($fetch['leads'] ?? []) as $lead) {
        $ext = (string) ($lead['external_id'] ?? '');
        $r = thirdPartyCreateInquiryFromLead($platform, $lead, $conn);
        if (!empty($r['skipped'])) {
            $skipped++;
            thirdPartyLog($platform, 'lead_skip', 'Lead skipped (' . (string) ($r['reason'] ?? 'duplicate') . ').', 'info', [
                'external_id' => $ext,
            ], $runId, $conn);
            continue;
        }
        if (!empty($r['ok'])) {
            $imported++;
            $created[] = $r;
            thirdPartyLog($platform, 'lead_import', 'Inquiry created.', 'success', [
                'external_id' => $ext,
                'inquiry_id' => (int) ($r['inquiry_id'] ?? 0),
                'inquiry_no' => (string) ($r['inquiry_no'] ?? ''),
            ], $runId, $conn);
        } else {
            $reason = (string) ($r['reason'] ?? 'error');
            $errors[] = $reason;
            thirdPartyLog($platform, 'lead_fail', 'Lead import failed: ' . $reason, 'error', [
                'external_id' => $ext,
            ], $runId, $conn);
        }
    }

    thirdPartySetLastImport($conn, $platform, null);
    $msg = (string) ($fetch['message'] ?? 'OK') . " — imported {$imported}, skipped {$skipped}";
    thirdPartyLog($platform, 'complete', $msg, empty($errors) ? 'success' : 'warning', [
        'fetched' => $leadCount,
        'imported' => $imported,
        'skipped' => $skipped,
        'errors' => count($errors),
    ], $runId, $conn);

    return [
        'ok' => true,
        'message' => $msg,
        'fetched' => $leadCount,
        'imported' => $imported,
        'skipped' => $skipped,
        'errors' => $errors,
        'created' => $created,
        'platform' => $platform,
        'run_id' => $runId,
    ];
}

function thirdPartyRunAllEnabled(array $opts = []): array
{
    $batchId = thirdPartyNewRunId();
    $conn = getDBConnection();
    thirdPartyLog('_cron', 'batch_start', 'Cron batch started.', 'info', [], $batchId, $conn);

    $results = [];
    $totalImported = 0;
    foreach (array_keys(thirdPartyCatalog()) as $platform) {
        $r = thirdPartyRunImport($platform, $opts);
        $results[$platform] = $r;
        $totalImported += (int) ($r['imported'] ?? 0);
    }

    $msg = 'All platforms processed. Total imported: ' . $totalImported;
    thirdPartyLog('_cron', 'batch_complete', $msg, 'success', [
        'imported' => $totalImported,
    ], $batchId, $conn);

    return [
        'ok' => true,
        'message' => $msg,
        'imported' => $totalImported,
        'results' => $results,
        'run_id' => $batchId,
    ];
}

/**
 * Import a single Facebook leadgen id via Graph API (webhook).
 */
function thirdPartyImportFacebookLeadgen(string $leadgenId, mysqli $conn = null, string $runId = ''): array
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    if ($runId === '') {
        $runId = thirdPartyNewRunId();
    }
    $settings = thirdPartyGetSettings('facebook', $conn);
    if (empty($settings['is_enabled'])) {
        thirdPartyLog('facebook', 'webhook_validate', 'Facebook integration disabled.', 'warning', [], $runId, $conn);
        return ['ok' => false, 'message' => 'Facebook integration disabled.', 'run_id' => $runId];
    }
    $extra = thirdPartyParseExtra($settings['extra_config'] ?? '');
    $token = trim((string) ($settings['access_token'] ?? $extra['page_access_token'] ?? ''));
    if ($token === '') {
        thirdPartyLog('facebook', 'webhook_validate', 'Page access token missing.', 'error', [], $runId, $conn);
        return ['ok' => false, 'message' => 'Facebook page access token missing.', 'run_id' => $runId];
    }
    $leadgenId = trim($leadgenId);
    if ($leadgenId === '') {
        thirdPartyLog('facebook', 'webhook_validate', 'Empty leadgen id.', 'error', [], $runId, $conn);
        return ['ok' => false, 'message' => 'Empty leadgen id.', 'run_id' => $runId];
    }
    if (thirdPartyAlreadyImported($conn, 'facebook', $leadgenId)) {
        thirdPartyLog('facebook', 'webhook_skip', 'Duplicate Facebook lead.', 'info', [
            'external_id' => $leadgenId,
        ], $runId, $conn);
        return ['ok' => true, 'skipped' => true, 'message' => 'Duplicate lead.', 'run_id' => $runId];
    }

    thirdPartyLog('facebook', 'webhook_fetch', 'Fetching lead from Graph API.', 'info', [
        'external_id' => $leadgenId,
    ], $runId, $conn);

    $url = 'https://graph.facebook.com/v19.0/' . rawurlencode($leadgenId)
        . '?access_token=' . rawurlencode($token);
    $resp = thirdPartyHttpGet($url);
    $row = $resp['json'];
    if (!is_array($row) || empty($row['id'])) {
        $msg = $resp['error'] ?: 'Could not fetch Facebook lead.';
        thirdPartyLog('facebook', 'webhook_fetch_fail', $msg, 'error', [
            'external_id' => $leadgenId,
        ], $runId, $conn);
        return ['ok' => false, 'message' => $msg, 'run_id' => $runId];
    }
    $fields = [];
    foreach (($row['field_data'] ?? []) as $f) {
        if (!is_array($f)) {
            continue;
        }
        $n = strtolower((string) ($f['name'] ?? ''));
        $v = isset($f['values'][0]) ? (string) $f['values'][0] : '';
        $fields[$n] = $v;
    }
    $name = $fields['full_name'] ?? $fields['name'] ?? trim(($fields['first_name'] ?? '') . ' ' . ($fields['last_name'] ?? ''));
    $phone = $fields['phone_number'] ?? $fields['phone'] ?? $fields['mobile'] ?? '';
    $email = $fields['email'] ?? '';
    $created = trim((string) ($row['created_time'] ?? ''));
    $qTs = $created !== '' ? strtotime($created) : false;
    $lead = [
        'external_id' => (string) $row['id'],
        'customer_name' => trim((string) $name) ?: 'Facebook Lead',
        'company_name' => (string) ($fields['company_name'] ?? $fields['company'] ?? ''),
        'email' => trim((string) $email),
        'phone' => (string) $phone,
        'address' => (string) ($fields['city'] ?? ''),
        'requirement_details' => 'Imported from Facebook Lead Ads (ID: ' . $row['id'] . ')',
        'inquiry_date' => $qTs ? date('Y-m-d', $qTs) : date('Y-m-d'),
        'query_time' => $qTs ? date('Y-m-d H:i:s', $qTs) : '',
        'query_type' => 'lead_ad',
        'raw' => $row,
    ];
    $r = thirdPartyCreateInquiryFromLead('facebook', $lead, $conn);
    if (!empty($r['ok']) && empty($r['skipped'])) {
        thirdPartySetLastImport($conn, 'facebook', null);
        thirdPartyLog('facebook', 'webhook_import', 'Inquiry created from webhook.', 'success', [
            'external_id' => $leadgenId,
            'inquiry_id' => (int) ($r['inquiry_id'] ?? 0),
            'inquiry_no' => (string) ($r['inquiry_no'] ?? ''),
        ], $runId, $conn);
    } elseif (!empty($r['skipped'])) {
        thirdPartyLog('facebook', 'webhook_skip', 'Lead skipped after fetch.', 'info', [
            'external_id' => $leadgenId,
            'reason' => (string) ($r['reason'] ?? ''),
        ], $runId, $conn);
    } else {
        thirdPartyLog('facebook', 'webhook_import_fail', (string) ($r['reason'] ?? $r['message'] ?? 'Import failed'), 'error', [
            'external_id' => $leadgenId,
        ], $runId, $conn);
    }
    $r['run_id'] = $runId;
    return $r;
}
