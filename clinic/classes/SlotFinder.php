<?php
declare(strict_types=1);

/**
 * Class SlotFinder
 * Computes 30-minute slot availability, Day Schedule grid, Next Available finder,
 * Past-Due list, and Needs Rescheduling list .
 */
class SlotFinder
{
    /**
     * Standard clinic timeline from 08:00 to 16:30 (30-min slots ending at 17:00).
     */
    public static function getTimelineSlots(): array
    {
        $slots = [];
        for ($h = 8; $h < 17; $h++) {
            foreach (['00', '30'] as $m) {
                $slots[] = sprintf('%02d:%s:00', $h, $m);
            }
        }
        return $slots;
    }

    /**
     * Current 30-minute floor slot allows current slot walk-ins.
     */
    public static function getCurrentSlotFloor(): string
    {
        $h = (int) date('H');
        $m = ((int) date('i')) >= 30 ? '30' : '00';
        return sprintf('%02d:%s:00', $h, $m);
    }

    public static function isPast(string $date, string $startTime): bool
    {
        return $date < date('Y-m-d')
            || ($date === date('Y-m-d') && Schedule::normalizeTime($startTime) < self::getCurrentSlotFloor());
    }

    /**
     * Check if a specific doctor + date + startTime is within working schedule and not on day_off.
     */
    public static function isDoctorScheduledAndAvailable(int $doctorId, string $date, string $startTime): bool
    {
        $startTime = Schedule::normalizeTime($startTime);
        $dow = (int) date('N', strtotime($date)); // 1 (Mon) .. 7 (Sun)
        $db = Database::getInstance();

        $sched = $db->fetchOne(
            'SELECT 1 FROM doctor_schedules
             WHERE doctor_id = ? AND day_of_week = ? AND start_time <= ? AND end_time > ?',
            [$doctorId, $dow, $startTime, $startTime]
        );
        if (!$sched) {
            return false;
        }

        $off = $db->fetchOne(
            'SELECT 1 FROM day_offs
             WHERE doctor_id = ? AND off_date = ? AND start_time <= ? AND end_time > ?',
            [$doctorId, $date, $startTime, $startTime]
        );
        return $off === null;
    }

    /**
     * Returns all open 30-minute slots for a doctor on a given date .
     */
    public static function getOpenSlots(int $doctorId, string $date, ?int $ignoreAppointmentId = null): array
    {
        $today = date('Y-m-d');
        if ($date < $today) {
            return [];
        }

        $db = Database::getInstance();
        $dow = (int) date('N', strtotime($date));

        $schedBlocks = $db->fetchAll(
            'SELECT start_time, end_time FROM doctor_schedules WHERE doctor_id = ? AND day_of_week = ?',
            [$doctorId, $dow]
        );
        if (empty($schedBlocks)) {
            return [];
        }

        $dayOffs = $db->fetchAll(
            'SELECT start_time, end_time FROM day_offs WHERE doctor_id = ? AND off_date = ?',
            [$doctorId, $date]
        );

        $sqlTaken = 'SELECT start_time FROM appointments WHERE doctor_id = ? AND appt_date = ? AND active_slot = 1';
        $paramsTaken = [$doctorId, $date];
        if ($ignoreAppointmentId !== null) {
            $sqlTaken .= ' AND appointment_id <> ?';
            $paramsTaken[] = $ignoreAppointmentId;
        }
        $takenRows = $db->fetchAll($sqlTaken, $paramsTaken);
        $takenMap = array_flip(array_column($takenRows, 'start_time'));

        $currentSlot = self::getCurrentSlotFloor();
        $open = [];

        foreach (self::getTimelineSlots() as $slot) {
            if ($date === $today && $slot < $currentSlot) {
                continue; // Past times cannot be booked; current slot allowed for walk-in
            }
            if (isset($takenMap[$slot])) {
                continue;
            }

            if (self::findTimeBlock($slot, $schedBlocks) === null) {
                continue;
            }

            if (self::findTimeBlock($slot, $dayOffs) !== null) {
                continue;
            }

            $open[] = $slot;
        }

        return $open;
    }

