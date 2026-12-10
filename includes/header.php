<?php
/**
 * Common Header
 * Used on authenticated pages (dashboard etc.)
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/settings.php';
requireLogin();

$companyName = getCompanyName();
$companyLogo = getDashboardLogo();
$loginLogo = getLoginLogo();
// Prefer full brand mark (login logo) in header when available
if (isCustomLogo($loginLogo)) {
    $companyLogo = $loginLogo;
}
// Logo / asset paths → local & live safe via app_url()
$logoSrc = (string) $companyLogo;
if ($logoSrc !== '' && strpos($logoSrc, 'http://') !== 0 && strpos($logoSrc, 'https://') !== 0) {
    $logoSrc = app_url(ltrim($logoSrc, '/'));
}

$headerNotifyItems = [];
$headerNotifyUnread = 0;
$headerEmpPhotoUrl = '';
$headerEmpProfileUrl = '';
$staffLeaveApplyToasts = [];

try {
    require_once __DIR__ . '/notification_helper.php';
    ensureNotificationTables();
    $headerNotifyPack = fetchUserNotifications((int) ($_SESSION['user_id'] ?? 0), 15);
    $headerNotifyItems = $headerNotifyPack['items'];
    $headerNotifyUnread = (int) $headerNotifyPack['unread'];
} catch (Throwable $e) {
    $headerNotifyItems = [];
    $headerNotifyUnread = 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($pageTitle) ? $pageTitle . ' - ' : ''; ?><?php echo htmlspecialchars($companyName); ?></title>
    <?php renderFaviconTags(); ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="<?php echo app_url('assets/fonts/manrope/manrope.css'); ?>?v=<?php echo (int) @filemtime(__DIR__ . '/../assets/fonts/manrope/manrope.css'); ?>">
    <link rel="stylesheet" href="<?php echo app_url('assets/css/style.css'); ?>?v=<?php echo (int) @filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
    <?php if (function_exists('renderBrandThemeCss')) { renderBrandThemeCss(); } ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/select2/4.0.13/css/select2.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css">
    <?php if (!empty($extraCss) && is_array($extraCss)): ?>
        <?php foreach ($extraCss as $css): ?>
            <?php if (strpos((string) $css, 'toastr') !== false) { continue; } ?>
            <link rel="stylesheet" href="<?php echo htmlspecialchars((strpos($css, 'http') === 0) ? $css : app_url($css)); ?>">
        <?php endforeach; ?>
    <?php endif; ?>
</head>
<body<?php echo !empty($useSidebar) ? ' class="has-app-sidebar"' : ''; ?>>
<?php if (!empty($useSidebar)): ?>
    <div class="app-shell" id="appShell">
        <?php require_once __DIR__ . '/sidebar.php'; ?>
        <div class="app-content">
<?php endif; ?>
    <!-- Top Header Bar -->
    <header class="top-header anim-header">
        <div class="header-left">
            <?php if (!empty($useSidebar)): ?>
                <button type="button" class="header-sidebar-btn" id="headerSidebarBtn" title="Toggle sidebar" aria-label="Toggle sidebar">
                    <i class="fa-solid fa-bars"></i>
                </button>
            <?php else: ?>
                <a href="<?php echo app_url('dashboard.php'); ?>" class="brand">
                    <img src="<?php echo htmlspecialchars($logoSrc); ?>"
                         alt="<?php echo htmlspecialchars($companyName); ?>"
                         class="brand-logo"
                         onerror="this.src='<?php echo app_url('assets/images/ocean-crm-logo.png'); ?>'">
                    <span class="brand-text"><?php echo htmlspecialchars($companyName); ?></span>
                </a>
            <?php endif; ?>
        </div>
        <?php if (!empty($useSidebar)): ?>
        <div class="header-menu-search-wrap">
            <label class="header-search" for="sidebarMenuSearch">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="search"
                       id="sidebarMenuSearch"
                       class="header-search-input sidebar-search-input"
                       placeholder="Search menu…"
                       autocomplete="off"
                       spellcheck="false">
                <button type="button" class="header-search-clear sidebar-search-clear" id="sidebarMenuSearchClear" title="Clear" aria-label="Clear search" hidden>
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </label>
        </div>
        <?php endif; ?>
        <div class="header-right">
            <div class="header-status" id="headerStatus" aria-live="polite">
                <div class="header-status-item">
                    <i class="fa-regular fa-clock" aria-hidden="true"></i>
                    <span class="header-status-line">
                        Time : <strong class="header-clock" id="headerClock">--:--:-- --</strong>
                    </span>
                </div>
                <div class="header-status-divider" aria-hidden="true"></div>
                <div class="header-status-item">
                    <i class="fa-regular fa-calendar" aria-hidden="true"></i>
                    <span class="header-status-line">
                        Day : <strong class="header-day" id="headerDay"><?php echo htmlspecialchars(date('l')); ?></strong>
                    </span>
                </div>
                <div class="header-status-divider" aria-hidden="true"></div>
                <div class="header-status-item">
                    <i class="fa-solid fa-user-check" aria-hidden="true"></i>
                    <span class="header-status-line">
                        Logged in as :
                        <strong class="header-login-user"><?php echo htmlspecialchars(getUserName()); ?></strong>
                        <?php if (!empty($_SESSION['username'])): ?>
                            <em class="header-login-handle">(@<?php echo htmlspecialchars((string) $_SESSION['username']); ?>)</em>
                        <?php endif; ?>
                    </span>
                </div>
            </div>

            <div class="header-notify" id="headerNotify"
                 data-user-id="<?php echo (int) ($_SESSION['user_id'] ?? 0); ?>"
                 data-ajax-url="<?php echo htmlspecialchars(app_url('notifications/ajax.php')); ?>"
                 data-icon-url="<?php echo htmlspecialchars(getFaviconUrl(true)); ?>"
                 data-sw-url="<?php echo htmlspecialchars(app_url('assets/js/notify_sw.js')); ?>"
                 data-app-base="<?php echo htmlspecialchars(APP_BASE_URL); ?>">
                <button type="button"
                        class="header-bell-btn"
                        id="headerBellBtn"
                        aria-haspopup="true"
                        aria-expanded="false"
                        aria-controls="headerNotifyPanel"
                        title="Notifications">
                    <i class="fa-solid fa-bell"></i>
                    <span class="header-bell-badge" id="headerBellBadge"
                          <?php echo $headerNotifyUnread > 0 ? '' : 'hidden'; ?>>
                        <?php echo $headerNotifyUnread > 99 ? '99+' : (int) $headerNotifyUnread; ?>
                    </span>
                </button>
                <div class="header-notify-panel" id="headerNotifyPanel" hidden>
                    <div class="header-notify-head">
                        <strong>Notifications</strong>
                        <div class="header-notify-head-links">
                            <a href="#" id="headerNotifyEnableBrowser" hidden>Enable alerts</a>
                            <a href="#" id="headerNotifyMarkAll">Mark all read</a>
                        </div>
                    </div>
                    <div class="header-notify-body" id="headerNotifyBody">
                        <?php if (empty($headerNotifyItems)): ?>
                            <div class="header-notify-empty">No new notifications</div>
                        <?php else: ?>
                            <?php foreach ($headerNotifyItems as $n): ?>
                                <?php
                                $ntype = (string) ($n['type'] ?? '');
                                $nico = 'fa-bell';
                                if ($ntype === 'inquiry_added') {
                                    $nico = 'fa-clipboard-question';
                                } elseif ($ntype === 'inquiry_assigned') {
                                    $nico = 'fa-user-check';
                                } elseif ($ntype === 'follow_up_added' || $ntype === 'follow_up_reminder') {
                                    $nico = 'fa-clock-rotate-left';
                                }
                                ?>
                                <a class="header-notify-item<?php echo empty($n['is_read']) ? ' is-unread' : ''; ?>"
                                   href="<?php echo htmlspecialchars($n['link'] !== '' ? $n['link'] : '#'); ?>"
                                   data-id="<?php echo (int) $n['id']; ?>"
                                   data-type="<?php echo htmlspecialchars((string) ($n['type'] ?? '')); ?>"
                                   data-ref-type="<?php echo htmlspecialchars((string) ($n['ref_type'] ?? '')); ?>"
                                   data-ref-id="<?php echo (int) ($n['ref_id'] ?? 0); ?>">
                                    <span class="header-notify-ico">
                                        <i class="fa-solid <?php echo $nico; ?>"></i>
                                    </span>
                                    <span class="header-notify-meta">
                                        <strong><?php echo htmlspecialchars($n['title']); ?></strong>
                                        <small><?php echo htmlspecialchars($n['message']); ?></small>
                                        <small class="header-notify-time"><?php echo htmlspecialchars($n['time_ago']); ?></small>
                                    </span>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="user-info header-profile" id="headerProfile">
                <button type="button"
                        class="user-avatar header-profile-btn<?php echo $headerEmpPhotoUrl !== '' ? ' has-photo' : ''; ?>"
                        id="headerProfileBtn"
                        aria-haspopup="true"
                        aria-expanded="false"
                        aria-controls="headerProfileMenu"
                        title="<?php echo htmlspecialchars(getUserName() . ' · ' . getUserRoleLabel()); ?>">
                    <?php if ($headerEmpPhotoUrl !== ''): ?>
                        <img src="<?php echo htmlspecialchars($headerEmpPhotoUrl); ?>" alt="">
                    <?php else: ?>
                        <i class="fa-solid fa-user"></i>
                    <?php endif; ?>
                </button>
                <div class="header-profile-panel" id="headerProfileMenu" hidden>
                    <div class="header-profile-head">
                        <span class="header-profile-head-ico">
                            <?php if ($headerEmpPhotoUrl !== ''): ?>
                                <img src="<?php echo htmlspecialchars($headerEmpPhotoUrl); ?>" alt="">
                            <?php else: ?>
                                <i class="fa-solid fa-user"></i>
                            <?php endif; ?>
                        </span>
                        <div class="header-profile-head-meta">
                            <strong><?php echo htmlspecialchars(getUserName()); ?></strong>
                            <small>
                                <?php if (!empty($_SESSION['username'])): ?>
                                    @<?php echo htmlspecialchars((string) $_SESSION['username']); ?>
                                <?php endif; ?>
                                <?php $roleLbl = getUserRoleLabel(); ?>
                                <?php if ($roleLbl !== ''): ?>
                                    · <?php echo htmlspecialchars($roleLbl); ?>
                                <?php endif; ?>
                            </small>
                        </div>
                    </div>
                    <ul class="header-profile-list" role="menu">
                        <li role="none">
                            <a href="<?php echo htmlspecialchars($headerEmpProfileUrl !== '' ? $headerEmpProfileUrl : app_url('profile.php')); ?>"
                               class="header-profile-item"
                               role="menuitem">
                                <i class="fa-solid fa-id-card"></i>
                                <span>My Profile Details</span>
                            </a>
                        </li>
                        <li role="none">
                            <a href="<?php echo app_url('logout.php'); ?>"
                               class="header-profile-item is-danger"
                               role="menuitem">
                                <i class="fa-solid fa-right-from-bracket"></i>
                                <span>Logout</span>
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </header>
<?php // sidebar layout already opened above when $useSidebar ?>
