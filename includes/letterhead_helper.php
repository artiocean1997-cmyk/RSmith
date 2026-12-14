<?php
/**
 * Company letterhead helpers for print / PDF documents.
 */

if (!function_exists('getCompanyLetterhead')) {
    require_once __DIR__ . '/settings.php';
}

/**
 * True when PHP exec() is available (not disabled on shared hosts).
 */
function letterheadCanExec()
{
    if (!function_exists('exec')) {
        return false;
    }
    $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
    return !in_array('exec', $disabled, true);
}

/**
 * Run a shell command via exec when allowed; otherwise return false.
 *
 * @param string $cmd
 * @param array|null $outLines
 * @param int|null $code
 * @return bool
 */
function letterheadSafeExec($cmd, &$outLines = null, &$code = null)
{
    $outLines = [];
    $code = 1;
    if (!letterheadCanExec()) {
        return false;
    }
    @exec($cmd, $outLines, $code);
    return true;
}

/**
 * Absolute filesystem path for a project-relative asset, or ''.
 */
function letterheadAbsPath($rel)
{
    $rel = ltrim(str_replace('\\', '/', (string) $rel), '/');
    if ($rel === '' || strpos($rel, '..') !== false) {
        return '';
    }
    $abs = dirname(__DIR__) . '/' . $rel;
    return is_file($abs) ? $abs : '';
}

/**
 * Relative path to uploaded company letterhead (PDF or legacy image), or ''.
 */
function companyLetterheadRel()
{
    $rel = trim((string) getCompanyLetterhead());
    return letterheadAbsPath($rel) !== '' ? ltrim(str_replace('\\', '/', $rel), '/') : '';
}

/**
 * True when configured letterhead is a PDF.
 */
function companyLetterheadIsPdf()
{
    $rel = companyLetterheadRel();
    return $rel !== '' && (bool) preg_match('/\.pdf$/i', $rel);
}

/**
 * Find Chrome/Edge binary for headless capture.
 */
function letterheadFindBrowser()
{
    $candidates = [
        'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
        'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe',
        'C:\\Program Files\\Microsoft\\Edge\\Application\\msedge.exe',
        'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
    ];
    foreach ($candidates as $c) {
        if (is_file($c)) {
            return $c;
        }
    }
    return '';
}

/**
 * Companion PNG path derived from letterhead PDF (for HTML prints).
 */
function companyLetterheadBannerRel($pdfRel = null)
{
    $pdfRel = $pdfRel !== null ? $pdfRel : companyLetterheadRel();
    $pdfRel = ltrim(str_replace('\\', '/', (string) $pdfRel), '/');
    if ($pdfRel === '' || !preg_match('/\.pdf$/i', $pdfRel)) {
        return '';
    }
    return preg_replace('/\.pdf$/i', '_print_banner.png', $pdfRel);
}

/**
 * Rasterize first page of letterhead PDF → PNG banner used by HTML prints.
 * Returns relative PNG path or '' on failure.
 *
 * @param bool        $force          Regenerate even if banner is newer
 * @param string|null $pdfRelOverride Use this PDF path instead of settings cache
 */
function ensureCompanyLetterheadBanner($force = false, $pdfRelOverride = null)
{
    $pdfRel = $pdfRelOverride !== null
        ? ltrim(str_replace('\\', '/', (string) $pdfRelOverride), '/')
        : companyLetterheadRel();
    if ($pdfRel === '') {
        return '';
    }
    if (!preg_match('/\.pdf$/i', $pdfRel)) {
        return letterheadAbsPath($pdfRel) !== '' ? $pdfRel : '';
    }
    if (letterheadAbsPath($pdfRel) === '') {
        return '';
    }

    $bannerRel = companyLetterheadBannerRel($pdfRel);
    $root = dirname(__DIR__);
    $bannerAbs = $root . '/' . $bannerRel;
    $pdfAbs = letterheadAbsPath($pdfRel);
    if ($pdfAbs === '') {
        return '';
    }

    if (!$force && is_file($bannerAbs) && filemtime($bannerAbs) >= filemtime($pdfAbs) && filesize($bannerAbs) > 8000) {
        return $bannerRel;
    }

    $node = '';
    foreach (['C:\\Program Files\\nodejs\\node.exe', 'C:\\Program Files (x86)\\nodejs\\node.exe', 'node'] as $cand) {
        if ($cand === 'node') {
            $node = 'node';
            break;
        }
        if (is_file($cand)) {
            $node = $cand;
            break;
        }
    }
    $script = $root . '/tools/letterhead_raster/raster.js';
    if ($node === '' || !is_file($script) || !letterheadCanExec()) {
        return is_file($bannerAbs) ? $bannerRel : '';
    }

    // Scan top of page and trim whitespace so print header has no huge blank gap
    $cmd = '"' . $node . '" "' . $script . '" "' . $pdfAbs . '" "' . $bannerAbs . '" 0.40';
    $outLines = [];
    $code = 1;
    if (!letterheadSafeExec($cmd, $outLines, $code)) {
        return is_file($bannerAbs) ? $bannerRel : '';
    }

    if ($code !== 0 || !is_file($bannerAbs) || filesize($bannerAbs) < 2000) {
        return is_file($bannerAbs) && filesize($bannerAbs) > 2000 ? $bannerRel : '';
    }

    return $bannerRel;
}

