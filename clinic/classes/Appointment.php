<?php
declare(strict_types=1);

/**
 * Class Appointment
 * Core visit lifecycle management with ACID transactions & MySQL 1062 concurrency protection .
 */
class Appointment
{
    public static function findById(int $appointmentId): ?array
    {
        $db = Database::getInstance();
        return $db->fetchOne(
            "SELECT a.*,
                    CONCAT(p.first_name, ' ', p.last_name) AS patient_name, p.contact_no AS patient_contact, p.birth_date AS patient_birth_date,
                    CONCAT('Dr. ', d.first_name, ' ', d.last_name) AS doctor_name, d.specialty AS doctor_specialty,
                    s.name AS service_name, s.price AS current_service_price,
                    r.receipt_id, r.receipt_no, r.fee AS receipt_fee, r.payment_status
             FROM appointments a
             INNER JOIN patients p ON p.patient_id = a.patient_id
             INNER JOIN doctors d ON d.doctor_id = a.doctor_id
             INNER JOIN services s ON s.service_id = a.service_id
             LEFT JOIN receipts r ON r.appointment_id = a.appointment_id
             WHERE a.appointment_id = ?",
            [$appointmentId]
        );
    }

    public static function getByDate(string $date, ?int $doctorId = null): array
    {
        $db = Database::getInstance();
        $sql = "SELECT a.*,
                       CONCAT(p.first_name, ' ', p.last_name) AS patient_name, p.contact_no AS patient_contact,
                       CONCAT('Dr. ', d.first_name, ' ', d.last_name) AS doctor_name, d.doctor_id,
                       s.name AS service_name, s.price AS service_price,
                       r.receipt_id, r.receipt_no, r.fee AS receipt_fee, r.payment_status
                FROM appointments a
                INNER JOIN patients p ON p.patient_id = a.patient_id
                INNER JOIN doctors d ON d.doctor_id = a.doctor_id
                INNER JOIN services s ON s.service_id = a.service_id
                LEFT JOIN receipts r ON r.appointment_id = a.appointment_id
                WHERE a.appt_date = ?";
        $params = [$date];
        if ($doctorId !== null) {
            $sql .= ' AND a.doctor_id = ?';
            $params[] = $doctorId;
        }
        $sql .= ' ORDER BY a.start_time ASC, a.appointment_id ASC';
        return $db->fetchAll($sql, $params);
    }

    /**
     * * Books appointment and creates Unpaid receipt in one atomic transaction.
     */
    public static function book(
        int $patientId,
        int $doctorId,
        int $serviceId,
        string $apptDate,
        string $startTime,
        string $source,
        int $createdByUserId,
        ?string $notes = null,
        bool $immediateCheckIn = false
    ): int {
        $apptDate = InputValidator::date($apptDate, 'Appointment date');
        $startTime = Schedule::normalizeTime($startTime);
        $notes = $notes !== null ? InputValidator::text($notes, 'Appointment notes', 255) : null;
        if (!in_array($source, ['Walk-in', 'Phone'], true)) {
            throw new InvalidArgumentException('Invalid booking source.');
        }
        if (!Schedule::isHalfHourAligned($startTime)) {
            throw new InvalidArgumentException('Appointments must start on :00 or :30 (BR-10).');
        }

        if (SlotFinder::isPast($apptDate, $startTime)) {
            throw new SlotUnavailableException('Past dates and times cannot be booked (BR-16).');
        }

        $doctor = Doctor::findById($doctorId);
        $service = Service::findById($serviceId);
        $patient = Patient::findById($patientId);
        if (!$doctor || !$doctor->isActive() || !$service || !$service->isActive() || !$patient || !$patient->isActive()) {
            throw new InvalidArgumentException('Selected patient, doctor, or service is inactive or missing.');
        }

        if (!$doctor->offersService($serviceId)) {
            throw new InvalidArgumentException($doctor->getDoctorTitle() . ' does not offer ' . $service->getName() . ' (BR-15).');
        }

        if (!SlotFinder::isDoctorScheduledAndAvailable($doctorId, $apptDate, $startTime)) {
            throw new SlotUnavailableException('Doctor is off or not scheduled at that date and time (BR-11).');
        }

        $db = Database::getInstance();

        // Friendly pre-check for patient double-booking 
        $patientClash = $db->fetchOne(
            'SELECT appointment_id FROM appointments WHERE patient_id = ? AND appt_date = ? AND start_time = ? AND active_slot = 1',
            [$patientId, $apptDate, $startTime]
        );
        if ($patientClash) {
            throw new SlotUnavailableException('This patient already has another appointment at the same date and time (BR-13).');
        }

        $today = date('Y-m-d');
        $initialStatus = ($immediateCheckIn && $apptDate === $today) ? AppointmentStatus::Arrived : AppointmentStatus::Booked;
        $arrivedAt = $initialStatus === AppointmentStatus::Arrived ? date('Y-m-d H:i:s') : null;

        try {
            $apptId = $db->transaction(function (Database $db) use (
                $patientId, $doctorId, $serviceId, $apptDate, $startTime, $source,
                $createdByUserId, $notes, $initialStatus, $arrivedAt, $service, $doctor
            ): int {
                $apptId = $db->insert(
                    'INSERT INTO appointments (patient_id, doctor_id, service_id, appt_date, start_time, source, status, notes, created_by, arrived_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$patientId, $doctorId, $serviceId, $apptDate, $startTime, $source, $initialStatus->value, $notes ?: null, $createdByUserId, $arrivedAt]
                );

                $receiptNo = sprintf('R-%s-%04d', str_replace('-', '', $apptDate), $apptId);
                $db->insert(
                    'INSERT INTO receipts (receipt_no, appointment_id, service_name, doctor_name, fee, payment_status)
                     VALUES (?, ?, ?, ?, ?, ?)',
                    [$receiptNo, $apptId, $service->getName(), $doctor->getDoctorTitle(), $service->getPrice(), 'Unpaid']
                );
                return $apptId;
            });
        } catch (PDOException $e) {
            // Preserve MySQL duplicate-key handling for uq_doctor_slot / uq_patient_slot.
            if (($e->errorInfo[1] ?? 0) === 1062) {
                throw new SlotUnavailableException('Slot just taken! Please pick another open time (BR-17).');
            }
            throw $e;
        }

        AuditLog::record(
            $createdByUserId,
            'APPOINTMENT_BOOKED',
            'Appointment',
            $apptId,
            sprintf('Booked %s with %s on %s %s (%s)', $patient->getFullName(), $doctor->getDoctorTitle(), $apptDate, substr($startTime, 0, 5), $source)
        );

        return $apptId;
    }

