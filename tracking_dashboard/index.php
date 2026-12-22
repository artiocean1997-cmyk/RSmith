<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/permission_modules.php';
require_once __DIR__ . '/../includes/tracking_dashboard_helper.php';

requireAccessMenu('tracking_dashboard', 'view');

$trackUsers = trackingAllowedUsers();
$selfId = (int) ($_SESSION['user_id'] ?? 0);
$selectedUser = isset($trackUsers[$selfId]) ? $selfId : (int) (array_key_first($trackUsers) ?? 0);

$pageTitle = 'Tracking Dashboard';
$extraCss = [
    'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css',
    'assets/css/tracking_dashboard.css',
];
$useSidebar = true;
$sidebarActive = 'tracking_dashboard';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="dashboard-main trk-main">
    <div class="trk-layout">
        <aside class="trk-panel">
            <label class="trk-label" for="trkDate">Date</label>
            <input type="text" id="trkDate" class="form-control trk-date js-date" placeholder="DD-MM-YYYY" autocomplete="off" value="<?php echo date('d-m-Y'); ?>">

            <div class="trk-mode" id="trkMode">
                <button type="button" class="trk-route-btn" id="trkModeBtn" aria-haspopup="true" aria-expanded="false">
                    <span id="trkModeLabel">ROUTE</span> <i class="fa-solid fa-sitemap"></i> <i class="fa-solid fa-caret-down"></i>
                </button>
                <div class="trk-mode-menu" id="trkModeMenu" hidden>
                    <button type="button" data-mode="last">Last <i class="fa-solid fa-location-dot"></i></button>
                    <button type="button" data-mode="route" class="is-active">Route <i class="fa-solid fa-sitemap"></i></button>
                    <button type="button" data-mode="visit">Visit <i class="fa-solid fa-bus"></i></button>
                    <div class="trk-mode-sep"></div>
                    <button type="button" data-mode="attendance">Attendance <i class="fa-regular fa-clock"></i></button>
                </div>
            </div>

            <div class="trk-last">
                <span>Last Update On</span>
                <strong id="trkLastUpdate">-</strong>
            </div>

            <div id="trkUserWrap">
            <label class="trk-label trk-label--accent" for="trkUser">Sales Person</label>
            <select id="trkUser" class="form-control">
                <?php foreach ($trackUsers as $uid => $uname): ?>
                <option value="<?php echo (int) $uid; ?>"<?php echo $uid === $selectedUser ? ' selected' : ''; ?>>
                    <?php echo htmlspecialchars($uname); ?>
                </option>
                <?php endforeach; ?>
            </select>
            </div>

            <div class="trk-count" id="trkCount"></div>
        </aside>

        <section class="trk-map-card">
            <div class="trk-map-top">
                <div class="trk-visit-head" id="trkVisitHead" hidden>
                    <h3 class="trk-visit-title" id="trkReportTitle">Visit</h3>
                    <button type="button" class="trk-print-btn" id="trkPrintBtn"><i class="fa-solid fa-print"></i> PRINT</button>
                </div>
                <div class="trk-view-toggle" id="trkViewToggle" hidden>
                    <button type="button" data-view="map" title="Map"><i class="fa-solid fa-location-dot"></i></button>
                </div>
            </div>
            <div class="trk-visit" id="trkVisit" hidden>
                <div class="trk-visit-print-meta" id="trkVisitMeta"></div>
                <div class="trk-visit-scroll crm-dt-shell">
                    <table class="data-table crm-dt-table trk-visit-table">
                        <thead id="trkReportThead"></thead>
                        <tbody id="trkVisitBody"></tbody>
                    </table>
                </div>
            </div>
            <div class="trk-map-wrap" id="trkMapWrap">
                <div id="trkMap"></div>
                <div class="trk-empty" id="trkEmpty" hidden>No tracking found for this date.</div>
                <button type="button" class="trk-legend-btn" id="trkLegendBtn" title="Pin information">
                    <i class="fa-solid fa-location-dot"></i>
                </button>
                <div class="trk-legend" id="trkLegend">
                    <div class="trk-legend-title">Pin information:</div>
                    <?php foreach (trackingPinGroups() as $g): ?>
                    <div class="trk-legend-row">
                        <span><?php echo htmlspecialchars($g['label']); ?>:</span>
                        <i class="trk-pin" style="--pin:<?php echo htmlspecialchars($g['color']); ?>"></i>
                    </div>
                    <?php endforeach; ?>
                    <div class="trk-legend-row">
                        <span>Last Pin :</span>
                        <i class="trk-pin trk-pin--last"></i>
                    </div>
                </div>
            </div>
        </section>
    </div>
</main>
<script>
window.TRK_CONFIG = <?php echo json_encode([
    'ajaxUrl' => app_url('tracking_dashboard/ajax_data.php'),
    'groups'  => trackingPinGroups(),
    'today'   => date('d-m-Y'),
    'googleKey' => trim((string) env('GOOGLE_MAPS_API_KEY', '')),
], JSON_UNESCAPED_SLASHES); ?>;
</script>
<?php
$extraJs = [
    'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js',
    'assets/js/tracking_dashboard.js',
];
require_once __DIR__ . '/../includes/footer.php';
