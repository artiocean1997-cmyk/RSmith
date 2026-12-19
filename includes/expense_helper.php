<?php
/**
 * Staff expense claims helper
 */

function ensureExpenseTables($conn = null)
{
    static $ready = false;
    if ($ready) {
        return;
    }
    $ready = true;
    if ($conn === null) {
        $conn = getDBConnection();
    }
    if (!function_exists('syncDatabase')) {
        require_once __DIR__ . '/dbsync.php';
    }
    syncDatabase($conn, false);
}

function generateExpenseNo($conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    ensureExpenseTables($conn);
    if (!function_exists('getExpenseNoPrefix')) {
        require_once __DIR__ . '/settings.php';
    }
    $code = getExpenseNoPrefix();
    $year = date('Y');
    $prefix = $code . '-' . $year . '-';
    $likeEsc = $conn->real_escape_string($prefix . '%');
    $res = $conn->query(
        "SELECT expense_no FROM expenses WHERE expense_no LIKE '{$likeEsc}' ORDER BY id DESC LIMIT 1"
    );
    $last = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    $next = 1;
    if ($last && preg_match('/(\d+)$/', (string) ($last['expense_no'] ?? ''), $m)) {
        $next = ((int) $m[1]) + 1;
    }
    return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
}

function getExpenseRow($id)
{
    $conn = getDBConnection();
    ensureExpenseTables($conn);
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    $res = $conn->query('SELECT * FROM expenses WHERE id = ' . $id . ' LIMIT 1');
    return ($res && ($row = $res->fetch_assoc())) ? $row : null;
}

function getExpenseUserOptions()
{
    if (!function_exists('getInquiryUserOptions')) {
        require_once __DIR__ . '/inquiry_helper.php';
    }
    return getInquiryUserOptions();
}

function getExpenseCategoryOptions()
{
    if (!function_exists('getMasterSelectOptions')) {
        require_once __DIR__ . '/master_helper.php';
    }
    return getMasterSelectOptions('expense_categories', 'sort_order ASC, name ASC');
}

function getExpenseSubcategoryRows()
{
    $conn = getDBConnection();
    ensureExpenseTables($conn);
    if (!function_exists('ensureMasterTables')) {
        require_once __DIR__ . '/master_helper.php';
    }
    ensureMasterTables($conn);
    $rows = [];
    $res = $conn->query(
        "SELECT id, category_id, name, expense_type, min_amount, max_amount, per_km_rate, fix_amount, is_image_required
         FROM master_expense_subcategories
         WHERE status = 'active'
         ORDER BY sort_order ASC, name ASC"
    );
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $r['id'] = (int) ($r['id'] ?? 0);
            $r['category_id'] = (int) ($r['category_id'] ?? 0);
            $r['expense_type'] = strtolower(trim((string) ($r['expense_type'] ?? 'general')));
            $r['min_amount'] = round((float) ($r['min_amount'] ?? 0), 2);
            $r['max_amount'] = round((float) ($r['max_amount'] ?? 0), 2);
            $r['per_km_rate'] = round((float) ($r['per_km_rate'] ?? 0), 2);
            $r['fix_amount'] = round((float) ($r['fix_amount'] ?? 0), 2);
            $r['is_image_required'] = (int) ($r['is_image_required'] ?? 0) === 1 ? 1 : 0;
            $r['employee_ids'] = [];
            $rows[(int) $r['id']] = $r;
        }
    }
    if ($rows !== [] && dbTableExists($conn, 'expense_subcategory_employees')) {
        $ids = implode(',', array_map('intval', array_keys($rows)));
        $eRes = $conn->query(
            'SELECT subcategory_id, user_id FROM expense_subcategory_employees
             WHERE subcategory_id IN (' . $ids . ') ORDER BY id ASC'
        );
        if ($eRes) {
            while ($er = $eRes->fetch_assoc()) {
                $sid = (int) ($er['subcategory_id'] ?? 0);
                $uid = (int) ($er['user_id'] ?? 0);
                if ($sid > 0 && $uid > 0 && isset($rows[$sid])) {
                    $rows[$sid]['employee_ids'][] = $uid;
                }
            }
        }
    }
    return array_values($rows);
}

