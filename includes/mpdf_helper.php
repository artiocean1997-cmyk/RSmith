<?php
/**
 * mPDF helpers — PDF generation for letterhead / print documents.
 */

require_once __DIR__ . '/letterhead_helper.php';

/**
 * Ensure Composer + mPDF are available.
 */
function crmMpdfAutoload()
{
    static $ok = null;
    if ($ok !== null) {
        return $ok;
    }
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    if (!is_file($autoload)) {
        $ok = false;
        return false;
    }
    require_once $autoload;
    $ok = class_exists(\Mpdf\Mpdf::class);
    return $ok;
}

/**
 * Create a configured A4 mPDF instance.
 *
 * @param array<string,mixed> $opts
 * @return \Mpdf\Mpdf
 */
function crmCreateMpdf(array $opts = [])
{
    if (!crmMpdfAutoload()) {
        throw new RuntimeException('mPDF is not installed. Run: composer require mpdf/mpdf');
    }

    $root = dirname(__DIR__);
    $tempDir = function_exists('crmModuleUploadDir')
        ? rtrim(crmModuleUploadDir('mpdf_tmp'), '/\\')
        : ($root . '/uploads/mpdf_tmp');
    if (!is_dir($tempDir)) {
        @mkdir($tempDir, 0755, true);
    }

    $marginTop = isset($opts['margin_top']) ? (float) $opts['margin_top'] : 12;
    $marginBottom = isset($opts['margin_bottom']) ? (float) $opts['margin_bottom'] : 14;
    $marginLeft = isset($opts['margin_left']) ? (float) $opts['margin_left'] : 10;
    $marginRight = isset($opts['margin_right']) ? (float) $opts['margin_right'] : 10;
    $marginHeader = isset($opts['margin_header']) ? (float) $opts['margin_header'] : 6;
    $marginFooter = isset($opts['margin_footer']) ? (float) $opts['margin_footer'] : 6;

    $config = [
        'mode' => 'utf-8',
        'format' => $opts['format'] ?? 'A4',
        'margin_left' => $marginLeft,
        'margin_right' => $marginRight,
        'margin_top' => $marginTop,
        'margin_bottom' => $marginBottom,
        'margin_header' => $marginHeader,
        'margin_footer' => $marginFooter,
        'tempDir' => $tempDir,
        'default_font' => 'dejavusans',
    ];

    // Theme font: Arial from Windows (letterhead-style), keep DejaVu for ₹ / Unicode
    $winFonts = 'C:/Windows/Fonts';
    if (is_dir($winFonts) && is_file($winFonts . '/arial.ttf')) {
        try {
            $defaultConfig = (new \Mpdf\Config\ConfigVariables())->getDefaults();
            $fontDirs = $defaultConfig['fontDir'];
            $fontDirs[] = $winFonts;
            $defaultFontConfig = (new \Mpdf\Config\FontVariables())->getDefaults();
            $fontData = $defaultFontConfig['fontdata'];
            $fontData['arial'] = [
                'R' => 'arial.ttf',
                'B' => 'arialbd.ttf',
                'I' => 'ariali.ttf',
                'BI' => 'arialbi.ttf',
            ];
            $config['fontDir'] = $fontDirs;
            $config['fontdata'] = $fontData;
            $config['default_font'] = 'arial';
        } catch (Throwable $e) {
            $config['default_font'] = 'dejavusans';
        }
    }

    $mpdf = new \Mpdf\Mpdf($config);
    $mpdf->SetDisplayMode('fullpage');
    $mpdf->autoScriptToLang = true;
    $mpdf->autoLangToFont = true;

    if (!empty($opts['title'])) {
        $mpdf->SetTitle((string) $opts['title']);
    }
    $mpdf->SetAuthor(function_exists('getCompanyName') ? getCompanyName() : 'R-Smith');
    $mpdf->SetCreator('R-Smith CRM');

    return $mpdf;
}

