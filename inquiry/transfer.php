<?php
/**
 * Inquiry — Bulk Transfer (Admin)
 * Move all inquiries from one sales person to another.
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/inquiry_helper.php';

requireLogin();
requireAccess('inquiry', 'edit');
ensureInquiryTables();

if (!isAdmin()) {
    header('Location: ' . app_url('inquiry/index.php'));
    exit;
}

$users = getInquiryUserOptions();
$fromUserId = 0;
$toUserId = 0;
$matchBy = 'both';
$message = '';
$messageType = '';
$previewCount = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fromUserId = (int) ($_POST['from_user_id'] ?? 0);
    $toUserId = (int) ($_POST['to_user_id'] ?? 0);
    $matchBy = strtolower(trim((string) ($_POST['match_by'] ?? 'both')));
    if (!in_array($matchBy, ['created_by', 'assign_to', 'both'], true)) {
        $matchBy = 'both';
    }
    $action = strtolower(trim((string) ($_POST['action'] ?? 'preview')));

    if ($action === 'transfer') {
        $result = bulkTransferInquiries(
            $fromUserId,
            $toUserId,
            $matchBy,
            true,
            (int) ($_SESSION['user_id'] ?? 0)
        );
        if ($result['ok']) {
            $n = (int) ($result['count'] ?? 0);
            $message = $n > 0
                ? $n . ' inquir' . ($n === 1 ? 'y' : 'ies') . ' transferred from '
                    . ($result['from_name'] ?? '') . ' to ' . ($result['to_name'] ?? '') . '.'
                : 'No matching inquiries found to transfer.';
            $messageType = $n > 0 ? 'success' : 'error';
            $previewCount = 0;
        } else {
            $message = (string) ($result['error'] ?? 'Transfer failed.');
            $messageType = 'error';
            $previewCount = countInquiriesForTransfer($fromUserId, $matchBy, true);
        }
    } else {
        if ($fromUserId <= 0 || $toUserId <= 0) {
            $message = 'Select both From and To sales person.';
            $messageType = 'error';
        } elseif ($fromUserId === $toUserId) {
            $message = 'From and To must be different users.';
            $messageType = 'error';
        } else {
            $previewCount = countInquiriesForTransfer($fromUserId, $matchBy, true);
            $message = $previewCount . ' inquir' . ($previewCount === 1 ? 'y' : 'ies')
                . ' will be transferred.';
            $messageType = $previewCount > 0 ? 'success' : 'error';
        }
    }
}

$pageTitle = 'Bulk Transfer Inquiries';
$useSidebar = true;
$sidebarActive = 'inquiry';
$extraCss = [
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css',
];
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('inquiry/index.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to Inquiry
        </a>
        <div class="toolbar-actions">
            <a href="<?php echo app_url('inquiry/assign_history.php'); ?>" class="btn-secondary">
                <i class="fa-solid fa-clock-rotate-left"></i> Assign History
            </a>
        </div>
    </div>

    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--brand">
                <i class="fa-solid fa-right-left"></i>
            </div>
            <div>
                <h1>Bulk Transfer Inquiries</h1>
                <p>Move one sales person’s inquiries to another (Created By + Assign To)</p>
            </div>
        </div>
    </div>

    <div class="data-card data-card-pad max-w-720">
        <form method="post" id="inquiryTransferForm" autocomplete="off">
            <div class="crm-row">
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="from_user_id">From Sales Person <span class="req">*</span></label>
                        <select id="from_user_id" name="from_user_id" class="form-control js-select2" required>
                            <option value="">Select</option>
                            <?php foreach ($users as $uid => $ulabel): ?>
                                <option value="<?php echo (int) $uid; ?>" <?php echo $fromUserId === (int) $uid ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars((string) $ulabel); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="to_user_id">To Sales Person <span class="req">*</span></label>
                        <select id="to_user_id" name="to_user_id" class="form-control js-select2" required>
                            <option value="">Select</option>
                            <?php foreach ($users as $uid => $ulabel): ?>
                                <option value="<?php echo (int) $uid; ?>" <?php echo $toUserId === (int) $uid ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars((string) $ulabel); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="match_by">Match Inquiries By</label>
                        <select id="match_by" name="match_by" class="form-control js-select2">
                            <option value="both" <?php echo $matchBy === 'both' ? 'selected' : ''; ?>>Created By OR Assign To</option>
                            <option value="created_by" <?php echo $matchBy === 'created_by' ? 'selected' : ''; ?>>Created By only</option>
                            <option value="assign_to" <?php echo $matchBy === 'assign_to' ? 'selected' : ''; ?>>Assign To only</option>
                        </select>
                        <small class="form-help">
                            Transfer updates both <strong>Created By</strong> and <strong>Assign To</strong> to the To person.
                            Only active inquiries are transferred.
                        </small>
                    </div>
                </div>
            </div>

            <?php if ($previewCount > 0 && $fromUserId > 0 && $toUserId > 0 && $fromUserId !== $toUserId): ?>
                <div class="form-help mb-14">
                    Ready to transfer <strong><?php echo (int) $previewCount; ?></strong> inquir<?php echo $previewCount === 1 ? 'y' : 'ies'; ?>.
                </div>
            <?php endif; ?>

            <div class="form-actions flex-wrap-gap-10">
                <button type="submit" name="action" value="preview" class="btn-secondary">
                    <i class="fa-solid fa-eye"></i> Preview Count
                </button>
                <button type="submit" name="action" value="transfer" id="inquiryTransferBtn" class="btn-primary">
                    <i class="fa-solid fa-right-left"></i> Transfer Now
                </button>
            </div>
        </form>
    </div>
</main>
<script>
(function () {
    var form = document.getElementById('inquiryTransferForm');
    var transferBtn = document.getElementById('inquiryTransferBtn');
    if (!form || !transferBtn) return;

    transferBtn.addEventListener('click', function (e) {
        e.preventDefault();
        if (window.CrmFormGuard && typeof window.CrmFormGuard.validate === 'function') {
            if (!window.CrmFormGuard.validate(form)) {
                return;
            }
        } else if (!form.reportValidity || !form.reportValidity()) {
            if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
                form.reportValidity();
            }
            return;
        }
        var fromEl = document.getElementById('from_user_id');
        var toEl = document.getElementById('to_user_id');
        var fromId = fromEl ? String(fromEl.value || '') : '';
        var toId = toEl ? String(toEl.value || '') : '';
        if (!fromId || !toId) {
            return;
        }
        if (fromId === toId) {
            if (window.toastr) {
                toastr.error('From and To must be different users.');
            } else {
                alert('From and To must be different users.');
            }
            return;
        }

        function doTransfer() {
            var existing = form.querySelector('input[name="action"][data-transfer-action="1"]');
            if (existing) existing.remove();
            var hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'action';
            hidden.value = 'transfer';
            hidden.setAttribute('data-transfer-action', '1');
            form.appendChild(hidden);
            form.submit();
        }

        if (window.ConfirmDelete && typeof window.ConfirmDelete.ask === 'function') {
            window.ConfirmDelete.ask(
                'Transfer matching inquiries to the selected sales person? This cannot be undone easily.',
                doTransfer,
                {
                    title: 'Are you sure?',
                    yesHtml: '<i class="fa-solid fa-right-left"></i> Yes, Transfer',
                    cancelLabel: 'No, cancel please!',
                    iconClass: 'fa-solid fa-right-left'
                }
            );
        }
    });
})();
</script>
<?php if ($message !== ''): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof toastr !== 'undefined') {
        toastr.options = { closeButton: true, progressBar: true, positionClass: 'toast-top-right', timeOut: 3500 };
        toastr[<?php echo json_encode($messageType === 'error' ? 'error' : 'success'); ?>](<?php echo json_encode($message); ?>);
    }
});
</script>
<?php endif; ?>
<?php
$extraJs = [
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
];
require_once __DIR__ . '/../includes/footer.php';