function getExpenseSubcategoryById($id)
{
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    foreach (getExpenseSubcategoryRows() as $row) {
        if ((int) ($row['id'] ?? 0) === $id) {
            return $row;
        }
    }
    return null;
}

function expenseAttachmentDir()
{
    if (function_exists('crmModuleUploadDir')) {
        return crmModuleUploadDir('expense');
    }
    $dir = __DIR__ . '/../uploads/expense/';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

function expenseAttachmentPublicPath($filename)
{
    $filename = trim(str_replace('\\', '/', (string) $filename));
    if ($filename === '') {
        return '';
    }
    if (strpos($filename, 'storage/attachments/expense/') === 0 || strpos($filename, 'uploads/') === 0) {
        return $filename;
    }
    $base = ltrim($filename, '/');
    return function_exists('crmModuleUploadRel')
        ? crmModuleUploadRel('expense', $base)
        : ('uploads/expense/' . $base);
}

/**
 * Store expense attachment from $_FILES['attachment']. Returns relative path or error.
 *
 * @return array{ok:bool,path:string,error:string}
 */
function storeExpenseAttachmentUpload(array $file)
{
    if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => '', 'error' => ''];
    }
    if ((int) ($file['error'] ?? 0) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => '', 'error' => 'Image upload failed.'];
    }
    $orig = (string) ($file['name'] ?? '');
    $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
    if ($ext === '' || !in_array($ext, $allowed, true)) {
        return ['ok' => false, 'path' => '', 'error' => 'Image type not allowed. Use: jpg, jpeg, png, webp, pdf.'];
    }
    $dir = expenseAttachmentDir();
    $baseName = 'exp_' . date('YmdHis') . '_' . bin2hex(random_bytes(4));
    $savedExt = crmSaveUploadedFileAsWebp((string) ($file['tmp_name'] ?? ''), $dir . $baseName, $ext);
    if ($savedExt === false) {
        return ['ok' => false, 'path' => '', 'error' => 'Could not save uploaded image.'];
    }
    $rel = function_exists('crmModuleUploadRel')
        ? crmModuleUploadRel('expense', $baseName . $savedExt)
        : ('uploads/expense/' . $baseName . $savedExt);
    return ['ok' => true, 'path' => $rel, 'error' => ''];
}

/**
 * Validate expense amount against subcategory type rules.
 *
 * @return array{ok:bool,error:string,amount:float,km_qty:float}
 */
function validateExpenseAmountAgainstSubcategory(array $sub, $amount, $kmQty = 0)
{
    $amount = round((float) $amount, 2);
    $kmQty = round((float) $kmQty, 2);
    $etype = strtolower(trim((string) ($sub['expense_type'] ?? 'general')));

    if ($amount <= 0) {
        return ['ok' => false, 'error' => 'Amount is required.', 'amount' => $amount, 'km_qty' => $kmQty];
    }

    if ($etype === 'general') {
        $minA = round((float) ($sub['min_amount'] ?? 0), 2);
        $maxA = round((float) ($sub['max_amount'] ?? 0), 2);
        if ($amount < $minA) {
            return [
                'ok' => false,
                'error' => 'Amount cannot be less than ₹' . number_format($minA, 2) . ' for this subcategory.',
                'amount' => $amount,
                'km_qty' => 0,
            ];
        }
        if ($maxA > 0 && $amount > $maxA) {
            return [
                'ok' => false,
                'error' => 'Amount cannot be more than ₹' . number_format($maxA, 2) . ' for this subcategory.',
                'amount' => $amount,
                'km_qty' => 0,
            ];
        }
        return ['ok' => true, 'error' => '', 'amount' => $amount, 'km_qty' => 0];
    }

    if ($etype === 'food') {
        $fix = round((float) ($sub['fix_amount'] ?? 0), 2);
        if ($fix > 0 && $amount > $fix) {
            return [
                'ok' => false,
                'error' => 'Amount cannot be more than ₹' . number_format($fix, 2) . ' for this subcategory.',
                'amount' => $amount,
                'km_qty' => 0,
            ];
        }
        return ['ok' => true, 'error' => '', 'amount' => $amount, 'km_qty' => 0];
    }

    if ($etype === 'kilometer') {
        $rate = round((float) ($sub['per_km_rate'] ?? 0), 2);
        if ($kmQty <= 0) {
            return ['ok' => false, 'error' => 'Kilometers is required for this subcategory.', 'amount' => $amount, 'km_qty' => $kmQty];
        }
        if ($rate <= 0) {
            return ['ok' => false, 'error' => 'Per km rate is not configured for this subcategory.', 'amount' => $amount, 'km_qty' => $kmQty];
        }
        $maxAllowed = round($kmQty * $rate, 2);
        if ($amount > $maxAllowed) {
            return [
                'ok' => false,
                'error' => 'Amount cannot be more than ₹' . number_format($maxAllowed, 2)
                    . ' (' . number_format($kmQty, 2) . ' km × ₹' . number_format($rate, 2) . ').',
                'amount' => $amount,
                'km_qty' => $kmQty,
            ];
        }
        return ['ok' => true, 'error' => '', 'amount' => $amount, 'km_qty' => $kmQty];
    }

    return ['ok' => true, 'error' => '', 'amount' => $amount, 'km_qty' => 0];
}