/**
 * Resolve letterhead mode + content-box margins (letterhead header/footer reserved).
 *
 * Uploaded letterhead PDF is preferred: full page stamped on every generated page
 * so header + footer stay identical when content overflows.
 *
 * @return array<string,mixed>
 */
function crmMpdfResolveLetterhead()
{
    // Defaults match Armor / company letterhead content area
    $defaults = [
        'margin_top' => 48.0,
        'margin_bottom' => 52.0,
        'margin_left' => 12.0,
        'margin_right' => 12.0,
    ];

    $pdfRel = companyLetterheadRel();
    $pdfAbs = '';
    if ($pdfRel !== '' && preg_match('/\.pdf$/i', $pdfRel)) {
        $pdfAbs = letterheadAbsPath($pdfRel);
    }

    $headerRel = getCompanyLetterheadPrintImage(false);
    $footerRel = getCompanyLetterheadFooterImage(false);
    $headerAbs = $headerRel !== '' ? letterheadAbsPath($headerRel) : '';
    $footerAbs = $footerRel !== '' ? letterheadAbsPath($footerRel) : '';

    // Prefer header+footer images in the same left/right box as content (aligned margins)
    if ($headerAbs !== '' && $footerAbs !== '') {
        $margins = ($pdfAbs !== '' ? (crmMpdfLetterheadMarginsFromCache($pdfAbs) ?: $defaults) : $defaults);
        // Side margins must match body content exactly
        $side = isset($margins['margin_left']) ? (float) $margins['margin_left'] : 12.0;
        $contentW = max(100.0, 210.0 - (2.0 * $side));
        // Keep orange+black letterhead rules visible — body start must clear full banner
        // (mPDF header sits below margin_header, so reserve that too)
        $headerMm = crmMpdfImageHeightMm($headerAbs, $contentW);
        $footerMm = crmMpdfImageHeightMm($footerAbs, $contentW);
        $headerGap = 3.0; // margin_header used when applying header image
        $marginTop = max((float) ($margins['margin_top'] ?? 52.0), $headerMm + $headerGap + 2.0);
        $marginBottom = max((float) ($margins['margin_bottom'] ?? 56.0), $footerMm + $headerGap + 2.0);
        return [
            'mode' => 'image_header_footer',
            'path' => $headerAbs,
            'footer_path' => $footerAbs,
            'pdf_path' => $pdfAbs,
            'margin_top' => $marginTop,
            'margin_bottom' => $marginBottom,
            'margin_left' => $side,
            'margin_right' => $side,
            'header_height_mm' => $headerMm,
            'footer_height_mm' => $footerMm,
        ];
    }

    // Fallback: full letterhead PDF page template
    if ($pdfAbs !== '') {
        $margins = crmMpdfLetterheadMarginsFromCache($pdfAbs) ?: $defaults;
        $side = isset($margins['margin_left']) ? (float) $margins['margin_left'] : 12.0;
        $margins['margin_left'] = $side;
        $margins['margin_right'] = $side;
        return array_merge($margins, [
            'mode' => 'pdf_template',
            'path' => $pdfAbs,
            'footer_path' => $footerAbs,
            'header_path' => $headerAbs,
        ]);
    }

    if ($headerAbs !== '') {
        return [
            'mode' => 'image_header',
            'path' => $headerAbs,
            'footer_path' => $footerAbs,
            'margin_top' => 56.0,
            'margin_bottom' => ($footerAbs !== '' ? 48.0 : 14.0),
            'margin_left' => 12.0,
            'margin_right' => 12.0,
        ];
    }

    return array_merge($defaults, [
        'mode' => 'none',
        'margin_top' => 12.0,
        'margin_bottom' => 14.0,
        'path' => '',
        'footer_path' => '',
    ]);
}

/**
 * Image height in mm when scaled to $widthMm (keeps aspect ratio).
 */
