<?php
declare(strict_types=1);

/**
 * Class Consultation
 * Doctor-only clinical notes with append-only history snapshots .
 */
class Consultation
{
    public static function findByAppointment(int $appointmentId): ?array
    {
        $db = Database::getInstance();
        return $db->fetchOne('SELECT * FROM consultations WHERE appointment_id = ?', [$appointmentId]);
    }

    /**
     * * Save or update consultation notes for an appointment belonging to $doctorUser.
     * Copies previous version to medical_record_history before updating.
     * Automatically marks appointment Completed.
     */
    public static function saveForAppointment(
        DoctorUser $doctorUser,
        int $appointmentId,
        string $complaint,
        string $diagnosis,
        string $treatment,
        ?string $followUpDate
    ): int {
        $complaint = InputValidator::text($complaint, 'Complaint', 65535);
        $diagnosis = InputValidator::text($diagnosis, 'Diagnosis', 65535);
        $treatment = InputValidator::text($treatment, 'Treatment', 65535);
        if ($complaint === '' && $diagnosis === '' && $treatment === '') {
            throw new InvalidArgumentException('Enter at least one consultation field.');
        }

        $appt = Appointment::findById($appointmentId);
        if (!$appt) {
            throw new InvalidArgumentException('Appointment not found.');
        }
        if ((int) $appt['doctor_id'] !== $doctorUser->getDoctorId()) {
            throw new AuthenticationException('You can only record or edit consultations for your own appointments (BR-32).');
        }
        if (in_array($appt['status'], ['Cancelled', 'No-Show'], true)) {
            throw new InvalidTransitionException('Cannot record consultation for a Cancelled or No-Show appointment.');
        }

        $cleanFollowUp = ($followUpDate !== null && trim($followUpDate) !== '') ? InputValidator::date($followUpDate, 'Follow-up date') : null;
        if ($cleanFollowUp !== null && $cleanFollowUp < date('Y-m-d')) {
            throw new InvalidArgumentException('Follow-up date cannot be in the past.');
        }

        $db = Database::getInstance();
        $existing = self::findByAppointment($appointmentId);

        $db->beginTransaction();
        try {
            if ($existing) {
                // Save snapshot of previous values before updating
                $oldJson = json_encode([
                    'complaint'      => $existing['complaint'],
                    'diagnosis'      => $existing['diagnosis'],
                    'treatment'      => $existing['treatment'],
                    'follow_up_date' => $existing['follow_up_date'],
                ], JSON_UNESCAPED_UNICODE);

                $db->insert(
                    'INSERT INTO medical_record_history (record_type, record_id, old_values, changed_by)
                     VALUES (?, ?, ?, ?)',
                    ['Consultation', (int) $existing['consultation_id'], $oldJson, (int) $doctorUser->getId()]
                );

                $db->execute(
                    'UPDATE consultations SET complaint = ?, diagnosis = ?, treatment = ?, follow_up_date = ? WHERE consultation_id = ?',
                    [$complaint, $diagnosis, $treatment, $cleanFollowUp, (int) $existing['consultation_id']]
                );
                $consultId = (int) $existing['consultation_id'];
                $action = 'CONSULTATION_UPDATED';
            } else {
                $consultId = $db->insert(
                    'INSERT INTO consultations (appointment_id, complaint, diagnosis, treatment, follow_up_date)
                     VALUES (?, ?, ?, ?, ?)',
                    [$appointmentId, $complaint, $diagnosis, $treatment, $cleanFollowUp]
                );
                $action = 'CONSULTATION_CREATED';
            }

            // Saving consultation marks appointment Completed
            if ($appt['status'] !== AppointmentStatus::Completed->value) {
                $db->execute(
                    'UPDATE appointments SET status = ? WHERE appointment_id = ?',
                    [AppointmentStatus::Completed->value, $appointmentId]
                );
            }

            $db->commit();

            // Audit log records metadata only, NEVER medical text
            AuditLog::record(
                (int) $doctorUser->getId(),
                $action,
                'Consultation',
                $consultId,
                'Saved consultation for appointment #' . $appointmentId
            );

            return $consultId;
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /**
     * Read earlier consultations of a patient across all doctors (read-only).
     */
    public static function getPatientPastVisits(User $user, int $patientId): array
    {
        if (!AccessGuard::canViewPatientMedicalRecords($user, $patientId)) {
            throw new AuthenticationException('You do not have access to this patient’s medical records.');
        }

        $db = Database::getInstance();
        return $db->fetchAll(
            "SELECT c.*, a.appt_date, a.start_time, a.doctor_id,
                    CONCAT('Dr. ', d.first_name, ' ', d.last_name) AS doctor_name,
                    s.name AS service_name
             FROM consultations c
             INNER JOIN appointments a ON a.appointment_id = c.appointment_id
             INNER JOIN doctors d ON d.doctor_id = a.doctor_id
             INNER JOIN services s ON s.service_id = a.service_id
             WHERE a.patient_id = ?
             ORDER BY a.appt_date DESC, a.start_time DESC",
            [$patientId]
        );
    }

    public static function getHistoryVersions(int $consultationId): array
    {
        $db = Database::getInstance();
        return $db->fetchAll(
            "SELECT h.*, COALESCE(CONCAT('Dr. ', d.first_name, ' ', d.last_name), u.username) AS editor_name
             FROM medical_record_history h
             INNER JOIN users u ON u.user_id = h.changed_by
             LEFT JOIN doctors d ON d.doctor_id = u.doctor_id
             WHERE h.record_type = 'Consultation' AND h.record_id = ?
             ORDER BY h.history_id DESC",
            [$consultationId]
        );
    }

    /**
     * Follow-ups list visible to Staff (name, contact, doctor, follow-up date ONLY — zero medical text).
     */
    public static function getFollowUpsForStaff(): array
    {
        $db = Database::getInstance();
        return $db->fetchAll(
            "SELECT p.patient_id, CONCAT(p.first_name, ' ', p.last_name) AS patient_name, p.contact_no,
                    d.doctor_id, CONCAT('Dr. ', d.first_name, ' ', d.last_name) AS doctor_name,
                    s.service_id, s.name AS service_name,
                    c.follow_up_date
             FROM consultations c
             INNER JOIN appointments a ON a.appointment_id = c.appointment_id
             INNER JOIN patients p ON p.patient_id = a.patient_id
             INNER JOIN doctors d ON d.doctor_id = a.doctor_id
             INNER JOIN services s ON s.service_id = a.service_id
             WHERE c.follow_up_date IS NOT NULL
               AND c.follow_up_date >= CURDATE()
               AND p.is_active = 1
             ORDER BY c.follow_up_date ASC"
        );
    }
}