function canAccessExpenseRecord(array $row)
{
    if (!function_exists('canAccessTeamOwnedRecord')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    return canAccessTeamOwnedRecord($row, 'expenses', ['user_id']);
}

function canApproveExpense(array $row)
{
    if (!function_exists('isAdmin')) {
        require_once __DIR__ . '/auth.php';
    }
    return isAdmin() && strtolower((string) ($row['expense_status'] ?? '')) === 'pending' && dbIsStatusActive($row['status'] ?? 1);
}

function expenseWorkflowBadge($status)
{
    $s = strtolower(trim((string) $status));
    $cls = 'is-pending';
    if ($s === 'approved') {
        $cls = 'is-approved';
    } elseif ($s === 'rejected') {
        $cls = 'is-mine';
    }
    return '<span class="pa-status ' . $cls . '">' . htmlspecialchars((string) $status) . '</span>';
}

function saveExpense(array $data, $id = 0, $userId = 0)
{
    $conn = getDBConnection();
    ensureExpenseTables($conn);
    if (!function_exists('isExpenseNoAuto')) {
        require_once __DIR__ . '/settings.php';
    }
    $id = (int) $id;
    $userId = (int) ($userId > 0 ? $userId : auditUserId());
    $employeeId = (int) ($data['user_id'] ?? 0);
    if ($employeeId <= 0) {
        $employeeId = $userId;
    }
    if (!isAdmin() && !canAccess('expenses', 'all_data')) {
        if (!function_exists('isUserInTeamScope')) {
            require_once __DIR__ . '/permission_helper.php';
        }
        if (!isUserInTeamScope($employeeId, $userId)) {
            return ['ok' => false, 'error' => 'Not allowed for this employee.'];
        }
    }
    $no = trim((string) ($data['expense_no'] ?? ''));
    $date = trim((string) ($data['expense_date'] ?? date('Y-m-d')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $date = date('Y-m-d');
    }
    $categoryId = (int) ($data['category_id'] ?? 0);
    $subcategoryId = (int) ($data['subcategory_id'] ?? 0);
    $amount = round((float) ($data['amount'] ?? 0), 2);
    $kmQty = round((float) ($data['km_qty'] ?? 0), 2);
    $description = trim((string) ($data['description'] ?? ''));
    $attachment = trim((string) ($data['attachment'] ?? ''));
    $latitude = trim((string) ($data['latitude'] ?? ''));
    $longitude = trim((string) ($data['longitude'] ?? ''));

    if ($categoryId <= 0) {
        return ['ok' => false, 'error' => 'Category is required.'];
    }
    if ($subcategoryId <= 0) {
        return ['ok' => false, 'error' => 'Subcategory is required.'];
    }

    $sub = getExpenseSubcategoryById($subcategoryId);
    if (!$sub) {
        return ['ok' => false, 'error' => 'Invalid subcategory.'];
    }
    if ((int) ($sub['category_id'] ?? 0) !== $categoryId) {
        return ['ok' => false, 'error' => 'Subcategory does not belong to selected category.'];
    }
    $empIds = $sub['employee_ids'] ?? [];
    if (is_array($empIds) && $empIds !== [] && !in_array($employeeId, array_map('intval', $empIds), true)) {
        return ['ok' => false, 'error' => 'This subcategory is not allowed for the selected employee.'];
    }

    $amtCheck = validateExpenseAmountAgainstSubcategory($sub, $amount, $kmQty);
    if (empty($amtCheck['ok'])) {
        return ['ok' => false, 'error' => (string) ($amtCheck['error'] ?? 'Invalid amount.')];
    }
    $amount = (float) ($amtCheck['amount'] ?? $amount);
    $kmQty = (float) ($amtCheck['km_qty'] ?? 0);

    $existing = $id > 0 ? getExpenseRow($id) : null;
    if ($existing) {
        if (!canAccessExpenseRecord($existing)) {
            return ['ok' => false, 'error' => 'Record not found.'];
        }
        if (strtolower((string) ($existing['expense_status'] ?? '')) !== 'pending') {
            return ['ok' => false, 'error' => 'Only pending expenses can be edited.'];
        }
        $no = (string) ($existing['expense_no'] ?? $no);
        if ($attachment === '') {
            $attachment = trim((string) ($existing['attachment'] ?? ''));
        }
        if ($latitude === '' || $longitude === '') {
            $latitude = trim((string) ($existing['latitude'] ?? ''));
            $longitude = trim((string) ($existing['longitude'] ?? ''));
        }
    } elseif ($no === '' && isExpenseNoAuto()) {
        $no = generateExpenseNo($conn);
    }
    if ($no === '') {
        return ['ok' => false, 'error' => 'Expense number is required.'];
    }

    if ((int) ($sub['is_image_required'] ?? 0) === 1 && $attachment === '') {
        return ['ok' => false, 'error' => 'Image upload is required for this subcategory.'];
    }

    $escNo = $conn->real_escape_string($no);
    $dup = $conn->query("SELECT id FROM expenses WHERE expense_no = '{$escNo}' AND id <> " . (int) $id . ' LIMIT 1');
    if ($dup && $dup->num_rows > 0) {
        return ['ok' => false, 'error' => 'Expense number already exists.'];
    }

    $escDate = $conn->real_escape_string($date);
    $dupEntry = $conn->query(
        'SELECT id FROM expenses
         WHERE user_id = ' . (int) $employeeId . '
           AND category_id = ' . (int) $categoryId . '
           AND subcategory_id = ' . (int) $subcategoryId . "
           AND expense_date = '" . $escDate . "'
           AND status = 'active'
           AND expense_status <> 'Rejected'
           AND id <> " . (int) $id . '
         LIMIT 1'
    );
    if ($dupEntry && $dupEntry->num_rows > 0) {
        return ['ok' => false, 'error' => 'Expense already exists for this category, subcategory and date.'];
    }
    $escDesc = $conn->real_escape_string($description);
    $escAtt = $attachment !== '' ? ("'" . $conn->real_escape_string($attachment) . "'") : 'NULL';
    $escLat = $latitude !== '' ? ("'" . $conn->real_escape_string($latitude) . "'") : 'NULL';
    $escLng = $longitude !== '' ? ("'" . $conn->real_escape_string($longitude) . "'") : 'NULL';

    if ($id > 0) {
        $ok = $conn->query(
            "UPDATE expenses SET
                expense_date = '" . $escDate . "',
                user_id = " . (int) $employeeId . ',
                category_id = ' . (int) $categoryId . ',
                subcategory_id = ' . (int) $subcategoryId . ',
                amount = ' . (float) $amount . ',
                km_qty = ' . (float) $kmQty . ',
                attachment = ' . $escAtt . ',
                latitude = ' . $escLat . ',
                longitude = ' . $escLng . ",
                description = '" . $escDesc . "',
                updated_by = " . (int) $userId . '
             WHERE id = ' . (int) $id
        );
        return $ok ? ['ok' => true, 'id' => $id, 'expense_no' => $no] : ['ok' => false, 'error' => 'Update failed.'];
    }

    $ok = $conn->query(
        "INSERT INTO expenses (expense_no, expense_date, user_id, category_id, subcategory_id, amount, km_qty, attachment, latitude, longitude, description, expense_status, status, created_by, updated_by)
         VALUES ('" . $escNo . "', '" . $escDate . "', " . (int) $employeeId . ', ' . (int) $categoryId . ', ' . (int) $subcategoryId . ', '
        . (float) $amount . ', ' . (float) $kmQty . ', ' . $escAtt . ', ' . $escLat . ', ' . $escLng . ", '" . $escDesc . "', 'Pending', 'active', " . (int) $userId . ', ' . (int) $userId . ')'
    );
    if (!$ok) {
        return ['ok' => false, 'error' => 'Save failed.'];
    }
    return ['ok' => true, 'id' => (int) $conn->insert_id, 'expense_no' => $no];
}

function setExpenseWorkflowStatus($id, $newStatus)
{
    $conn = getDBConnection();
    $row = getExpenseRow($id);
    if (!$row || !canApproveExpense($row)) {
        return false;
    }
    $newStatus = ucfirst(strtolower(trim((string) $newStatus)));
    if (!in_array($newStatus, ['Approved', 'Rejected'], true)) {
        return false;
    }
    $by = (int) auditUserId();
    $ok = $conn->query(
        "UPDATE expenses SET expense_status = '" . $conn->real_escape_string($newStatus) . "', updated_by = " . $by
        . ' WHERE id = ' . (int) $id . " AND expense_status = 'Pending'"
    );
    return $ok && (int) $conn->affected_rows > 0;
}

function softDeleteExpense($id)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $deletedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE expenses SET status = 'inactive', deleted_at = NOW(), deleted_by = " . (int) $deletedBy
        . " WHERE id = " . $id . " AND status = 'active'"
    );
    return $ok && (int) $conn->affected_rows > 0;
}

function restoreExpense($id)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $updatedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE expenses SET status = 'active', deleted_at = NULL, deleted_by = 0, updated_by = " . (int) $updatedBy
        . " WHERE id = " . $id . " AND status = 'inactive'"
    );
    return $ok && (int) $conn->affected_rows > 0;
}