function crmMpdfImageHeightMm($absPath, $widthMm)
{
    $absPath = (string) $absPath;
    $widthMm = (float) $widthMm;
    if ($absPath === '' || !is_file($absPath) || $widthMm <= 0) {
        return 0.0;
    }
    $info = @getimagesize($absPath);
    if (!$info || empty($info[0]) || empty($info[1])) {
        return 0.0;
    }
    return ((float) $info[1] / (float) $info[0]) * $widthMm;
}

/**
 * Optional margins JSON beside letterhead PDF: {margin_top,margin_bottom,margin_left,margin_right}.
 *
 * @return array<string,float>|null
 */
function crmMpdfLetterheadMarginsFromCache($pdfAbs)
{
    $json = preg_replace('/\.pdf$/i', '_margins.json', (string) $pdfAbs);
    if ($json === null || $json === '' || !is_file($json)) {
        return null;
    }
    $data = json_decode((string) file_get_contents($json), true);
    if (!is_array($data)) {
        return null;
    }
    $out = [];
    foreach (['margin_top', 'margin_bottom', 'margin_left', 'margin_right'] as $k) {
        if (isset($data[$k]) && is_numeric($data[$k])) {
            $out[$k] = (float) $data[$k];
        }
    }
    return $out === [] ? null : $out;
}

/**
 * Stamp company letterhead onto mPDF (every page when PDF template).
 *
 * @param \Mpdf\Mpdf $mpdf
 * @param array<string,mixed>|null $resolved From crmMpdfResolveLetterhead()
 * @return array<string,mixed>
 */
function crmMpdfApplyLetterhead(\Mpdf\Mpdf $mpdf, $resolved = null)
{
    $lh = is_array($resolved) ? $resolved : crmMpdfResolveLetterhead();
    $mode = (string) ($lh['mode'] ?? 'none');

    $hasFooterImg = !empty($lh['footer_path']) && is_file((string) $lh['footer_path']);

    // Full uploaded letterhead PDF as page background (header + footer on every page).
    // Use ONLY SetDocTemplate — ImportPage+SetPageTemplate on top of it stamped the
    // letterhead (and its watermark) twice, most visible on sparse last pages.
    if ($mode === 'pdf_template' && !empty($lh['path']) && is_file((string) $lh['path'])) {
        try {
            $mpdf->SetDocTemplate((string) $lh['path'], 1);
            return $lh;
        } catch (Throwable $e) {
            // fall through to image header/footer
            $mode = ($hasFooterImg && !empty($lh['header_path'])) ? 'image_header_footer' : 'image_header';
            if (!empty($lh['header_path'])) {
                $lh['path'] = $lh['header_path'];
            }
        }
    }

    // Header/footer images fill the same width as body content (page L/R margins already applied).
    // Do NOT clamp max-height — that clips the orange+black letterhead border rules.
    $hfWrap = 'width:100%;margin:0;padding:0;text-align:center;line-height:0;';
    $hfImg = 'width:100%;height:auto;display:block;border:0;';

    if ($mode === 'image_header_footer'
        && !empty($lh['path']) && is_file((string) $lh['path'])
        && $hasFooterImg
    ) {
        $mpdf->SetHTMLHeader(
            '<div style="' . $hfWrap . '">'
            . '<img src="' . htmlspecialchars((string) $lh['path']) . '" style="' . $hfImg . '" />'
            . '</div>',
            'O',
            true
        );
        $mpdf->SetHTMLFooter(
            '<div style="' . $hfWrap . '">'
            . '<img src="' . htmlspecialchars((string) $lh['footer_path']) . '" style="' . $hfImg . '" />'
            . '</div>',
            'O'
        );
        return $lh;
    }

    if ($mode === 'image_header' && !empty($lh['path']) && is_file((string) $lh['path'])) {
        $mpdf->SetHTMLHeader(
            '<div style="' . $hfWrap . '">'
            . '<img src="' . htmlspecialchars((string) $lh['path']) . '" style="' . $hfImg . '" />'
            . '</div>',
            'O',
            true
        );
        if ($hasFooterImg) {
            $mpdf->SetHTMLFooter(
                '<div style="' . $hfWrap . '">'
                . '<img src="' . htmlspecialchars((string) $lh['footer_path']) . '" style="' . $hfImg . '" />'
                . '</div>',
                'O'
            );
        }
        return $lh;
    }

    if ($hasFooterImg) {
        $mpdf->SetHTMLFooter(
            '<div style="' . $hfWrap . '">'
            . '<img src="' . htmlspecialchars((string) $lh['footer_path']) . '" style="' . $hfImg . 'max-height:46mm;" />'
            . '</div>',
            'O'
        );
        $lh['mode'] = 'footer_only';
        return $lh;
    }

    $lh['mode'] = 'none';
    return $lh;
}

