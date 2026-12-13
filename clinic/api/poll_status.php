<?php
declare(strict_types=1);
// this API endpoint returns the current status of appointments for today, including counts of booked, arrived, and completed appointments, as well as the count of upcoming day-offs. It also generates a signature based on the data for integrity verification.
require_once __DIR__ . '/../includes/bootstrap.php';

$user = AccessGuard::getCurrentUser();
if (!$user) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthenticated']);
    exit;
}
header('Content-Type: application/json; charset=utf-8');

$db = Database::getInstance();
$today = date('Y-m-d');
$row = $db->fetchOne(
    "SELECT COUNT(*) AS cnt, MAX(updated_at) AS last_upd,
            SUM(status = 'Booked') AS booked_cnt,
            SUM(status = 'Arrived') AS arrived_cnt,
            SUM(status = 'Completed') AS completed_cnt
     FROM appointments WHERE appt_date = ?",
    [$today]
);
$dayOffCount = (int) ($db->fetchOne('SELECT COUNT(*) AS c FROM day_offs WHERE off_date >= ?', [$today])['c'] ?? 0);

$sig = md5(json_encode([$row, $dayOffCount]));
echo json_encode(['signature' => $sig]);
