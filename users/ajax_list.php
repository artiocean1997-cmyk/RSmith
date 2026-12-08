<?php
/**
 * Staff Users — DataTable AJAX list (Admin)
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dbsync.php';
require_once __DIR__ . '/../includes/permission_helper.php';

requireAdmin();
ensureRoleTables();
jsonResponse(userAjaxListJson());
