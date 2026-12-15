<?php
/**
 * App Bootstrap — PHP core
 * Loads: config/config.php (URL + DB) → company → date helpers → Composer (mPDF)
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/company.php';
require_once __DIR__ . '/../includes/date_helper.php';
require_once __DIR__ . '/../includes/datatable_helper.php';

$crmComposerAutoload = dirname(__DIR__) . '/vendor/autoload.php';
if (is_file($crmComposerAutoload)) {
    require_once $crmComposerAutoload;
}

if (!function_exists('crmUploadsRootAbs')) {
    /** Absolute path to project uploads/ root. */
    function crmUploadsRootAbs()
    {
        return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
    }
}

if (!function_exists('crmModuleUploadDir')) {
    /**
     * Absolute directory uploads/{module}/ (created if missing).
     * Module slug: letters, digits, underscore, hyphen only.
     */
    function crmModuleUploadDir($module)
    {
        $module = strtolower(preg_replace('/[^a-z0-9_-]/i', '', (string) $module));
        if ($module === '') {
            $module = 'misc';
        }
        $dir = crmUploadsRootAbs() . DIRECTORY_SEPARATOR . $module . DIRECTORY_SEPARATOR;
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }
}

if (!function_exists('crmModuleUploadRel')) {
    /**
     * Web-relative path uploads/{module} or uploads/{module}/{filename}.
     */
    function crmModuleUploadRel($module, $filename = '')
    {
        $module = strtolower(preg_replace('/[^a-z0-9_-]/i', '', (string) $module));
        if ($module === '') {
            $module = 'misc';
        }
        $rel = 'uploads/' . $module;
        $filename = ltrim(str_replace('\\', '/', (string) $filename), '/');
        if ($filename !== '') {
            $rel .= '/' . $filename;
        }
        return $rel;
    }
}

if (!function_exists('crmSaveUploadedFileAsWebp')) {
    /**
     * Convert uploaded image (jpg/jpeg/png/webp) to .webp and save to $destAbsNoExt . '.webp'.
     * Non-images (e.g. pdf) or if GD/webp is unavailable fall back to move_uploaded_file with original extension.
     *
     * @return string|false Saved filename extension including dot (e.g. '.webp' or '.pdf'), or false on failure.
     */
    function crmSaveUploadedFileAsWebp($tmpPath, $destAbsNoExt, $ext, $quality = 82)
    {
        $ext = strtolower(ltrim((string) $ext, '.'));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) && function_exists('imagewebp')) {
            $img = null;
            if ($ext === 'jpg' || $ext === 'jpeg') {
                $img = @imagecreatefromjpeg($tmpPath);
            } elseif ($ext === 'png') {
                $img = @imagecreatefrompng($tmpPath);
            } elseif ($ext === 'webp') {
                $img = @imagecreatefromwebp($tmpPath);
            }
            if ($img) {
                if (function_exists('imagepalettetotruecolor')) {
                    @imagepalettetotruecolor($img);
                }
                @imagealphablending($img, true);
                @imagesavealpha($img, true);
                $destWebp = $destAbsNoExt . '.webp';
                $ok = @imagewebp($img, $destWebp, (int) $quality);
                @imagedestroy($img);
                if ($ok && is_file($destWebp)) {
                    return '.webp';
                }
            }
        }
        $destOrig = $destAbsNoExt . ($ext !== '' ? '.' . $ext : '');
        if (@move_uploaded_file($tmpPath, $destOrig)) {
            return $ext !== '' ? '.' . $ext : '';
        }
        return false;
    }
}
