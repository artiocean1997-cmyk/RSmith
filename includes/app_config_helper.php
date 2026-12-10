<?php
/**
 * App Configuration Helper (Mobile App Version, Force Update & Maintenance Mode)
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/dbsync.php';

/**
 * Default payload matching API contract.
 */
function getDefaultAppConfiguration()
{
    return [
        'current_version'     => '1.0.0',
        'min_version'         => '1.0.0',
        'latest_version'      => null,
        'is_maintenance_mode' => false,
        'maintenance_title'   => 'Under Maintenance',
        'maintenance_message' => 'Our app is currently under maintenance. We will be back shortly.',
        'is_update_required'  => false,
        'force_update'        => false,
        'app_update_url'      => 'https://play.google.com/store/apps/details?id=com.rsmith.kitchenware',
    ];
}

/**
 * Ensure app_configurations schema exists (runs lightweight stamp check).
 */
function ensureAppConfigSchema($conn = null)
{
    if ($conn === null) {
        $conn = @getDBConnection();
    }
    if ($conn) {
        syncDatabase($conn, false);
    }
}

/**
 * Fetch App Configuration (strictly typed for API + Web UI).
 * If optional $clientVersion is provided (e.g. "0.9.5"), compares against min_version / latest_version.
 */
function getAppConfiguration($clientVersion = '')
{
    $cfg = getDefaultAppConfiguration();
    $conn = @getDBConnection();
    if ($conn) {
        ensureAppConfigSchema($conn);
        $res = $conn->query(
            "SELECT current_version, min_version, latest_version,
                    is_maintenance_mode, maintenance_title, maintenance_message,
                    is_update_required, force_update, app_update_url
             FROM app_configurations WHERE id = 1 LIMIT 1"
        );
        if ($res && ($row = $res->fetch_assoc())) {
            $cur = trim((string) ($row['current_version'] ?? ''));
            $min = trim((string) ($row['min_version'] ?? ''));
            $lat = trim((string) ($row['latest_version'] ?? ''));
            $title = trim((string) ($row['maintenance_title'] ?? ''));
            $msg = trim((string) ($row['maintenance_message'] ?? ''));
            $url = trim((string) ($row['app_update_url'] ?? ''));

            $cfg['current_version']     = $cur !== '' ? $cur : '1.0.0';
            $cfg['min_version']         = $min !== '' ? $min : '1.0.0';
            $cfg['latest_version']      = $lat !== '' ? $lat : null;
            $cfg['is_maintenance_mode'] = (int) ($row['is_maintenance_mode'] ?? 0) === 1;
            $cfg['maintenance_title']   = $title !== '' ? $title : 'Under Maintenance';
            $cfg['maintenance_message'] = $msg !== '' ? $msg : 'Our app is currently under maintenance. We will be back shortly.';
            $cfg['is_update_required']  = (int) ($row['is_update_required'] ?? 0) === 1;
            $cfg['force_update']        = (int) ($row['force_update'] ?? 0) === 1;
            $cfg['app_update_url']      = $url !== '' ? $url : 'https://play.google.com/store/apps/details?id=com.rsmith.kitchenware';
        }
    }

    $clientVersion = trim((string) $clientVersion);
    if ($clientVersion !== '') {
        if (version_compare($clientVersion, $cfg['min_version'], '<')) {
            $cfg['is_update_required'] = true;
            $cfg['force_update'] = true;
        } elseif ($cfg['latest_version'] !== null && version_compare($clientVersion, $cfg['latest_version'], '<')) {
            $cfg['is_update_required'] = true;
        }
    }

    return $cfg;
}

/**
 * Save App Configuration from Admin form.
 *
 * @return array{ok:bool,error:string,data:array}
 */
