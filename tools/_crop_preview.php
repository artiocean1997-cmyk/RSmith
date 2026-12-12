<?php
$im = imagecreatefrompng(__DIR__ . '/../uploads/pdf/_preview.png');
$w = imagesx($im);
$h = imagesy($im);
$y0 = (int) ($h * 0.35);
$y1 = (int) ($h * 0.72);
$crop = imagecrop($im, ['x' => 0, 'y' => $y0, 'width' => $w, 'height' => $y1 - $y0]);
$out = __DIR__ . '/../uploads/pdf/_preview_wm.png';
imagepng($crop, $out);
echo "wrote {$out}\n";