    /**
     * Reschedule an active Booked appointment to an open slot (same or another doctor).
     * Keeps the same receipt and updates snapshot doctor_name if doctor changed.
     */
    public static function reschedule(
        int $appointmentId,
        int $newDoctorId,
        string $newDate,
        string $newStartTime,
        int $userId
    ): void {
        $newDate = InputValidator::date($newDate, 'Appointment date');
        $appt = self::findById($appointmentId);
        if (!$appt) {
            throw new InvalidArgumentException('Appointment not found.');
        }

        $currentStatus = AppointmentStatus::from($appt['status']);
        if (!$currentStatus->canTransitionTo(AppointmentStatus::Booked)) {
            throw new InvalidTransitionException('Only Booked appointments can be rescheduled.');
        }

        $newStartTime = Schedule::normalizeTime($newStartTime);
        if (SlotFinder::isPast($newDate, $newStartTime)) {
            throw new SlotUnavailableException('Cannot reschedule to a past date or time.');
        }

        $doctor = Doctor::findById($newDoctorId);
        if (!$doctor || !$doctor->isActive()) {
            throw new InvalidArgumentException('Selected doctor is not active.');
        }
        if (!$doctor->offersService((int) $appt['service_id'])) {
            throw new InvalidArgumentException($doctor->getDoctorTitle() . ' does not offer ' . $appt['service_name'] . ' (BR-15).');
        }
        if (!SlotFinder::isDoctorScheduledAndAvailable($newDoctorId, $newDate, $newStartTime)) {
            throw new SlotUnavailableException('Doctor is off or unavailable at that new time.');
        }

        $db = Database::getInstance();
        try {
            $db->transaction(function (Database $db) use ($newDoctorId, $newDate, $newStartTime, $appointmentId, $doctor): void {
                $db->execute(
                    'UPDATE appointments SET doctor_id = ?, appt_date = ?, start_time = ?, status = ? WHERE appointment_id = ?',
                    [$newDoctorId, $newDate, $newStartTime, AppointmentStatus::Booked->value, $appointmentId]
                );
                $db->execute(
                    'UPDATE receipts SET doctor_name = ? WHERE appointment_id = ? AND payment_status = ?',
                    [$doctor->getDoctorTitle(), $appointmentId, 'Unpaid']
                );
            });
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) {
                throw new SlotUnavailableException('Slot just taken! Choose another open slot.');
            }
            throw $e;
        }

