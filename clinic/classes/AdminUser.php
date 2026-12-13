<?php
declare(strict_types=1);

/**
 * Class AdminUser
 * Role: Admin .
 */
class AdminUser extends User
{

    public function __construct(array $data = [])
    {
        parent::__construct($data);
        $this->setDisplayName((string) ($data['display_name'] ?? 'Administrator'));
    }

    public function getRole(): string
    {
        return 'Admin';
    }

    public function getDisplayName(): string
    {
        return $this->displayName !== '' ? $this->displayName : $this->username;
    }


    /**
     * Polymorphic permission check: Admin manages accounts & reads audit log only .
     */
    public function can(string $action): bool
    {
        return in_array($action, [
            'view_admin_dashboard',
            'manage_accounts',
            'view_audit_log',
            'change_own_password',
        ], true);
    }

    public function resetPassword(int $targetUserId, string $tempPassword): void
    {
        $target = UserManager::findById($targetUserId);
        if (!$target) {
            throw new InvalidArgumentException('Target user account not found.');
        }
        $target->setPassword($tempPassword, true);
        $db = Database::getInstance();
        $db->execute(
            'UPDATE users SET password_hash = ?, must_change_password = 1, password_changed_at = NULL, failed_attempts = 0, locked_until = NULL WHERE user_id = ?',
            [$target->getPasswordHash(), $targetUserId]
        );
    }

    public function unlockAccount(int $targetUserId): void
    {
        $db = Database::getInstance();
        $db->execute(
            'UPDATE users SET failed_attempts = 0, locked_until = NULL WHERE user_id = ?',
            [$targetUserId]
        );
    }
}
