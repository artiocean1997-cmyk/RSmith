<?php
/**
 * App Bootstrap — PHP core
 * Loads: config/config.php (URL + DB) → company → date helpers
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/company.php';
require_once __DIR__ . '/../includes/date_helper.php';
