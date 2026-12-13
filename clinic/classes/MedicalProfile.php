<?php
declare(strict_types=1);

/**
 * Class MedicalProfile
 * Patient medical profile with append-only history .
 */
class MedicalProfile
{
    public static function getForPatient(User $user, int $patientId): array
    {
        if (!AccessGuard::canViewPatientMedicalRecords($user, $patientId)) {
            throw new AuthenticationException('You do not have access to this patient’s medical profile.');
        }

        AuditLog::record(
            (int) $user->getId(),
            'MEDICAL_RECORD_OPENED',
            'Profile',
            $patientId,
            $user->getRole() . ' opened medical record for patient #' . $patientId
        );

        $db = Database::getInstance();
        $row = $db->fetchOne('SELECT * FROM medical_profiles WHERE patient_id = ?', [$patientId]);
        return $row ?: [
            'profile_id' => null,
            'patient_id' => $patientId,
            'blood_type' => '',
            'allergies'  => '',
            'conditions' => '',
            'updated_at' => null,
        ];
    }

    public static function saveForPatient(
        DoctorUser $doctorUser,
        int $patientId,
        ?string $bloodType,
        ?string $allergies,
        ?string $conditions
    ): int {
        $allergies = $allergies !== null ? InputValidator::text($allergies, 'Allergies', 65535) : null;
        $conditions = $conditions !== null ? InputValidator::text($conditions, 'Conditions', 65535) : null;

        if (!AccessGuard::canDoctorViewPatient($doctorUser, $patientId)) {
            throw new AuthenticationException('You do not have access to update this patient’s medical profile (BR-31).');
        }

        $bt = $bloodType !== null ? strtoupper(trim($bloodType)) : null;
        if ($bt !== null && $bt !== '' && !in_array($bt, ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'], true)) {
            throw new InvalidArgumentException('Invalid blood type.');
        }

        $db = Database::getInstance();
        $existing = $db->fetchOne('SELECT * FROM medical_profiles WHERE patient_id = ?', [$patientId]);

        $db->beginTransaction();
        try {
            if ($existing) {
                $oldJson = json_encode([
                    'blood_type' => $existing['blood_type'],
                    'allergies'  => $existing['allergies'],
                    'conditions' => $existing['conditions'],
                ], JSON_UNESCAPED_UNICODE);

                $db->insert(
                    'INSERT INTO medical_record_history (record_type, record_id, old_values, changed_by)
                     VALUES (?, ?, ?, ?)',
                    ['Profile', (int) $existing['profile_id'], $oldJson, (int) $doctorUser->getId()]
                );

                $db->execute(
                    'UPDATE medical_profiles SET blood_type = ?, allergies = ?, conditions = ? WHERE profile_id = ?',
                    [$bt ?: null, $allergies ?: null, $conditions ?: null, (int) $existing['profile_id']]
                );
                $profileId = (int) $existing['profile_id'];
            } else {
                $profileId = $db->insert(
                    'INSERT INTO medical_profiles (patient_id, blood_type, allergies, conditions) VALUES (?, ?, ?, ?)',
                    [$patientId, $bt ?: null, $allergies ?: null, $conditions ?: null]
                );
            }

            $db->commit();

            AuditLog::record(
                (int) $doctorUser->getId(),
                'MEDICAL_PROFILE_UPDATED',
                'Profile',
                $profileId,
                'Updated medical profile for patient #' . $patientId
            );

            return $profileId;
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    public static function getHistoryVersions(int $profileId): array
    {
        $db = Database::getInstance();
        return $db->fetchAll(
            "SELECT h.*, COALESCE(CONCAT('Dr. ', d.first_name, ' ', d.last_name), u.username) AS editor_name
             FROM medical_record_history h
             INNER JOIN users u ON u.user_id = h.changed_by
             LEFT JOIN doctors d ON d.doctor_id = u.doctor_id
             WHERE h.record_type = 'Profile' AND h.record_id = ?
             ORDER BY h.history_id DESC",
            [$profileId]
        );
    }
}
