<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/leave_application_helper.php';

requireLogin();
requireAccess('leave_applications', 'view');
ensureLeaveApplicationTables();
jsonResponse(leaveApplicationAjaxListJson());