    /**
     * Builds the Day Schedule grid matrix for one or all active doctors .
     */
    public static function getDayGrid(string $date, ?int $filterDoctorId = null): array
    {
        $db = Database::getInstance();
        $doctors = $filterDoctorId !== null && $filterDoctorId > 0
            ? array_filter([Doctor::findById($filterDoctorId)])
            : Doctor::findAll(true);
        $doctorIds = array_map(static fn(Doctor $doctor): int => (int) $doctor->getId(), $doctors);

        $dow = (int) date('N', strtotime($date));
        $today = date('Y-m-d');
        $currentSlot = self::getCurrentSlotFloor();

        $apptByDocTime = [];
        $schedulesByDoctor = [];
        $dayOffsByDoctor = [];
        if ($doctorIds !== []) {
            $placeholders = implode(', ', array_fill(0, count($doctorIds), '?'));
            $appts = $db->fetchAll(
                "SELECT a.*, CONCAT(p.first_name, ' ', p.last_name) AS patient_name,
                        s.name AS service_name, r.payment_status
                 FROM appointments a
                 INNER JOIN patients p ON p.patient_id = a.patient_id
                 INNER JOIN services s ON s.service_id = a.service_id
                 LEFT JOIN receipts r ON r.appointment_id = a.appointment_id
                 WHERE a.appt_date = ? AND a.active_slot = 1
                   AND a.doctor_id IN ($placeholders)",
                [$date, ...$doctorIds]
            );
            foreach ($appts as $appointment) {
                $apptByDocTime[$appointment['doctor_id'] . '|' . $appointment['start_time']] = $appointment;
            }
            foreach ($db->fetchAll(
                "SELECT doctor_id, start_time, end_time
                 FROM doctor_schedules
                 WHERE day_of_week = ? AND doctor_id IN ($placeholders)",
                [$dow, ...$doctorIds]
            ) as $block) {
                $schedulesByDoctor[(int) $block['doctor_id']][] = $block;
            }
            foreach ($db->fetchAll(
                "SELECT doctor_id, start_time, end_time, reason
                 FROM day_offs
                 WHERE off_date = ? AND doctor_id IN ($placeholders)",
                [$date, ...$doctorIds]
            ) as $block) {
                $dayOffsByDoctor[(int) $block['doctor_id']][] = $block;
            }
        }

        $grid = [];
        foreach (self::getTimelineSlots() as $slot) {
            $rowCells = [];
            foreach ($doctors as $doc) {
                $did = (int) $doc->getId();
                $key = $did . '|' . $slot;
                if (isset($apptByDocTime[$key])) {
                    $a = $apptByDocTime[$key];
                    $stKey = match ($a['status']) {
                        'Completed' => 'completed',
                        'Arrived'   => 'arrived',
                        default     => 'booked',
                    };
                    $rowCells[$did] = [
                        'kind' => $stKey,
                        'past' => false,
                        'appointment' => $a,
                    ];
                    continue;
                }

                $sched = self::findTimeBlock($slot, $schedulesByDoctor[$did] ?? []) !== null;
                $off = self::findTimeBlock($slot, $dayOffsByDoctor[$did] ?? []);

                if (!$sched || $off) {
                    $rowCells[$did] = [
                        'kind' => 'off',
                        'past' => false,
                        'reason' => $off['reason'] ?? 'Off',
                    ];
                } elseif ($date < $today || ($date === $today && $slot < $currentSlot)) {
                    $rowCells[$did] = [
                        'kind' => 'off',
                        'past' => true,
                        'reason' => 'Past',
                    ];
                } else {
                    $rowCells[$did] = [
                        'kind' => 'open',
                        'past' => false,
                    ];
                }
            }
            $grid[$slot] = $rowCells;
        }

        return [
            'date' => $date,
            'doctors' => array_values($doctors),
            'slots' => $grid,
        ];
    }

