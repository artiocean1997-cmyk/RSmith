<?php
/**
 * Cron Job: Auto Punch Out at 11:59 PM (23:59:00)
 * Updates all attendance_punches rows where punch_out_time is empty/null.
 *
 * CLI: php c:\xampp\htdocs\RSmith\cron_auto_punchout.php
 */
require_once __DIR__ . '/config/app.php';

$conn = getDBConnection();
if (!$conn) {
    echo "DB connection failed.\n";
    exit(1);
}

$targetDate = $_GET['date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $targetDate)) {
    $targetDate = date('Y-m-d');
}
$dateEsc = $conn->real_escape_string($targetDate);

$sqlPunches = "UPDATE attendance_punches
        SET check_out = '23:59:00',
            working_time = TIMEDIFF('23:59:00', check_in),
            remarks = 'Auto Punch Out'
        WHERE (check_out IS NULL OR check_out = '00:00:00')
          AND check_in IS NOT NULL
          AND attendance_date = '{$dateEsc}'
          AND status = 'active'";

$okPunches = @$conn->query($sqlPunches);
$affectedPunches = $okPunches ? (int) $conn->affected_rows : 0;

$sqlAtt = "UPDATE attendance
        SET check_out = '23:59:00',
            working_time = TIMEDIFF('23:59:00', check_in),
            remarks = 'Auto Punch Out'
        WHERE (check_out IS NULL OR check_out = '00:00:00')
          AND check_in IS NOT NULL
          AND attendance_date = '{$dateEsc}'
          AND status = 'active'";

$okAtt = @$conn->query($sqlAtt);
$affectedAtt = $okAtt ? (int) $conn->affected_rows : 0;

if (php_sapi_name() === 'cli') {
    echo "Auto Punch Out completed for {$targetDate}. attendance_punches: {$affectedPunches}, attendance: {$affectedAtt}\n";
} else {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'status'             => (bool) ($okPunches || $okAtt),
        'date'               => $targetDate,
        'attendance_punches' => $affectedPunches,
        'attendance'         => $affectedAtt,
        'message'            => "Auto Punch Out completed for {$targetDate}. Updated attendance_punches: {$affectedPunches}, attendance: {$affectedAtt}.",
    ]);
}