/**
 * Soft company watermark — same asset/size/fade as letterhead body watermark.
 *
 * Letterhead CSS: width ~62%, opacity ~0.07, grayscale, centered.
 *
 * @param \Mpdf\Mpdf $mpdf
 * @param array<string,mixed> $opts alpha|width_mm
 */
function crmMpdfApplyLogoWatermark(\Mpdf\Mpdf $mpdf, array $opts = [])
{
    if (!function_exists('ensureCompanyLetterheadWatermarkImage')) {
        require_once __DIR__ . '/letterhead_helper.php';
    }
    $rel = ensureCompanyLetterheadWatermarkImage(false);
    if ($rel === '') {
        $rel = companyLetterheadWatermarkSourceRel();
    }
    $abs = $rel !== '' ? letterheadAbsPath($rel) : '';
    if ($abs === '') {
        return;
    }
    // Match letterhead .lh-watermark img { opacity: .07 }
    $alpha = isset($opts['alpha']) ? (float) $opts['alpha'] : 0.11;
    if ($alpha <= 0) {
        $alpha = 0.11;
    }
    if ($alpha > 0.35) {
        $alpha = 0.35;
    }
    // ~62% of A4 content width (210 − 12 − 12 ≈ 186mm) → ~115mm
    $widthMm = isset($opts['width_mm']) ? (float) $opts['width_mm'] : 115.0;
    if ($widthMm < 40) {
        $widthMm = 115.0;
    }
    try {
        $info = @getimagesize($abs);
        $hMm = 0.0;
        if ($info && !empty($info[0]) && !empty($info[1])) {
            $hMm = ((float) $info[1] / (float) $info[0]) * $widthMm;
        }
        $size = $hMm > 0 ? [$widthMm, $hMm] : [$widthMm, 0];
        $mpdf->SetWatermarkImage($abs, $alpha, $size, 'P');
        $mpdf->showWatermarkImage = true;
        $mpdf->watermarkImgBehind = true;
    } catch (Throwable $e) {
        // Ignore watermark failures — document still prints
    }
}

/**
 * Convert common web paths in HTML to filesystem paths mPDF can read.
 */
function crmMpdfLocalizeHtml($html)
{
    $html = (string) $html;
    $root = str_replace('\\', '/', dirname(__DIR__));

    // app_url style absolute paths → file paths
    if (function_exists('app_url')) {
        $base = rtrim(str_replace('\\', '/', (string) app_url('')), '/');
        if ($base !== '' && $base !== '/') {
            $html = preg_replace_callback(
                '/(?:src|href)=["\']' . preg_quote($base, '/') . '\/([^"\']+)["\']/i',
                static function ($m) use ($root) {
                    $rel = ltrim(str_replace('\\', '/', urldecode($m[1])), '/');
                    $rel = preg_replace('/\?.*$/', '', $rel);
                    return 'src="' . $root . '/' . $rel . '"';
                },
                $html
            );
        }
    }

    // /RSmith/assets/... or /assets/...
    $html = preg_replace_callback(
        '/(?:src|href)=["\'](?:\/RSmith\/|\/)?(assets\/[^"\'?]+)(?:\?[^"\']*)?["\']/i',
        static function ($m) use ($root) {
            return 'src="' . $root . '/' . ltrim($m[1], '/') . '"';
        },
        $html
    );

    return $html;
}

