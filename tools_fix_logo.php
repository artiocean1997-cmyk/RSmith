<?php
$src = __DIR__ . '/assets/uploads/logo/login_logo_1796731757_830.png';
$dst = __DIR__ . '/assets/uploads/logo/rsmith-logo-letterhead.png';
$im = @imagecreatefrompng($src);
if (!$im) {
    exit(1);
}
$w = imagesx($im);
$h = imagesy($im);
$out = imagecreatetruecolor($w, $h);
imagealphablending($out, false);
imagesavealpha($out, true);
$transparent = imagecolorallocatealpha($out, 0, 0, 0, 127);
imagefilledrectangle($out, 0, 0, $w, $h, $transparent);

for ($y = 0; $y < $h; $y++) {
    for ($x = 0; $x < $w; $x++) {
        $rgba = imagecolorat($im, $x, $y);
        // truecolor with alpha
        $a = ($rgba & 0x7F000000) >> 24;
        $r = ($rgba >> 16) & 0xFF;
        $g = ($rgba >> 8) & 0xFF;
        $b = $rgba & 0xFF;
        // Treat dark background as transparent (black / near-black)
        $luma = (0.299 * $r) + (0.587 * $g) + (0.114 * $b);
        if ($luma < 48) {
            imagesetpixel($out, $x, $y, $transparent);
            continue;
        }
        // Keep orange / grey brand pixels fully opaque
        $col = imagecolorallocatealpha($out, $r, $g, $b, 0);
        imagesetpixel($out, $x, $y, $col);
    }
}
imagepng($out, $dst);
imagedestroy($im);
imagedestroy($out);
echo filesize($dst);