function expenseAjaxListJson()
{
    $conn = getDBConnection();
    ensureExpenseTables($conn);
    $dt = crmDtParams(100);
    $q = $dt['search'];
    $recordStatus = apiNormalizeRecordStatusFilter($_POST['record_status'] ?? 'active');
    $filterUserId = (int) ($_POST['user_id'] ?? 0);
    $canDelete = canAccess('expenses', 'delete');
    $canEdit = canAccess('expenses', 'edit');
    $canAllData = isAdmin() || canAccess('expenses', 'all_data');
    if (!$canDelete && $recordStatus !== 'active') {
        $recordStatus = 'active';
    }
    $userOpts = getExpenseUserOptions();
    $catMap = getExpenseCategoryOptions();
    $where = [];
    if ($recordStatus === 'active') {
        $where[] = "e.status = 'active'";
    } elseif ($recordStatus === 'inactive') {
        $where[] = "e.status = 'inactive'";
    }
    if (!$canAllData) {
        if (canAccess('expenses', 'personal_data')) {
            if (!function_exists('teamScopeSql')) {
                require_once __DIR__ . '/permission_helper.php';
            }
            $where[] = teamScopeSql('e.user_id');
            $filterUserId = 0;
        } else {
            $where[] = '1=0';
            $filterUserId = 0;
        }
    }
    $whereBase = $where;
    if ($canAllData && $filterUserId > 0) {
        $where[] = 'e.user_id = ' . $filterUserId;
    }
    if ($q !== '') {
        $like = $conn->real_escape_string('%' . $q . '%');
        $where[] = "(e.expense_no LIKE '{$like}' OR e.description LIKE '{$like}')";
    }
    if ($where === []) {
        $where[] = '1=1';
    }
    $whereSql = implode(' AND ', $where);
    $whereBaseSql = implode(' AND ', $whereBase !== [] ? $whereBase : ['1=1']);
    [$recordsTotal, $recordsFiltered, $res] = crmDtQuery(
        $conn,
        'e.*',
        'expenses e WHERE ' . $whereSql,
        'e.id DESC',
        $dt,
        'expenses e WHERE ' . $whereBaseSql
    );
    $data = [];
    $sr = $dt['start'] + 1;
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            $isActive = dbIsStatusActive($row['status'] ?? 1);
            $label = (string) ($row['expense_no'] ?? ('#' . $id));
            $canRowEdit = $canEdit && canAccessExpenseRecord($row) && strtolower((string) ($row['expense_status'] ?? '')) === 'pending';
            $actions = _expenseActionMenu($id, $label, $row, $isActive, $canRowEdit, $canDelete);
            if (!function_exists('crmRecordStatusToggleHtml')) {
                require_once __DIR__ . '/record_status_helper.php';
            }
            $recordStatusCell = crmRecordStatusToggleHtml($id, $isActive, [
                'can_toggle' => $canDelete,
                'activate_url' => app_url('expenses/restore.php?id=' . $id),
                'deactivate_url' => app_url('expenses/delete.php?id=' . $id),
            ]);
            $uid = (int) ($row['user_id'] ?? 0);
            $data[] = [
                '<span class="crm-sr">' . ($sr++) . '</span>',
                '<span class="code-badge">' . htmlspecialchars($label) . '</span>',
                htmlspecialchars(date('d-m-Y', strtotime((string) ($row['expense_date'] ?? '')))),
                htmlspecialchars($userOpts[$uid] ?? '—'),
                htmlspecialchars($catMap[(int) ($row['category_id'] ?? 0)] ?? '—'),
                '₹' . number_format((float) ($row['amount'] ?? 0), 2),
                expenseWorkflowBadge((string) ($row['expense_status'] ?? '')),
                $recordStatusCell,
                $actions,
            ];
        }
    }
    return crmDtResponse($dt['draw'], $recordsTotal, $recordsFiltered, $data);
}

