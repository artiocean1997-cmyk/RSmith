<?php
/**
 * Ocean CRM API — Product Subcategory List
 *
 * GET|POST /api/product_subcategory/list
 * Auth: Bearer token
 * Optional: product_category_id (add_edit cascade)
 */
$_GET['action'] = 'product_subcategory_list';
require dirname(__DIR__, 2) . '/api.php';
