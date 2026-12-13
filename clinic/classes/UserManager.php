<?php
declare(strict_types=1);

/**
 * Class UserManager
 * Factory and CRUD repository for polymorphic User objects (AdminUser, StaffUser, DoctorUser).
 */
class UserManager
{
    public static function hydrate(array $row): User
    {
        return match ($row['role']) {
            'Admin'  => new AdminUser($row),
            'Staff'  => new StaffUser($row),
            'Doctor' => new DoctorUser($row),
            default  => throw new InvalidArgumentException('Unsupported user role: ' . $row['role']),
        };
    }

    public static function findById(int $userId): ?User
    {
        $db = Database::getInstance();
        $row = $db->fetchOne(
            'SELECT u.*, d.first_name AS doc_first_name, d.last_name AS doc_last_name
             FROM users u
             LEFT JOIN doctors d ON d.doctor_id = u.doctor_id
             WHERE u.user_id = ?',
            [$userId]
        );
        return $row ? self::hydrate($row) : null;
    }

    public static function findByUsername(string $username): ?User
    {
        $db = Database::getInstance();
        $row = $db->fetchOne(
            'SELECT u.*, d.first_name AS doc_first_name, d.last_name AS doc_last_name
             FROM users u
             LEFT JOIN doctors d ON d.doctor_id = u.doctor_id
             WHERE u.username = ?',
            [trim($username)]
        );
        return $row ? self::hydrate($row) : null;
    }

    public static function findAll(): array
    {
        $db = Database::getInstance();
        $rows = $db->fetchAll(
            'SELECT u.*, d.first_name AS doc_first_name, d.last_name AS doc_last_name
             FROM users u
             LEFT JOIN doctors d ON d.doctor_id = u.doctor_id
             ORDER BY u.is_active DESC, FIELD(u.role, "Admin", "Staff", "Doctor"), u.user_id ASC'
        );
        return array_map([self::class, 'hydrate'], $rows);
    }

    public static function createAccount(
        string $username,
        string $role,
        ?string $displayName,
        ?int $doctorId,
        string $tempPassword
    ): int {
        $db = Database::getInstance();
        $username = trim($username);

        if (self::findByUsername($username) !== null) {
            throw new InvalidArgumentException('Username "' . $username . '" is already taken.');
        }

        if ($role === 'Doctor') {
            if (!$doctorId || $doctorId <= 0) {
                throw new InvalidArgumentException('A Doctor account must be linked to a doctor.');
            }
            $existingDoc = $db->fetchOne('SELECT user_id FROM users WHERE doctor_id = ?', [$doctorId]);
            if ($existingDoc) {
                throw new InvalidArgumentException('The selected doctor already has a login account.');
            }
            $displayName = null; // 3NF: doctor name lives in doctors table (Section 2.4)
        } else {
            $doctorId = null;
            $displayName = trim((string) $displayName);
            if ($displayName === '') {
                throw new InvalidArgumentException('Full name is required for Admin and Staff accounts.');
            }
        }

        $tempUser = match ($role) {
            'Admin'  => new AdminUser(['username' => $username, 'display_name' => $displayName]),
            'Staff'  => new StaffUser(['username' => $username, 'display_name' => $displayName]),
            'Doctor' => new DoctorUser(['username' => $username, 'doctor_id' => $doctorId]),
            default  => throw new InvalidArgumentException('Invalid role selected.'),
        };
        $tempUser->setPassword($tempPassword, true);

        return $db->insert(
            'INSERT INTO users (username, password_hash, role, doctor_id, display_name, can_view_all_medical_records, is_active, must_change_password)
             VALUES (?, ?, ?, ?, ?, 0, 1, 1)',
            [$username, $tempUser->getPasswordHash(), $role, $doctorId, $displayName]
        );
    }

