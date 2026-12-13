<?php
declare(strict_types=1);

/**
 * API Endpoint: Next Available Slots
 * This endpoint returns the next available time slots for a specified doctor on a given date.
 * It requires the user to be authenticated and have the role of 'Staff' or 'Doctor'.
 *
 * Parameters:
 * - doctor_id (optional): The ID of the doctor for whom to find available slots.
 * - date (optional): The date for which to find available slots. Defaults to today.
 *
 * Response:
 * {
 *   "slots": ["09:00", "09:30", "10:00", ...]
 * }
 */
// Find next     available slots for a doctor on a specific date
require_once __DIR__ . '/../includes/bootstrap.php';

AccessGuard::requireRole(['Staff', 'Doctor']);
header('Content-Type: application/json; charset=utf-8');

$doctorId = isset($_GET['doctor_id']) && (int) $_GET['doctor_id'] > 0 ? (int) $_GET['doctor_id'] : null;
$date     = trim((string) ($_GET['date'] ?? date('Y-m-d')));

$slots = SlotFinder::findNextOpen($doctorId, $date, 6);
echo json_encode(['slots' => $slots]);