        AuditLog::record(
            $userId,
            'APPOINTMENT_RESCHEDULED',
            'Appointment',
            $appointmentId,
            sprintf('Rescheduled to %s %s with %s', $newDate, substr($newStartTime, 0, 5), $doctor->getDoctorTitle())
        );
    }

    /**
     * Check-in patient (Booked -> Arrived) on appointment date.
     */
    public static function checkIn(int $appointmentId, int $userId): void
    {
        $appt = self::findById($appointmentId);
        if (!$appt) {
            throw new InvalidArgumentException('Appointment not found.');
        }
        $status = AppointmentStatus::from($appt['status']);
        if (!$status->canTransitionTo(AppointmentStatus::Arrived)) {
            throw new InvalidTransitionException('Cannot check in an appointment with status ' . $status->value . '.');
        }
        if ($appt['appt_date'] !== date('Y-m-d')) {
            throw new InvalidTransitionException('Check-in is only allowed on the scheduled appointment date (BR-03).');
        }

        $db = Database::getInstance();
        $db->execute(
            'UPDATE appointments SET status = ?, arrived_at = NOW() WHERE appointment_id = ?',
            [AppointmentStatus::Arrived->value, $appointmentId]
        );
        AuditLog::record($userId, 'PATIENT_CHECKIN', 'Appointment', $appointmentId, 'Checked in ' . $appt['patient_name']);
    }

    /**
     * Cancel appointment (Booked or Arrived -> Cancelled) and void receipt.
     */
    public static function cancel(int $appointmentId, ?string $reason, int $userId): void
    {
        $reason = $reason !== null && trim($reason) !== '' ? InputValidator::text($reason, 'Cancellation reason', 255) : null;
        $appt = self::findById($appointmentId);
        if (!$appt) {
            throw new InvalidArgumentException('Appointment not found.');
        }
        $status = AppointmentStatus::from($appt['status']);
        if (!$status->canTransitionTo(AppointmentStatus::Cancelled)) {
            throw new InvalidTransitionException('Cannot cancel an appointment with status ' . $status->value . '.');
        }

        $db = Database::getInstance();
        $db->transaction(function (Database $db) use ($appointmentId, $reason): void {
            $db->execute(
                'UPDATE appointments SET status = ?, cancel_reason = ? WHERE appointment_id = ?',
                [AppointmentStatus::Cancelled->value, $reason, $appointmentId]
            );
            self::updateReceiptStatus($appointmentId, 'Unpaid', 'Void');
        });

        AuditLog::record(
            $userId,
            'APPOINTMENT_CANCELLED',
            'Appointment',
            $appointmentId,
            'Cancelled appointment for ' . $appt['patient_name'] . ($reason ? ' · Reason: ' . trim($reason) : '')
        );
    }

    /**
     * Mark Booked appointment as No-Show only after appointment time has passed; receipt becomes Void.
     */
    public static function markNoShow(int $appointmentId, int $userId): void
    {
        $appt = self::findById($appointmentId);
        if (!$appt) {
            throw new InvalidArgumentException('Appointment not found.');
        }
        $status = AppointmentStatus::from($appt['status']);
        if (!$status->canTransitionTo(AppointmentStatus::NoShow)) {
            throw new InvalidTransitionException('Only Booked appointments can be marked No-Show.');
        }

        $today = date('Y-m-d');
        $currentSlot = SlotFinder::getCurrentSlotFloor();
        if ($appt['appt_date'] > $today || ($appt['appt_date'] === $today && $appt['start_time'] >= $currentSlot)) {
            throw new InvalidTransitionException('No-Show can only be marked after the appointment time has passed (BR-06).');
        }

        $db = Database::getInstance();
        $db->transaction(function (Database $db) use ($appointmentId): void {
            $db->execute(
                'UPDATE appointments SET status = ? WHERE appointment_id = ?',
                [AppointmentStatus::NoShow->value, $appointmentId]
            );
            self::updateReceiptStatus($appointmentId, 'Unpaid', 'Void');
        });

        AuditLog::record($userId, 'APPOINTMENT_NOSHOW', 'Appointment', $appointmentId, 'Marked No-Show for ' . $appt['patient_name']);
    }

    /**
     * Undo No-Show on the same day only and only if slot is still open.
     * Restores status to Arrived and receipt from Void back to Unpaid.
     */
    public static function undoNoShow(int $appointmentId, int $userId): void
    {
        $appt = self::findById($appointmentId);
        if (!$appt) {
            throw new InvalidArgumentException('Appointment not found.');
        }
        $isSameDay = $appt['appt_date'] === date('Y-m-d');
        $status = AppointmentStatus::from($appt['status']);
        if (!$status->canTransitionTo(AppointmentStatus::Arrived, $isSameDay)) {
            throw new InvalidTransitionException('No-Show can only be undone on the same day (BR-07).');
        }

        $db = Database::getInstance();
        try {
            $db->transaction(function (Database $db) use ($appointmentId): void {
                $db->execute(
                    'UPDATE appointments SET status = ?, arrived_at = NOW() WHERE appointment_id = ?',
                    [AppointmentStatus::Arrived->value, $appointmentId]
                );
                self::updateReceiptStatus($appointmentId, 'Void', 'Unpaid');
            });
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) {
                throw new SlotUnavailableException('Cannot undo No-Show: that slot was already booked by another patient (BR-07).');
            }
            throw $e;
        }

        AuditLog::record($userId, 'NOSHOW_UNDONE', 'Appointment', $appointmentId, 'Undid No-Show for ' . $appt['patient_name'] . ' (restored to Arrived & Unpaid)');
    }

    private static function updateReceiptStatus(int $appointmentId, string $expectedStatus, string $newStatus): void
    {
        Database::getInstance()->execute(
            'UPDATE receipts SET payment_status = ? WHERE appointment_id = ? AND payment_status = ?',
            [$newStatus, $appointmentId, $expectedStatus]
        );
    }
}
