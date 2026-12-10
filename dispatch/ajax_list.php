<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/dispatch_helper.php';

requireLogin();
requireAccess('dispatch', 'view');
ensureDispatchTables();
jsonResponse(dispatchAjaxListJson());