/**
 * Relative path for HTML <img> letterhead on print pages (PDF→banner or image).
 */
function getCompanyLetterheadPrintImage($forceRefresh = false)
{
    $rel = companyLetterheadRel();
    if ($rel === '') {
        return '';
    }
    if (preg_match('/\.pdf$/i', $rel)) {
        return ensureCompanyLetterheadBanner($forceRefresh);
    }
    return $rel;
}

/**
 * Source logo used on Armor / uploaded letterhead watermark (same asset as letterhead).
 */
function companyLetterheadWatermarkSourceRel()
{
    $root = dirname(__DIR__);
    $preferred = 'assets/uploads/logo/rsmith-logo-letterhead.png';
    if (is_file($root . '/' . $preferred)) {
        return $preferred;
    }
    if (!function_exists('getCompanyLogo')) {
        require_once __DIR__ . '/settings.php';
    }
    $rel = trim((string) getCompanyLogo());
    if ($rel !== '' && is_file($root . '/' . ltrim(str_replace('\\', '/', $rel), '/'))) {
        return ltrim(str_replace('\\', '/', $rel), '/');
    }
    $settings = getCompanySettings();
    foreach (['login_logo', 'dashboard_logo', 'company_logo'] as $k) {
        $cand = trim((string) ($settings[$k] ?? ''));
        if ($cand !== '' && is_file($root . '/' . ltrim(str_replace('\\', '/', $cand), '/'))) {
            return ltrim(str_replace('\\', '/', $cand), '/');
        }
    }
    return '';
}

/**
 * Grayscale watermark PNG matching letterhead look (cached beside source logo).
 *
 * @return string Relative path or ''
 */
function ensureCompanyLetterheadWatermarkImage($force = false)
{
    $srcRel = companyLetterheadWatermarkSourceRel();
    if ($srcRel === '') {
        return '';
    }
    $root = dirname(__DIR__);
    $srcAbs = $root . '/' . $srcRel;
    $outRel = preg_replace('/\.(png|jpe?g|gif|webp)$/i', '_watermark.png', $srcRel);
    if ($outRel === null || $outRel === $srcRel) {
        $outRel = 'assets/uploads/logo/letterhead_watermark.png';
    }
    $outAbs = $root . '/' . $outRel;

    if (!$force && is_file($outAbs) && is_file($srcAbs)
        && filemtime($outAbs) >= filemtime($srcAbs) && filesize($outAbs) > 1000) {
        return $outRel;
    }

    if (!function_exists('imagecreatefrompng')) {
        return $srcRel; // GD missing — use color logo
    }

    $raw = @file_get_contents($srcAbs);
    if ($raw === false || $raw === '') {
        return $srcRel;
    }
    $src = @imagecreatefromstring($raw);
    if (!$src) {
        return $srcRel;
    }
    imagealphablending($src, true);
    imagesavealpha($src, true);
    // Same look as letterhead CSS: filter: grayscale(1) + soft fade via mPDF alpha
    if (function_exists('imagefilter')) {
        @imagefilter($src, IMG_FILTER_GRAYSCALE);
        @imagefilter($src, IMG_FILTER_BRIGHTNESS, 28);
    }
    @mkdir(dirname($outAbs), 0755, true);
    imagepng($src, $outAbs, 6);
    imagedestroy($src);

    return is_file($outAbs) ? $outRel : $srcRel;
}

/**
 * Soft logo watermark HTML for browser print pages (Inward / Dispatch / Packing).
 * Matches letterhead: ~62% width, grayscale fade, centered.
 */
function renderCompanyPrintWatermarkHtml(array $opts = [])
{
    $class = trim((string) ($opts['class'] ?? 'crm-print-watermark'));
    $rel = ensureCompanyLetterheadWatermarkImage(false);
    if ($rel === '') {
        $rel = companyLetterheadWatermarkSourceRel();
    }
    $abs = letterheadAbsPath($rel);
    if ($abs === '') {
        return '';
    }
    if (function_exists('letterheadPublicUrl')) {
        $url = letterheadPublicUrl($rel);
    } elseif (function_exists('app_url')) {
        $url = app_url($rel);
    } else {
        $url = '/' . ltrim($rel, '/');
    }
    $url .= (strpos($url, '?') === false ? '?' : '&') . 'v=' . (string) (@filemtime($abs) ?: time());

    return '<div class="' . htmlspecialchars($class) . '" aria-hidden="true">'
        . '<img src="' . htmlspecialchars($url) . '" alt="">'
        . '</div>';
}

