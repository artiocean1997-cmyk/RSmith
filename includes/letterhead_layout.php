<?php
/**
 * Armor-style A4 letterhead — logo + brand color from Company Settings.
 */

function letterheadBrandColor()
{
    if (!function_exists('getCompanySettings')) {
        require_once __DIR__ . '/settings.php';
    }
    $s = getCompanySettings();
    $c = trim((string) ($s['brand_color'] ?? ''));
    if ($c === '' || !preg_match('/^#[0-9A-Fa-f]{6}$/', $c)) {
        // Derive from dashboard logo when possible
        if (function_exists('extractBrandColorFromLogo')) {
            $logo = (string) ($s['dashboard_logo'] ?? $s['login_logo'] ?? '');
            $abs = dirname(__DIR__) . '/' . ltrim($logo, '/');
            if ($logo !== '' && is_file($abs)) {
                $got = extractBrandColorFromLogo($abs);
                if (is_string($got) && preg_match('/^#[0-9A-Fa-f]{6}$/', $got)) {
                    return $got;
                }
            }
        }
        return '#ea5e20';
    }
    return strtolower($c);
}

function letterheadPublicUrl($relPath)
{
    $relPath = ltrim(str_replace('\\', '/', (string) $relPath), '/');
    if (PHP_SAPI !== 'cli' && function_exists('app_url')) {
        $u = app_url($relPath);
        if (defined('APP_BASE_URL') && APP_BASE_URL === '') {
            $folder = basename(dirname(__DIR__));
            if ($folder !== '' && strpos($u, '/' . $folder . '/') !== 0) {
                return '/' . $folder . '/' . $relPath;
            }
        }
        return $u;
    }
    return '/' . basename(dirname(__DIR__)) . '/' . $relPath;
}

/**
 * @return array<string,mixed>
 */
function letterheadLayoutContext()
{
    if (!function_exists('getCompanySettings')) {
        require_once __DIR__ . '/settings.php';
    }
    $s = getCompanySettings();
    $root = dirname(__DIR__);

    $logoWhite = 'assets/uploads/logo/rsmith-logo-letterhead.png';
    $logo = $logoWhite;
    if (!is_file($root . '/' . $logoWhite)) {
        $logo = trim((string) ($s['login_logo'] ?? $s['dashboard_logo'] ?? ''));
        if ($logo === '' || !is_file($root . '/' . ltrim($logo, '/'))) {
            $logo = 'assets/uploads/logo/login_logo_1796731757_830.png';
        }
    }

    $signature = 'assets/uploads/logo/rsmith-signature.png';
    if (!is_file($root . '/' . $signature)) {
        $signature = '';
    }

    // Defaults from R-Smith letter pad — GST + address on right; no PAN/CIN
    $defaults = [
        'legal_name' => 'R-SMITH KITCHEN EQUIPMENTS PRIVATE LIMITED',
        'right'      => [
            'GSTIN : 24AAOCR9116K1ZX',
        ],
        'address'    => 'Samarat Industrial Area, Main Road, Street No. 24, Behind Gondal Road Jakat Naka, Rajkot (Guj.) India.',
    ];

    $displayName = trim((string) ($s['company_name'] ?? ''));
    if ($displayName !== '' && strcasecmp($displayName, 'Ocean CRM') !== 0) {
        $defaults['legal_name'] = strtoupper($displayName);
    }

    $headerRaw = trim((string) ($s['header_details'] ?? ''));
    if ($headerRaw !== '') {
        $lines = preg_split('/\r\n|\r|\n/', $headerRaw) ?: [];
        $lines = array_values(array_filter(array_map('trim', $lines), static fn($l) => $l !== ''));
        $right = [];
        foreach ($lines as $line) {
            $u = strtoupper($line);
            // Skip PAN / CIN and empty contact placeholders
            if (preg_match('/^(PAN|CIN)\b/i', $line)) {
                continue;
            }
            if (preg_match('/^(Mobile|Phone|Email|Website|Web)\b/i', $line)
                || strpos($line, '@') !== false
                || preg_match('/^\+?\d[\d\s\-]{7,}$/', $line)
            ) {
                continue;
            }
            if (preg_match('/^(TAN|MSME|IEC)\b/i', $line)) {
                continue;
            }
            if (stripos($line, 'GST') === 0 && stripos($line, 'GSTIN') !== 0) {
                $line = preg_replace('/^GST\s*(No\.?|:)?\s*/i', 'GSTIN : ', $line);
            }
            if (preg_match('/[:：]\s*[—\-–—]*\s*$/u', $line)) {
                continue;
            }
            $right[] = $line;
        }
        if ($right !== []) {
            $defaults['right'] = $right;
        }
    }

    $footerRaw = trim((string) ($s['footer_details'] ?? ''));
    if ($footerRaw !== '') {
        $defaults['address'] = preg_replace('/\s+/', ' ', str_replace(["\r\n", "\r", "\n"], ', ', $footerRaw));
    }

    return [
        'brand'      => letterheadBrandColor(),
        'logo'       => $logo,
        'signature'  => $signature,
        'legal_name' => $defaults['legal_name'],
        'right'      => $defaults['right'],
        'address'    => $defaults['address'],
    ];
}

