<?php
/**
 * Inquiry — Assign / Transfer History (Admin)
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/inquiry_helper.php';
require_once __DIR__ . '/../includes/date_helper.php';

requireLogin();
requireAccess('inquiry', 'view');
ensureInquiryTables();

if (!isAdmin()) {
    header('Location: ' . app_url('inquiry/index.php'));
    exit;
}

$users = getInquiryUserOptions();
$filters = [
    'q' => trim((string) ($_GET['q'] ?? '')),
    'from_user_id' => (int) ($_GET['from_user_id'] ?? 0),
    'to_user_id' => (int) ($_GET['to_user_id'] ?? 0),
    'action_type' => trim((string) ($_GET['action_type'] ?? '')),
    'inquiry_id' => (int) ($_GET['inquiry_id'] ?? 0),
];
$rows = getInquiryAssignHistory($filters, 300);

$actionLabels = [
    'create' => 'Created',
    'assign' => 'Assign Change',
    'bulk_transfer' => 'Bulk Transfer',
];

$pageTitle = 'Assign History';
$useSidebar = true;
$sidebarActive = 'inquiry';
require_once __DIR__ . '/../includes/header.php';

function inqHistUserName($id, array $users)
{
    $id = (int) $id;
    if ($id <= 0) {
        return '—';
    }
    return $users[$id] ?? ('#' . $id);
}
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('inquiry/index.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to Inquiry
        </a>
        <div class="toolbar-actions">
            <a href="<?php echo app_url('inquiry/transfer.php'); ?>" class="btn-secondary">
                <i class="fa-solid fa-right-left"></i> Bulk Transfer
            </a>
        </div>
    </div>

    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--brand">
                <i class="fa-solid fa-clock-rotate-left"></i>
            </div>
            <div>
                <h1>Assign History</h1>
                <p>All inquiry assign / ownership transfer logs</p>
            </div>
        </div>
    </div>

    <div class="data-card data-card-pad crm-filter-card mb-14">
        <form method="get" class="crm-filter-bar" autocomplete="off">
            <div class="crm-row">
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="hist_q">Search</label>
                        <input type="text" id="hist_q" name="q" class="form-control"
                               value="<?php echo htmlspecialchars($filters['q']); ?>"
                               placeholder="Inquiry No / Batch / Remark">
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="hist_from">From User</label>
                        <select id="hist_from" name="from_user_id" class="form-control js-select2">
                            <option value="0">All</option>
                            <?php foreach ($users as $uid => $ulabel): ?>
                                <option value="<?php echo (int) $uid; ?>" <?php echo $filters['from_user_id'] === (int) $uid ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars((string) $ulabel); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="hist_to">To User</label>
                        <select id="hist_to" name="to_user_id" class="form-control js-select2">
                            <option value="0">All</option>
                            <?php foreach ($users as $uid => $ulabel): ?>
                                <option value="<?php echo (int) $uid; ?>" <?php echo $filters['to_user_id'] === (int) $uid ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars((string) $ulabel); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="hist_action">Action</label>
                        <select id="hist_action" name="action_type" class="form-control js-select2">
                            <option value="">All</option>
                            <?php foreach ($actionLabels as $ak => $alabel): ?>
                                <option value="<?php echo htmlspecialchars($ak); ?>" <?php echo $filters['action_type'] === $ak ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($alabel); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-3 crm-filter-actions">
                    <button type="submit" class="btn-primary"><i class="fa-solid fa-filter"></i> Apply</button>
                    <a href="<?php echo app_url('inquiry/assign_history.php'); ?>" class="btn-secondary">
                        <i class="fa-solid fa-rotate-left"></i> Reset
                    </a>
                </div>
            </div>
        </form>
    </div>

    <div class="data-card data-card-pad">
        <div class="table-wrap">
            <table class="data-table w-full">
                <thead>
                    <tr>
                        <th>Date/Time</th>
                        <th>Action</th>
                        <th>Inquiry No</th>
                        <th>Created By</th>
                        <th>Assign To</th>
                        <th>Done By</th>
                        <th>Batch / Remark</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($rows === []): ?>
                    <tr>
                        <td colspan="7" class="text-muted text-center-pad-18">No assign history yet.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $h): ?>
                        <?php
                        $inqId = (int) ($h['inquiry_id'] ?? 0);
                        $inqNo = (string) ($h['inquiry_no'] ?? '');
                        $action = (string) ($h['action_type'] ?? '');
                        $fromCb = (int) ($h['from_created_by'] ?? 0);
                        $toCb = (int) ($h['to_created_by'] ?? 0);
                        $fromAt = (int) ($h['from_assign_to'] ?? 0);
                        $toAt = (int) ($h['to_assign_to'] ?? 0);
                        $batch = trim((string) ($h['batch_id'] ?? ''));
                        $remarks = trim((string) ($h['remarks'] ?? ''));
                        $when = (string) ($h['created_at'] ?? '');
                        $whenShow = $when !== '' ? date('d-m-Y h:i A', strtotime($when)) : '—';
                        ?>
                        <tr>
                            <td><?php echo htmlspecialchars($whenShow); ?></td>
                            <td>
                                <span class="code-badge"><?php echo htmlspecialchars($actionLabels[$action] ?? $action); ?></span>
                            </td>
                            <td>
                                <?php if ($inqId > 0): ?>
                                    <a href="<?php echo app_url('inquiry/view.php?id=' . $inqId); ?>">
                                        <?php echo htmlspecialchars($inqNo !== '' ? $inqNo : ('#' . $inqId)); ?>
                                    </a>
                                <?php else: ?>
                                    <?php echo htmlspecialchars($inqNo !== '' ? $inqNo : '—'); ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($fromCb === $toCb): ?>
                                    <?php echo htmlspecialchars(inqHistUserName($toCb, $users)); ?>
                                <?php else: ?>
                                    <span class="text-muted"><?php echo htmlspecialchars(inqHistUserName($fromCb, $users)); ?></span>
                                    <i class="fa-solid fa-arrow-right assign-arrow-icon"></i>
                                    <strong><?php echo htmlspecialchars(inqHistUserName($toCb, $users)); ?></strong>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($fromAt === $toAt): ?>
                                    <?php echo htmlspecialchars(inqHistUserName($toAt, $users)); ?>
                                <?php else: ?>
                                    <span class="text-muted"><?php echo htmlspecialchars(inqHistUserName($fromAt, $users)); ?></span>
                                    <i class="fa-solid fa-arrow-right assign-arrow-icon"></i>
                                    <strong><?php echo htmlspecialchars(inqHistUserName($toAt, $users)); ?></strong>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars(inqHistUserName((int) ($h['transferred_by'] ?? 0), $users)); ?></td>
                            <td>
                                <?php if ($batch !== ''): ?>
                                    <div><code><?php echo htmlspecialchars($batch); ?></code></div>
                                <?php endif; ?>
                                <?php if ($remarks !== ''): ?>
                                    <small class="text-muted"><?php echo htmlspecialchars($remarks); ?></small>
                                <?php elseif ($batch === ''): ?>
                                    —
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