/**
 * HTML snippet for print document letterhead header.
 * Uses uploaded company letterhead when present; otherwise empty string (caller fallback).
 */
function renderCompanyPrintLetterheadHtml(array $opts = [])
{
    $class = trim((string) ($opts['class'] ?? 'quo-letterhead'));
    $imgClass = trim((string) ($opts['img_class'] ?? ''));
    $force = !empty($opts['force_refresh']);

    $imgRel = getCompanyLetterheadPrintImage($force);
    if ($imgRel === '') {
        return '';
    }

    $abs = dirname(__DIR__) . '/' . $imgRel;
    if (function_exists('letterheadPublicUrl')) {
        $url = letterheadPublicUrl($imgRel);
    } elseif (function_exists('app_url')) {
        $url = app_url($imgRel);
    } else {
        $url = '/' . ltrim($imgRel, '/');
    }
    // Ensure /RSmith (or app folder) prefix when APP_BASE is empty in odd SAPI contexts
    if ($url !== '' && isset($url[0]) && $url[0] === '/' && strpos($url, '/assets/') === 0) {
        $folder = basename(dirname(__DIR__));
        if ($folder !== '' && $folder !== 'htdocs' && $folder !== 'www') {
            $url = '/' . $folder . $url;
        }
    }
    $url .= (strpos($url, '?') === false ? '?' : '&') . 'v=' . (string) (@filemtime($abs) ?: time());

    $imgAttr = $imgClass !== '' ? ' class="' . htmlspecialchars($imgClass) . '"' : '';
    return '<div class="' . htmlspecialchars($class) . '">'
        . '<img src="' . htmlspecialchars($url) . '" alt="Letterhead"' . $imgAttr . '>'
        . '</div>';
}

/**
 * Companion footer PNG path derived from letterhead PDF.
 */
function companyLetterheadFooterBannerRel($pdfRel = null)
{
    $pdfRel = $pdfRel !== null ? $pdfRel : companyLetterheadRel();
    $pdfRel = ltrim(str_replace('\\', '/', (string) $pdfRel), '/');
    if ($pdfRel === '' || !preg_match('/\.pdf$/i', $pdfRel)) {
        return '';
    }
    return preg_replace('/\.pdf$/i', '_print_footer.png', $pdfRel);
}

/**
 * Rasterize letterhead PDF bottom band → footer PNG (signature / authorised signatory).
 *
 * @param bool        $force
 * @param string|null $pdfRelOverride
 * @return string Relative PNG path or ''
 */
function ensureCompanyLetterheadFooterBanner($force = false, $pdfRelOverride = null)
{
    $pdfRel = $pdfRelOverride !== null
        ? ltrim(str_replace('\\', '/', (string) $pdfRelOverride), '/')
        : companyLetterheadRel();
    if ($pdfRel === '' || !preg_match('/\.pdf$/i', $pdfRel) || letterheadAbsPath($pdfRel) === '') {
        return '';
    }

    $footerRel = companyLetterheadFooterBannerRel($pdfRel);
    $root = dirname(__DIR__);
    $footerAbs = $root . '/' . $footerRel;
    $pdfAbs = letterheadAbsPath($pdfRel);
    if ($pdfAbs === '') {
        return '';
    }

    if (!$force && is_file($footerAbs) && filemtime($footerAbs) >= filemtime($pdfAbs) && filesize($footerAbs) > 4000) {
        return $footerRel;
    }

    $node = '';
    foreach (['C:\\Program Files\\nodejs\\node.exe', 'C:\\Program Files (x86)\\nodejs\\node.exe', 'node'] as $cand) {
        if ($cand === 'node') {
            $node = 'node';
            break;
        }
        if (is_file($cand)) {
            $node = $cand;
            break;
        }
    }
    $script = $root . '/tools/letterhead_raster/footer_raster.js';
    if ($node === '' || !is_file($script) || !letterheadCanExec()) {
        return is_file($footerAbs) ? $footerRel : '';
    }

    $cmd = '"' . $node . '" "' . $script . '" "' . $pdfAbs . '" "' . $footerAbs . '" 0.20';
    $outLines = [];
    $code = 1;
    if (!letterheadSafeExec($cmd, $outLines, $code)) {
        return is_file($footerAbs) ? $footerRel : '';
    }

    if ($code !== 0 || !is_file($footerAbs) || filesize($footerAbs) < 2000) {
        return is_file($footerAbs) && filesize($footerAbs) > 2000 ? $footerRel : '';
    }

    return $footerRel;
}