function _expenseActionMenu($id, $label, array $row, $isActive, $canEdit, $canDelete)
{
    $esc = htmlspecialchars($label);
    $items = '';
    if ($isActive && $canEdit) {
        $items .= '<a href="' . htmlspecialchars(app_url('expenses/edit.php?id=' . $id)) . '" class="crm-action-item"><i class="fa-solid fa-pen"></i><span>Edit</span></a>';
    }
    if ($isActive && canApproveExpense($row)) {
        $items .= '<a href="' . htmlspecialchars(app_url('expenses/approve.php?id=' . $id)) . '" class="crm-action-item btn-exp-approve" data-ajax="1"><i class="fa-solid fa-check"></i><span>Approve</span></a>';
        $items .= '<a href="' . htmlspecialchars(app_url('expenses/reject.php?id=' . $id)) . '" class="crm-action-item is-danger btn-exp-reject" data-ajax="1"><i class="fa-solid fa-xmark"></i><span>Reject</span></a>';
    }
    if ($isActive && $canDelete) {
        $items .= '<a href="' . htmlspecialchars(app_url('expenses/delete.php?id=' . $id)) . '" class="crm-action-item is-danger btn-delete" data-ajax="1" data-name="' . $esc . '"><i class="fa-solid fa-trash"></i><span>Delete</span></a>';
    }
    if ($items === '') {
        return '<span class="crm-cell-empty">—</span>';
    }
    return '<div class="crm-action-menu"><button type="button" class="crm-action-dots" aria-expanded="false"><i class="fa-solid fa-ellipsis-vertical"></i></button><div class="crm-action-dropdown" role="menu" hidden>' . $items . '</div></div>';
}