/**
 * Render Armor-style letterhead (theme = company brand_color + logo).
 */
function renderLetterheadPageHtml($bodyHtml = '', array $opts = [])
{
    $ctx = letterheadLayoutContext();
    $brand = htmlspecialchars($ctx['brand']);
    $logoUrl = htmlspecialchars(letterheadPublicUrl($ctx['logo']));
    $name = htmlspecialchars($ctx['legal_name']);
    $autoPrint = !empty($opts['auto_print']);
    $title = htmlspecialchars((string) ($opts['title'] ?? 'Letterhead'));
    $showToolbar = !array_key_exists('toolbar', $opts) || !empty($opts['toolbar']);

    $rightHtml = '';
    foreach ($ctx['right'] as $line) {
        $line = trim((string) $line);
        if ($line === '' || preg_match('/[:：]\s*[—\-–—]*\s*$/u', $line)) {
            continue;
        }
        if (preg_match('/^(PAN|CIN)\b/i', $line)) {
            continue;
        }
        $rightHtml .= '<div>' . htmlspecialchars($line) . '</div>';
    }
    $addr = trim((string) ($ctx['address'] ?? ''));
    if ($addr !== '') {
        $rightHtml .= '<div class="lh-addr-static">' . htmlspecialchars($addr) . '</div>';
    }

    $signForName = preg_replace('/\s+PRIVATE\s+LIMITED\s*$/i', ' PVT LTD', (string) $ctx['legal_name']);
    $signForName = preg_replace('/\s+PVT\.?\s*LTD\.?\s*$/i', ' PVT LTD', $signForName);
    $signForName = trim(preg_replace('/\s+/', ' ', $signForName));
    $signFor = 'For,' . $signForName;

    $sigRel = trim((string) ($ctx['signature'] ?? ''));
    $sigImg = '';
    if ($sigRel !== '') {
        $sigUrl = htmlspecialchars(letterheadPublicUrl($sigRel));
        $sigImg = '<img class="lh-sign-img" src="' . $sigUrl . '" alt="Signature">';
    }
    $sigHtml = '<div class="lh-sign-block">'
        . '<div class="lh-sign-for">' . htmlspecialchars($signFor) . '</div>'
        . $sigImg
        . '<hr class="lh-sign-line">'
        . '<div class="lh-sign-label">(Authorised Signatory)</div>'
        . '</div>';

    $toolbar = '';
    if ($showToolbar) {
        $toolbar = '<div class="no-print lh-toolbar">'
            . '<button type="button" onclick="window.print()"><i class="fa-solid fa-print"></i> Print / Save PDF</button>'
            . '<a class="lh-dl" href="' . htmlspecialchars(letterheadPublicUrl('letterhead_pdf.php?download=1')) . '">Download PDF</a>'
            . '<button type="button" class="lh-close" onclick="window.close()">Close</button>'
            . '</div>';
    }

    $auto = $autoPrint
        ? '<script>window.addEventListener("load",function(){setTimeout(function(){window.print();},350);});</script>'
        : '';

    return '<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>' . $title . '</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<style>
@page { size: A4; margin: 0; }
* { box-sizing: border-box; }
html, body { margin: 0; padding: 0; background: #dcdcdc; font-family: Arial, Helvetica, sans-serif; color: #111; }
.lh-toolbar {
  display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;
  padding: 12px; background: #1f1f1f; position: sticky; top: 0; z-index: 20;
}
.lh-toolbar button, .lh-toolbar a.lh-dl {
  appearance: none; border: 0; border-radius: 6px; padding: 10px 16px; font-weight: 700;
  cursor: pointer; background: ' . $brand . '; color: #fff; text-decoration: none; font-size: 13px;
}
.lh-toolbar .lh-close { background: #555; }
.lh-sheet {
  width: 210mm; min-height: 297mm; margin: 14px auto 24px; background: #fff;
  position: relative; box-shadow: 0 10px 30px rgba(0,0,0,.2); overflow: hidden;
}
.lh-header { padding: 11mm 12mm 0; position: relative; z-index: 2; }
.lh-top {
  display: grid; grid-template-columns: 48mm 1fr; gap: 8px 14px; align-items: center;
}
.lh-logo-wrap { display: flex; align-items: center; justify-content: flex-start; }
.lh-logo {
  max-width: 46mm; max-height: 22mm; width: auto; height: auto;
  object-fit: contain; object-position: left center;
}
.lh-title {
  margin: 0; text-align: center; font-size: 21px; font-weight: 800;
  letter-spacing: .3px; color: ' . $brand . '; line-height: 1.15; text-transform: uppercase;
}
.lh-info {
  display: flex; justify-content: flex-end; margin-top: 8px;
  font-size: 10.5px; line-height: 1.4;
}
.lh-info-right {
  text-align: right; max-width: 105mm;
}
.lh-info-right div { margin: 1px 0; }
.lh-addr-static {
  margin-top: 4px !important; font-size: 9.5px; line-height: 1.35; color: #222;
}
.lh-rules { margin-top: 9px; }
.lh-rule-brand { height: 2.2px; background: ' . $brand . '; width: 100%; }
.lh-rule-black { height: 3.2px; background: #111; width: 100%; margin-top: 2px; }
.lh-body {
  position: relative; z-index: 1; padding: 12mm 12mm 58mm; min-height: 190mm;
}
.lh-watermark {
  position: absolute; inset: 0; display: flex; align-items: center; justify-content: center;
  pointer-events: none; z-index: 0;
}
.lh-watermark img {
  width: 62%; max-width: 460px; opacity: .07; filter: grayscale(1);
}
.lh-content { position: relative; z-index: 1; min-height: 130mm; }
.lh-footer {
  position: absolute; left: 12mm; right: 12mm; bottom: 8mm; z-index: 3;
}
.lh-footer-border {
  height: 0; border: 0; border-top: 2.4px solid ' . $brand . ';
  margin: 0 0 6px;
}
.lh-footer-sign {
  display: flex; justify-content: flex-end; align-items: flex-end;
}
.lh-sign-block {
  width: 72mm; text-align: center;
}
.lh-sign-for {
  margin: 0 0 2px; font-size: 11px; font-weight: 700; color: #111; line-height: 1.25;
  text-align: center;
}
.lh-sign-img {
  display: block; margin: 0 auto 2px;
  max-width: 34mm; max-height: 11mm; width: auto; height: auto;
  object-fit: contain; object-position: center;
}
.lh-sign-line {
  width: 100%; border: 0; border-top: 1.5px solid #111; margin: 0 0 4px;
}
.lh-sign-label {
  margin: 0; font-size: 11px; font-weight: 700; color: #1a237e;
}
@media print {
  body { background: #fff !important; }
  .no-print { display: none !important; }
  .lh-sheet { margin: 0; box-shadow: none; width: 210mm; min-height: 297mm; }
}
</style>
</head>
<body>
' . $toolbar . '
<div class="lh-sheet">
  <header class="lh-header">
    <div class="lh-top">
      <div class="lh-logo-wrap"><img class="lh-logo" src="' . $logoUrl . '" alt="Logo"></div>
      <h1 class="lh-title">' . $name . '</h1>
    </div>
    <div class="lh-info">
      <div class="lh-info-right">' . $rightHtml . '</div>
    </div>
    <div class="lh-rules">
      <div class="lh-rule-brand"></div>
      <div class="lh-rule-black"></div>
    </div>
  </header>
  <main class="lh-body">
    <div class="lh-watermark"><img src="' . $logoUrl . '" alt=""></div>
    <div class="lh-content">' . $bodyHtml . '</div>
  </main>
  <footer class="lh-footer">
    <hr class="lh-footer-border">
    <div class="lh-footer-sign">' . $sigHtml . '</div>
  </footer>
</div>
' . $auto . '
</body>
</html>';
}
