<?php
/**
 * Inquiry module helpers
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/dbsync.php';
require_once __DIR__ . '/date_helper.php';

/**
 * SQL literal for mysqli_query-style queries (NULL or quoted string).
 */
function inquirySqlQuote(mysqli $conn, $value)
{
    if ($value === null) {
        return 'NULL';
    }
    return "'" . $conn->real_escape_string((string) $value) . "'";
}

/**
 * Replace ? placeholders using a type string (i, d, s) for interpolation.
 */
function inquirySqlInterpolate(mysqli $conn, string $sql, string $types, array $params): string
{
    if ($types === '' || $params === []) {
        return $sql;
    }
    $offset = 0;
    $len = strlen($types);
    foreach ($params as $i => $param) {
        if ($i >= $len) {
            break;
        }
        $pos = strpos($sql, '?', $offset);
        if ($pos === false) {
            break;
        }
        $t = $types[$i];
        if ($t === 'i') {
            $rep = (string) (int) $param;
        } elseif ($t === 'd') {
            $rep = (string) (float) $param;
        } else {
            $rep = inquirySqlQuote($conn, $param);
        }
        $sql = substr_replace($sql, $rep, $pos, 1);
        $offset = $pos + strlen($rep);
    }
    return $sql;
}

function ensureInquiryTables($conn = null)
{
    static $ready = false;
    if ($ready) {
        return;
    }
    $ready = true;
    if ($conn === null) {
        $conn = getDBConnection();
    }
    $schemaWasCurrent = function_exists('dbIsSchemaCurrent') && dbIsSchemaCurrent($conn);
    syncDatabase($conn, false);

    if (!function_exists('ensureInquiryPipelineDefaults') || !function_exists('ensureStatusMasterDefaults')) {
        require_once __DIR__ . '/master_helper.php';
    }
    // Ensure dropdown masters exist even when schema stamp is already current
    if (function_exists('ensureInquiryPipelineDefaults')) {
        ensureInquiryPipelineDefaults($conn);
    }

    // Skip heavier one-time migrations when schema was already current
    if ($schemaWasCurrent) {
        return;
    }

    if (function_exists('ensureStatusMasterDefaults')) {
        ensureStatusMasterDefaults($conn);
    }
    $log = [];
    migrateInquiryStatusIds($conn, $log);
}

/**
 * Allowed inquiry attachment extensions (lowercase, configured in Company Settings).
 */
function inquiryAttachmentAllowedExtensions()
{
    if (!function_exists('getInquiryAttachmentExtensions')) {
        require_once __DIR__ . '/settings.php';
    }
    return getInquiryAttachmentExtensions();
}

/**
 * Absolute directory for inquiry attachments (created if missing).
 */
function inquiryAttachmentUploadDir()
{
    if (function_exists('crmModuleUploadDir')) {
        return crmModuleUploadDir('inquiry');
    }
    $dir = __DIR__ . '/../uploads/inquiry/';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

/**
 * Web-relative path for an inquiry attachment (basename or legacy full path).
 * Prefers uploads/inquiry/; falls back to legacy storage/attachments/inquiry/ if file exists there.
 */
function inquiryAttachmentPublicPath($filename)
{
    $raw = trim(str_replace('\\', '/', (string) $filename));
    if ($raw === '') {
        return '';
    }
    if (strpos($raw, 'uploads/') === 0 || strpos($raw, 'storage/attachments/') === 0) {
        return $raw;
    }
    $base = basename($raw);
    if ($base === '' || $base === '.' || $base === '..') {
        return '';
    }
    $root = dirname(__DIR__);
    $newRel = function_exists('crmModuleUploadRel') ? crmModuleUploadRel('inquiry', $base) : ('uploads/inquiry/' . $base);
    $oldRel = 'storage/attachments/inquiry/' . $base;
    if (is_file($root . '/' . $newRel)) {
        return $newRel;
    }
    if (is_file($root . '/' . $oldRel)) {
        return $oldRel;
    }
    return $newRel;
}

/**
 * Public full URL for an inquiry attachment filename (empty string if none).
 */
function inquiryAttachmentUrl($filename)
{
    $rel = inquiryAttachmentPublicPath($filename);
    if ($rel === '') {
        return '';
    }
    if (function_exists('app_full_url')) {
        return app_full_url($rel);
    }
    if (function_exists('app_url')) {
        return app_url($rel);
    }
    return '/' . ltrim($rel, '/');
}

/**
 * Remove a stored inquiry attachment file from disk if present.
 */
function inquiryDeleteAttachmentFile($filename)
{
    $filename = basename(trim((string) $filename));
    if ($filename === '') {
        return;
    }
    $paths = [
        inquiryAttachmentUploadDir() . $filename,
        dirname(__DIR__) . '/storage/attachments/inquiry/' . $filename,
    ];
    foreach ($paths as $path) {
        if (is_file($path)) {
            @unlink($path);
        }
    }
}

/**
 * Map common MIME types to allowed attachment extensions (for base64/data-URI uploads).
 */
function inquiryAttachmentExtFromMime($mime)
{
    $map = [
        'image/jpeg'                                                              => 'jpg',
        'image/jpg'                                                               => 'jpg',
        'image/pjpeg'                                                             => 'jpg',
        'image/png'                                                               => 'png',
        'image/gif'                                                               => 'gif',
        'image/webp'                                                              => 'webp',
        'application/pdf'                                                         => 'pdf',
        'text/plain'                                                              => 'txt',
        'text/csv'                                                                => 'csv',
        'application/csv'                                                         => 'csv',
        'application/msword'                                                      => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.ms-excel'                                                => 'xls',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'       => 'xlsx',
        'application/zip'                                                         => 'zip',
        'application/x-zip-compressed'                                            => 'zip',
        'application/x-rar-compressed'                                            => 'rar',
        'application/vnd.rar'                                                     => 'rar',
    ];
    $mime = strtolower(trim((string) $mime));
    return $map[$mime] ?? '';
}

/**
 * Image extensions that are automatically optimized & converted to WebP.
 */
function inquiryAttachmentImageExtensions()
{
    return ['jpg', 'jpeg', 'png', 'gif', 'webp'];
}

/**
 * Convert a source image file (including large mobile/high-quality photos) to optimized WebP.
 * Handles EXIF orientation, preserves PNG/GIF/WebP transparency, and caps max dimension at 1920px.
 */
function inquiryConvertImageToWebp($sourcePath, $destPath, $ext = '', $maxDim = 1920, $quality = 82)
{
    if (!function_exists('imagewebp') || !is_file($sourcePath)) {
        return false;
    }
    $bytes = @file_get_contents($sourcePath);
    if ($bytes === false || $bytes === '') {
        return false;
    }
    // Give GD enough memory for high-megapixel phone/camera photos
    @ini_set('memory_limit', '256M');
    $src = @imagecreatefromstring($bytes);
    unset($bytes);
    if (!$src) {
        return false;
    }

    // Fix EXIF orientation (portrait camera photos) before stripping metadata into WebP
    $extLower = strtolower((string) $ext);
    if (in_array($extLower, ['jpg', 'jpeg'], true) && function_exists('exif_read_data')) {
        $exif = @exif_read_data($sourcePath);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
        $angle = 0;
        if ($orientation === 3) {
            $angle = 180;
        } elseif ($orientation === 6) {
            $angle = -90;
        } elseif ($orientation === 8) {
            $angle = 90;
        }
        if ($angle !== 0 && function_exists('imagerotate')) {
            $rotated = @imagerotate($src, $angle, 0);
            if ($rotated) {
                imagedestroy($src);
                $src = $rotated;
            }
        }
    }

    $srcW = (int) imagesx($src);
    $srcH = (int) imagesy($src);
    if ($srcW <= 0 || $srcH <= 0) {
        imagedestroy($src);
        return false;
    }

    $dstW = $srcW;
    $dstH = $srcH;
    if ($maxDim > 0 && ($srcW > $maxDim || $srcH > $maxDim)) {
        if ($srcW >= $srcH) {
            $dstW = $maxDim;
            $dstH = max(1, (int) round($srcH * ($maxDim / $srcW)));
        } else {
            $dstH = $maxDim;
            $dstW = max(1, (int) round($srcW * ($maxDim / $srcH)));
        }
    }

    // Resample onto a TrueColor RGBA canvas (also converts palette PNG/GIF so imagewebp never fails)
    $dst = imagecreatetruecolor($dstW, $dstH);
    if (!$dst) {
        imagedestroy($src);
        return false;
    }
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
    imagefilledrectangle($dst, 0, 0, $dstW, $dstH, $transparent);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
    imagedestroy($src);

    $ok = @imagewebp($dst, $destPath, max(1, min(100, (int) $quality)));
    imagedestroy($dst);
    return $ok && is_file($destPath);
}

/**
 * Save a validated upload source file into $uploadDir (converting images to .webp).
 *
 * @return array{ok:bool,filename:string,error:string}
 */
function inquiryStoreAttachmentSource($sourcePath, $ext, $uploadDir, $isUploadedFile = false)
{
    $ext = strtolower(trim((string) $ext));
    $prefix = 'INQ_' . date('YmdHis') . '_' . mt_rand(1000, 9999);

    if (in_array($ext, inquiryAttachmentImageExtensions(), true)) {
        $webpName = $prefix . '.webp';
        if (inquiryConvertImageToWebp($sourcePath, $uploadDir . $webpName, $ext)) {
            if (!$isUploadedFile && is_file($sourcePath)) {
                @unlink($sourcePath);
            }
            return ['ok' => true, 'filename' => $webpName, 'error' => ''];
        }
        // Fallback only if GD WebP isn't available or source was already an animated/special WebP
        if (function_exists('imagewebp') && $ext !== 'webp') {
            return ['ok' => false, 'filename' => '', 'error' => 'Invalid or corrupted image file.'];
        }
    }

    $origName = $prefix . '.' . $ext;
    $destPath = $uploadDir . $origName;
    $saved = $isUploadedFile
        ? move_uploaded_file($sourcePath, $destPath)
        : @rename($sourcePath, $destPath);
    if (!$saved && !$isUploadedFile) {
        $saved = @copy($sourcePath, $destPath);
        if (is_file($sourcePath)) {
            @unlink($sourcePath);
        }
    }
    if (!$saved || !is_file($destPath)) {
        return ['ok' => false, 'filename' => '', 'error' => 'Failed to save uploaded attachment.'];
    }
    return ['ok' => true, 'filename' => $origName, 'error' => ''];
}

/**
 * Process inquiry attachment upload (multipart $_FILES, base64 JSON, or remove_attachment).
 * Images (jpg/jpeg/png/gif/webp) are automatically resized (max 1920px) & converted to WebP.
 * Does NOT delete old_file until caller confirms saveInquiry() succeeded.
 *
 * @return array{ok:bool,error:string,has_change:bool,value:string,new_file:string,old_file:string}
 */
function inquiryPrepareAttachmentUpload(array $input, $fileInfo = null, ?array $existingRow = null)
{
    $allowed = inquiryAttachmentAllowedExtensions();
    $uploadDir = inquiryAttachmentUploadDir();
    $oldFile = trim((string) ($existingRow['attachment'] ?? ''));
    $baseResult = [
        'ok'         => true,
        'error'      => '',
        'has_change' => false,
        'value'      => '',
        'new_file'   => '',
        'old_file'   => '',
    ];

    // 1. Multipart file upload ($_FILES['attachment'])
    if (is_array($fileInfo) && isset($fileInfo['error']) && (int) $fileInfo['error'] !== UPLOAD_ERR_NO_FILE) {
        $err = (int) $fileInfo['error'];
        if ($err !== UPLOAD_ERR_OK) {
            if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
                $baseResult['ok'] = false;
                $baseResult['error'] = 'Attachment exceeds maximum upload size.';
                return $baseResult;
            }
            $baseResult['ok'] = false;
            $baseResult['error'] = 'Attachment upload failed (error code ' . $err . ').';
            return $baseResult;
        }
        $origName = (string) ($fileInfo['name'] ?? '');
        $tmpName = (string) ($fileInfo['tmp_name'] ?? '');
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if ($ext === '' || !in_array($ext, $allowed, true)) {
            $baseResult['ok'] = false;
            $baseResult['error'] = 'Invalid file type. Allowed: ' . implode(', ', $allowed);
            return $baseResult;
        }
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            $baseResult['ok'] = false;
            $baseResult['error'] = 'Failed to save uploaded attachment.';
            return $baseResult;
        }
        $stored = inquiryStoreAttachmentSource($tmpName, $ext, $uploadDir, true);
        if (empty($stored['ok'])) {
            $baseResult['ok'] = false;
            $baseResult['error'] = (string) ($stored['error'] ?? 'Failed to save uploaded attachment.');
            return $baseResult;
        }
        $baseResult['has_change'] = true;
        $baseResult['value'] = $stored['filename'];
        $baseResult['new_file'] = $stored['filename'];
        $baseResult['old_file'] = $oldFile;
        return $baseResult;
    }

    // 2. Explicit removal flag (edit only)
    $removeRaw = $input['remove_attachment'] ?? '';
    $shouldRemove = ($removeRaw === true || $removeRaw === 1 || in_array(strtolower(trim((string) $removeRaw)), ['1', 'true', 'yes', 'on'], true));
    if ($shouldRemove && $existingRow !== null) {
        $baseResult['has_change'] = true;
        $baseResult['value'] = '';
        $baseResult['old_file'] = $oldFile;
        return $baseResult;
    }

    $storeBinaryAttachment = static function ($binaryData, $ext) use ($uploadDir, $oldFile, $baseResult) {
        $tmpFile = $uploadDir . '.tmp_' . uniqid('', true) . '.' . $ext;
        if (@file_put_contents($tmpFile, $binaryData) === false) {
            $baseResult['ok'] = false;
            $baseResult['error'] = 'Failed to save uploaded attachment.';
            return $baseResult;
        }
        $stored = inquiryStoreAttachmentSource($tmpFile, $ext, $uploadDir, false);
        if (is_file($tmpFile)) {
            @unlink($tmpFile);
        }
        if (empty($stored['ok'])) {
            $baseResult['ok'] = false;
            $baseResult['error'] = (string) ($stored['error'] ?? 'Failed to save uploaded attachment.');
            return $baseResult;
        }
        $baseResult['has_change'] = true;
        $baseResult['value'] = $stored['filename'];
        $baseResult['new_file'] = $stored['filename'];
        $baseResult['old_file'] = $oldFile;
        return $baseResult;
    };

    // 3. Base64 / data-URI upload via JSON API (attachment_base64 or data:... in attachment)
    $b64Raw = trim((string) ($input['attachment_base64'] ?? ''));
    if ($b64Raw === '' && isset($input['attachment']) && is_string($input['attachment']) && stripos(trim($input['attachment']), 'data:') === 0) {
        $b64Raw = trim($input['attachment']);
    }
    if ($b64Raw !== '') {
        $mimeExt = '';
        if (preg_match('/^data:([^;]+);base64,(.*)$/is', $b64Raw, $m)) {
            $mimeExt = inquiryAttachmentExtFromMime($m[1]);
            $b64Payload = $m[2];
        } else {
            $b64Payload = $b64Raw;
        }
        $ext = strtolower(trim((string) ($input['attachment_ext'] ?? '')));
        if ($ext === '' && !empty($input['attachment_name'])) {
            $ext = strtolower(pathinfo((string) $input['attachment_name'], PATHINFO_EXTENSION));
        }
        if ($ext === '') {
            $ext = $mimeExt;
        }
        if ($ext === '' || !in_array($ext, $allowed, true)) {
            $baseResult['ok'] = false;
            $baseResult['error'] = 'Invalid file type. Allowed: ' . implode(', ', $allowed);
            return $baseResult;
        }
        $b64Payload = preg_replace('/\s+/', '', (string) $b64Payload);
        $binary = base64_decode($b64Payload, true);
        if ($binary === false || $binary === '') {
            $baseResult['ok'] = false;
            $baseResult['error'] = 'Invalid base64 attachment data.';
            return $baseResult;
        }
        return $storeBinaryAttachment($binary, $ext);
    }

    // 4. URL upload via raw JSON body (attachment_url or http(s):// in attachment)
    $urlRaw = trim((string) ($input['attachment_url'] ?? ''));
    if ($urlRaw === '' && isset($input['attachment']) && is_string($input['attachment'])) {
        $candUrl = trim($input['attachment']);
        if (preg_match('/^https?:\/\//i', $candUrl)) {
            $urlRaw = $candUrl;
        }
    }
    if ($urlRaw !== '') {
        if (!filter_var($urlRaw, FILTER_VALIDATE_URL) || !preg_match('/^https?:\/\//i', $urlRaw)) {
            $baseResult['ok'] = false;
            $baseResult['error'] = 'Invalid attachment_url. Must be a valid http/https URL.';
            return $baseResult;
        }
        if ($oldFile !== '' && strcasecmp($urlRaw, inquiryAttachmentUrl($oldFile)) === 0) {
            return $baseResult;
        }

        $parsedUrl = parse_url($urlRaw);
        $urlPath = rawurldecode((string) ($parsedUrl['path'] ?? ''));
        $ext = strtolower(trim((string) ($input['attachment_ext'] ?? '')));
        if ($ext === '' && !empty($input['attachment_name'])) {
            $ext = strtolower(pathinfo((string) $input['attachment_name'], PATHINFO_EXTENSION));
        }
        if ($ext === '' && $urlPath !== '') {
            $ext = strtolower(pathinfo($urlPath, PATHINFO_EXTENSION));
        }

        $binary = false;
        $contentType = '';

        // Local workspace fast-path (avoids loopback HTTP delay for same-app URLs)
        $urlHost = strtolower((string) ($parsedUrl['host'] ?? ''));
        $curHost = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost')));
        if ($urlPath !== '' && ($urlHost === $curHost || $urlHost === 'localhost' || $urlHost === '127.0.0.1')) {
            $basePrefix = defined('APP_BASE_PATH') ? trim((string) APP_BASE_PATH, '/') : '';
            $relPath = ltrim($urlPath, '/');
            if ($basePrefix !== '' && stripos($relPath, $basePrefix . '/') === 0) {
                $relPath = substr($relPath, strlen($basePrefix) + 1);
            }
            $rootReal = realpath(__DIR__ . '/..');
            $candFile = ($rootReal && $relPath !== '')
                ? realpath($rootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath))
                : false;
            if ($candFile && $rootReal && strpos($candFile, $rootReal . DIRECTORY_SEPARATOR) === 0 && is_file($candFile) && is_readable($candFile)) {
                $binary = @file_get_contents($candFile);
            }
        }

        if ($binary === false) {
            if (function_exists('curl_init')) {
                $ch = curl_init($urlRaw);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_MAXREDIRS      => 3,
                    CURLOPT_TIMEOUT        => 12,
                    CURLOPT_CONNECTTIMEOUT => 5,
                    CURLOPT_USERAGENT      => 'OceanCRM/1.0',
                ]);
                $respBody = curl_exec($ch);
                $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $ct = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
                curl_close($ch);
                if (is_string($respBody) && $respBody !== '' && $httpCode >= 200 && $httpCode < 400) {
                    $binary = $respBody;
                    $contentType = trim(explode(';', $ct)[0]);
                }
            } else {
                $ctx = stream_context_create(['http' => ['timeout' => 12, 'follow_location' => 1]]);
                $respBody = @file_get_contents($urlRaw, false, $ctx);
                if (is_string($respBody) && $respBody !== '') {
                    $binary = $respBody;
                }
            }
        }

        if (!is_string($binary) || $binary === '') {
            $baseResult['ok'] = false;
            $baseResult['error'] = 'Unable to fetch attachment from attachment_url.';
            return $baseResult;
        }
        if ($ext === '' && $contentType !== '') {
            $ext = inquiryAttachmentExtFromMime($contentType);
        }
        if ($ext === '' && function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $detectedMime = (string) @finfo_buffer($finfo, $binary);
                @finfo_close($finfo);
                if ($detectedMime !== '') {
                    $ext = inquiryAttachmentExtFromMime($detectedMime);
                }
            }
        }
        if ($ext === '' || !in_array($ext, $allowed, true)) {
            $baseResult['ok'] = false;
            $baseResult['error'] = 'Invalid file type. Allowed: ' . implode(', ', $allowed);
            return $baseResult;
        }

        return $storeBinaryAttachment($binary, $ext);
    }

    return $baseResult;
}