function saveAppConfiguration(array $data, $userId = 0)
{
    $defaults = getDefaultAppConfiguration();
    $currentVer = trim((string) ($data['current_version'] ?? ''));
    $minVer     = trim((string) ($data['min_version'] ?? ''));
    $latestVer  = trim((string) ($data['latest_version'] ?? ''));
    $maintTitle = trim((string) ($data['maintenance_title'] ?? ''));
    $maintMsg   = trim((string) ($data['maintenance_message'] ?? ''));
    $updateUrl  = trim((string) ($data['app_update_url'] ?? ''));

    $isMaint  = !empty($data['is_maintenance_mode']) ? 1 : 0;
    $isUpdReq = !empty($data['is_update_required']) ? 1 : 0;
    $forceUpd = !empty($data['force_update']) ? 1 : 0;

    if ($currentVer === '' || !preg_match('/^[0-9]+(\.[0-9]+){0,3}$/', $currentVer)) {
        return ['ok' => false, 'error' => 'Current Version must be a valid version (e.g. 1.0.0).', 'data' => $defaults];
    }
    if ($minVer === '' || !preg_match('/^[0-9]+(\.[0-9]+){0,3}$/', $minVer)) {
        return ['ok' => false, 'error' => 'Minimum Version must be a valid version (e.g. 1.0.0).', 'data' => $defaults];
    }
    if ($latestVer !== '' && !preg_match('/^[0-9]+(\.[0-9]+){0,3}$/', $latestVer)) {
        return ['ok' => false, 'error' => 'Latest Version must be a valid version (e.g. 1.0.1) or left blank.', 'data' => $defaults];
    }
    if ($maintTitle === '') {
        $maintTitle = $defaults['maintenance_title'];
    }
    if ($maintMsg === '') {
        $maintMsg = $defaults['maintenance_message'];
    }
    if ($updateUrl !== '' && !filter_var($updateUrl, FILTER_VALIDATE_URL)) {
        return ['ok' => false, 'error' => 'App Update URL must be a valid URL.', 'data' => $defaults];
    }
    if ($updateUrl === '') {
        $updateUrl = $defaults['app_update_url'];
    }

    $conn = getDBConnection();
    ensureAppConfigSchema($conn);
    $uid = (int) $userId > 0 ? (int) $userId : auditUserId();
    $latestDb = $latestVer !== '' ? $latestVer : null;

    $currentVerEsc = $conn->real_escape_string($currentVer);
    $minVerEsc = $conn->real_escape_string($minVer);
    $latestDbSql = $latestDb !== null ? "'" . $conn->real_escape_string($latestDb) . "'" : 'NULL';
    $maintTitleEsc = $conn->real_escape_string($maintTitle);
    $maintMsgEsc = $conn->real_escape_string($maintMsg);
    $updateUrlEsc = $conn->real_escape_string($updateUrl);
    $ok = $conn->query(
        "INSERT INTO app_configurations
         (id, current_version, min_version, latest_version, is_maintenance_mode, maintenance_title, maintenance_message, is_update_required, force_update, app_update_url, updated_by)
         VALUES (1, '{$currentVerEsc}', '{$minVerEsc}', {$latestDbSql}, " . (int) $isMaint . ", '{$maintTitleEsc}', '{$maintMsgEsc}', " . (int) $isUpdReq . ', ' . (int) $forceUpd . ", '{$updateUrlEsc}', " . (int) $uid . ')
         ON DUPLICATE KEY UPDATE
            current_version = VALUES(current_version),
            min_version = VALUES(min_version),
            latest_version = VALUES(latest_version),
            is_maintenance_mode = VALUES(is_maintenance_mode),
            maintenance_title = VALUES(maintenance_title),
            maintenance_message = VALUES(maintenance_message),
            is_update_required = VALUES(is_update_required),
            force_update = VALUES(force_update),
            app_update_url = VALUES(app_update_url),
            updated_by = VALUES(updated_by)'
    );
    $err = $conn->error;

    if (!$ok) {
        return ['ok' => false, 'error' => $err !== '' ? $err : 'Failed to save app configuration.', 'data' => $defaults];
    }

    return ['ok' => true, 'error' => '', 'data' => getAppConfiguration()];
}

