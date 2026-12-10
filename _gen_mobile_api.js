/**
 * Generates includes/api_mobile_extra.php
 * Run: node _gen_mobile_api.js
 */
const fs = require('fs');
const path = require('path');

const parts = [];

parts.push(`<?php
/**
 * RSmith Mobile API — Flutter endpoint handlers (Bearer token).
 * Wired from api.php default case via apiMobileDispatch().
 */

function apiMobilePageLimit(array $input)
{
    $page = max(1, (int) ($input['page'] ?? 1));
    $limit = (int) ($input['limit'] ?? $input['per_page'] ?? 20);
    if ($limit <= 0) {
        $limit = 20;
    }
    $limit = min(100, $limit);
    return [$page, $limit, ($page - 1) * $limit];
}

function apiMobileAuth($require = true)
{
    $authUser = apiAuthUser($require);
    apiBootstrapSession($authUser);
    return $authUser;
}

function apiMobileRequireWebAccess($module, $action = 'view')
{
    if (function_exists('isAdmin') && isAdmin()) {
        return;
    }
    if (!function_exists('canAccess') || !canAccess($module, $action)) {
        apiJson(false, 'Permission denied.', null, 403);
    }
}

function apiMobileRequireAppOrWeb($authUser, $appModule, $appAction, $webModule, $webAction)
{
    if (function_exists('apiHasAppPermission') && apiHasAppPermission($authUser, $appModule, $appAction)) {
        return;
    }
    if (function_exists('canAccess') && canAccess($webModule, $webAction)) {
        return;
    }
    if (function_exists('isAdmin') && isAdmin()) {
        return;
    }
    apiJson(false, 'Permission denied.', null, 403);
}

function apiMobilePaginationPayload($total, $page, $limit)
{
    $total = (int) $total;
    $pages = $limit > 0 ? (int) ceil($total / $limit) : 1;
    return [
        'current_page'   => (int) $page,
        'per_page'       => (int) $limit,
        'total_records'  => $total,
        'total_pages'    => max(1, $pages),
        'has_next_page'  => $page < $pages,
        'has_prev_page'  => $page > 1,
    ];
}

function apiMobileEscLike(mysqli $conn, $q)
{
    $q = trim((string) $q);
    if ($q === '') {
        return '';
    }
    return $conn->real_escape_string('%' . $q . '%');
}

function apiMobileMasterSimpleList($table, array $input, $orderBy = 'sort_order ASC, name ASC')
{
    require_once __DIR__ . '/master_helper.php';
    ensureMasterTables();
    $conn = getDBConnection();
    $table = resolveMasterTableName($table);
    $search = trim((string) ($input['search'] ?? $input['q'] ?? ''));
    $status = function_exists('apiNormalizeRecordStatusFilter')
        ? apiNormalizeRecordStatusFilter($input['status'] ?? 'active')
        : 'active';
    $where = [];
    if ($status === 'active') {
        $where[] = "status = 'active'";
    } elseif ($status === 'inactive') {
        $where[] = "status = 'inactive'";
    }
    if ($search !== '') {
        $like = apiMobileEscLike($conn, $search);
        $where[] = "(name LIKE '{$like}' OR IFNULL(code,'') LIKE '{$like}')";
    }
    $whereSql = $where ? implode(' AND ', $where) : '1=1';
    $items = [];
    $res = $conn->query("SELECT * FROM \`{$table}\` WHERE {$whereSql} ORDER BY {$orderBy}");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $item = [
                'id'     => (int) ($row['id'] ?? 0),
                'name'   => (string) ($row['name'] ?? ''),
                'status' => function_exists('apiRecordStatusLabel')
                    ? apiRecordStatusLabel($row['status'] ?? 0)
                    : (string) ($row['status'] ?? ''),
            ];
            foreach (['code', 'details', 'description', 'content'] as $k) {
                if (array_key_exists($k, $row)) {
                    $item[$k] = (string) ($row[$k] ?? '');
                }
            }
            if (array_key_exists('rate', $row)) {
                $item['rate'] = (float) ($row['rate'] ?? 0);
            }
            if (array_key_exists('sort_order', $row)) {
                $item['sort_order'] = (int) ($row['sort_order'] ?? 0);
            }
            $items[] = $item;
        }
    }
    return $items;
}

function apiMobileMasterSaveByKey($key, array $input)
{
    require_once __DIR__ . '/masters_config.php';
    require_once __DIR__ . '/master_helper.php';
    $cfg = getMasterConfig($key);
    if (!$cfg) {
        apiJson(false, 'Master config not found.', null, 500);
    }
    $id = (int) ($input['id'] ?? 0);
    $data = [];
    foreach (($cfg['fields'] ?? []) as $f) {
        $name = (string) ($f['name'] ?? '');
        if ($name === '' || !empty($f['virtual'])) {
            continue;
        }
        if (!array_key_exists($name, $input)) {
            continue;
        }
        $val = $input[$name];
        $bind = (string) ($f['bind'] ?? '');
        if ($bind === 'int') {
            $data[$name] = (int) $val;
        } elseif ($bind === 'float') {
            $data[$name] = (float) $val;
        } else {
            $data[$name] = is_string($val) ? trim($val) : $val;
        }
    }
    if (!isset($data['name']) && array_key_exists('name', $input)) {
        $data['name'] = trim((string) $input['name']);
    }
    if (array_key_exists('sort_order', $input)) {
        $data['sort_order'] = (int) $input['sort_order'];
    }
    if (array_key_exists('rate', $input) && !isset($data['rate'])) {
        $data['rate'] = (float) $input['rate'];
    }
    if ($data === []) {
        apiJson(false, 'No fields to save.', null, 422);
    }
    $result = saveMasterRow($cfg, $data, $id);
    if (empty($result['ok'])) {
        apiJson(false, (string) ($result['error'] ?? 'Save failed.'), null, 400);
    }
    return (int) ($result['id'] ?? $id);
}

function apiMobileMasterDeleteTable($table, array $input)
{
    require_once __DIR__ . '/master_helper.php';
    $id = (int) ($input['id'] ?? 0);
    if ($id <= 0) {
        apiJson(false, 'id is required.', null, 422);
    }
    if (!softDeleteMasterRow($table, $id)) {
        apiJson(false, 'Record not found or already deleted.', null, 404);
    }
    return true;
}

function apiMobileDispatch($action, array $input)
{
    $map = apiMobileRouteMap();
    if (!isset($map[$action])) {
        return false;
    }
    $fn = $map[$action];
    if (!is_callable($fn)) {
        return false;
    }
    call_user_func($fn, $input);
    return true;
}

function apiMobileRouteMap()
{
    return [
        'get_profile' => 'apiMobileGetProfile',
        'update_profile' => 'apiMobileUpdateProfile',
        'add_current_location' => 'apiMobileAddCurrentLocation',
        'verify_appkey' => 'apiMobileVerifyAppKey',
        'get_country' => 'apiMobileGetCountry',
        'get_state' => 'apiMobileGetState',
        'get_city' => 'apiMobileGetCity',
        'get_area' => 'apiMobileGetArea',
        'active_punch_in_records' => 'apiMobileActivePunch',
        'punch_in_out' => 'apiMobilePunchInOut',
        'punch_history' => 'apiMobilePunchHistory',
        'leave_list' => 'apiMobileLeaveList',
        'leave_type_list' => 'apiMobileLeaveTypeList',
        'leave_add_edit' => 'apiMobileLeaveAddEdit',
        'leave_delete' => 'apiMobileLeaveDelete',
        'expense_list' => 'apiMobileExpenseList',
        'expense_category_list' => 'apiMobileExpenseCategoryList',
        'expense_sub_category_list' => 'apiMobileExpenseSubCategoryList',
        'expense_add_edit' => 'apiMobileExpenseAddEdit',
        'expense_delete' => 'apiMobileExpenseDelete',
        'expense_chart' => 'apiMobileExpenseChart',
        'customer_list' => 'apiMobileCustomerList',
        'customer_type_list' => 'apiMobileCustomerTypeList',
        'customer_add_edit' => 'apiMobileCustomerAddEdit',
        'customer_delete' => 'apiMobileCustomerDelete',
        'get_followup_reason' => 'apiMobileFollowupReasonList',
        'team_person_list' => 'apiMobileTeamPersonList',
        'follow_up_list' => 'apiMobileFollowUpList',
        'follow_up_add_edit' => 'apiMobileFollowUpAddEdit',
        'follow_up_response_add' => 'apiMobileFollowUpResponseAdd',
        'follow_up_update_status' => 'apiMobileFollowUpUpdateStatus',
        'visit_list' => 'apiMobileVisitList',
        'visit_start' => 'apiMobileVisitStart',
        'visit_end' => 'apiMobileVisitEnd',
        'visit_delete' => 'apiMobileVisitDelete',
        'product_category_add_edit' => 'apiMobileProductCategoryAddEdit',
        'product_category_delete' => 'apiMobileProductCategoryDelete',
        'product_sub_category_add_edit' => 'apiMobileProductSubCategoryAddEdit',
        'product_sub_category_delete' => 'apiMobileProductSubCategoryDelete',
        'product_variant_list' => 'apiMobileProductVariantMasterList',
        'product_variant_add_edit' => 'apiMobileProductVariantMasterAddEdit',
        'product_variant_delete' => 'apiMobileProductVariantMasterDelete',
        'tax_list' => 'apiMobileTaxList',
        'tax_add_edit' => 'apiMobileTaxAddEdit',
        'tax_delete' => 'apiMobileTaxDelete',
        'master_unit_list' => 'apiMobileUnitList',
        'master_unit_add_edit' => 'apiMobileUnitAddEdit',
        'master_unit_delete' => 'apiMobileUnitDelete',
        'order_unit_list' => 'apiMobileOrderUnitList',
        'order_unit_add_edit' => 'apiMobileOrderUnitAddEdit',
        'order_unit_delete' => 'apiMobileOrderUnitDelete',
        'product_add_edit' => 'apiMobileProductAddEdit',
        'get_product_and_variant' => 'apiMobileGetProductAndVariant',
        'get_product_info' => 'apiMobileGetProductInfo',
        'get_price_lists' => 'apiMobileGetPriceLists',
        'get_status' => 'apiMobileGetSalesStatus',
        'get_transportby' => 'apiMobileGetTransportBy',
        'get_transport_details' => 'apiMobileGetTransportDetails',
        'get_terms' => 'apiMobileGetTerms',
        'get_terms_info' => 'apiMobileGetTermsInfo',
        'v2_quotation_list' => 'apiMobileQuotationList',
        'v2_quotation_detail' => 'apiMobileQuotationDetail',
        'v2_quotation_add_edit' => 'apiMobileQuotationAddEdit',
        'v2_quotation_delete' => 'apiMobileQuotationDelete',
        'v2_quotation_approve_status' => 'apiMobileQuotationApprove',
        'v2_sales_order_list' => 'apiMobileSalesOrderList',
        'v2_sales_order_detail' => 'apiMobileSalesOrderDetail',
        'v2_sales_order_add_edit' => 'apiMobileSalesOrderAddEdit',
        'v2_sales_order_delete' => 'apiMobileSalesOrderDelete',
        'v2_sales_order_approve_status' => 'apiMobileSalesOrderApprove',
        'v2_sales_order_download_pdf' => 'apiMobileSalesOrderPdf',
    ];
}
`);

// Continue with handler implementations in separate append file content
parts.push(fs.readFileSync(path.join(__dirname, '_gen_mobile_api_handlers.inc.php'), 'utf8'));

const out = path.join(__dirname, 'includes', 'api_mobile_extra.php');
fs.writeFileSync(out, parts.join('\n'), 'utf8');
console.log('Wrote', out);
