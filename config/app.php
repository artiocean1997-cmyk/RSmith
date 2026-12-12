<?php
/**
 * App Bootstrap — PHP core
 * Loads: config/config.php (URL + DB) → company → date helpers → Composer (mPDF)
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/company.php';
require_once __DIR__ . '/../includes/date_helper.php';

$crmComposerAutoload = dirname(__DIR__) . '/vendor/autoload.php';
if (is_file($crmComposerAutoload)) {
    require_once $crmComposerAutoload;
}
