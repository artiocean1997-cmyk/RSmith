<?php
/**
 * Minimal single-page A4 PDF with one JPEG image (letterhead).
 * No external PDF library required.
 */

/**
 * Build A4 PDF bytes with a JPEG stretched across the top margin.
 *
 * @param string $jpegPath Absolute path to JPEG
 * @param float  $headerHeightMm Header band height in mm (default ~45mm)
 * @return string PDF binary
 */
function buildA4LetterheadPdfFromJpeg($jpegPath, $headerHeightMm = 45.0)
{
    $jpegPath = (string) $jpegPath;
    if ($jpegPath === '' || !is_file($jpegPath)) {
        throw new RuntimeException('JPEG file not found.');
    }
    $img = @getimagesize($jpegPath);
    if (!$img || (int) ($img[2] ?? 0) !== IMAGETYPE_JPEG) {
        throw new RuntimeException('Only JPEG letterhead images are supported.');
    }
    $jpeg = file_get_contents($jpegPath);
    if ($jpeg === false || $jpeg === '') {
        throw new RuntimeException('Could not read JPEG.');
    }

    // A4 in PDF points (1 pt = 1/72 in)
    $pageW = 595.28;
    $pageH = 841.89;
    $marginX = 28.35; // ~10mm
    $contentW = $pageW - (2 * $marginX);
    $headerH = max(40.0, min(160.0, ((float) $headerHeightMm / 25.4) * 72.0));
    $imgW = $contentW;
    $imgH = $headerH;
    $imgX = $marginX;
    $imgY = $pageH - $marginX - $imgH; // PDF y from bottom

    $pdf = '';
    $offsets = [];
    $add = static function ($content) use (&$pdf, &$offsets) {
        $offsets[] = strlen($pdf);
        $pdf .= $content;
    };

    $pdf .= "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";

    // 1: Catalog
    $add("1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n");
    // 2: Pages
    $add("2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n");
    // 3: Page
    $add(
        "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$pageW} {$pageH}] "
        . "/Resources << /XObject << /Im0 4 0 R >> >> /Contents 5 0 R >>\nendobj\n"
    );
    // 4: Image XObject
    $len = strlen($jpeg);
    $add(
        "4 0 obj\n<< /Type /XObject /Subtype /Image /Width {$img[0]} /Height {$img[1]} "
        . "/ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length {$len} >>\n"
        . "stream\n" . $jpeg . "\nendstream\nendobj\n"
    );
    // 5: Content stream — white page + letterhead image
    $stream = "q\n"
        . "1 1 1 rg 0 0 {$pageW} {$pageH} re f\n"
        . "q\n{$imgW} 0 0 {$imgH} {$imgX} {$imgY} cm\n/Im0 Do\nQ\n"
        . "Q\n";
    $slen = strlen($stream);
    $add("5 0 obj\n<< /Length {$slen} >>\nstream\n{$stream}endstream\nendobj\n");

    $xrefPos = strlen($pdf);
    $count = count($offsets) + 1; // include object 0
    $pdf .= "xref\n0 {$count}\n";
    $pdf .= "0000000000 65535 f \n";
    foreach ($offsets as $off) {
        $pdf .= sprintf("%010d 00000 n \n", $off);
    }
    $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF\n";

    return $pdf;
}

/**
 * Write letterhead PDF next to the configured JPEG (or given path).
 *
 * @return string Relative web path of PDF
 */
function exportCompanyLetterheadPdf($jpegRelPath = null, $pdfRelPath = null)
{
    if (!function_exists('getCompanyLetterhead')) {
        require_once __DIR__ . '/settings.php';
    }
    $root = dirname(__DIR__);
    $jpegRel = $jpegRelPath !== null ? (string) $jpegRelPath : (string) getCompanyLetterhead();
    $jpegRel = ltrim(str_replace('\\', '/', $jpegRel), '/');
    if ($jpegRel === '') {
        throw new RuntimeException('No letterhead image configured.');
    }
    $jpegAbs = $root . '/' . $jpegRel;
    if ($pdfRelPath === null || $pdfRelPath === '') {
        $pdfRel = preg_replace('/\.(jpe?g|png|webp)$/i', '.pdf', $jpegRel);
        if ($pdfRel === $jpegRel) {
            $pdfRel = $jpegRel . '.pdf';
        }
        // Prefer stable name under uploads/logo
        if (strpos($pdfRel, 'assets/uploads/logo/') === 0) {
            $pdfRel = 'assets/uploads/logo/rsmith-letterhead.pdf';
        }
    } else {
        $pdfRel = ltrim(str_replace('\\', '/', (string) $pdfRelPath), '/');
    }
    $pdfAbs = $root . '/' . $pdfRel;
    $dir = dirname($pdfAbs);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $bytes = buildA4LetterheadPdfFromJpeg($jpegAbs, 48.0);
    if (file_put_contents($pdfAbs, $bytes) === false) {
        throw new RuntimeException('Could not write PDF.');
    }
    return $pdfRel;
}
