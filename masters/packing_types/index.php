<?php
// TEMP: Packing Slip related — Packing Type master disabled
require_once __DIR__ . '/../../config/app.php';
header('Location: ' . app_url('dashboard.php'));
exit;

$masterKey = 'packing_types';
require __DIR__ . '/../_core/list.php';
