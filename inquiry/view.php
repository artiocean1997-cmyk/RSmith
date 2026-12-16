<?php
/**
 * Inquiry — View (read-only)
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/inquiry_helper.php';
require_once __DIR__ . '/../includes/customer_helper.php';
require_once __DIR__ . '/../includes/master_helper.php';
require_once __DIR__ . '/../includes/date_helper.php';
require_once __DIR__ . '/../includes/followup_helper.php';

requireLogin();
ensureInquiryTables();
ensureMasterTables();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id <= 0) {
    dbRedirect(app_url('inquiry/index.php'));
}

requireAccess('inquiry', 'view');

$row = getInquiryRow($id);
if (!$row || !canAccessInquiryRecord($row)) {
    dbRedirect(app_url('inquiry/index.php'));
}

$isActive = dbIsStatusActive($row['status'] ?? 0);
$canEdit = $isActive && canAccess('inquiry', 'edit');
$canConvert = $isActive && (canAccess('customers', 'add') || canAccess('inquiry', 'edit'));
$linkedCustomerId = (int) ($row['customer_id'] ?? 0);

$inqStatuses = getInquiryStatuses();
$fuStatuses = getFollowUpStatuses();
$fuReasons = getMasterSelectOptions('follow_up_reasons', 'sort_order ASC, name ASC');
$fuThrough = getFollowUpThroughOptions();
$inqSources = getInquirySources();
$productOptions = getInquiryProductOptions();
$inquiryProducts = getInquiryProducts($id);

$countries = getMasterSelectOptions('countries');
$states = getMasterSelectOptions('states');
$cities = getMasterSelectOptions('cities');
$areas = getMasterSelectOptions('areas');

$createdByName = getInquiryUserName((int) ($row['created_by'] ?? 0)) ?: '—';
$assignToName = getInquiryUserName((int) ($row['assign_to'] ?? 0)) ?: '—';
$statusHistory = getInquiryStatusHistory($id, 100);
$assignHistory = isAdmin() ? getInquiryAssignHistory(['inquiry_id' => $id], 50) : [];
$assignHistoryUsers = $assignHistory !== [] ? getInquiryUserOptions() : [];

$statusName = $inqStatuses[(int) ($row['inquiry_status_id'] ?? 0)] ?? '';
$fuName = $fuStatuses[(int) ($row['follow_up_status_id'] ?? 0)] ?? '';
$sourceName = $inqSources[(int) ($row['inquiry_source_id'] ?? 0)] ?? '';

if (!function_exists('inqViewVal')) {
    function inqViewVal($v)
    {
        $v = trim((string) $v);
        return $v !== '' ? $v : '—';
    }
}

$formError = '';
if (!empty($_SESSION['inquiry_form_error'])) {
    $formError = (string) $_SESSION['inquiry_form_error'];
    unset($_SESSION['inquiry_form_error']);
}

$pageTitle = 'View Inquiry';
$useSidebar = true;
$sidebarActive = 'inquiry';
$extraCss = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('inquiry/index.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to Inquiry List
        </a>
        <div class="toolbar-actions">
            <?php if ($canConvert && $linkedCustomerId <= 0): ?>
            <a href="<?php echo app_url('inquiry/convert_customer.php?id=' . $id); ?>" class="btn-secondary js-convert-customer">
                <i class="fa-solid fa-user-plus"></i> Convert to Customer
            </a>
            <?php elseif ($linkedCustomerId > 0 && canAccess('customers', 'view')): ?>
            <a href="<?php echo app_url('customers/view.php?id=' . $linkedCustomerId); ?>" class="btn-secondary">
                <i class="fa-solid fa-user-check"></i> View Customer
            </a>
            <?php endif; ?>
            <?php if ($isActive && canAccess('quotation', 'add')): ?>
            <a href="<?php echo app_url('quotation/add.php?inquiry_id=' . $id); ?>" class="btn-secondary">
                <i class="fa-solid fa-file-invoice-dollar"></i> Create Quotation
            </a>
            <?php endif; ?>
            <?php if ($canEdit): ?>
            <a href="<?php echo app_url('inquiry/edit.php?id=' . $id); ?>" class="btn-primary">
                <i class="fa-solid fa-pen"></i> Edit
            </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--brand">
                <i class="fa-solid fa-eye"></i>
            </div>
            <div>
                <h1>View Inquiry</h1>
                <p><?php echo htmlspecialchars((string) ($row['inquiry_no'] ?? '')); ?></p>
            </div>
        </div>
    </div>

    <?php if (!$isActive): ?>
        <div class="crm-view-banner is-deleted">This inquiry is deleted.</div>
    <?php endif; ?>

    <div class="crm-view-layout">
        <section class="data-card data-card-pad crm-view-card">
            <h2 class="crm-view-section-title"><i class="fa-solid fa-file-lines"></i> Basic Details</h2>
            <div class="crm-view-grid">
                <div class="crm-view-item">
                    <span class="crm-view-label">Inquiry No</span>
                    <span class="crm-view-value code-badge"><?php echo htmlspecialchars(inqViewVal($row['inquiry_no'] ?? '')); ?></span>
                </div>
                <div class="crm-view-item">
                    <span class="crm-view-label">Inquiry Date</span>
                    <span class="crm-view-value"><?php echo htmlspecialchars(formatDateDisplay($row['inquiry_date'] ?? '') ?: '—'); ?></span>
                </div>
                <div class="crm-view-item">
                    <span class="crm-view-label">Source of Inquiry</span>
                    <span class="crm-view-value"><?php echo htmlspecialchars(inqViewVal($sourceName)); ?></span>
                </div>
                <div class="crm-view-item">
                    <span class="crm-view-label">Customer Name</span>
                    <span class="crm-view-value"><?php echo htmlspecialchars(inqViewVal($row['customer_name'] ?? '')); ?></span>
                </div>
                <div class="crm-view-item">
                    <span class="crm-view-label">Contact Person Name</span>
                    <span class="crm-view-value"><?php echo htmlspecialchars(inqViewVal($row['contact_person_name'] ?? '')); ?></span>
                </div>
                <div class="crm-view-item">
                    <span class="crm-view-label">Company</span>
                    <span class="crm-view-value"><?php echo htmlspecialchars(inqViewVal($row['company_name'] ?? '')); ?></span>
                </div>
                <div class="crm-view-item">
                    <span class="crm-view-label">Created By</span>
                    <span class="crm-view-value"><?php echo htmlspecialchars($createdByName); ?></span>
                </div>
            </div>
        </section>

        <section class="data-card data-card-pad crm-view-card">
            <h2 class="crm-view-section-title"><i class="fa-solid fa-address-book"></i> Contact</h2>
            <div class="crm-view-grid">
                <div class="crm-view-item">
                    <span class="crm-view-label">Phone</span>
                    <span class="crm-view-value"><?php
                        $phone = trim((string) ($row['phone'] ?? ''));
                        echo $phone !== ''
                            ? '<a class="crm-view-link" href="tel:' . htmlspecialchars($phone) . '"><i class="fa-solid fa-phone"></i> ' . htmlspecialchars($phone) . '</a>'
                            : '—';
                    ?></span>
                </div>
                <div class="crm-view-item">
                    <span class="crm-view-label">WhatsApp</span>
                    <span class="crm-view-value"><?php
                        $wa = trim((string) ($row['whatsapp'] ?? ''));
                        echo $wa !== ''
                            ? '<a class="crm-view-link is-wa" href="https://wa.me/' . preg_replace('/\D+/', '', $wa) . '" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> ' . htmlspecialchars($wa) . '</a>'
                            : '—';
                    ?></span>
                </div>
                <div class="crm-view-item">
                    <span class="crm-view-label">Email</span>
                    <span class="crm-view-value"><?php
                        $email = trim((string) ($row['email'] ?? ''));
                        echo $email !== ''
                            ? '<a class="crm-view-link is-email" href="mailto:' . htmlspecialchars($email) . '"><i class="fa-solid fa-envelope"></i><span>' . htmlspecialchars($email) . '</span></a>'
                            : '—';
                    ?></span>
                </div>
                <div class="crm-view-item">
                    <span class="crm-view-label">Website</span>
                    <span class="crm-view-value"><?php
                        $website = trim((string) ($row['website'] ?? ''));
                        if ($website !== '') {
                            $websiteHref = preg_match('#^https?://#i', $website) ? $website : ('https://' . $website);
                            echo '<a class="crm-view-link" href="' . htmlspecialchars($websiteHref) . '" target="_blank" rel="noopener"><i class="fa-solid fa-globe"></i><span>' . htmlspecialchars($website) . '</span></a>';
                        } else {
                            echo '—';
                        }
                    ?></span>
                </div>
            </div>
        </section>

        <section class="data-card data-card-pad crm-view-card">
            <h2 class="crm-view-section-title"><i class="fa-solid fa-location-dot"></i> Location</h2>
            <div class="crm-view-grid">
                <div class="crm-view-item">
                    <span class="crm-view-label">Country</span>
                    <span class="crm-view-value"><?php echo htmlspecialchars(inqViewVal($countries[(int) ($row['country_id'] ?? 0)] ?? '')); ?></span>
                </div>
                <div class="crm-view-item">
                    <span class="crm-view-label">State</span>
                    <span class="crm-view-value"><?php echo htmlspecialchars(inqViewVal($states[(int) ($row['state_id'] ?? 0)] ?? '')); ?></span>
                </div>
                <div class="crm-view-item">
                    <span class="crm-view-label">City</span>
                    <span class="crm-view-value"><?php echo htmlspecialchars(inqViewVal($cities[(int) ($row['city_id'] ?? 0)] ?? '')); ?></span>
                </div>
                <div class="crm-view-item">
                    <span class="crm-view-label">Area</span>
                    <span class="crm-view-value"><?php echo htmlspecialchars(inqViewVal($areas[(int) ($row['area_id'] ?? 0)] ?? '')); ?></span>
                </div>
                <div class="crm-view-item crm-view-item-full">
                    <span class="crm-view-label">Address</span>
                    <span class="crm-view-value crm-view-block"><?php echo nl2br(htmlspecialchars(inqViewVal($row['address'] ?? ''))); ?></span>
                </div>
            </div>
        </section>

        <section class="data-card data-card-pad crm-view-card">
            <h2 class="crm-view-section-title"><i class="fa-solid fa-flag"></i> Status &amp; Follow Up</h2>
            <div class="crm-view-grid">
                <div class="crm-view-item">
                    <span class="crm-view-label">Inquiry Status</span>
                    <span class="crm-view-value"><?php echo htmlspecialchars(inqViewVal($statusName)); ?></span>
                </div>
                <div class="crm-view-item">
                    <span class="crm-view-label">Follow Up Status</span>
                    <span class="crm-view-value"><?php echo htmlspecialchars(inqViewVal($fuName)); ?></span>
                </div>
                <div class="crm-view-item">
                    <span class="crm-view-label">Follow Up Date</span>
                    <span class="crm-view-value"><?php echo htmlspecialchars(formatDateDisplay($row['follow_up_date'] ?? '') ?: '—'); ?></span>
                </div>
                <div class="crm-view-item">
                    <span class="crm-view-label">Assign To</span>
                    <span class="crm-view-value"><?php echo htmlspecialchars($assignToName); ?></span>
                </div>
            </div>
        </section>

        <section class="data-card data-card-pad crm-view-card crm-view-card-wide">
            <h2 class="crm-view-section-title">
                <i class="fa-solid fa-clock-rotate-left"></i> Inquiry Status History
                <?php if ($statusHistory !== []): ?>
                <span class="fu-count-badge">(<?php echo count($statusHistory); ?>)</span>
                <?php endif; ?>
            </h2>
            <?php if ($statusHistory === []): ?>
                <p class="crm-view-empty">No inquiry status changes yet.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table w-full">
                        <thead>
                            <tr>
                                <th>Date/Time</th>
                                <th>From Status</th>
                                <th>To Status</th>
                                <th>Changed By</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($statusHistory as $h):
                            $when = (string) ($h['created_at'] ?? '');
                            $whenShow = $when !== '' ? date('d-m-Y h:i A', strtotime($when)) : '—';
                            $fromId = (int) ($h['from_status_id'] ?? 0);
                            $toId = (int) ($h['to_status_id'] ?? 0);
                            $fromName = trim((string) ($h['from_status_name'] ?? ''));
                            $toName = trim((string) ($h['to_status_name'] ?? ''));
                            $byName = trim((string) ($h['changed_by_name'] ?? ''));
                            $byUser = trim((string) ($h['changed_by_username'] ?? ''));
                            if ($byName !== '' && $byUser !== '') {
                                $byLabel = $byName . ' (' . $byUser . ')';
                            } elseif ($byName !== '') {
                                $byLabel = $byName;
                            } elseif ($byUser !== '') {
                                $byLabel = $byUser;
                            } else {
                                $byId = (int) ($h['changed_by'] ?? 0);
                                $byLabel = $byId > 0 ? ('#' . $byId) : '—';
                            }
                            ?>
                            <tr>
                                <td><?php echo htmlspecialchars($whenShow); ?></td>
                                <td><?php
                                    if ($fromId > 0 && isset(getInquiryStatusRows()[$fromId])) {
                                        echo inquiryStatusBadge($fromId);
                                    } else {
                                        echo htmlspecialchars($fromId > 0 ? ($fromName !== '' ? $fromName : ('#' . $fromId)) : '—');
                                    }
                                ?></td>
                                <td><?php
                                    if ($toId > 0 && isset(getInquiryStatusRows()[$toId])) {
                                        echo inquiryStatusBadge($toId);
                                    } else {
                                        echo htmlspecialchars($toId > 0 ? ($toName !== '' ? $toName : ('#' . $toId)) : '—');
                                    }
                                ?></td>
                                <td><?php echo htmlspecialchars($byLabel); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section id="inquiryFollowUpSection" class="data-card data-card-pad crm-view-card crm-view-card-wide">
            <h2 class="crm-view-section-title">
                <i class="fa-solid fa-clock-rotate-left"></i> Follow-Up History
                <span id="fuCount" class="fu-count-badge"></span>
            </h2>
            <?php if ($canEdit): ?>
            <form id="fuAddForm" class="fu-add-form" autocomplete="off">
                <input type="hidden" name="action" value="add">
                <input type="hidden" name="inquiry_id" value="<?php echo $id; ?>">

                <div class="fu-form-row">
                    <div class="fu-form-field">
                        <label>Date <span class="req">*</span></label>
                        <input type="date" name="follow_up_date" required value="<?php echo date('Y-m-d'); ?>">
                    </div>
                    <div class="fu-form-field">
                        <label>Time</label>
                        <input type="time" name="follow_up_time" value="<?php echo date('H:i'); ?>">
                    </div>
                    <div class="fu-form-field">
                        <label>Inquiry Status</label>
                        <select name="inquiry_status_id">
                            <option value="0">Keep Current</option>
                            <?php foreach ($inqStatuses as $isId => $isName): ?>
                            <option value="<?php echo (int) $isId; ?>" <?php echo ((int) ($row['inquiry_status_id'] ?? 0) === (int) $isId) ? 'selected' : ''; ?>><?php echo htmlspecialchars($isName); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="fu-form-field">
                        <label>Follow-Up Status</label>
                        <select name="follow_up_status_id">
                            <option value="0">Select</option>
                            <?php foreach ($fuStatuses as $fsId => $fsName): ?>
                            <option value="<?php echo $fsId; ?>" <?php echo ((int) ($row['follow_up_status_id'] ?? 0) === (int) $fsId) ? 'selected' : ''; ?>><?php echo htmlspecialchars($fsName); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="fu-form-field">
                        <label>Reason</label>
                        <select name="follow_up_reason_id">
                            <option value="0">Select</option>
                            <?php foreach ($fuReasons as $frId => $frName): ?>
                            <option value="<?php echo (int) $frId; ?>"><?php echo htmlspecialchars($frName); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="fu-form-field">
                        <label>Through</label>
                        <select name="follow_up_through">
                            <option value="">Select</option>
                            <?php foreach ($fuThrough as $ftKey => $ftName): ?>
                            <option value="<?php echo htmlspecialchars((string) $ftKey); ?>"><?php echo htmlspecialchars($ftName); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="fu-form-field fu-form-field-wide">
                        <label>Follow-Up Details</label>
                        <input type="text" name="follow_up_details" placeholder="Follow-up details / notes..." maxlength="1000">
                    </div>
                    <div class="fu-form-field fu-form-field-btn">
                        <button type="submit" class="btn-primary btn-sm"><i class="fa-solid fa-plus"></i> Add</button>
                    </div>
                </div>
            </form>
            <?php endif; ?>
            <div id="fuListWrap">
                <p class="crm-view-empty">Loading...</p>
            </div>
        </section>

        <?php if (trim((string) ($row['requirement_details'] ?? '')) !== ''): ?>
        <section class="data-card data-card-pad crm-view-card crm-view-card-wide">
            <h2 class="crm-view-section-title"><i class="fa-solid fa-align-left"></i> Additional Notes</h2>
            <div class="crm-view-notes"><?php echo nl2br(htmlspecialchars((string) $row['requirement_details'])); ?></div>
        </section>
        <?php endif; ?>

        <?php
        $viewAttachment = trim((string) ($row['attachment'] ?? ''));
        if ($viewAttachment !== ''):
            $attUrl = function_exists('inquiryAttachmentUrl')
                ? inquiryAttachmentUrl($viewAttachment)
                : app_url('uploads/inquiry/' . rawurlencode(basename($viewAttachment)));
            $attExt = strtolower(pathinfo($viewAttachment, PATHINFO_EXTENSION));
            $isImage = in_array($attExt, ['jpg','jpeg','png','gif','webp']);
        ?>
        <section class="data-card data-card-pad crm-view-card crm-view-card-wide">
            <h2 class="crm-view-section-title"><i class="fa-solid fa-paperclip"></i> Attachment</h2>
            <?php if ($isImage): ?>
                <a href="<?php echo $attUrl; ?>" target="_blank">
                    <img src="<?php echo $attUrl; ?>" alt="Attachment" class="inq-att-img">
                </a>
            <?php else: ?>
                <a href="<?php echo $attUrl; ?>" target="_blank" class="btn-sm btn-primary" class="flex-inline-center-gap4">
                    <i class="fa-solid fa-download"></i> <?php echo htmlspecialchars($viewAttachment); ?>
                </a>
            <?php endif; ?>
        </section>
        <?php endif; ?>

        <?php if (isAdmin()): ?>
        <section class="data-card data-card-pad crm-view-card crm-view-card-wide">
            <h2 class="crm-view-section-title"><i class="fa-solid fa-clock-rotate-left"></i> Assign History</h2>
            <?php if ($assignHistory === []): ?>
                <p class="crm-view-empty">No assign history for this inquiry.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table w-full">
                        <thead>
                            <tr>
                                <th>Date/Time</th>
                                <th>Action</th>
                                <th>Created By</th>
                                <th>Assign To</th>
                                <th>Done By</th>
                                <th>Remark</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php
                        $histActionLabels = [
                            'create' => 'Created',
                            'assign' => 'Assign Change',
                            'bulk_transfer' => 'Bulk Transfer',
                        ];
                        foreach ($assignHistory as $h):
                            $fromCb = (int) ($h['from_created_by'] ?? 0);
                            $toCb = (int) ($h['to_created_by'] ?? 0);
                            $fromAt = (int) ($h['from_assign_to'] ?? 0);
                            $toAt = (int) ($h['to_assign_to'] ?? 0);
                            $when = (string) ($h['created_at'] ?? '');
                            $whenShow = $when !== '' ? date('d-m-Y h:i A', strtotime($when)) : '—';
                            $actionKey = (string) ($h['action_type'] ?? '');
                            $cbLabel = $fromCb === $toCb
                                ? ($assignHistoryUsers[$toCb] ?? ($toCb > 0 ? '#' . $toCb : '—'))
                                : (($assignHistoryUsers[$fromCb] ?? ($fromCb > 0 ? '#' . $fromCb : '—'))
                                    . ' → '
                                    . ($assignHistoryUsers[$toCb] ?? ($toCb > 0 ? '#' . $toCb : '—')));
                            $atLabel = $fromAt === $toAt
                                ? ($assignHistoryUsers[$toAt] ?? ($toAt > 0 ? '#' . $toAt : '—'))
                                : (($assignHistoryUsers[$fromAt] ?? ($fromAt > 0 ? '#' . $fromAt : '—'))
                                    . ' → '
                                    . ($assignHistoryUsers[$toAt] ?? ($toAt > 0 ? '#' . $toAt : '—')));
                            $doneBy = (int) ($h['transferred_by'] ?? 0);
                            ?>
                            <tr>
                                <td><?php echo htmlspecialchars($whenShow); ?></td>
                                <td><?php echo htmlspecialchars($histActionLabels[$actionKey] ?? $actionKey); ?></td>
                                <td><?php echo htmlspecialchars($cbLabel); ?></td>
                                <td><?php echo htmlspecialchars($atLabel); ?></td>
                                <td><?php echo htmlspecialchars($assignHistoryUsers[$doneBy] ?? ($doneBy > 0 ? '#' . $doneBy : '—')); ?></td>
                                <td><?php echo htmlspecialchars((string) (($h['remarks'] ?? '') !== '' ? $h['remarks'] : '—')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
        <?php endif; ?>

        <section class="data-card data-card-pad crm-view-card crm-view-card-wide">
            <h2 class="crm-view-section-title"><i class="fa-solid fa-box"></i> Product Details</h2>
            <?php if ($inquiryProducts === []): ?>
                <p class="crm-view-empty">No products added.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table crm-view-product-table">
                        <thead>
                            <tr>
                                <th>Sr.</th>
                                <th>Product Name</th>
                                <th>Quantity</th>
                                <th>Requirements</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $sr = 1; foreach ($inquiryProducts as $line):
                                $pid = (int) ($line['product_id'] ?? 0);
                                $pname = $productOptions[$pid] ?? ('#' . $pid);
                            ?>
                            <tr>
                                <td><?php echo $sr++; ?></td>
                                <td><?php echo htmlspecialchars((string) $pname); ?></td>
                                <td><?php echo htmlspecialchars((string) ($line['qty'] ?? '1')); ?></td>
                                <td><?php echo htmlspecialchars(inqViewVal($line['requirements'] ?? '')); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>
<script>
(function () {
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.js-convert-customer');
        if (!btn) return;
        e.preventDefault();
        var href = btn.getAttribute('href');
        if (!href) return;
        var go = function () { window.location.href = href; };
        if (window.ConfirmDelete && typeof ConfirmDelete.ask === 'function') {
            ConfirmDelete.ask(
                'Convert this inquiry to a customer? Inquiry status will be set to Converted and Customer Edit form will open.',
                go,
                {
                    title: 'Are you sure?',
                    yesHtml: '<i class="fa-solid fa-user-plus"></i> Yes, Convert',
                    cancelLabel: 'No, cancel please!',
                    iconClass: 'fa-solid fa-user-plus'
                }
            );
        } else {
            go();
        }
    });
})();
</script>
<script>
(function () {
    var fuUrl = '<?php echo app_url("inquiry/ajax_followup.php"); ?>';
    var inquiryId = <?php echo $id; ?>;
    var wrap = document.getElementById('fuListWrap');
    var form = document.getElementById('fuAddForm');
    var badge = document.getElementById('fuCount');

    function loadFollowUps() {
        fetch(fuUrl + '?action=list&inquiry_id=' + inquiryId + '&ajax=1')
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d.ok) {
                    wrap.innerHTML = d.html;
                    if (badge) badge.textContent = d.count > 0 ? '(' + d.count + ')' : '';
                    bindDeleteBtns();
                }
            })
            .catch(function () { wrap.innerHTML = '<p class="crm-view-empty">Failed to load.</p>'; });
    }

    function bindDeleteBtns() {
        wrap.querySelectorAll('.js-fu-delete').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var id = btn.getAttribute('data-id');
                if (!confirm('Delete this follow-up?')) return;
                var fd = new FormData();
                fd.append('action', 'delete');
                fd.append('inquiry_id', inquiryId);
                fd.append('id', id);
                fd.append('ajax', '1');
                fetch(fuUrl, { method: 'POST', body: fd })
                    .then(function (r) { return r.json(); })
                    .then(function (d) { if (d.ok) loadFollowUps(); })
                    .catch(function () {});
            });
        });
    }

    if (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var fd = new FormData(form);
            fd.append('ajax', '1');
            var btn = form.querySelector('button[type="submit"]');
            if (btn) btn.disabled = true;
            var statusSelect = form.querySelector('[name="inquiry_status_id"]');
            var chosenStatus = statusSelect ? parseInt(statusSelect.value, 10) || 0 : 0;
            var currentStatus = <?php echo (int) ($row['inquiry_status_id'] ?? 0); ?>;
            fetch(fuUrl, { method: 'POST', body: fd })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (d.ok) {
                        if (chosenStatus > 0 && chosenStatus !== currentStatus) {
                            window.location.reload();
                            return;
                        }
                        form.reset();
                        form.querySelector('[name="follow_up_date"]').value = new Date().toISOString().slice(0, 10);
                        var now = new Date();
                        form.querySelector('[name="follow_up_time"]').value = ('0' + now.getHours()).slice(-2) + ':' + ('0' + now.getMinutes()).slice(-2);
                        loadFollowUps();
                        if (window.CrmHeaderNotify && typeof window.CrmHeaderNotify.refresh === 'function') {
                            window.CrmHeaderNotify.refresh();
                        }
                        if (window.toastr) toastr.success('Follow-up added.');
                        else if (window.Toast) Toast.success('Follow-up added.');
                    } else {
                        if (window.toastr) toastr.error(d.error || 'Failed.');
                        else if (window.Toast) Toast.error(d.error || 'Failed.');
                    }
                })
                .catch(function () {
                    if (window.toastr) toastr.error('Network error.');
                    else if (window.Toast) Toast.error('Network error.');
                })
                .finally(function () { if (btn) btn.disabled = false; });
        });
    }

    loadFollowUps();

    if (window.location.hash === '#inquiryFollowUpSection') {
        var fuSec = document.getElementById('inquiryFollowUpSection');
        if (fuSec) {
            setTimeout(function () {
                fuSec.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }, 120);
        }
    }
})();
</script>
<?php if ($formError !== ''): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof toastr !== 'undefined') {
        toastr.options = { closeButton: true, progressBar: true, positionClass: 'toast-top-right', timeOut: 4000 };
        toastr.error(<?php echo json_encode($formError); ?>);
    }
});
</script>
<?php endif; ?>
<?php
$extraJs = ['https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js'];
require_once __DIR__ . '/../includes/footer.php'; ?>
