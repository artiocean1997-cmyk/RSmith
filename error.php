<?php
/**
 * CRM error page (404 / generic)
 */
http_response_code(isset($_GET['code']) ? (int) $_GET['code'] : 404);

require_once __DIR__ . '/config/app.php';

$code = (int) ($_GET['code'] ?? http_response_code());
if ($code < 400 || $code > 599) {
    $code = 404;
}
http_response_code($code);

$messages = [
    403 => [
        'title' => 'Access Denied',
        'text'  => 'You do not have permission to view this page.',
    ],
    404 => [
        'title' => 'Page Not Found',
        'text'  => 'The page you are looking for does not exist or has been removed. Please check the URL or return to the dashboard.',
    ],
    500 => [
        'title' => 'Something Went Wrong',
        'text'  => 'An unexpected server error occurred. Please try again in a few moments.',
    ],
];
$pack = $messages[$code] ?? [
    'title' => 'Error',
    'text'  => 'We could not complete your request. Please try again.',
];

$companyName = 'Ocean CRM';
$logoSrc = app_url('assets/images/ocean-crm-logo.png');
try {
    require_once __DIR__ . '/includes/settings.php';
    $companyName = getCompanyName();
    $logoSrc = (string) getLoginLogo();
    if ($logoSrc !== '' && strpos($logoSrc, 'http://') !== 0 && strpos($logoSrc, 'https://') !== 0) {
        $logoSrc = app_url(ltrim($logoSrc, '/'));
    }
} catch (Throwable $e) {
    // keep defaults
}

$loggedIn = false;
try {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        @session_start();
    }
    $loggedIn = !empty($_SESSION['user_id']);
} catch (Throwable $e) {
    $loggedIn = false;
}

$homeUrl = $loggedIn ? app_url('dashboard.php') : app_url('index.php');
$homeLabel = $loggedIn ? 'Back to Dashboard' : 'Go to Login';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo (int) $code; ?> — <?php echo htmlspecialchars($pack['title']); ?> | <?php echo htmlspecialchars($companyName); ?></title>
    <?php if (function_exists('renderFaviconTags')) { renderFaviconTags(); } ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="<?php echo app_url('assets/fonts/manrope/manrope.css'); ?>">
    <link rel="stylesheet" href="<?php echo app_url('assets/css/style.css'); ?>">
</head>
<body class="error-page">
    <div class="error-shell">
        <div class="error-top">
            <img src="<?php echo htmlspecialchars($logoSrc); ?>"
                 alt="<?php echo htmlspecialchars($companyName); ?>"
                 onerror="this.src='<?php echo app_url('assets/images/ocean-crm-logo.png'); ?>'">
            <strong><?php echo htmlspecialchars($companyName); ?></strong>
        </div>
        <div class="error-body">
            <div class="error-code"><?php echo (int) $code; ?></div>
            <h1><?php echo htmlspecialchars($pack['title']); ?></h1>
            <p><?php echo htmlspecialchars($pack['text']); ?></p>
            <div class="error-actions">
                <a class="btn-main" href="<?php echo htmlspecialchars($homeUrl); ?>">
                    <i class="fa-solid fa-house"></i> <?php echo htmlspecialchars($homeLabel); ?>
                </a>
                <a class="btn-ghost" href="javascript:history.back()">
                    <i class="fa-solid fa-arrow-left"></i> Go Back
                </a>
            </div>
        </div>
        <div class="error-foot">Ocean CRM · Error <?php echo (int) $code; ?></div>
    </div>
</body>
</html>