    public static function updateAccount(int $userId, string $username, ?string $displayName, int $actingAdminId): void
    {
        $db = Database::getInstance();
        $user = self::findById($userId);
        if (!$user) {
            throw new InvalidArgumentException('User account not found.');
        }

        $username = trim($username);
        $dup = $db->fetchOne('SELECT user_id FROM users WHERE username = ? AND user_id <> ?', [$username, $userId]);
        if ($dup) {
            throw new InvalidArgumentException('Another account already uses that username.');
        }

        if ($user->getRole() === 'Doctor') {
            $db->execute('UPDATE users SET username = ? WHERE user_id = ?', [$username, $userId]);
        } else {
            $cleanName = InputValidator::name((string) $displayName, 'Display name', 100);
            $db->execute('UPDATE users SET username = ?, display_name = ? WHERE user_id = ?', [$username, $cleanName, $userId]);
        }
    }

    /**
     * Users cannot deactivate their own account, and the last active Admin cannot be removed.
     */
    public static function toggleActive(int $targetUserId, int $actingUserId): bool
    {
        if ($targetUserId === $actingUserId) {
            throw new InvalidArgumentException('You cannot deactivate your own active account (BR-41).');
        }

        $target = self::findById($targetUserId);
        if (!$target) {
            throw new InvalidArgumentException('Account not found.');
        }

        $db = Database::getInstance();
        $newStatus = $target->isActive() ? 0 : 1;

        if ($newStatus === 0) {
            self::ensureAnotherActiveAdminRemains($target, 'Cannot deactivate the last active Admin account (BR-41).');
        }

        $db->execute(
            'UPDATE users
             SET is_active = ?,
                 can_view_all_medical_records = CASE
                     WHEN ? = 0 AND role = \'Staff\' THEN 0
                     ELSE can_view_all_medical_records
                 END
             WHERE user_id = ?',
            [$newStatus, $newStatus, $targetUserId]
        );
        return $newStatus === 1;
    }

    public static function setStaffMedicalRecordAccess(int $targetUserId, bool $enabled): void
    {
        $user = self::findById($targetUserId);
        if (!$user instanceof StaffUser) {
            throw new InvalidArgumentException('Medical-record access can only be changed for Staff accounts.');
        }
        if ($enabled && !$user->isActive()) {
            throw new InvalidArgumentException('Activate the Staff account before granting medical-record access.');
        }

        Database::getInstance()->execute(
            'UPDATE users SET can_view_all_medical_records = ? WHERE user_id = ? AND role = \'Staff\'',
            [$enabled ? 1 : 0, $targetUserId]
        );
    }

    /**
     * Delete account only if it has no history; otherwise deactivate.
     */
    public static function deleteOrDeactivate(int $targetUserId, int $actingUserId): string
    {
        if ($targetUserId === $actingUserId) {
            throw new InvalidArgumentException('You cannot delete or deactivate your own account (BR-41).');
        }

        $target = self::findById($targetUserId);
        if (!$target) {
            throw new InvalidArgumentException('Account not found.');
        }

        $db = Database::getInstance();
        self::ensureAnotherActiveAdminRemains($target, 'Cannot remove the last active Admin account (BR-41).');

        $referenceCount = $db->fetchOne(
            'SELECT
                (SELECT COUNT(*) FROM appointments WHERE created_by = ?) +
                (SELECT COUNT(*) FROM receipts WHERE received_by = ?) +
                (SELECT COUNT(*) FROM day_offs WHERE created_by = ?) +
                (SELECT COUNT(*) FROM medical_record_history WHERE changed_by = ?) +
                (SELECT COUNT(*) FROM audit_log WHERE user_id = ?) AS reference_count',
            array_fill(0, 5, $targetUserId)
        );

        if ((int) ($referenceCount['reference_count'] ?? 0) > 0) {
            $db->execute(
                'UPDATE users
                 SET is_active = 0, can_view_all_medical_records = 0
                 WHERE user_id = ?',
                [$targetUserId]
            );
            return 'deactivated';
        }

        $db->execute('DELETE FROM users WHERE user_id = ?', [$targetUserId]);
        return 'deleted';
    }

    private static function ensureAnotherActiveAdminRemains(User $target, string $errorMessage): void
    {
        if ($target->getRole() !== 'Admin' || !$target->isActive()) {
            return;
        }

        $activeAdmins = (int) (Database::getInstance()->fetchOne(
            "SELECT COUNT(*) AS c FROM users WHERE role = 'Admin' AND is_active = 1"
        )['c'] ?? 0);

        if ($activeAdmins <= 1) {
            throw new InvalidArgumentException($errorMessage);
        }
    }
}