/**
 * Active inquiry statuses: id => name
 */
function getInquiryStatuses()
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $conn = getDBConnection();
    ensureInquiryTables($conn);
    $cache = [];
    $res = $conn->query(
        'SELECT id, name FROM master_inquiry_statuses WHERE status = \'active\' ORDER BY sort_order ASC, name ASC'
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $cache[(int) $row['id']] = (string) $row['name'];
        }
    }
    return $cache;
}

/**
 * Full status rows (id, name, code, color) for badges
 */
function getInquiryStatusRows()
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $conn = getDBConnection();
    ensureInquiryTables($conn);
    $cache = [];
    $res = $conn->query(
        'SELECT id, name, code, color, text_color, is_default FROM master_inquiry_statuses WHERE status = \'active\' ORDER BY is_default DESC, sort_order ASC, name ASC'
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            $cache[$id] = [
                'id'         => $id,
                'name'       => (string) $row['name'],
                'code'       => (string) ($row['code'] ?? ''),
                'color'      => (string) ($row['color'] ?? ''),
                'text_color' => (string) ($row['text_color'] ?? ''),
                'is_default' => (int) ($row['is_default'] ?? 0),
            ];
        }
    }
    return $cache;
}

function getDefaultInquiryStatusId()
{
    $rows = getInquiryStatusRows();
    foreach ($rows as $row) {
        if (!empty($row['is_default'])) {
            return (int) $row['id'];
        }
    }
    $first = reset($rows);
    return $first ? (int) $first['id'] : 0;
}

/**
 * Active follow-up statuses: id => name
 */
function getFollowUpStatuses()
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $conn = getDBConnection();
    ensureInquiryTables($conn);
    $cache = [];
    $res = $conn->query(
        'SELECT id, name FROM master_follow_up_statuses WHERE status = \'active\' ORDER BY sort_order ASC, name ASC'
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $cache[(int) $row['id']] = (string) $row['name'];
        }
    }
    return $cache;
}

function getFollowUpStatusRows()
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $conn = getDBConnection();
    ensureInquiryTables($conn);
    $cache = [];
    $res = $conn->query(
        'SELECT id, name, code, color, text_color, is_default FROM master_follow_up_statuses WHERE status = \'active\' ORDER BY is_default DESC, sort_order ASC, name ASC'
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            $cache[$id] = [
                'id'         => $id,
                'name'       => (string) $row['name'],
                'code'       => (string) ($row['code'] ?? ''),
                'color'      => (string) ($row['color'] ?? ''),
                'text_color' => (string) ($row['text_color'] ?? ''),
                'is_default' => (int) ($row['is_default'] ?? 0),
            ];
        }
    }
    return $cache;
}

function getDefaultFollowUpStatusId()
{
    $rows = getFollowUpStatusRows();
    foreach ($rows as $row) {
        if (!empty($row['is_default'])) {
            return (int) $row['id'];
        }
    }
    $first = reset($rows);
    return $first ? (int) $first['id'] : 0;
}

/**
 * Active inquiry sources: id => name
 */
function getInquirySources()
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $conn = getDBConnection();
    ensureInquiryTables($conn);
    $cache = [];
    $res = $conn->query(
        'SELECT id, name FROM master_inquiry_sources WHERE status = \'active\' ORDER BY sort_order ASC, name ASC'
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $cache[(int) $row['id']] = (string) $row['name'];
        }
    }
    return $cache;
}

function getInquirySourceRows()
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $conn = getDBConnection();
    ensureInquiryTables($conn);
    $cache = [];
    $res = $conn->query(
        'SELECT id, name, code, color, text_color, is_default FROM master_inquiry_sources WHERE status = \'active\' ORDER BY is_default DESC, sort_order ASC, name ASC'
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            $cache[$id] = [
                'id'         => $id,
                'name'       => (string) $row['name'],
                'code'       => (string) ($row['code'] ?? ''),
                'color'      => (string) ($row['color'] ?? ''),
                'text_color' => (string) ($row['text_color'] ?? ''),
                'is_default' => (int) ($row['is_default'] ?? 0),
            ];
        }
    }
    return $cache;
}

function getDefaultInquirySourceId()
{
    $rows = getInquirySourceRows();
    foreach ($rows as $row) {
        if (!empty($row['is_default'])) {
            return (int) $row['id'];
        }
    }
    $first = reset($rows);
    return $first ? (int) $first['id'] : 0;
}

function inquirySourceBadge($statusIdOrName)
{
    return crmStatusBadgeHtml($statusIdOrName, getInquirySourceRows(), '—');
}

function generateInquiryNo($conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }

    if (!function_exists('getInquiryNoPrefix')) {
        require_once __DIR__ . '/settings.php';
    }
    $code = getInquiryNoPrefix();
    $year = date('Y');
    $prefix = $code . '-' . $year . '-';

    $like = $prefix . '%';
    $res = $conn->query(
        "SELECT inquiry_no FROM inquiries WHERE inquiry_no LIKE '" . $conn->real_escape_string($like) . "' ORDER BY id DESC LIMIT 1"
    );
    $row = $res ? $res->fetch_assoc() : null;

    $next = 1;
    if ($row && preg_match('/(\d+)$/', (string) $row['inquiry_no'], $m)) {
        $next = ((int) $m[1]) + 1;
    }
    return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
}

function getInquiryRow($id)
{
    $conn = getDBConnection();
    ensureInquiryTables($conn);
    $id = (int) $id;
    $res = $conn->query('SELECT * FROM inquiries WHERE id = ' . (int) $id . ' LIMIT 1');
    return $res ? $res->fetch_assoc() : null;
}

/**
 * Normalize phone for duplicate compare (digits only; keep leading +)
 */
function normalizeInquiryPhone($phone)
{
    $phone = trim((string) $phone);
    if ($phone === '') {
        return '';
    }
    $hasPlus = strpos($phone, '+') === 0;
    $digits = preg_replace('/\D+/', '', $phone);
    if ($digits === '') {
        return '';
    }
    return $hasPlus ? ('+' . $digits) : $digits;
}

/**
 * Find inquiry with same inquiry_no (exclude $excludeId on edit)
 */
function findInquiryByNo($inquiryNo, $excludeId = 0)
{
    $inquiryNo = trim((string) $inquiryNo);
    if ($inquiryNo === '') {
        return null;
    }
    $conn = getDBConnection();
    ensureInquiryTables($conn);
    $excludeId = (int) $excludeId;
    $escNo = $conn->real_escape_string($inquiryNo);
    if ($excludeId > 0) {
        $res = $conn->query(
            'SELECT id, inquiry_no, customer_name FROM inquiries WHERE inquiry_no = \''
            . $escNo . '\' AND id <> ' . $excludeId . ' LIMIT 1'
        );
    } else {
        $res = $conn->query(
            'SELECT id, inquiry_no, customer_name FROM inquiries WHERE inquiry_no = \'' . $escNo . '\' LIMIT 1'
        );
    }
    $row = $res ? $res->fetch_assoc() : null;
    return $row ?: null;
}

/**
 * Find active inquiry with same phone (exclude $excludeId on edit)
 */
function findInquiryByPhone($phone, $excludeId = 0)
{
    $conn = getDBConnection();
    ensureInquiryTables($conn);
    $normalized = normalizeInquiryPhone($phone);
    if ($normalized === '') {
        return null;
    }

    $excludeId = (int) $excludeId;
    $sql = 'SELECT id, inquiry_no, customer_name, phone
            FROM inquiries
            WHERE status = \'active\'';
    if ($excludeId > 0) {
        $sql .= ' AND id <> ' . $excludeId;
    }
    $sql .= ' ORDER BY id DESC';

    $res = $conn->query($sql);
    if (!$res) {
        return null;
    }
    while ($row = $res->fetch_assoc()) {
        if (normalizeInquiryPhone($row['phone'] ?? '') === $normalized) {
            return $row;
        }
    }
    return null;
}

function softDeleteInquiry($id)
{
    $conn = getDBConnection();
    ensureInquiryTables($conn);
    $id = (int) $id;
    $deletedBy = auditUserId();
    $ok = $conn->query(
        'UPDATE inquiries
         SET status = \'inactive\', deleted_at = NOW(), deleted_by = ' . (int) $deletedBy . '
         WHERE id = ' . (int) $id . " AND status = 'active'"
    );
    $n = $conn->affected_rows;
    return $ok && $n > 0;
}

function restoreInquiry($id)
{
    $conn = getDBConnection();
    ensureInquiryTables($conn);
    $id = (int) $id;
    $updatedBy = auditUserId();
    $ok = $conn->query(
        'UPDATE inquiries
         SET status = \'active\', deleted_at = NULL, deleted_by = 0, updated_by = ' . (int) $updatedBy . '
         WHERE id = ' . (int) $id . " AND status = 'inactive'"
    );
    $n = $conn->affected_rows;
    return $ok && $n > 0;
}

/**
 * Normalize website input to an http(s) URL (adds https:// when scheme missing).
 * Returns '' for empty input.
 */
function normalizeInquiryWebsiteUrl($website)
{
    $website = trim((string) $website);
    if ($website === '') {
        return '';
    }
    if (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $website)) {
        $website = 'https://' . $website;
    }
    return $website;
}

/**
 * True when website is empty or a valid http/https URL with a host.
 */