/**
 * Compact CSS for quotation / sales-order style print PDFs.
 */
function crmMpdfPrintCss()
{
    return '
      body { font-family: dejavusans, sans-serif; font-size: 9.5pt; color: #111; }
      .quo-print { width: 100%; }
      .quo-letterhead { width: 100%; margin: 0 0 6px; padding: 0; text-align: center; }
      .quo-letterhead img { width: 100%; height: auto; }
      .quo-header { width: 100%; margin-bottom: 6px; }
      .quo-company-name { font-size: 13pt; font-weight: 700; color: #ea5e20; }
      .quo-company-info { font-size: 8pt; line-height: 1.35; color: #333; }
      .quo-title-bar {
        background: #0F172A; color: #fff; font-weight: 700; text-align: center;
        padding: 7px 8px; margin: 0 0 8px; font-size: 11pt; letter-spacing: 1px;
        text-transform: uppercase;
      }
      .quo-meta-row { width: 100%; margin-bottom: 7px; }
      .quo-meta-box {
        display: inline-block; width: 32%; vertical-align: top;
        border: 1px solid #d1d5db; padding: 5px 6px; text-align: center;
      }
      .quo-meta-box.is-total { border-color: #ea5e20; background: #fff7ed; }
      .quo-meta-label { font-size: 7.5pt; color: #64748b; text-transform: uppercase; }
      .quo-meta-value { font-size: 10pt; font-weight: 700; }
      .quo-info-row, .quo-addr-row { width: 100%; margin-bottom: 7px; }
      .quo-info-box, .quo-addr-box {
        display: inline-block; width: 48.5%; vertical-align: top;
        border: 1px solid #d1d5db; padding: 6px 7px; box-sizing: border-box;
      }
      .quo-info-box-title, .quo-addr-title {
        font-weight: 700; margin-bottom: 3px; font-size: 9pt; color: #0F172A;
      }
      .quo-info-line, .quo-addr-text { font-size: 8.5pt; line-height: 1.35; }
      table.quo-items-table { width: 100%; border-collapse: collapse; margin: 6px 0; font-size: 8pt; }
      table.quo-items-table th, table.quo-items-table td {
        border: 1px solid #cbd5e1; padding: 4px 4px; vertical-align: top;
      }
      table.quo-items-table th { background: #0F172A; color: #fff; font-weight: 700; }
      .text-right { text-align: right; }
      .text-center { text-align: center; }
      .quo-totals { width: 100%; text-align: right; margin-top: 4px; }
      .quo-totals table { margin-left: auto; border-collapse: collapse; }
      .quo-totals td { padding: 3px 6px; font-size: 9pt; }
      .quo-totals .lbl { text-align: right; color: #444; }
      .quo-totals .val { text-align: right; font-weight: 700; min-width: 70px; }
      .quo-totals tr.grand td { background: #0F172A; color: #fff; font-size: 10pt; }
      .quo-section { margin-top: 8px; }
      .quo-section-title { font-weight: 700; font-size: 9.5pt; margin-bottom: 2px; }
      .quo-section-body { font-size: 8.5pt; line-height: 1.4; }
      .quo-footer { margin-top: 14px; width: 100%; }
      .quo-footer-left { float: left; font-size: 7.5pt; color: #666; width: 48%; }
      .quo-sign-box { float: right; width: 45mm; text-align: center; }
      .quo-sign-line { border-top: 1px solid #111; padding-top: 4px; font-size: 8.5pt; font-weight: 700; }
      .no-print, .print-actions { display: none; }
    ';
}

/**
 * Write HTML to PDF and send to browser.
 *
 * @param string $html Inner HTML (body content)
 * @param string $filename Download / inline filename
 * @param array<string,mixed> $opts
 */
function crmMpdfOutputHtml($html, $filename = 'document.pdf', array $opts = [])
{
    $dest = strtoupper((string) ($opts['dest'] ?? 'I')); // I=inline D=download S=string F=file
    $useLetterhead = !array_key_exists('letterhead', $opts) || !empty($opts['letterhead']);

    $lh = $useLetterhead ? crmMpdfResolveLetterhead() : ['mode' => 'none'];
    $mode = (string) ($lh['mode'] ?? 'none');

    // Content box sits between letterhead header + footer on every page
    $marginTop = isset($opts['margin_top'])
        ? (float) $opts['margin_top']
        : (float) ($lh['margin_top'] ?? 10.0);
    $marginBottom = isset($opts['margin_bottom'])
        ? (float) $opts['margin_bottom']
        : (float) ($lh['margin_bottom'] ?? 12.0);
    $marginLeft = isset($opts['margin_left'])
        ? (float) $opts['margin_left']
        : (float) ($lh['margin_left'] ?? 10.0);
    $marginRight = isset($opts['margin_right'])
        ? (float) $opts['margin_right']
        : (float) ($lh['margin_right'] ?? 10.0);

    if ($mode === 'none' && !$useLetterhead) {
        $marginTop = isset($opts['margin_top']) ? (float) $opts['margin_top'] : 10.0;
        $marginBottom = isset($opts['margin_bottom']) ? (float) $opts['margin_bottom'] : 12.0;
        $marginLeft = isset($opts['margin_left']) ? (float) $opts['margin_left'] : 10.0;
        $marginRight = isset($opts['margin_right']) ? (float) $opts['margin_right'] : 10.0;
    }

    $mpdf = crmCreateMpdf([
        'title' => $opts['title'] ?? pathinfo($filename, PATHINFO_FILENAME),
        'margin_top' => $marginTop,
        'margin_bottom' => $marginBottom,
        'margin_left' => $marginLeft,
        'margin_right' => $marginRight,
        // Small top/bottom pad so letterhead border rules are not clipped
        'margin_header' => in_array($mode, ['image_header', 'image_header_footer'], true) ? 3.0 : 0.0,
        'margin_footer' => in_array($mode, ['image_header', 'image_header_footer', 'footer_only'], true) ? 3.0 : 0.0,
    ]);

    if ($useLetterhead && $mode !== 'none') {
        $lh = crmMpdfApplyLetterhead($mpdf, $lh);
        $mode = (string) ($lh['mode'] ?? $mode);
    }

    // Soft logo watermark for header-image letterhead only.
    // Full PDF letterhead already includes its own watermark — applying again doubles it.
    $wantWm = !array_key_exists('watermark', $opts) || !empty($opts['watermark']);
    if ($wantWm && $useLetterhead && $mode !== 'pdf_template' && $mode !== 'none') {
        crmMpdfApplyLogoWatermark($mpdf);
    }

    $css = (string) ($opts['css'] ?? crmMpdfPrintCss());
    $html = crmMpdfLocalizeHtml($html);

    $needLimit = strlen($html) * 2;
    if ((int) ini_get('pcre.backtrack_limit') < $needLimit) {
        @ini_set('pcre.backtrack_limit', (string) $needLimit);
    }

    $mpdf->WriteHTML('<style>' . $css . '</style>', \Mpdf\HTMLParserMode::HEADER_CSS);
    $mpdf->WriteHTML($html, \Mpdf\HTMLParserMode::HTML_BODY);

    if ($dest === 'S') {
        return $mpdf->Output($filename, \Mpdf\Output\Destination::STRING_RETURN);
    }
    if ($dest === 'F') {
        $path = (string) ($opts['file'] ?? $filename);
        $mpdf->Output($path, \Mpdf\Output\Destination::FILE);
        return $path;
    }
    if ($dest === 'D') {
        $mpdf->Output($filename, \Mpdf\Output\Destination::DOWNLOAD);
        exit;
    }
    $mpdf->Output($filename, \Mpdf\Output\Destination::INLINE);
    exit;
}

/**
 * Generate / download company letterhead PDF via mPDF (Armor HTML fallback).
 */
function crmMpdfOutputLetterhead(array $opts = [])
{
    require_once __DIR__ . '/letterhead_layout.php';

    // Prefer uploaded letterhead PDF as-is
    $uploadedRel = companyLetterheadRel();
    if ($uploadedRel !== '' && preg_match('/\.pdf$/i', $uploadedRel)) {
        $abs = letterheadAbsPath($uploadedRel);
        if ($abs !== '') {
            $dest = strtoupper((string) ($opts['dest'] ?? 'I'));
            $filename = (string) ($opts['filename'] ?? 'RSmith-Letterhead.pdf');
            if ($dest === 'D') {
                header('Content-Type: application/pdf');
                header('Content-Length: ' . (string) filesize($abs));
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                readfile($abs);
                exit;
            }
            if ($dest === 'S') {
                return file_get_contents($abs);
            }
            if ($dest === 'F') {
                $path = (string) ($opts['file'] ?? $filename);
                copy($abs, $path);
                return $path;
            }
            header('Content-Type: application/pdf');
            header('Content-Length: ' . (string) filesize($abs));
            header('Content-Disposition: inline; filename="' . $filename . '"');
            readfile($abs);
            exit;
        }
    }

    $html = renderLetterheadPageHtml(
        '<p style="margin:0;padding-top:40mm;">&nbsp;</p>',
        ['toolbar' => false, 'title' => 'R-Smith Letterhead', 'auto_print' => false]
    );
    // Strip outer chrome — keep body sheet only for mPDF
    if (preg_match('/<div class="lh-sheet">(.*)<\/div>\s*(?:<script|$)/s', $html, $m)) {
        $body = $m[1];
    } else {
        $body = $html;
    }
    $body = crmMpdfLocalizeHtml($body);

    $css = '
      body{font-family:dejavusans,sans-serif;color:#111}
      .lh-header{padding:0}
      .lh-top{width:100%}
      .lh-logo{max-width:46mm;max-height:22mm}
      .lh-title{text-align:center;font-size:16pt;font-weight:700;color:#ea5e20;text-transform:uppercase}
      .lh-info-right{text-align:right;font-size:9pt}
      .lh-addr-static{font-size:8.5pt;margin-top:3px}
      .lh-rule-brand{height:2px;background:#ea5e20;margin-top:6px}
      .lh-rule-black{height:3px;background:#111;margin-top:2px}
      .lh-body{min-height:140mm;position:relative}
      .lh-watermark{position:absolute;left:0;right:0;top:30mm;text-align:center;z-index:0}
      .lh-watermark img{width:55%;opacity:0.09}
      .lh-content{position:relative;z-index:1}
      .lh-footer{margin-top:20mm;text-align:right}
      .lh-sign-block{width:70mm;margin-left:auto;text-align:center}
      .lh-sign-for{font-size:10pt;font-weight:700}
      .lh-sign-img{max-width:34mm;max-height:11mm}
      .lh-sign-line{border-top:1.5px solid #111;margin:4px 0}
      .lh-sign-label{font-size:10pt;font-weight:700;color:#1a237e}
      .lh-footer-border{border-top:2px solid #ea5e20;margin-bottom:6px}
    ';

    return crmMpdfOutputHtml($body, (string) ($opts['filename'] ?? 'RSmith-Letterhead.pdf'), [
        'dest' => $opts['dest'] ?? 'I',
        'file' => $opts['file'] ?? null,
        'title' => 'R-Smith Letterhead',
        'letterhead' => false,
        'css' => $css,
    ]);
}