/**
 * Relative path for print/PDF footer image.
 */
function getCompanyLetterheadFooterImage($forceRefresh = false)
{
    $rel = companyLetterheadRel();
    if ($rel === '' || !preg_match('/\.pdf$/i', $rel)) {
        return '';
    }
    return ensureCompanyLetterheadFooterBanner($forceRefresh);
}

/**
 * HTML snippet for letterhead footer on print pages.
 */
function renderCompanyPrintLetterheadFooterHtml(array $opts = [])
{
    $class = trim((string) ($opts['class'] ?? 'quo-letterhead-footer'));
    $force = !empty($opts['force_refresh']);
    $imgRel = getCompanyLetterheadFooterImage($force);
    if ($imgRel === '') {
        return '';
    }

    $abs = dirname(__DIR__) . '/' . $imgRel;
    if (function_exists('letterheadPublicUrl')) {
        $url = letterheadPublicUrl($imgRel);
    } elseif (function_exists('app_url')) {
        $url = app_url($imgRel);
    } else {
        $url = '/' . ltrim($imgRel, '/');
    }
    if ($url !== '' && isset($url[0]) && $url[0] === '/' && strpos($url, '/assets/') === 0) {
        $folder = basename(dirname(__DIR__));
        if ($folder !== '' && $folder !== 'htdocs' && $folder !== 'www') {
            $url = '/' . $folder . $url;
        }
    }
    $url .= (strpos($url, '?') === false ? '?' : '&') . 'v=' . (string) (@filemtime($abs) ?: time());

    return '<div class="' . htmlspecialchars($class) . '">'
        . '<img src="' . htmlspecialchars($url) . '" alt="Letterhead footer">'
        . '</div>';
}

/**
 * Companion margins JSON path for letterhead PDF content box.
 */
function companyLetterheadMarginsRel($pdfRel = null)
{
    $pdfRel = $pdfRel !== null ? $pdfRel : companyLetterheadRel();
    $pdfRel = ltrim(str_replace('\\', '/', (string) $pdfRel), '/');
    if ($pdfRel === '' || !preg_match('/\.pdf$/i', $pdfRel)) {
        return '';
    }
    return preg_replace('/\.pdf$/i', '_margins.json', $pdfRel);
}

/**
 * Ensure content-box margins JSON exists beside letterhead PDF (for mPDF).
 * Header/footer of the letterhead stay clear on every page.
 *
 * @param string|null $pdfRelOverride
 * @return string Relative JSON path or ''
 */
function ensureCompanyLetterheadMargins($pdfRelOverride = null)
{
    $pdfRel = $pdfRelOverride !== null
        ? ltrim(str_replace('\\', '/', (string) $pdfRelOverride), '/')
        : companyLetterheadRel();
    if ($pdfRel === '' || !preg_match('/\.pdf$/i', $pdfRel) || letterheadAbsPath($pdfRel) === '') {
        return '';
    }
    $jsonRel = companyLetterheadMarginsRel($pdfRel);
    if ($jsonRel === '') {
        return '';
    }
    $jsonAbs = dirname(__DIR__) . '/' . $jsonRel;
    if (is_file($jsonAbs)) {
        return $jsonRel;
    }
    // Top margin must clear full header banner (incl. orange+black rules)
    $payload = json_encode([
        'margin_top' => 52,
        'margin_bottom' => 56,
        'margin_left' => 12,
        'margin_right' => 12,
    ], JSON_PRETTY_PRINT);
    @file_put_contents($jsonAbs, $payload !== false ? $payload : '{}');
    return is_file($jsonAbs) ? $jsonRel : '';
}

/**
 * Delete companion banner when letterhead PDF is removed/replaced.
 */
function removeCompanyLetterheadBanner($pdfRel)
{
    $bannerRel = companyLetterheadBannerRel($pdfRel);
    $root = dirname(__DIR__);
    if ($bannerRel !== '') {
        $abs = $root . '/' . $bannerRel;
        if (is_file($abs)) {
            @unlink($abs);
        }
    }
    $footerRel = companyLetterheadFooterBannerRel($pdfRel);
    if ($footerRel !== '') {
        $fAbs = $root . '/' . $footerRel;
        if (is_file($fAbs)) {
            @unlink($fAbs);
        }
    }
    $marginsRel = companyLetterheadMarginsRel($pdfRel);
    if ($marginsRel !== '') {
        $mAbs = $root . '/' . $marginsRel;
        if (is_file($mAbs)) {
            @unlink($mAbs);
        }
    }
}
