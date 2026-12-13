<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

$user = AccessGuard::requireRole(['Staff']);
header('Content-Type: application/json; charset=utf-8');

$doctorId = (int) ($_GET['doctor_id'] ?? 0);
$date     = trim((string) ($_GET['date'] ?? date('Y-m-d')));
$ignoreId = isset($_GET['ignore_id']) && (int) $_GET['ignore_id'] > 0 ? (int) $_GET['ignore_id'] : null; 


$doctor = Doctor::findById($doctorId);
if (!$doctor) {
    echo json_encode(['error' => 'Doctor not found']);
    exit;
}

// 
$openSlots = SlotFinder::getOpenSlots($doctorId, $date, $ignoreId);
$services = array_map(static fn(Service $s): array => [
    'id'    => $s->getId(),
    'name'  => $s->getName(),
    'price' => $s->getPrice(),
], $doctor->getServices());

$timeline = array_values(array_filter(
    SlotFinder::getTimelineSlots(),
    static fn(string $t): bool => !($t >= '12:00:00' && $t < '13:00:00')
));

// Return JSON response with doctor details, open slots, timeline, and services
echo json_encode([
    'doctor_id'   => $doctorId,
    'doctor_name' => $doctor->getDoctorTitle(),
    'date'        => $date,
    'date_label'  => formatDateHuman($date),
    'open_slots'  => $openSlots,
    'timeline'    => array_map(static fn(string $t): array => [
        'value' => $t,
        'label' => formatTime12($t),
        'open'  => in_array($t, $openSlots, true),
    ], $timeline),
    'services'    => $services,
]);