    /**
     * Next Available finder for a specific doctor or any active doctor across upcoming 14 days.
     */
    public static function findNextOpen(?int $doctorId = null, ?string $startDate = null, int $limit = 6): array
    {
        $start = $startDate && $startDate >= date('Y-m-d') ? $startDate : date('Y-m-d');
        $doctors = $doctorId !== null && $doctorId > 0
            ? array_filter([Doctor::findById($doctorId)])
            : Doctor::findAll(true);

        $results = [];
        for ($offset = 0; $offset < 14 && count($results) < $limit; $offset++) {
            $date = date('Y-m-d', strtotime($start . " +{$offset} days"));
            foreach ($doctors as $doc) {
                $did = (int) $doc->getId();
                $openSlots = self::getOpenSlots($did, $date);
                foreach ($openSlots as $slot) {
                    $results[] = [
                        'doctor_id'   => $did,
                        'doctor_name' => $doc->getDoctorTitle(),
                        'specialty'   => $doc->getSpecialty() ?? '',
                        'date'        => $date,
                        'date_label'  => date('D, M j, Y', strtotime($date)),
                        'start_time'  => $slot,
                        'time_label'  => date('g:i A', strtotime($slot)),
                    ];
                    if (count($results) >= $limit) {
                        break 2;
                    }
                }
            }
        }
        return $results;
    }

    /**
     * Past-due appointments (Booked today whose time passed, or Booked/Arrived from earlier days).
     */
    public static function getPastDueAppointments(?int $doctorId = null): array
    {
        $db = Database::getInstance();
        $today = date('Y-m-d');
        $currentSlot = self::getCurrentSlotFloor();

        $sql = "SELECT a.*, CONCAT(p.first_name, ' ', p.last_name) AS patient_name, p.contact_no,
                       CONCAT('Dr. ', d.first_name, ' ', d.last_name) AS doctor_name,
                       s.name AS service_name, r.payment_status
                FROM appointments a
                INNER JOIN patients p ON p.patient_id = a.patient_id
                INNER JOIN doctors d ON d.doctor_id = a.doctor_id
                INNER JOIN services s ON s.service_id = a.service_id
                LEFT JOIN receipts r ON r.appointment_id = a.appointment_id
                WHERE (
                    (a.appt_date = ? AND a.status = 'Booked' AND a.start_time < ?)
                    OR (a.appt_date < ? AND a.status IN ('Booked', 'Arrived'))
                )";
        $params = [$today, $currentSlot, $today];

        if ($doctorId !== null) {
            $sql .= ' AND a.doctor_id = ?';
            $params[] = $doctorId;
        }
        $sql .= ' ORDER BY a.appt_date ASC, a.start_time ASC';
        return $db->fetchAll($sql, $params);
    }

    /**
     * Upcoming Booked/Arrived appointments now falling outside weekly schedule or inside a day off.
     */
    public static function getNeedsReschedulingAppointments(): array
    {
        $db = Database::getInstance();
        $today = date('Y-m-d');
        return $db->fetchAll(
            "SELECT a.*, CONCAT(p.first_name, ' ', p.last_name) AS patient_name, p.contact_no,
                    CONCAT('Dr. ', d.first_name, ' ', d.last_name) AS doctor_name,
                    s.name AS service_name
             FROM appointments a
             INNER JOIN patients p ON p.patient_id = a.patient_id
             INNER JOIN doctors d ON d.doctor_id = a.doctor_id
             INNER JOIN services s ON s.service_id = a.service_id
             WHERE a.appt_date >= ? AND a.status IN ('Booked', 'Arrived')
               AND (
                   NOT EXISTS (
                       SELECT 1
                       FROM doctor_schedules ds
                       WHERE ds.doctor_id = a.doctor_id
                         AND ds.day_of_week = WEEKDAY(a.appt_date) + 1
                         AND ds.start_time <= a.start_time
                         AND ds.end_time > a.start_time
                   )
                   OR EXISTS (
                       SELECT 1
                       FROM day_offs day_off
                       WHERE day_off.doctor_id = a.doctor_id
                         AND day_off.off_date = a.appt_date
                         AND day_off.start_time <= a.start_time
                         AND day_off.end_time > a.start_time
                   )
               )
             ORDER BY a.appt_date ASC, a.start_time ASC",
            [$today]
        );
    }

    private static function findTimeBlock(string $slot, array $blocks): ?array
    {
        foreach ($blocks as $block) {
            if ($slot >= $block['start_time'] && $slot < $block['end_time']) {
                return $block;
            }
        }

        return null;
    }
}