function isValidInquiryWebsiteUrl($website)
{
    $website = normalizeInquiryWebsiteUrl($website);
    if ($website === '') {
        return true;
    }
    if (!filter_var($website, FILTER_VALIDATE_URL)) {
        return false;
    }
    $parts = parse_url($website);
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

function saveInquiry(array $data, $id = 0, $userId = 0)
{
    $conn = getDBConnection();
    ensureInquiryTables($conn);

    $id = (int) $id;
    $userId = (int) $userId;
    $inquiryDate = normalizeDatePost($data['inquiry_date'] ?? '', false);
    if ($inquiryDate === null || $inquiryDate === '') {
        $inquiryDate = date('Y-m-d');
    }
    $customerName = trim((string) ($data['customer_name'] ?? ''));
    $contactPersonName = trim((string) ($data['contact_person_name'] ?? ''));
    if (mb_strlen($contactPersonName) > 150) {
        $contactPersonName = mb_substr($contactPersonName, 0, 150);
    }
    $companyName = trim((string) ($data['company_name'] ?? ''));
    $email = trim((string) ($data['email'] ?? ''));
    $website = normalizeInquiryWebsiteUrl($data['website'] ?? '');
    if (mb_strlen($website) > 255) {
        $website = mb_substr($website, 0, 255);
    }
    $phone = trim((string) ($data['phone'] ?? ''));
    $whatsapp = trim((string) ($data['whatsapp'] ?? ''));
    $countryId = (int) ($data['country_id'] ?? 0);
    $stateId = (int) ($data['state_id'] ?? 0);
    $cityId = (int) ($data['city_id'] ?? 0);
    $areaId = (int) ($data['area_id'] ?? 0);
    $address = trim((string) ($data['address'] ?? ''));
    $requirementDetails = trim((string) ($data['requirement_details'] ?? ''));
    $hasAttachment = array_key_exists('attachment', $data);
    $attachment = $hasAttachment ? trim((string) ($data['attachment'] ?? '')) : null;

    $statusId = (int) ($data['inquiry_status_id'] ?? 0);
    $statuses = getInquiryStatuses();
    if ($statusId <= 0 || !isset($statuses[$statusId])) {
        $statusId = getDefaultInquiryStatusId();
    }

    $fuStatusId = (int) ($data['follow_up_status_id'] ?? 0);
    $fuStatuses = getFollowUpStatuses();
    if ($fuStatusId < 0 || ($fuStatusId > 0 && !isset($fuStatuses[$fuStatusId]))) {
        $fuStatusId = getDefaultFollowUpStatusId();
    }

    $sourceId = (int) ($data['inquiry_source_id'] ?? 0);
    $sources = getInquirySources();
    if ($sourceId <= 0 || !isset($sources[$sourceId])) {
        $sourceId = getDefaultInquirySourceId();
    }

    $nextFuDate = normalizeDatePost($data['follow_up_date'] ?? '');
    $assignTo = (int) ($data['assign_to'] ?? 0);
    if ($assignTo < 0) {
        $assignTo = 0;
    }
    // created_by: login user id (web panel admin can override on form)
    // updated_by: always the user performing this save
    $actingUserId = $userId > 0 ? $userId : auditUserId();
    $canEditCreatedBy = function_exists('isAdmin') ? isAdmin() : false;
    $existingRow = $id > 0 ? getInquiryRow($id) : null;
    if ($id > 0) {
        // UPDATE: keep existing created_by unless admin explicitly sends a new one
        $createdBy = (int) ($existingRow['created_by'] ?? 0);
        if ($canEditCreatedBy && array_key_exists('created_by', $data)) {
            $cbIn = (int) ($data['created_by'] ?? 0);
            if ($cbIn > 0) {
                $createdBy = $cbIn;
            }
        }
    } elseif ($canEditCreatedBy) {
        $createdBy = (int) ($data['created_by'] ?? 0);
        if ($createdBy <= 0) {
            $createdBy = $actingUserId;
        }
    } else {
        $createdBy = $actingUserId;
    }
    if ($createdBy <= 0) {
        $createdBy = $actingUserId;
    }

    if ($customerName === '') {
        return ['ok' => false, 'error' => 'Customer Name is required.', 'id' => 0];
    }

    if (!function_exists('validateCrmNameTextFields')) {
        require_once __DIR__ . '/name_validation_helper.php';
    }
    $nameCheck = validateCrmNameTextFields([
        'customer_name'       => $customerName,
        'contact_person_name' => $contactPersonName,
        'company_name'        => $companyName,
    ], ['customer_name', 'contact_person_name', 'company_name']);
    if (empty($nameCheck['ok'])) {
        return ['ok' => false, 'error' => (string) ($nameCheck['error'] ?? 'Invalid name.'), 'id' => $id];
    }

    // Web inquiry form only (API / 3rd-party imports skip this)
    $strictWebRequired = !empty($data['_require_form_fields']);
    if ($strictWebRequired) {
        if ($contactPersonName === '') {
            return ['ok' => false, 'error' => 'Contact Person Name is required.', 'id' => $id];
        }
        if ($companyName === '') {
            return ['ok' => false, 'error' => 'Company is required.', 'id' => $id];
        }
        if ($phone === '') {
            return ['ok' => false, 'error' => 'Phone is required.', 'id' => $id];
        }
        if ($whatsapp === '') {
            return ['ok' => false, 'error' => 'WhatsApp is required.', 'id' => $id];
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Please enter a valid Email.', 'id' => $id];
        }
        if ($website !== '' && !isValidInquiryWebsiteUrl($website)) {
            return ['ok' => false, 'error' => 'Please enter a valid Website URL (e.g. https://example.com).', 'id' => $id];
        }
        if ($sourceId <= 0) {
            return ['ok' => false, 'error' => 'Source of Inquiry is required.', 'id' => $id];
        }
        if ($statusId <= 0) {
            return ['ok' => false, 'error' => 'Inquiry Status is required.', 'id' => $id];
        }
        if ($fuStatusId <= 0) {
            return ['ok' => false, 'error' => 'Follow Up Status is required.', 'id' => $id];
        }
        if ($nextFuDate === null || $nextFuDate === '') {
            return ['ok' => false, 'error' => 'Follow Up Date is required.', 'id' => $id];
        }
        if ($createdBy <= 0) {
            return ['ok' => false, 'error' => 'Created By is required.', 'id' => $id];
        }
        if ($assignTo <= 0) {
            return ['ok' => false, 'error' => 'Assign To is required.', 'id' => $id];
        }
    } elseif ($website !== '' && !isValidInquiryWebsiteUrl($website)) {
        return ['ok' => false, 'error' => 'Please enter a valid Website URL (e.g. https://example.com).', 'id' => $id];
    }

    if (!function_exists('getInquiryPhoneMaxLength')) {
        require_once __DIR__ . '/settings.php';
    }
    $phoneMaxLen = getInquiryPhoneMaxLength();
    if ($phone !== '') {
        if (!isValidInquiryPhoneChars($phone)) {
            return [
                'ok'    => false,
                'error' => 'Phone may only contain digits and special characters (+ - ( ) . / space).',
                'id'    => $id,
            ];
        }
        if (mb_strlen($phone) > $phoneMaxLen) {
            return [
                'ok'    => false,
                'error' => 'Phone cannot exceed ' . $phoneMaxLen . ' characters.',
                'id'    => $id,
            ];
        }
        $dup = findInquiryByPhone($phone, $id);
        if ($dup) {
            $dupNo = (string) ($dup['inquiry_no'] ?? ('#' . (int) $dup['id']));
            $dupName = (string) ($dup['customer_name'] ?? '');
            $msg = 'Phone number already exists in inquiry ' . $dupNo;
            if ($dupName !== '') {
                $msg .= ' (' . $dupName . ')';
            }
            $msg .= '. Duplicate phone is not allowed.';
            return ['ok' => false, 'error' => $msg, 'id' => $id];
        }
    }
    if ($whatsapp !== '') {
        if (!isValidInquiryPhoneChars($whatsapp)) {
            return [
                'ok'    => false,
                'error' => 'WhatsApp may only contain digits and special characters (+ - ( ) . / space).',
                'id'    => $id,
            ];
        }
        if (mb_strlen($whatsapp) > $phoneMaxLen) {
            return [
                'ok'    => false,
                'error' => 'WhatsApp cannot exceed ' . $phoneMaxLen . ' characters.',
                'id'    => $id,
            ];
        }
    }

    if (!function_exists('isInquiryNoAuto')) {
        require_once __DIR__ . '/settings.php';
    }
    $inquiryNoAuto = isInquiryNoAuto();
    $inquiryNoManual = trim((string) ($data['inquiry_no'] ?? ''));

    if ($id > 0) {
        $existing = $existingRow ?: getInquiryRow($id);
        $inquiryNo = $existing ? (string) ($existing['inquiry_no'] ?? '') : '';
        if (!$inquiryNoAuto) {
            if ($inquiryNoManual === '') {
                return ['ok' => false, 'error' => 'Inquiry No is required.', 'id' => $id];
            }
            $dupNo = findInquiryByNo($inquiryNoManual, $id);
            if ($dupNo) {
                return ['ok' => false, 'error' => 'Inquiry No already exists.', 'id' => $id];
            }
            $inquiryNo = $inquiryNoManual;
        }

        $updatedBy = $actingUserId;
        $attachSql = $hasAttachment ? ', attachment=?' : '';
        if ($canEditCreatedBy) {
            $sql = 'UPDATE inquiries SET inquiry_no=?, inquiry_date=?, customer_name=?, contact_person_name=?, company_name=?, email=?, website=?, phone=?, whatsapp=?,
                 country_id=?, state_id=?, city_id=?, area_id=?, address=?, requirement_details=?,
                 inquiry_status_id=?, follow_up_status_id=?, inquiry_source_id=?, follow_up_date=NULLIF(?, \'\' ),
                 created_by=?, assign_to=?, updated_by=?' . $attachSql . '
                 WHERE id=? AND status=\'active\'';
            $params = [
                $inquiryNo, $inquiryDate, $customerName, $contactPersonName, $companyName, $email, $website, $phone, $whatsapp,
                $countryId, $stateId, $cityId, $areaId, $address, $requirementDetails,
                $statusId, $fuStatusId, $sourceId, $nextFuDate,
                $createdBy, $assignTo, $updatedBy,
            ];
            $types = 'sssssssssiiiissiiisiiii';
            if ($hasAttachment) {
                $attVal = $attachment !== '' ? $attachment : null;
                $params[] = $attVal;
                $types .= 's';
            }
            $params[] = $id;
            $types .= 'i';
        } else {
            $sql = 'UPDATE inquiries SET inquiry_no=?, inquiry_date=?, customer_name=?, contact_person_name=?, company_name=?, email=?, website=?, phone=?, whatsapp=?,
                 country_id=?, state_id=?, city_id=?, area_id=?, address=?, requirement_details=?,
                 inquiry_status_id=?, follow_up_status_id=?, inquiry_source_id=?, follow_up_date=NULLIF(?, \'\' ),
                 assign_to=?, updated_by=?' . $attachSql . '
                 WHERE id=? AND status=\'active\'';
            $params = [
                $inquiryNo, $inquiryDate, $customerName, $contactPersonName, $companyName, $email, $website, $phone, $whatsapp,
                $countryId, $stateId, $cityId, $areaId, $address, $requirementDetails,
                $statusId, $fuStatusId, $sourceId, $nextFuDate,
                $assignTo, $updatedBy,
            ];
            $types = 'sssssssssiiiissiiisiii';
            if ($hasAttachment) {
                $attVal = $attachment !== '' ? $attachment : null;
                $params[] = $attVal;
                $types .= 's';
            }
            $params[] = $id;
            $types .= 'i';
        }
        $sql = inquirySqlInterpolate($conn, $sql, $types, $params);
        $ok = $conn->query($sql);
        $err = $conn->error;
    if ($ok) {
        saveInquiryProducts($id, $data);
        $oldCreatedBy = (int) ($existing['created_by'] ?? 0);
        $oldAssignTo = (int) ($existing['assign_to'] ?? 0);
        $newCreatedBy = $canEditCreatedBy ? $createdBy : $oldCreatedBy;
        $oldStatusId = (int) ($existing['inquiry_status_id'] ?? 0);
        if ($oldStatusId !== (int) $statusId) {
            logInquiryStatusHistory($id, $oldStatusId, (int) $statusId, $updatedBy, $conn);
        }
        if ($oldAssignTo !== $assignTo || $oldCreatedBy !== $newCreatedBy) {
            logInquiryAssignHistory([
                'batch_id' => '',
                'action_type' => 'assign',
                'inquiry_id' => $id,
                'inquiry_no' => $inquiryNo,
                'from_created_by' => $oldCreatedBy,
                'to_created_by' => $newCreatedBy,
                'from_assign_to' => $oldAssignTo,
                'to_assign_to' => $assignTo,
                'match_by' => '',
                'remarks' => 'Updated from inquiry form',
                'transferred_by' => $updatedBy,
            ], $conn);
        }
        // Assign To changed → notify the newly assigned person
        if ($assignTo > 0 && $assignTo !== $oldAssignTo) {
            if (!function_exists('notifyInquiryAssigned')) {
                require_once __DIR__ . '/notification_helper.php';
            }
            notifyInquiryAssigned($id, $inquiryNo, $customerName, $assignTo, $updatedBy);
        }
    }
    return ['ok' => $ok, 'error' => $err, 'id' => $id];
    }

    if ($inquiryNoAuto) {
        $inquiryNo = generateInquiryNo($conn);
    } else {
        if ($inquiryNoManual === '') {
            return ['ok' => false, 'error' => 'Inquiry No is required.', 'id' => 0];
        }
        if (findInquiryByNo($inquiryNoManual, 0)) {
            return ['ok' => false, 'error' => 'Inquiry No already exists.', 'id' => 0];
        }
        $inquiryNo = $inquiryNoManual;
    }

    $updatedBy = $actingUserId;
    if ($createdBy <= 0) {
        $createdBy = $actingUserId;
    }
    // Web panel default web; Android/API passes platform=android
    $platform = normalizeApiPlatform($data['platform'] ?? 'web');
    $attVal = $hasAttachment && $attachment !== '' ? $attachment : null;
    $sql = 'INSERT INTO inquiries
         (inquiry_no, inquiry_date, customer_name, contact_person_name, company_name, email, website, phone, whatsapp,
          country_id, state_id, city_id, area_id, address, requirement_details, attachment,
          inquiry_status_id, follow_up_status_id, inquiry_source_id, follow_up_date,
          created_by, updated_by, assign_to, status, platform)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NULLIF(?, \'\' ),?,?,?,\'active\',?)';
    $params = [
        $inquiryNo,
        $inquiryDate,
        $customerName,
        $contactPersonName,
        $companyName,
        $email,
        $website,
        $phone,
        $whatsapp,
        $countryId,
        $stateId,
        $cityId,
        $areaId,
        $address,
        $requirementDetails,
        $attVal,
        $statusId,
        $fuStatusId,
        $sourceId,
        $nextFuDate,
        $createdBy,
        $updatedBy,
        $assignTo,
        $platform,
    ];
    $types = 'sssssssssiiiisssiiisiiis';
    $sql = inquirySqlInterpolate($conn, $sql, $types, $params);
    $ok = $conn->query($sql);
    $err = $conn->error;
    $newId = (int) $conn->insert_id;
    if ($ok && $newId > 0) {
        saveInquiryProducts($newId, $data);
        if ((int) $statusId > 0) {
            logInquiryStatusHistory($newId, 0, (int) $statusId, $updatedBy, $conn);
        }
        if ($assignTo > 0 || $createdBy > 0) {
            logInquiryAssignHistory([
                'batch_id' => '',
                'action_type' => 'create',
                'inquiry_id' => $newId,
                'inquiry_no' => $inquiryNo,
                'from_created_by' => 0,
                'to_created_by' => $createdBy,
                'from_assign_to' => 0,
                'to_assign_to' => $assignTo,
                'match_by' => '',
                'remarks' => 'Inquiry created',
                'transferred_by' => $updatedBy,
            ], $conn);
        }
        if (!function_exists('notifyNewInquiryCreated')) {
            require_once __DIR__ . '/notification_helper.php';
        }
        notifyNewInquiryCreated($newId, $inquiryNo, $customerName, $createdBy, $assignTo);
        // Extra clear ping to Assign To (if different from creator)
        if ($assignTo > 0 && $assignTo !== $createdBy) {
            notifyInquiryAssigned($newId, $inquiryNo, $customerName, $assignTo, $updatedBy);
        }
        // Auto-create follow-up if follow_up_date was provided on inquiry creation
        if ($nextFuDate !== '') {
            if (!function_exists('addFollowUp')) {
                require_once __DIR__ . '/followup_helper.php';
            }
            if (function_exists('addFollowUp')) {
                $fuDetails = trim((string) ($data['follow_up_details'] ?? ''));
                if ($fuDetails === '') {
                    $fuDetails = 'Initial follow-up from inquiry';
                }
                addFollowUp([
                    'followup_type'       => 'inquiry',
                    'inquiry_id'          => $newId,
                    'follow_up_date'      => $nextFuDate,
                    'follow_up_status_id' => (int) ($data['follow_up_status_id'] ?? 0),
                    'inquiry_status_id'   => (int) ($data['inquiry_status_id'] ?? 0),
                    'follow_up_details'   => $fuDetails,
                    'created_by'          => $createdBy > 0 ? $createdBy : $updatedBy,
                ]);
            }
        }
    }
    return ['ok' => $ok, 'error' => $err, 'id' => $newId, 'inquiry_no' => $inquiryNo];
}

/**
 * Latest active follow-up note for an inquiry.
 */
function inquiryLatestFollowUpDetails($inquiryId)
{
    $inquiryId = (int) $inquiryId;
    if ($inquiryId <= 0) {
        return '';
    }
    $conn = getDBConnection();
    if (!dbTableExists($conn, 'inquiry_follow_ups')) {
        return '';
    }
    $res = $conn->query(
        'SELECT follow_up_details, notes FROM inquiry_follow_ups
         WHERE inquiry_id = ' . $inquiryId . " AND status = 'active'
         ORDER BY id DESC LIMIT 1"
    );
    $row = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    if (!$row) {
        return '';
    }
    $details = trim((string) ($row['follow_up_details'] ?? ''));
    if ($details === '') {
        $details = trim((string) ($row['notes'] ?? ''));
    }
    return $details;
}

/**
 * Write follow-up details onto the latest active follow-up of an inquiry.
 */
function saveInquiryLatestFollowUpDetails($inquiryId, $details, $userId = 0)
{
    $inquiryId = (int) $inquiryId;
    if ($inquiryId <= 0) {
        return false;
    }
    $conn = getDBConnection();
    if (!dbTableExists($conn, 'inquiry_follow_ups')) {
        return false;
    }
    $details = trim((string) $details);
    $userId = (int) $userId;
    if ($userId <= 0) {
        $userId = (int) auditUserId();
    }
    $res = $conn->query(
        'SELECT id FROM inquiry_follow_ups
         WHERE inquiry_id = ' . $inquiryId . " AND status = 'active'
         ORDER BY id DESC LIMIT 1"
    );
    $row = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    if (!$row) {
        return false;
    }
    $esc = $conn->real_escape_string($details);
    return (bool) $conn->query(
        "UPDATE inquiry_follow_ups
         SET follow_up_details = '{$esc}', notes = '{$esc}', updated_by = " . $userId . '
         WHERE id = ' . (int) $row['id']
    );
}

/**
 * Staff users for Created By / Assign To dropdowns: id => "Full Name (USERNAME)"
 */
function getInquiryUserOptions()
{
    $conn = getDBConnection();
    ensureInquiryTables($conn);
    $out = [];
    $res = $conn->query(
        "SELECT id, full_name, username FROM users
         WHERE status = 'active'
         ORDER BY full_name ASC, username ASC"
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $name = trim((string) ($row['full_name'] ?? ''));
            $user = trim((string) ($row['username'] ?? ''));
            $label = $name !== '' ? $name : $user;
            if ($user !== '' && strcasecmp($name, $user) !== 0) {
                $label .= ' (' . $user . ')';
            }
            $out[(int) $row['id']] = $label;
        }
    }
    return $out;
}

function getInquiryUserName($userId)
{
    $userId = (int) $userId;
    if ($userId <= 0) {
        return '';
    }
    $opts = getInquiryUserOptions();
    if (isset($opts[$userId])) {
        return $opts[$userId];
    }
    $conn = getDBConnection();
    $res = $conn->query('SELECT full_name, username FROM users WHERE id = ' . (int) $userId . ' LIMIT 1');
    $row = $res ? $res->fetch_assoc() : null;
    if (!$row) {
        return '';
    }
    $name = trim((string) ($row['full_name'] ?? ''));
    $user = trim((string) ($row['username'] ?? ''));
    if ($name !== '') {
        return $user !== '' ? $name . ' (' . $user . ')' : $name;
    }
    return $user;
}

/**
 * Active products for inquiry form dropdown: id => "Name (Code)"
 */
function getInquiryProductOptions()
{
    $conn = getDBConnection();
    ensureInquiryTables($conn);
    $out = [];
    $res = $conn->query(
        'SELECT id, name, code, unit FROM master_products WHERE status = \'active\' ORDER BY name ASC'
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $label = (string) $row['name'];
            $code = trim((string) ($row['code'] ?? ''));
            if ($code !== '') {
                $label .= ' (' . $code . ')';
            }
            $out[(int) $row['id']] = $label;
        }
    }
    return $out;
}

/**
 * Product lines for one inquiry
 * @return array<int, array{product_id:int,qty:float}>
 */
function getInquiryProducts($inquiryId)
{
    $conn = getDBConnection();
    ensureInquiryTables($conn);
    $inquiryId = (int) $inquiryId;
    $rows = [];
    if ($inquiryId <= 0) {
        return $rows;
    }
    $res = $conn->query(
        'SELECT product_id, qty, requirements FROM inquiry_products WHERE inquiry_id = '
        . (int) $inquiryId . ' ORDER BY sort_order ASC, id ASC'
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = [
                'product_id'    => (int) ($row['product_id'] ?? 0),
                'qty'           => (float) ($row['qty'] ?? 1),
                'requirements'  => (string) ($row['requirements'] ?? ''),
            ];
        }
    }
    return $rows;
}

/**
 * Replace inquiry product lines from POST-like data (product_id[] + qty[])
 */
function saveInquiryProducts($inquiryId, array $data)
{
    $conn = getDBConnection();
    ensureInquiryTables($conn);
    $inquiryId = (int) $inquiryId;
    if ($inquiryId <= 0) {
        return;
    }

    $conn->query('DELETE FROM inquiry_products WHERE inquiry_id = ' . (int) $inquiryId);

    $productIds = $data['product_id'] ?? [];
    $qtys = $data['qty'] ?? [];
    $reqs = $data['line_requirements'] ?? [];
    if (!is_array($productIds)) {
        $productIds = [];
    }
    if (!is_array($qtys)) {
        $qtys = [];
    }
    if (!is_array($reqs)) {
        $reqs = [];
    }

    $sort = 1;
    $count = max(count($productIds), count($qtys));
    for ($i = 0; $i < $count; $i++) {
        $pid = (int) ($productIds[$i] ?? 0);
        $qty = (float) ($qtys[$i] ?? 0);
        $reqText = trim((string) ($reqs[$i] ?? ''));
        if ($pid <= 0) {
            continue;
        }
        if ($qty <= 0) {
            $qty = 1;
        }
        $conn->query(
            'INSERT INTO inquiry_products (inquiry_id, product_id, qty, requirements, sort_order) VALUES ('
            . (int) $inquiryId . ', ' . (int) $pid . ', ' . (float) $qty . ', \''
            . $conn->real_escape_string($reqText) . '\', ' . (int) $sort . ')'
        );
        $sort++;
    }
}

/**
 * Normalize a color hex for CSS (returns '' if invalid/empty).
 */
function crmNormalizeHexColor($color)
{
    $hex = preg_replace('/[^#0-9a-fA-F]/', '', (string) $color);
    if ($hex === '') {
        return '';
    }
    if ($hex[0] !== '#') {
        $hex = '#' . $hex;
    }
    return $hex;
}

if (!function_exists('crmLightenHexColor')) {
    /**
     * Lighten hex toward white by $ratio (0..1). Returns '' if invalid.
     */
    function crmLightenHexColor($hex, $ratio = 0.82)
    {
        $hex = crmNormalizeHexColor($hex);
        if ($hex === '') {
            return '';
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

function crmStatusBadgeHtml($statusIdOrName, array $rows, $emptyLabel = '—')
{
    $name = '';
    $color = '';
    $textColor = '';

    if ($statusIdOrName === null || $statusIdOrName === '' || (int) $statusIdOrName === 0) {
        return '<span class="crm-cell-empty">' . htmlspecialchars($emptyLabel) . '</span>';
    }

    if (is_numeric($statusIdOrName) && isset($rows[(int) $statusIdOrName])) {
        $name = $rows[(int) $statusIdOrName]['name'];
        $color = $rows[(int) $statusIdOrName]['color'] ?? '';
        $textColor = $rows[(int) $statusIdOrName]['text_color'] ?? '';
    } else {
        $name = (string) $statusIdOrName;
        foreach ($rows as $row) {
            if (strcasecmp($row['name'], $name) === 0) {
                $color = $row['color'] ?? '';
                $textColor = $row['text_color'] ?? '';
                $name = $row['name'];
                break;
            }
        }
    }

    if ($name === '') {
        return '<span class="crm-cell-empty">' . htmlspecialchars($emptyLabel) . '</span>';
    }

    $style = '';
    $bgHex = crmNormalizeHexColor($color);
    $textHex = crmNormalizeHexColor($textColor);
    if ($textHex === '') {
        $textHex = $bgHex;
    }
    // color = badge background (solid light tint); text_color = label text
    if ($bgHex !== '' || $textHex !== '') {
        $parts = [];
        if ($bgHex !== '') {
            $parts[] = 'background:' . htmlspecialchars($bgHex);
        } elseif ($textHex !== '') {
            $parts[] = 'background:' . htmlspecialchars($textHex) . '22';
        }
        if ($textHex !== '') {
            $parts[] = 'color:' . htmlspecialchars($textHex);
        }
        if ($parts !== []) {
            $style = ' style="' . implode(';', $parts) . ';"';
        }
    }

    $fallbackClass = 'is-new';
    $lower = strtolower($name);
    if (strpos($lower, 'contact') !== false || strpos($lower, 'schedule') !== false) {
        $fallbackClass = 'is-contacted';
    } elseif (strpos($lower, 'progress') !== false || strpos($lower, 'pending') !== false) {
        $fallbackClass = 'is-progress';
    } elseif (strpos($lower, 'convert') !== false || strpos($lower, 'complete') !== false) {
        $fallbackClass = 'is-converted';
    } elseif (strpos($lower, 'close') !== false || strpos($lower, 'cancel') !== false) {
        $fallbackClass = 'is-closed';
    } elseif (strpos($lower, 'lost') !== false || strpos($lower, 'no response') !== false) {
        $fallbackClass = 'is-lost';
    }

    return '<span class="inq-status-badge ' . $fallbackClass . '"' . $style . '>'
        . htmlspecialchars($name)
        . '</span>';
}

function inquiryStatusBadge($statusIdOrName)
{
    return crmStatusBadgeHtml($statusIdOrName, getInquiryStatusRows(), 'New');
}

function followUpStatusBadge($statusIdOrName)
{
    return crmStatusBadgeHtml($statusIdOrName, getFollowUpStatusRows(), '—');
}

/**
 * Compact status <select> for inquiry list grid (AJAX update).
 *
 * @param array<int,array{id:int,name:string,color?:string}> $rows
 */
function inquiryGridStatusSelectHtml($inquiryId, $field, $selectedId, array $rows, $allowEmpty = false)
{
    $inquiryId = (int) $inquiryId;
    $selectedId = (int) $selectedId;
    $field = $field === 'follow_up_status_id' ? 'follow_up_status_id' : 'inquiry_status_id';
    $cls = 'inq-grid-status-select js-inq-grid-status'
        . ($field === 'follow_up_status_id' ? ' is-follow-up' : ' is-inquiry');

    $html = '<select class="' . $cls . '"'
        . ' data-id="' . $inquiryId . '"'
        . ' data-field="' . htmlspecialchars($field) . '"'
        . ' data-prev="' . $selectedId . '"'
        . ' onclick="event.stopPropagation();"'
        . ' title="Change status">';

    if ($allowEmpty) {
        $html .= '<option value="0"' . ($selectedId === 0 ? ' selected' : '') . '>— None —</option>';
    }

    foreach ($rows as $row) {
        $oid = (int) ($row['id'] ?? 0);
        if ($oid <= 0) {
            continue;
        }
        $name = (string) ($row['name'] ?? '');
        $color = trim((string) ($row['color'] ?? ''));
        $textColor = trim((string) ($row['text_color'] ?? ''));
        $html .= '<option value="' . $oid . '"'
            . ($oid === $selectedId ? ' selected' : '')
            . ($color !== '' ? ' data-color="' . htmlspecialchars($color) . '"' : '')
            . ($textColor !== '' ? ' data-text-color="' . htmlspecialchars($textColor) . '"' : '')
            . '>' . htmlspecialchars($name) . '</option>';
    }
    $html .= '</select>';
    return $html;
}

/**
 * Quick update inquiry_status_id / follow_up_status_id from list grid.
 *
 * @return array{ok:bool,error?:string,badge?:string,status_id?:int}
 */
function updateInquiryStatusField($id, $field, $statusId)
{
    $id = (int) $id;
    $statusId = (int) $statusId;
    $field = $field === 'follow_up_status_id' ? 'follow_up_status_id' : 'inquiry_status_id';

    if ($id <= 0) {
        return ['ok' => false, 'error' => 'Invalid inquiry.'];
    }

    $row = getInquiryRow($id);
    if (!$row || !dbIsStatusActive($row['status'] ?? 0)) {
        return ['ok' => false, 'error' => 'Inquiry not found or deleted.'];
    }
    if (!canAccessInquiryRecord($row)) {
        return ['ok' => false, 'error' => 'Access denied.'];
    }

    if ($field === 'inquiry_status_id') {
        if ($statusId <= 0 || !isset(getInquiryStatusRows()[$statusId])) {
            return ['ok' => false, 'error' => 'Invalid inquiry status.'];
        }
    } else {
        if ($statusId > 0 && !isset(getFollowUpStatusRows()[$statusId])) {
            return ['ok' => false, 'error' => 'Invalid follow up status.'];
        }
    }

    $conn = getDBConnection();
    ensureInquiryTables($conn);
    $sql = 'UPDATE inquiries SET `' . $field . '` = ' . (int) $statusId
        . ', updated_by = ' . (int) auditUserId()
        . ' WHERE id = ' . (int) $id . " AND status = 'active'";
    $ok = $conn->query($sql);
    if (!$ok) {
        return ['ok' => false, 'error' => 'Could not update status.'];
    }

    if ($field === 'inquiry_status_id') {
        $oldStatusId = (int) ($row['inquiry_status_id'] ?? 0);
        if ($oldStatusId !== $statusId) {
            logInquiryStatusHistory($id, $oldStatusId, $statusId, (int) auditUserId(), $conn);
        }
    }

    $badge = $field === 'follow_up_status_id'
        ? followUpStatusBadge($statusId)
        : inquiryStatusBadge($statusId);

    return [
        'ok'        => true,
        'status_id' => $statusId,
        'badge'     => $badge,
        'field'     => $field,
    ];
}

/**
 * Record one inquiry status change. Skips when from and to are the same.
 */
function logInquiryStatusHistory($inquiryId, $fromStatusId, $toStatusId, $changedBy = 0, $conn = null)
{
    $inquiryId = (int) $inquiryId;
    $fromStatusId = (int) $fromStatusId;
    $toStatusId = (int) $toStatusId;
    if ($inquiryId <= 0 || $fromStatusId === $toStatusId) {
        return false;
    }
    if ($conn === null) {
        $conn = getDBConnection();
    }
    if (!dbTableExists($conn, 'inquiry_status_history')) {
        ensureInquiryTables($conn);
    }
    if ($changedBy <= 0) {
        $changedBy = (int) auditUserId();
    }
    $inquiryNo = '';
    $res = $conn->query('SELECT inquiry_no FROM inquiries WHERE id = ' . $inquiryId . ' LIMIT 1');
    if ($res && ($inq = $res->fetch_assoc())) {
        $inquiryNo = trim((string) ($inq['inquiry_no'] ?? ''));
    }
    $sql = 'INSERT INTO inquiry_status_history
        (inquiry_id, inquiry_no, from_status_id, to_status_id, changed_by, status, created_by, updated_by)
        VALUES ('
        . $inquiryId . ','
        . inquirySqlQuote($conn, $inquiryNo) . ','
        . $fromStatusId . ','
        . $toStatusId . ','
        . (int) $changedBy . ", 'active',"
        . (int) $changedBy . ','
        . (int) $changedBy . ')';
    return (bool) $conn->query($sql);
}

/**
 * Newest inquiry status changes first.
 *
 * @return array<int,array<string,mixed>>
 */
function getInquiryStatusHistory($inquiryId, $limit = 100)
{
    $conn = getDBConnection();
    $inquiryId = (int) $inquiryId;
    if ($inquiryId <= 0 || !dbTableExists($conn, 'inquiry_status_history')) {
        return [];
    }
    $limit = (int) $limit;
    if ($limit <= 0) {
        $limit = 100;
    }
    $out = [];
    $res = $conn->query(
        'SELECT h.*,
                fs.name AS from_status_name,
                ts.name AS to_status_name,
                u.full_name AS changed_by_name,
                u.username AS changed_by_username
         FROM inquiry_status_history h
         LEFT JOIN master_inquiry_statuses fs ON fs.id = h.from_status_id
         LEFT JOIN master_inquiry_statuses ts ON ts.id = h.to_status_id
         LEFT JOIN users u ON u.id = h.changed_by
         WHERE h.inquiry_id = ' . $inquiryId . " AND h.status = 'active'
         ORDER BY h.id DESC
         LIMIT " . $limit
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $out[] = $row;
        }
    }
    return $out;
}

/**
 * Log inquiry assign / ownership change (admin history).
 */
function logInquiryAssignHistory(array $row, $conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    ensureInquiryTables($conn);

    $batchId = trim((string) ($row['batch_id'] ?? ''));
    $actionType = trim((string) ($row['action_type'] ?? 'assign'));
    if ($actionType === '') {
        $actionType = 'assign';
    }
    $inquiryId = (int) ($row['inquiry_id'] ?? 0);
    $inquiryNo = trim((string) ($row['inquiry_no'] ?? ''));
    $fromCreatedBy = (int) ($row['from_created_by'] ?? 0);
    $toCreatedBy = (int) ($row['to_created_by'] ?? 0);
    $fromAssignTo = (int) ($row['from_assign_to'] ?? 0);
    $toAssignTo = (int) ($row['to_assign_to'] ?? 0);
    $matchBy = trim((string) ($row['match_by'] ?? ''));
    $remarks = trim((string) ($row['remarks'] ?? ''));
    $transferredBy = (int) ($row['transferred_by'] ?? 0);
    if ($transferredBy <= 0) {
        $transferredBy = auditUserId();
    }

    $sql = 'INSERT INTO inquiry_assign_history
         (batch_id, action_type, inquiry_id, inquiry_no,
          from_created_by, to_created_by, from_assign_to, to_assign_to,
          match_by, remarks, transferred_by, created_by, updated_by, status)
         VALUES (' . inquirySqlQuote($conn, $batchId) . ','
        . inquirySqlQuote($conn, $actionType) . ','
        . (int) $inquiryId . ','
        . inquirySqlQuote($conn, $inquiryNo) . ','
        . (int) $fromCreatedBy . ','
        . (int) $toCreatedBy . ','
        . (int) $fromAssignTo . ','
        . (int) $toAssignTo . ','
        . inquirySqlQuote($conn, $matchBy) . ','
        . inquirySqlQuote($conn, $remarks) . ','
        . (int) $transferredBy . ','
        . (int) $transferredBy . ','
        . (int) $transferredBy . ", 'active')";
    $ok = $conn->query($sql);
    return (bool) $ok;
}

/**
 * Admin assign history list (newest first).
 */
function getInquiryAssignHistory(array $filters = [], $limit = 200)
{
    $conn = getDBConnection();
    ensureInquiryTables($conn);

    $limit = (int) $limit;
    if ($limit <= 0) {
        $limit = 200;
    }
    if ($limit > 1000) {
        $limit = 1000;
    }

    $where = ["h.status = 'active'"];
    $types = '';
    $params = [];

    $inquiryId = (int) ($filters['inquiry_id'] ?? 0);
    if ($inquiryId > 0) {
        $where[] = 'h.inquiry_id = ?';
        $types .= 'i';
        $params[] = $inquiryId;
    }
    $fromUser = (int) ($filters['from_user_id'] ?? 0);
    if ($fromUser > 0) {
        $where[] = '(h.from_created_by = ? OR h.from_assign_to = ?)';
        $types .= 'ii';
        $params[] = $fromUser;
        $params[] = $fromUser;
    }
    $toUser = (int) ($filters['to_user_id'] ?? 0);
    if ($toUser > 0) {
        $where[] = '(h.to_created_by = ? OR h.to_assign_to = ?)';
        $types .= 'ii';
        $params[] = $toUser;
        $params[] = $toUser;
    }
    $actionType = trim((string) ($filters['action_type'] ?? ''));
    if ($actionType !== '') {
        $where[] = 'h.action_type = ?';
        $types .= 's';
        $params[] = $actionType;
    }
    $q = trim((string) ($filters['q'] ?? ''));
    if ($q !== '') {
        $where[] = '(h.inquiry_no LIKE ? OR h.batch_id LIKE ? OR h.remarks LIKE ?)';
        $types .= 'sss';
        $like = '%' . $q . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $sql = 'SELECT h.* FROM inquiry_assign_history h
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY h.id DESC
            LIMIT ' . $limit;

    if ($types !== '') {
        $sql = inquirySqlInterpolate($conn, $sql, $types, $params);
    }

    $res = $conn->query($sql);
    $rows = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    return $rows;
}

/**
 * Count inquiries matching transfer source scope.
 * $matchBy: created_by | assign_to | both
 */
function countInquiriesForTransfer($fromUserId, $matchBy = 'both', $activeOnly = true)
{
    $conn = getDBConnection();
    ensureInquiryTables($conn);
    $fromUserId = (int) $fromUserId;
    if ($fromUserId <= 0) {
        return 0;
    }
    $matchBy = strtolower(trim((string) $matchBy));
    if (!in_array($matchBy, ['created_by', 'assign_to', 'both'], true)) {
        $matchBy = 'both';
    }

    $where = [];
    $types = '';
    $params = [];
    if ($activeOnly) {
        $where[] = "status = 'active'";
    }
    if ($matchBy === 'created_by') {
        $where[] = 'created_by = ?';
        $types .= 'i';
        $params[] = $fromUserId;
    } elseif ($matchBy === 'assign_to') {
        $where[] = 'assign_to = ?';
        $types .= 'i';
        $params[] = $fromUserId;
    } else {
        $where[] = '(created_by = ? OR assign_to = ?)';
        $types .= 'ii';
        $params[] = $fromUserId;
        $params[] = $fromUserId;
    }

    $sql = 'SELECT COUNT(*) AS cnt FROM inquiries WHERE ' . implode(' AND ', $where);
    if ($types !== '') {
        $sql = inquirySqlInterpolate($conn, $sql, $types, $params);
    }
    $res = $conn->query($sql);
    $row = $res ? $res->fetch_assoc() : null;
    return (int) ($row['cnt'] ?? 0);
}

/**
 * Bulk transfer inquiries from one user to another.
 * Updates created_by + assign_to so new sales person owns and sees them.
 */
function bulkTransferInquiries($fromUserId, $toUserId, $matchBy = 'both', $activeOnly = true, $actorUserId = 0)
{
    $conn = getDBConnection();
    ensureInquiryTables($conn);

    $fromUserId = (int) $fromUserId;
    $toUserId = (int) $toUserId;
    $actorUserId = (int) $actorUserId;
    if ($actorUserId <= 0 && function_exists('auditUserId')) {
        $actorUserId = auditUserId();
    }

    if ($fromUserId <= 0 || $toUserId <= 0) {
        return ['ok' => false, 'error' => 'Select both From and To sales person.', 'count' => 0];
    }
    if ($fromUserId === $toUserId) {
        return ['ok' => false, 'error' => 'From and To must be different users.', 'count' => 0];
    }

    $matchBy = strtolower(trim((string) $matchBy));
    if (!in_array($matchBy, ['created_by', 'assign_to', 'both'], true)) {
        $matchBy = 'both';
    }

    $users = getInquiryUserOptions();
    if (!isset($users[$fromUserId]) || !isset($users[$toUserId])) {
        return ['ok' => false, 'error' => 'Invalid sales person selected.', 'count' => 0];
    }

    $where = [];
    $types = '';
    $params = [];
    if ($activeOnly) {
        $where[] = "status = 'active'";
    }
    if ($matchBy === 'created_by') {
        $where[] = 'created_by = ?';
        $types .= 'i';
        $params[] = $fromUserId;
    } elseif ($matchBy === 'assign_to') {
        $where[] = 'assign_to = ?';
        $types .= 'i';
        $params[] = $fromUserId;
    } else {
        $where[] = '(created_by = ? OR assign_to = ?)';
        $types .= 'ii';
        $params[] = $fromUserId;
        $params[] = $fromUserId;
    }

    $selectSql = 'SELECT id, inquiry_no, customer_name, created_by, assign_to
                  FROM inquiries
                  WHERE ' . implode(' AND ', $where);
    if ($types !== '') {
        $selectSql = inquirySqlInterpolate($conn, $selectSql, $types, $params);
    }
    $selRes = $conn->query($selectSql);

    $rows = [];
    if ($selRes) {
        while ($r = $selRes->fetch_assoc()) {
            $rows[] = $r;
        }
    }

    if ($rows === []) {
        return [
            'ok' => true,
            'error' => '',
            'count' => 0,
            'from_name' => (string) $users[$fromUserId],
            'to_name' => (string) $users[$toUserId],
            'batch_id' => '',
        ];
    }

    // Move ownership: created_by + assign_to → To user
    $sql = 'UPDATE inquiries
            SET created_by = ?,
                assign_to = ?,
                updated_by = ?
            WHERE ' . implode(' AND ', $where);
    $bindTypes = 'iii' . $types;
    $bindParams = array_merge([$toUserId, $toUserId, $actorUserId], $params);

    $sql = inquirySqlInterpolate($conn, $sql, $bindTypes, $bindParams);
    $ok = $conn->query($sql);
    $err = $conn->error;
    $count = (int) $conn->affected_rows;

    if (!$ok) {
        return ['ok' => false, 'error' => $err !== '' ? $err : 'Transfer failed.', 'count' => 0];
    }

    $batchId = 'TRF-' . date('YmdHis') . '-' . substr(md5(uniqid((string) $actorUserId, true)), 0, 6);
    $remarks = 'Bulk transfer (' . $matchBy . ')';
    foreach ($rows as $r) {
        logInquiryAssignHistory([
            'batch_id' => $batchId,
            'action_type' => 'bulk_transfer',
            'inquiry_id' => (int) ($r['id'] ?? 0),
            'inquiry_no' => (string) ($r['inquiry_no'] ?? ''),
            'from_created_by' => (int) ($r['created_by'] ?? 0),
            'to_created_by' => $toUserId,
            'from_assign_to' => (int) ($r['assign_to'] ?? 0),
            'to_assign_to' => $toUserId,
            'match_by' => $matchBy,
            'remarks' => $remarks,
            'transferred_by' => $actorUserId,
        ], $conn);
    }

    $finalCount = $count > 0 ? $count : count($rows);
    if ($finalCount > 0 && $toUserId > 0) {
        if (!function_exists('notifyInquiryAssigned')) {
            require_once __DIR__ . '/notification_helper.php';
        }
        // One notification per inquiry (not a single bulk summary)
        foreach ($rows as $r) {
            notifyInquiryAssigned(
                (int) ($r['id'] ?? 0),
                (string) ($r['inquiry_no'] ?? ''),
                (string) ($r['customer_name'] ?? ''),
                $toUserId,
                $actorUserId
            );
        }
    }

    return [
        'ok' => true,
        'error' => '',
        'count' => $finalCount,
        'from_name' => (string) $users[$fromUserId],
        'to_name' => (string) $users[$toUserId],
        'batch_id' => $batchId,
    ];
}

/**
 * Transfer specific inquiry IDs to one sales person (Created By + Assign To).
 * Admin-only use case from list multi-select.
 *
 * @param int[] $inquiryIds
 * @return array{ok:bool,error:string,count:int,to_name:string,batch_id:string}
 */
function transferSelectedInquiries(array $inquiryIds, $toUserId, $actorUserId = 0)
{
    $toUserId = (int) $toUserId;
    $actorUserId = (int) $actorUserId > 0 ? (int) $actorUserId : auditUserId();
    $ids = [];
    foreach ($inquiryIds as $id) {
        $id = (int) $id;
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }
    $ids = array_values($ids);

    if ($ids === []) {
        return ['ok' => false, 'error' => 'Select at least one inquiry.', 'count' => 0, 'to_name' => '', 'batch_id' => ''];
    }
    if ($toUserId <= 0) {
        return ['ok' => false, 'error' => 'Select the sales person to transfer to.', 'count' => 0, 'to_name' => '', 'batch_id' => ''];
    }

    $users = getInquiryUserOptions();
    if (!isset($users[$toUserId])) {
        return ['ok' => false, 'error' => 'Invalid To user.', 'count' => 0, 'to_name' => '', 'batch_id' => ''];
    }

    $conn = getDBConnection();
    ensureInquiryTables($conn);

    $idList = implode(',', array_map('intval', $ids));
    $sql = 'SELECT id, inquiry_no, customer_name, created_by, assign_to
            FROM inquiries
            WHERE status = \'active\' AND id IN (' . $idList . ')';
    $res = $conn->query($sql);
    $rows = [];
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
    }

    if ($rows === []) {
        return [
            'ok' => true,
            'error' => '',
            'count' => 0,
            'to_name' => (string) $users[$toUserId],
            'batch_id' => '',
        ];
    }

    $updIds = [];
    foreach ($rows as $r) {
        $updIds[] = (int) $r['id'];
    }
    $ph2 = implode(',', array_map('intval', $updIds));
    $updSql = 'UPDATE inquiries
               SET created_by = ' . (int) $toUserId . ', assign_to = ' . (int) $toUserId
        . ', updated_by = ' . (int) $actorUserId . "
               WHERE status = 'active' AND id IN (" . $ph2 . ')';
    $ok = $conn->query($updSql);
    $err = $conn->error;
    $count = (int) $conn->affected_rows;

    if (!$ok) {
        return ['ok' => false, 'error' => $err !== '' ? $err : 'Transfer failed.', 'count' => 0, 'to_name' => '', 'batch_id' => ''];
    }

    $batchId = 'SEL-' . date('YmdHis') . '-' . substr(md5(uniqid((string) $actorUserId, true)), 0, 6);
    foreach ($rows as $r) {
        logInquiryAssignHistory([
            'batch_id' => $batchId,
            'action_type' => 'selected_transfer',
            'inquiry_id' => (int) ($r['id'] ?? 0),
            'inquiry_no' => (string) ($r['inquiry_no'] ?? ''),
            'from_created_by' => (int) ($r['created_by'] ?? 0),
            'to_created_by' => $toUserId,
            'from_assign_to' => (int) ($r['assign_to'] ?? 0),
            'to_assign_to' => $toUserId,
            'match_by' => 'selected',
            'remarks' => 'Transfer selected from inquiry list',
            'transferred_by' => $actorUserId,
        ], $conn);
    }

    $finalCount = $count > 0 ? $count : count($rows);
    if ($finalCount > 0) {
        if (!function_exists('notifyInquiryAssigned')) {
            require_once __DIR__ . '/notification_helper.php';
        }
        // One notification per inquiry (5 selected → 5 notifications)
        foreach ($rows as $r) {
            notifyInquiryAssigned(
                (int) ($r['id'] ?? 0),
                (string) ($r['inquiry_no'] ?? ''),
                (string) ($r['customer_name'] ?? ''),
                $toUserId,
                $actorUserId
            );
        }
    }

    return [
        'ok' => true,
        'error' => '',
        'count' => $finalCount,
        'to_name' => (string) $users[$toUserId],
        'batch_id' => $batchId,
    ];
}

/**
 * Non-admin sees own + team (reports_to children) inquiries.
 */
function canAccessInquiryRecord(array $row)
{
    if (!function_exists('canAccessTeamOwnedRecord')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    return canAccessTeamOwnedRecord($row, 'inquiry', ['created_by', 'assign_to']);
}

function inquiryAjaxListJson()
{
    $conn = getDBConnection();
    ensureInquiryTables($conn);

    if (!function_exists('isAdmin')) {
        require_once __DIR__ . '/auth.php';
    }
    if (!function_exists('canAccess')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    $canBulkSelect = isAdmin() && canAccess('inquiry', 'edit');

    $dt = crmDtParams(100);
    $q = $dt['search'];
    $inquiryStatusId = (int) ($_POST['inquiry_status_id'] ?? 0);
    $followUpStatusId = (int) ($_POST['follow_up_status_id'] ?? 0);
    $inquirySourceId = (int) ($_POST['inquiry_source_id'] ?? 0);
    $assignTo = (int) ($_POST['assign_to'] ?? 0);
    $createdByFilter = (int) ($_POST['created_by'] ?? 0);
    $countryId = (int) ($_POST['country_id'] ?? 0);
    $stateId = (int) ($_POST['state_id'] ?? 0);
    $cityId = (int) ($_POST['city_id'] ?? 0);
    $quickFilter = strtolower(trim((string) ($_POST['filter'] ?? '')));
    $recordStatus = apiNormalizeRecordStatusFilter($_POST['record_status'] ?? 'active');

    $canDelete = function_exists('canAccess') ? canAccess('inquiry', 'delete') : false;
    $canEdit = function_exists('canAccess') ? canAccess('inquiry', 'edit') : false;
    $canView = function_exists('canAccess') ? canAccess('inquiry', 'view') : false;
    $canConvert = function_exists('canAccess')
        ? (canAccess('customers', 'add') || canAccess('inquiry', 'edit'))
        : false;
    $canAddQuotation = function_exists('canAccess') ? canAccess('quotation', 'add') : false;
    if (!$canDelete && $recordStatus !== 'active') {
        $recordStatus = 'active';
    }
    $inqStatusRows = getInquiryStatusRows();
    $fuStatusRows = getFollowUpStatusRows();

    $where = [];
    $types = '';
    $params = [];

    if ($recordStatus === 'active') {
        $where[] = "i.status = 'active'";
    } elseif ($recordStatus === 'inactive') {
        $where[] = "i.status = 'inactive'";
    }

    // Sales / role users: scope by role's All Data vs Personal Data right
    if (!function_exists('isAdmin')) {
        require_once __DIR__ . '/auth.php';
    }
    if (!isAdmin()) {
        $hasAllData = function_exists('canAccess') && canAccess('inquiry', 'all_data');
        if (!$hasAllData) {
            $hasPersonalData = function_exists('canAccess') && canAccess('inquiry', 'personal_data');
            if ($hasPersonalData) {
                if (!function_exists('teamScopeSqlAny')) {
                    require_once __DIR__ . '/permission_helper.php';
                }
                $where[] = teamScopeSqlAny(['i.created_by', 'i.assign_to']);
            } else {
                $where[] = '1=0';
            }
        }
    }

    $whereTotal = $where;

    if ($quickFilter === 'today') {
        $where[] = 'i.inquiry_date = ?';
        $types .= 's';
        $params[] = date('Y-m-d');
    } elseif ($quickFilter === 'due_follow_up') {
        $where[] = 'i.follow_up_date IS NOT NULL AND i.follow_up_date <= ?';
        $types .= 's';
        $params[] = date('Y-m-d');
    }

    if ($inquiryStatusId > 0) {
        $where[] = 'i.inquiry_status_id = ?';
        $types .= 'i';
        $params[] = $inquiryStatusId;
    }
    if ($followUpStatusId > 0) {
        $where[] = 'i.follow_up_status_id = ?';
        $types .= 'i';
        $params[] = $followUpStatusId;
    }
    if ($inquirySourceId > 0) {
        $where[] = 'i.inquiry_source_id = ?';
        $types .= 'i';
        $params[] = $inquirySourceId;
    }
    if ($assignTo > 0) {
        $where[] = 'i.assign_to = ?';
        $types .= 'i';
        $params[] = $assignTo;
    }
    if ($createdByFilter > 0) {
        $where[] = 'i.created_by = ?';
        $types .= 'i';
        $params[] = $createdByFilter;
    }
    if ($countryId > 0) {
        $where[] = 'i.country_id = ?';
        $types .= 'i';
        $params[] = $countryId;
    }
    if ($stateId > 0) {
        $where[] = 'i.state_id = ?';
        $types .= 'i';
        $params[] = $stateId;
    }
    if ($cityId > 0) {
        $where[] = 'i.city_id = ?';
        $types .= 'i';
        $params[] = $cityId;
    }
    if ($q !== '') {
        $where[] = '(i.inquiry_no LIKE ? OR i.customer_name LIKE ? OR i.contact_person_name LIKE ? OR i.company_name LIKE ? OR i.phone LIKE ? OR i.whatsapp LIKE ? OR i.email LIKE ? OR i.website LIKE ? OR i.address LIKE ?)';
        $types .= 'sssssssss';
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like, $like, $like, $like, $like, $like, $like);
    }
    if ($where === []) {
        $where[] = '1=1';
    }

    $whereSql = implode(' AND ', $where);
    $whereTotalSql = implode(' AND ', $whereTotal !== [] ? $whereTotal : ['1=1']);
    $recordsTotal = crmDtCount($conn, 'SELECT COUNT(*) AS c FROM inquiries i WHERE ' . $whereTotalSql);
    $countFilteredSql = 'SELECT COUNT(*) AS c FROM inquiries i WHERE ' . $whereSql;
    if ($types !== '') {
        $countFilteredSql = inquirySqlInterpolate($conn, $countFilteredSql, $types, $params);
    }
    $recordsFiltered = crmDtCount($conn, $countFilteredSql);
    $sql = 'SELECT i.* FROM inquiries i WHERE ' . $whereSql . ' ORDER BY i.inquiry_date DESC, i.id DESC'
        . crmDtLimitSql($dt['start'], $dt['length']);
    if ($types !== '') {
        $sql = inquirySqlInterpolate($conn, $sql, $types, $params);
    }
    $result = $conn->query($sql);

    if (!function_exists('getMasterNamesByIds')) {
        require_once __DIR__ . '/master_helper.php';
    }
    $countries = getMasterNameMap('countries');
    $states = getMasterNameMap('states');
    $userNames = getInquiryUserOptions();

    $rawRows = [];
    $cityIds = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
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
            $label = $row['customer_name'] ?: ($row['inquiry_no'] ?? ('#' . $id));
            $editUrl = app_url('inquiry/edit.php?id=' . $id);
            $delUrl = app_url('inquiry/delete.php?id=' . $id);
            $restoreUrl = app_url('inquiry/restore.php?id=' . $id);

            $cityName = $cities[(int) ($row['city_id'] ?? 0)] ?? '';
            $stateName = $states[(int) ($row['state_id'] ?? 0)] ?? '';
            $locText = trim($cityName . ($cityName && $stateName ? ', ' : '') . $stateName);
            $phoneText = trim((string) ($row['phone'] ?? ''));
            $createdById = (int) ($row['created_by'] ?? 0);
            $assignToId = (int) ($row['assign_to'] ?? 0);
            $createdByName = $userNames[$createdById] ?? '';
            $assignToName = $userNames[$assignToId] ?? '';

            $dateShow = formatDateDisplay($row['inquiry_date'] ?? '') ?: '—';
            $viewUrl = app_url('inquiry/view.php?id=' . $id);
            $convertUrl = app_url('inquiry/convert_customer.php?id=' . $id);
            $quotationUrl = app_url('quotation/add.php?inquiry_id=' . $id);
            $linkedCustomerId = (int) ($row['customer_id'] ?? 0);
            $escLabel = htmlspecialchars((string) $label);
            $lis = '';
            if ($canView) {
                $lis .= '<li role="none"><a href="' . htmlspecialchars($viewUrl) . '" class="crm-action-item" role="menuitem">'
                    . '<i class="fa-solid fa-eye"></i><span>View</span></a></li>';
            }
            if ($isActive) {
                if ($canEdit) {
                    $lis .= '<li role="none"><a href="' . htmlspecialchars($editUrl) . '" class="crm-action-item" role="menuitem">'
                        . '<i class="fa-solid fa-pen"></i><span>Edit</span></a></li>';
                    $lis .= '<li role="none"><button type="button" class="crm-action-item js-add-followup"'
                        . ' data-id="' . $id . '"'
                        . ' data-inq-no="' . htmlspecialchars((string) ($row['inquiry_no'] ?? '')) . '"'
                        . ' data-inq-date="' . htmlspecialchars($dateShow) . '"'
                        . ' data-customer="' . htmlspecialchars((string) ($row['customer_name'] ?? '')) . '"'
                        . ' data-phone="' . htmlspecialchars($phoneText) . '"'
                        . ' data-whatsapp="' . htmlspecialchars(trim((string) ($row['whatsapp'] ?? ''))) . '"'
                        . ' data-company="' . htmlspecialchars((string) ($row['company_name'] ?? '')) . '"'
                        . ' data-inquiry-status-id="' . (int) ($row['inquiry_status_id'] ?? 0) . '"'
                        . ' data-follow-up-status-id="' . (int) ($row['follow_up_status_id'] ?? 0) . '"'
                        . ' role="menuitem">'
                        . '<i class="fa-solid fa-clock-rotate-left"></i><span>Add Follow-Up</span></button></li>';
                    $lis .= '<li role="none"><button type="button" class="crm-action-item js-followup-list"'
                        . ' data-id="' . $id . '"'
                        . ' data-inq-no="' . htmlspecialchars((string) ($row['inquiry_no'] ?? '')) . '"'
                        . ' data-inq-date="' . htmlspecialchars($dateShow) . '"'
                        . ' data-customer="' . htmlspecialchars((string) ($row['customer_name'] ?? '')) . '"'
                        . ' data-phone="' . htmlspecialchars($phoneText) . '"'
                        . ' data-whatsapp="' . htmlspecialchars(trim((string) ($row['whatsapp'] ?? ''))) . '"'
                        . ' data-company="' . htmlspecialchars((string) ($row['company_name'] ?? '')) . '"'
                        . ' data-follow-up-status-id="' . (int) ($row['follow_up_status_id'] ?? 0) . '"'
                        . ' role="menuitem">'
                        . '<i class="fa-solid fa-list"></i><span>Followup List</span></button></li>';
                }
                if ($canAddQuotation) {
                    $lis .= '<li role="none"><a href="' . htmlspecialchars($quotationUrl) . '" class="crm-action-item" role="menuitem">'
                        . '<i class="fa-solid fa-file-invoice-dollar"></i><span>Add Quotation</span></a></li>';
                }
                if ($linkedCustomerId > 0 && (canAccess('customers', 'view') || $canView)) {
                    $lis .= '<li role="none"><a href="' . htmlspecialchars(app_url('customers/view.php?id=' . $linkedCustomerId)) . '" class="crm-action-item is-success" role="menuitem">'
                        . '<i class="fa-solid fa-user-check"></i><span>View Customer</span></a></li>';
                } elseif ($canConvert && $linkedCustomerId <= 0) {
                    $lis .= '<li role="none"><a href="' . htmlspecialchars($convertUrl) . '" class="crm-action-item js-convert-customer" role="menuitem">'
                        . '<i class="fa-solid fa-user-plus"></i><span>Convert to Customer</span></a></li>';
                }
                if ($canDelete) {
                    $lis .= '<li role="none"><a href="' . htmlspecialchars($delUrl) . '" class="crm-action-item is-danger btn-delete" data-ajax="1" data-name="' . $escLabel . '" role="menuitem">'
                        . '<i class="fa-solid fa-trash"></i><span>Delete</span></a></li>';
                }
            } else {
                $lis .= '<li role="none"><span class="crm-action-item is-muted" role="menuitem">'
                    . '<i class="fa-solid fa-ban"></i><span>Inactive</span></span></li>';
                if ($canDelete) {
                    $lis .= '<li role="none"><a href="' . htmlspecialchars($restoreUrl) . '" class="crm-action-item is-success btn-restore" data-ajax="1" data-name="' . $escLabel . '" role="menuitem">'
                        . '<i class="fa-solid fa-rotate-left"></i><span>Restore</span></a></li>';
                }
            }

            if ($lis === '') {
                $actions = '<span class="crm-cell-empty">—</span>';
            } else {
                $actions = '<div class="crm-action-menu">'
                    . '<button type="button" class="crm-action-dots" title="Actions" aria-label="Actions" aria-expanded="false" aria-haspopup="true">'
                    . '<i class="fa-solid fa-ellipsis-vertical"></i>'
                    . '</button>'
                    . '<ul class="crm-action-dropdown" role="menu" hidden>' . $lis . '</ul>'
                    . '</div>';
            }

            $statusKey = (int) ($row['inquiry_status_id'] ?? 0);
            $fuKey = (int) ($row['follow_up_status_id'] ?? 0);
            $sourceKey = (int) ($row['inquiry_source_id'] ?? 0);

            $customerName = trim((string) ($row['customer_name'] ?? ''));
            $companyName = trim((string) ($row['company_name'] ?? ''));
            if ($customerName === '' && $companyName === '') {
                $customerCompanyHtml = '<span class="crm-cell-empty">—</span>';
            } else {
                $ccParts = [];
                if ($customerName !== '') {
                    $ccParts[] = '<span class="crm-name-cell">' . htmlspecialchars($customerName) . '</span>';
                }
                if ($companyName !== '') {
                    $ccParts[] = '<span class="crm-company-cell">' . htmlspecialchars($companyName) . '</span>';
                }
                $customerCompanyHtml = '<div class="crm-customer-company-cell">' . implode('', $ccParts) . '</div>';
            }
            if ($phoneText === '' && $locText === '') {
                $phoneLocHtml = '<span class="crm-cell-empty">—</span>';
            } else {
                $phoneLocParts = [];
                if ($phoneText !== '') {
                    $phoneLocParts[] = '<span class="crm-phone-cell"><i class="fa-solid fa-phone"></i>'
                        . htmlspecialchars($phoneText) . '</span>';
                }
                if ($locText !== '') {
                    $phoneLocParts[] = '<span class="crm-loc-cell"><i class="fa-solid fa-location-dot"></i>'
                        . htmlspecialchars($locText) . '</span>';
                }
                $phoneLocHtml = '<div class="crm-phone-loc-cell">' . implode('', $phoneLocParts) . '</div>';
            }
            $dateIso = trim((string) ($row['inquiry_date'] ?? ''));
            $dateHtml = '<span class="crm-date-cell" data-sort="' . htmlspecialchars($dateIso) . '">' . htmlspecialchars($dateShow) . '</span>';
            $createdByHtml = $createdByName !== ''
                ? '<span class="crm-user-cell">' . htmlspecialchars($createdByName) . '</span>'
                : '<span class="crm-cell-empty">—</span>';
            $assignToHtml = $assignToName !== ''
                ? '<span class="crm-user-cell">' . htmlspecialchars($assignToName) . '</span>'
                : '<span class="crm-cell-empty">—</span>';

            $rowData = [];
            if ($canBulkSelect) {
                if ($isActive) {
                    $rowData[] = '<label class="crm-inq-check-wrap">'
                        . '<input type="checkbox" class="js-inq-select" value="' . $id . '" data-id="' . $id . '">'
                        . '</label>';
                } else {
                    $rowData[] = '<span class="crm-cell-empty">—</span>';
                }
            }
            $contactPerson = trim((string) ($row['contact_person_name'] ?? ''));
            $website = trim((string) ($row['website'] ?? ''));
            $contactHtml = $contactPerson !== ''
                ? '<span class="crm-name-cell">' . htmlspecialchars($contactPerson) . '</span>'
                : '<span class="crm-cell-empty">—</span>';
            if ($website !== '') {
                $websiteHref = preg_match('#^https?://#i', $website) ? $website : ('https://' . $website);
                $websiteHtml = '<a class="crm-link" href="' . htmlspecialchars($websiteHref) . '" target="_blank" rel="noopener">'
                    . htmlspecialchars($website) . '</a>';
            } else {
                $websiteHtml = '<span class="crm-cell-empty">—</span>';
            }

            $rowData[] = '<span class="crm-sr">' . ($sr++) . '</span>';
            $rowData[] = '<span class="code-badge crm-inq-no">' . htmlspecialchars((string) $row['inquiry_no']) . '</span>';
            $rowData[] = $dateHtml;
            $rowData[] = $customerCompanyHtml;
            $rowData[] = $contactHtml;
            $rowData[] = $websiteHtml;
            $rowData[] = $phoneLocHtml;
            $rowData[] = inquirySourceBadge($sourceKey);
            $rowData[] = ($canEdit && $isActive)
                ? inquiryGridStatusSelectHtml($id, 'inquiry_status_id', $statusKey, $inqStatusRows, false)
                : inquiryStatusBadge($statusKey);
            $fuBadgeHtml = followUpStatusBadge($fuKey);
            if ($fuBadgeHtml === '' || $fuBadgeHtml === '—') {
                $fuBadgeHtml = '<span class="crm-cell-empty">— None —</span>';
            }
            $rowData[] = '<span class="js-open-fulist cursor-pointer"'
                . ' data-id="' . $id . '"'
                . ' data-inq-no="' . htmlspecialchars((string) ($row['inquiry_no'] ?? '')) . '"'
                . ' data-inq-date="' . htmlspecialchars($dateShow) . '"'
                . ' data-customer="' . htmlspecialchars($customerName) . '"'
                . ' data-phone="' . htmlspecialchars($phoneText) . '"'
                . ' data-whatsapp="' . htmlspecialchars(trim((string) ($row['whatsapp'] ?? ''))) . '"'
                . ' data-company="' . htmlspecialchars($companyName) . '"'
                . '>' . $fuBadgeHtml . '</span>';
            $rowData[] = $createdByHtml;
            $rowData[] = $assignToHtml;
            $rowData[] = $actions;

            $data[] = $rowData;
    }

    return crmDtResponse($dt['draw'], $recordsTotal, $recordsFiltered, $data, ['can_select' => $canBulkSelect]);
}

/**
 * API inquiry list — filters (no pagination block in response).
 * Returns: ['ok'=>bool, 'error'=>'', 'items'=>[], 'filters'=>[]]
 */
function inquiryApiList(array $input = [])
{
    $conn = getDBConnection();
    ensureInquiryTables($conn);

    if (!function_exists('isAdmin')) {
        require_once __DIR__ . '/auth.php';
    }
    if (!function_exists('canAccess')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    if (!canAccess('inquiry', 'view')) {
        return [
            'ok'               => false,
            'error'            => 'Access denied. inquiry/view permission required.',
            'http'             => 403,
            'items'            => [],
            'inquiry_statuses' => [],
            'total_count'      => 0,
        ];
    }

    // Flutter / Ocean aliases
    $search = trim((string) ($input['filter_by_search'] ?? ($input['search'] ?? ($input['q'] ?? ''))));
    $inquiryStatusId = (int) ($input['inquiry_status_id'] ?? 0);
    $followUpStatusId = (int) ($input['followup_status_id'] ?? ($input['follow_up_status_id'] ?? 0));
    $inquirySourceId = (int) ($input['source_of_inquiry_id'] ?? ($input['inquiry_source_id'] ?? 0));
    $assignTo = (int) ($input['assign_to'] ?? ($input['inquiry_assigned_to'] ?? 0));
    $createdByFilter = (int) ($input['created_by'] ?? ($input['inquiry_created_by'] ?? 0));
    $countryId = (int) ($input['country_id'] ?? 0);
    $stateId = (int) ($input['state_id'] ?? 0);
    $cityId = (int) ($input['city_id'] ?? 0);
    $areaId = (int) ($input['area_id'] ?? 0);
    $quickFilter = strtolower(trim((string) ($input['filter'] ?? '')));
    $dateFrom = trim((string) ($input['from_date'] ?? ($input['date_from'] ?? '')));
    $dateTo = trim((string) ($input['to_date'] ?? ($input['date_to'] ?? '')));
    $currentPage = (int) ($input['page'] ?? ($input['current_page'] ?? 1));
    if ($currentPage < 1) {
        $currentPage = 1;
    }
    $perPage = (int) ($input['per_page'] ?? ($input['limit'] ?? 10));
    if ($perPage < 1) {
        $perPage = 10;
    } elseif ($perPage > 100) {
        $perPage = 100;
    }

    $skipFollowupCount = in_array(
        strtolower(trim((string) ($input['skip_followup_count'] ?? 'false'))),
        ['1', 'true', 'yes', 'on'],
        true
    );
    $getInquiryCount = in_array(
        strtolower(trim((string) ($input['get_inquiry_count'] ?? ''))),
        ['1', 'true', 'yes', 'on'],
        true
    );
    $addonsRaw = $input['addon'] ?? ($input['addon[]'] ?? []);
    if (is_string($addonsRaw) && $addonsRaw !== '') {
        $addonsRaw = [$addonsRaw];
    }
    if (!is_array($addonsRaw)) {
        $addonsRaw = [];
    }
    $addons = [];
    foreach ($addonsRaw as $ad) {
        $addons[] = strtolower(trim((string) $ad));
    }
    $wantInquiryStatusAddon = $getInquiryCount
        || in_array('get-inquiry-status', $addons, true)
        || in_array('get_inquiry_status', $addons, true);
    // status = active | inactive | all  (alias: deleted → inactive, record_status)
    $recordStatus = apiNormalizeRecordStatusFilter($input['status'] ?? ($input['record_status'] ?? 'active'));
    $canDelete = canAccess('inquiry', 'delete');
    if (!$canDelete && $recordStatus !== 'active') {
        $recordStatus = 'active';
    }

    $where = [];
    $types = '';
    $params = [];

    if ($recordStatus === 'active') {
        $where[] = "i.status = 'active'";
    } elseif ($recordStatus === 'inactive') {
        $where[] = "i.status = 'inactive'";
    }

    if ($quickFilter === 'today') {
        $where[] = 'i.inquiry_date = ?';
        $types .= 's';
        $params[] = date('Y-m-d');
    } elseif ($quickFilter === 'due_follow_up') {
        $where[] = 'i.follow_up_date IS NOT NULL AND i.follow_up_date <= ?';
        $types .= 's';
        $params[] = date('Y-m-d');
    }

    $isApiAdmin = isset($input['_api_role'])
        ? ($input['_api_role'] === 'admin')
        : isAdmin();
    if (!$isApiAdmin) {
        $uid = (int) ($_SESSION['user_id'] ?? 0);
        $uid = $uid > 0 ? $uid : 0;
        $where[] = '(i.created_by = ? OR i.assign_to = ?)';
        $types .= 'ii';
        $params[] = $uid;
        $params[] = $uid;
    }

    // inquiry_status_id / follow_up_status_id / inquiry_source_id — excluded from base where (used for counts)
    if ($assignTo > 0) {
        $where[] = 'i.assign_to = ?';
        $types .= 'i';
        $params[] = $assignTo;
    }
    if ($createdByFilter > 0) {
        $where[] = 'i.created_by = ?';
        $types .= 'i';
        $params[] = $createdByFilter;
    }
    if ($countryId > 0) {
        $where[] = 'i.country_id = ?';
        $types .= 'i';
        $params[] = $countryId;
    }
    if ($stateId > 0) {
        $where[] = 'i.state_id = ?';
        $types .= 'i';
        $params[] = $stateId;
    }
    if ($cityId > 0) {
        $where[] = 'i.city_id = ?';
        $types .= 'i';
        $params[] = $cityId;
    }
    if ($areaId > 0) {
        $where[] = 'i.area_id = ?';
        $types .= 'i';
        $params[] = $areaId;
    }
    if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
        $where[] = 'i.inquiry_date >= ?';
        $types .= 's';
        $params[] = $dateFrom;
    }
    if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        $where[] = 'i.inquiry_date <= ?';
        $types .= 's';
        $params[] = $dateTo;
    }
    if ($search !== '') {
        $where[] = '(i.inquiry_no LIKE ? OR i.customer_name LIKE ? OR i.contact_person_name LIKE ? OR i.company_name LIKE ? OR i.phone LIKE ? OR i.whatsapp LIKE ? OR i.email LIKE ? OR i.website LIKE ? OR i.address LIKE ?)';
        $types .= 'sssssssss';
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like, $like, $like, $like, $like, $like);
    }
    if ($where === []) {
        $where[] = '1=1';
    }
    // Base filters (without inquiry_status_id) — for status-wise counts
    $whereBaseSql = implode(' AND ', $where);
    $typesBase = $types;
    $paramsBase = $params;

    // List filter: selected inquiry / follow-up status
    $listWhere = $where;
    $listTypes = $types;
    $listParams = $params;
    if ($inquiryStatusId > 0) {
        $listWhere[] = 'i.inquiry_status_id = ?';
        $listTypes .= 'i';
        $listParams[] = $inquiryStatusId;
    }
    if ($followUpStatusId > 0) {
        $listWhere[] = 'i.follow_up_status_id = ?';
        $listTypes .= 'i';
        $listParams[] = $followUpStatusId;
    }
    if ($inquirySourceId > 0) {
        $listWhere[] = 'i.inquiry_source_id = ?';
        $listTypes .= 'i';
        $listParams[] = $inquirySourceId;
    }
    $whereSql = implode(' AND ', $listWhere);

    // Status / follow-up status / source counts (grouped from base filters)
    $fetchGroupedCounts = static function ($colExpr) use ($conn, $whereBaseSql, $typesBase, $paramsBase) {
        $map = [];
        $sql = 'SELECT ' . $colExpr . ' AS grp_id, COUNT(*) AS cnt
                FROM inquiries i
                WHERE ' . $whereBaseSql . '
                GROUP BY ' . $colExpr;
        if ($typesBase !== '') {
            $sql = inquirySqlInterpolate($conn, $sql, $typesBase, $paramsBase);
        }
        $cres = $conn->query($sql);
        if ($cres) {
            while ($crow = $cres->fetch_assoc()) {
                $map[(int) ($crow['grp_id'] ?? 0)] = (int) ($crow['cnt'] ?? 0);
            }
        }
        return $map;
    };

    $statusCounts   = $fetchGroupedCounts('i.inquiry_status_id');
    $fuStatusCounts = $fetchGroupedCounts('i.follow_up_status_id');
    $sourceCounts   = $fetchGroupedCounts('i.inquiry_source_id');

    // Filtered list total for pagination (includes inquiry_status_id / follow_up_status_id / inquiry_source_id)
    $totalRecords = 0;
    $totalSql = 'SELECT COUNT(*) AS cnt FROM inquiries i WHERE ' . $whereSql;
    if ($listTypes !== '') {
        $totalSql = inquirySqlInterpolate($conn, $totalSql, $listTypes, $listParams);
    }
    $tres = $conn->query($totalSql);
    if ($tres && ($trow = $tres->fetch_assoc())) {
        $totalRecords = (int) ($trow['cnt'] ?? 0);
    }

    $totalPages = $totalRecords > 0 ? (int) ceil($totalRecords / $perPage) : 0;
    $offset = ($currentPage - 1) * $perPage;
    $pagination = [
        'current_page'  => $currentPage,
        'per_page'      => $perPage,
        'total_records' => $totalRecords,
        'total_pages'   => $totalPages,
        'has_next_page' => $currentPage < $totalPages,
        'has_prev_page' => $currentPage > 1 && $totalPages > 0,
    ];

    $listSql = 'SELECT i.* FROM inquiries i WHERE ' . $whereSql
        . ' ORDER BY i.inquiry_date DESC, i.id DESC LIMIT ? OFFSET ?';
    $pageTypes = $listTypes . 'ii';
    $pageParams = array_merge($listParams, [$perPage, $offset]);

    $listSql = inquirySqlInterpolate($conn, $listSql, $pageTypes, $pageParams);
    $result = $conn->query($listSql);

    if (!function_exists('getMasterNamesByIds')) {
        require_once __DIR__ . '/master_helper.php';
    }
    $countries = getMasterNameMap('countries');
    $states = getMasterNameMap('states');
    $userNames = getInquiryUserOptions();
    $inqStatuses = getInquiryStatuses();
    $inqStatusRows = getInquiryStatusRows();
    $fuStatuses = getFollowUpStatuses();
    $fuStatusRows = getFollowUpStatusRows();
    $sources = getInquirySources();
    $sourceRows = getInquirySourceRows();

    $rawRows = [];
    $cityIds = [];
    $areaIds = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $rawRows[] = $row;
            $ci = (int) ($row['city_id'] ?? 0);
            $ai = (int) ($row['area_id'] ?? 0);
            if ($ci > 0) {
                $cityIds[] = $ci;
            }
            if ($ai > 0) {
                $areaIds[] = $ai;
            }
        }
    }
    $cities = getMasterNamesByIds('cities', $cityIds);
    $areas = getMasterNamesByIds('areas', $areaIds);

    $items = [];
    foreach ($rawRows as $row) {
            $id = (int) ($row['id'] ?? 0);
            $statusId = (int) ($row['inquiry_status_id'] ?? 0);
            $fuId = (int) ($row['follow_up_status_id'] ?? 0);
            $sourceId = (int) ($row['inquiry_source_id'] ?? 0);
            $createdById = (int) ($row['created_by'] ?? 0);
            $assignToId = (int) ($row['assign_to'] ?? 0);
            $cId = (int) ($row['country_id'] ?? 0);
            $sId = (int) ($row['state_id'] ?? 0);
            $ciId = (int) ($row['city_id'] ?? 0);
            $aId = (int) ($row['area_id'] ?? 0);
            $custId = (int) ($row['customer_id'] ?? 0);
            $statusRow = $inqStatusRows[$statusId] ?? null;
            $statusName = (string) ($inqStatuses[$statusId] ?? ($statusRow['name'] ?? ''));
            $fuRow = $fuStatusRows[$fuId] ?? null;
            $fuName = (string) ($fuStatuses[$fuId] ?? ($fuRow['name'] ?? ''));
            $srcRow = $sourceRows[$sourceId] ?? null;
            $srcName = (string) ($sources[$sourceId] ?? ($srcRow['name'] ?? ''));

            $attFile = trim((string) ($row['attachment'] ?? ''));
            $attRel = '';
            if ($attFile !== '') {
                if (function_exists('inquiryAttachmentPublicPath')) {
                    $attRel = inquiryAttachmentPublicPath($attFile);
                } else {
                    $attRel = $attFile;
                }
                if ($attRel !== '') {
                    $attRel = '/' . ltrim(str_replace('\\', '/', $attRel), '/');
                }
            }
            $attUrl = $attFile !== '' ? inquiryAttachmentUrl($attFile) : '';

            $fuDate = trim((string) ($row['follow_up_date'] ?? ''));
            if ($fuDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fuDate)) {
                $fuDate .= ' 00:00:00';
            }

            $statusColor = (string) ($statusRow['color'] ?? '');
            $statusText = (string) ($statusRow['text_color'] ?? '');
            $fuColor = (string) ($fuRow['color'] ?? '');
            $fuText = (string) ($fuRow['text_color'] ?? '');

            $assignName = trim((string) ($userNames[$assignToId] ?? ''));
            $assignNames = $assignName !== '' ? [$assignName] : [];

            $createdAt = trim((string) ($row['created_at'] ?? ''));

            $item = [
                'id'                      => (string) $id,
                'inquiry_no'              => (string) ($row['inquiry_no'] ?? ''),
                'inquiry_date'            => (string) ($row['inquiry_date'] ?? ''),
                'inquiry_to_customer_id'  => $custId > 0 ? (string) $custId : null,
                'customer_name'           => (string) ($row['customer_name'] ?? ''),
                'contact_person_name'     => (string) ($row['contact_person_name'] ?? ''),
                'company_name'            => (string) ($row['company_name'] ?? ''),
                'mobile_no'               => (string) ($row['phone'] ?? ''),
                'whatsapp_no'             => (string) ($row['whatsapp'] ?? ''),
                'email'                   => (string) ($row['email'] ?? ''),
                'platform'                => normalizeApiPlatform($row['platform'] ?? 'web'),
                'inquiry_status_id'       => $statusId > 0 ? (string) $statusId : '',
                'inquiry_status_name'     => $statusName,
                'inquiry_status_color'    => $statusColor,
                'inquiry_text_color'      => $statusText,
                'followup_status_id'      => $fuId > 0 ? (string) $fuId : '',
                'followup_status_name'    => $fuName,
                'followup_status_color'   => $fuColor,
                'followup_text_color'     => $fuText,
                'source_of_inquiry_id'    => $sourceId > 0 ? (string) $sourceId : '',
                'source_of_inquiry_name'  => $srcName,
                'requirement_details'     => (string) ($row['requirement_details'] ?? ''),
                'inquiry_created_by'      => $createdById > 0 ? (string) $createdById : '',
                'inquiry_created_by_name' => (string) ($userNames[$createdById] ?? ''),
                'inquiry_assigned_to'     => $assignToId > 0 ? (string) $assignToId : '',
                'inquiry_assigned_to_name'=> $assignNames,
                'website'                 => (string) ($row['website'] ?? ''),
                'address'                 => (string) ($row['address'] ?? ''),
                'country_id'              => $cId > 0 ? (string) $cId : '',
                'country_name'            => (string) ($countries[$cId] ?? ''),
                'state_id'                => $sId > 0 ? (string) $sId : '',
                'state_name'              => (string) ($states[$sId] ?? ''),
                'city_id'                 => $ciId > 0 ? (string) $ciId : '',
                'city_name'               => (string) ($cities[$ciId] ?? ''),
                'area_id'                 => $aId > 0 ? (string) $aId : '',
                'area_name'               => (string) ($areas[$aId] ?? ''),
                'attachment'              => $attRel,
                'attachment_url'          => $attUrl,
                'followup_date'           => $fuDate,
                'followup_details'        => '',
                'created_at'              => $createdAt,
            ];
            $items[] = $item;
    }

    // Badha active inquiry statuses (Ocean get_inquiry_status shape when requested)
    $inquiryStatuses = [];
    $getInquiryStatus = [];
    $totalAllStatuses = 0;
    foreach ($inqStatusRows as $sr) {
        $sid = (int) ($sr['id'] ?? 0);
        $cnt = (int) ($statusCounts[$sid] ?? 0);
        $totalAllStatuses += $cnt;
        $isDef = !empty($sr['is_default']) && (int) $sr['is_default'] === 1;
        $inquiryStatuses[] = [
            'id'         => $sid,
            'name'       => (string) ($sr['name'] ?? ''),
            'code'       => (string) ($sr['code'] ?? ''),
            'color'      => (string) ($sr['color'] ?? ''),
            'text_color' => (string) ($sr['text_color'] ?? ''),
            'is_default' => (int) ($sr['is_default'] ?? 0),
            'count'      => $cnt,
        ];
        $getInquiryStatus[] = [
            'id'              => (string) $sid,
            'inquiry_status'  => (string) ($sr['name'] ?? ''),
            'status_color'    => (string) ($sr['color'] ?? ''),
            'text_color'      => (string) ($sr['text_color'] ?? ''),
            'is_default'      => $isDef ? '1' : '0',
            'inquiries_count' => $cnt,
        ];
    }

    // Badha active follow-up statuses
    $followUpStatuses = [];
    foreach ($fuStatusRows as $fr) {
        $fid = (int) ($fr['id'] ?? 0);
        $followUpStatuses[] = [
            'id'         => $fid,
            'name'       => (string) ($fr['name'] ?? ''),
            'code'       => (string) ($fr['code'] ?? ''),
            'color'      => (string) ($fr['color'] ?? ''),
            'text_color' => (string) ($fr['text_color'] ?? ''),
            'is_default' => (int) ($fr['is_default'] ?? 0),
            'count'      => (int) ($fuStatusCounts[$fid] ?? 0),
        ];
    }

    // Badha active source of inquiry
    $inquirySources = [];
    foreach ($sourceRows as $sr) {
        $srcId = (int) ($sr['id'] ?? 0);
        $inquirySources[] = [
            'id'         => $srcId,
            'name'       => (string) ($sr['name'] ?? ''),
            'code'       => (string) ($sr['code'] ?? ''),
            'color'      => (string) ($sr['color'] ?? ''),
            'text_color' => (string) ($sr['text_color'] ?? ''),
            'is_default' => (int) ($sr['is_default'] ?? 0),
            'count'      => (int) ($sourceCounts[$srcId] ?? 0),
        ];
    }

    $totalFollowup = 0;
    if (!$skipFollowupCount && dbTableExists($conn, 'inquiry_follow_ups')) {
        $fuCountSql = 'SELECT COUNT(*) AS c FROM inquiry_follow_ups f
            INNER JOIN inquiries i ON i.id = f.inquiry_id
            WHERE f.status = \'active\' AND ' . $whereBaseSql;
        if ($typesBase !== '') {
            $fuCountSql = inquirySqlInterpolate($conn, $fuCountSql, $typesBase, $paramsBase);
        }
        $fuCountRes = @$conn->query($fuCountSql);
        if ($fuCountRes && ($fuCountRow = $fuCountRes->fetch_assoc())) {
            $totalFollowup = (int) ($fuCountRow['c'] ?? 0);
        }
    }

    return [
        'ok'                   => true,
        'error'                => '',
        'http'                 => 200,
        'items'                => $items,
        'pagination'           => $pagination,
        'inquiry_statuses'     => $inquiryStatuses,
        'get_inquiry_status'   => $getInquiryStatus,
        'follow_up_statuses'   => $followUpStatuses,
        'source_of_inquiry'    => $inquirySources,
        'total_count'          => $totalAllStatuses,
        'total_followup'       => $totalFollowup,
        'want_inquiry_status'  => $wantInquiryStatusAddon,
        'skip_followup_count'  => $skipFollowupCount,
    ];
}

/**
 * Shared API list helper for inquiry_status / follow_up_status / source_of_inquiry masters.
 *
 * @param string $type  inquiry_status | follow_up_status | source_of_inquiry
 * @param array  $input Request filters (search/q, status, _api_role)
 * @return array{ok:bool,error:string,http:int,items:array}
 */
function inquiryApiMasterList($type, array $input = [])
{
    $map = [
        'inquiry_status' => [
            'table' => 'master_inquiry_statuses',
            'col'   => 'inquiry_status_id',
        ],
        'follow_up_status' => [
            'table' => 'master_follow_up_statuses',
            'col'   => 'follow_up_status_id',
        ],
        'source_of_inquiry' => [
            'table' => 'master_inquiry_sources',
            'col'   => 'inquiry_source_id',
        ],
    ];
    if (!isset($map[$type])) {
        return ['ok' => false, 'error' => 'Invalid master list type.', 'http' => 400, 'items' => []];
    }

    $conn = getDBConnection();
    ensureInquiryTables($conn);

    $table = $map[$type]['table'];
    $col   = $map[$type]['col'];

    $search = trim((string) ($input['search'] ?? ($input['q'] ?? '')));
    $statusFilter = function_exists('apiNormalizeRecordStatusFilter')
        ? apiNormalizeRecordStatusFilter($input['status'] ?? ($input['record_status'] ?? 'active'))
        : 'active';

    $where = [];
    $types = '';
    $params = [];
    if ($statusFilter === 'active') {
        $where[] = "m.status = 'active'";
    } elseif ($statusFilter === 'inactive') {
        $where[] = "m.status = 'inactive'";
    }
    if ($search !== '') {
        $where[] = '(m.name LIKE ? OR m.code LIKE ?)';
        $types .= 'ss';
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
    }
    if ($where === []) {
        $where[] = '1=1';
    }
    $whereSql = implode(' AND ', $where);

    $isApiAdmin = isset($input['_api_role'])
        ? ($input['_api_role'] === 'admin')
        : (function_exists('isAdmin') && isAdmin());
    $uid = (int) ($_SESSION['user_id'] ?? 0);
    $uid = $uid > 0 ? $uid : 0;

    $counts = [];
    if ($isApiAdmin) {
        $cntSql = "SELECT i.{$col} AS grp_id, COUNT(*) AS cnt FROM inquiries i WHERE i.status = 'active' GROUP BY i.{$col}";
        $cres = $conn->query($cntSql);
        if ($cres) {
            while ($crow = $cres->fetch_assoc()) {
                $counts[(int) ($crow['grp_id'] ?? 0)] = (int) ($crow['cnt'] ?? 0);
            }
        }
    } else {
        $cntSql = "SELECT i.{$col} AS grp_id, COUNT(*) AS cnt FROM inquiries i WHERE i.status = 'active' AND (i.created_by = "
            . (int) $uid . ' OR i.assign_to = ' . (int) $uid . ") GROUP BY i.{$col}";
        $cres = $conn->query($cntSql);
        if ($cres) {
            while ($crow = $cres->fetch_assoc()) {
                $counts[(int) ($crow['grp_id'] ?? 0)] = (int) ($crow['cnt'] ?? 0);
            }
        }
    }

    $sql = "SELECT m.id, m.name, m.code, m.color, m.text_color, m.is_default, m.sort_order, m.status
            FROM `{$table}` m
            WHERE {$whereSql}
            ORDER BY m.is_default DESC, m.sort_order ASC, m.name ASC";
    if ($types !== '') {
        $sql = inquirySqlInterpolate($conn, $sql, $types, $params);
    }
    $res = $conn->query($sql);

    $items = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) ($row['id'] ?? 0);
            $isDef = !empty($row['is_default']) && (int) $row['is_default'] === 1;
            if ($type === 'source_of_inquiry') {
                $items[] = [
                    'id'                => (string) $id,
                    'source_of_inquiry' => (string) ($row['name'] ?? ''),
                ];
            } elseif ($type === 'follow_up_status') {
                $items[] = [
                    'id'              => (string) $id,
                    'followup_status' => (string) ($row['name'] ?? ''),
                    'status_color'    => (string) ($row['color'] ?? ''),
                    'text_color'      => (string) ($row['text_color'] ?? ''),
                    'is_default'      => $isDef ? '1' : '0',
                    'count'           => (int) ($counts[$id] ?? 0),
                ];
            } else {
                // Inquiry status: no code/status; is_default as "0"|"1"
                $items[] = [
                    'id'         => $id,
                    'name'       => (string) ($row['name'] ?? ''),
                    'color'      => (string) ($row['color'] ?? ''),
                    'text_color' => (string) ($row['text_color'] ?? ''),
                    'is_default' => $isDef ? '1' : '0',
                    'count'      => (int) ($counts[$id] ?? 0),
                ];
            }
        }
    }

    return [
        'ok'    => true,
        'error' => '',
        'http'  => 200,
        'items' => $items,
    ];
}
