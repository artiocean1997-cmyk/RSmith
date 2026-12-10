<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/_disabled_guard.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/packing_slip_helper.php';

requireLogin();
requireAccess('packing_slips', 'view');
ensurePackingSlipTables();
jsonResponse(packingSlipAjaxListJson());
