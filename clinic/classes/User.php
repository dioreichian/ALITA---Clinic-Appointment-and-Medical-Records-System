<?php
declare(strict_types=1);

/**
 * Abstract Class User
 * Base class for AdminUser, StaffUser, and DoctorUser (Inheritance, Encapsulation, Polymorphism).
 */
abstract class User
{
    protected ?int $id = null;
    protected string $username = '';
    protected string $displayName = '';
    private string $passwordHash = '';
    protected bool $isActive = true;
    protected bool $mustChangePassword = true;
    protected ?string $passwordChangedAt = null;
    protected int $failedAttempts = 0;
    protected ?string $lockedUntil = null;
    protected ?string $lastLogin = null;

    public function __construct(array $data = [])
    {
        if (isset($data['user_id'])) {
            $this->id = (int) $data['user_id'];
        }
        if (isset($data['username'])) {
            $this->setUsername((string) $data['username']);
        }
        if (isset($data['password_hash'])) {
            $this->passwordHash = (string) $data['password_hash'];
        }
        $this->isActive = isset($data['is_active']) ? (bool) $data['is_active'] : true;
        $this->mustChangePassword = isset($data['must_change_password']) ? (bool) $data['must_change_password'] : true;
        $this->passwordChangedAt = $data['password_changed_at'] ?? null;
        $this->failedAttempts = (int) ($data['failed_attempts'] ?? 0);
        $this->lockedUntil = $data['locked_until'] ?? null;
        $this->lastLogin = $data['last_login'] ?? null;
    }


    public function setDisplayName(string $name): void
    {
        $this->displayName = InputValidator::name($name, 'Display name', 100);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function setUsername(string $username): void
    {
        $clean = trim($username);
        if ($clean === '' || !preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $clean)) {
            throw new InvalidArgumentException('Username must be 3–50 characters (letters, numbers, dot, underscore, hyphen).');
        }
        $this->username = $clean;
    }

    public function getPasswordHash(): string
    {
        return $this->passwordHash;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): void
    {
        $this->isActive = $isActive;
    }

    public function mustChangePassword(): bool
    {
        return $this->mustChangePassword;
    }

    public function setMustChangePassword(bool $flag): void
    {
        $this->mustChangePassword = $flag;
    }

    public function getPasswordChangedAt(): ?string
    {
        return $this->passwordChangedAt;
    }

    public function getFailedAttempts(): int
    {
        return $this->failedAttempts;
    }

    public function getLockedUntil(): ?string
    {
        return $this->lockedUntil;
    }

    public function getLastLogin(): ?string
    {
        return $this->lastLogin;
    }

    /**
     * Encapsulated password verification .
     */
    public function verifyPassword(string $plainPassword): bool
    {
        if ($this->passwordHash === '') {
            return false;
        }
        return password_verify($plainPassword, $this->passwordHash);
    }

    /**
     * Encapsulated password hashing with 8-character minimum check .
     */
    public function setPassword(string $plainPassword, bool $isTemporary = false): void
    {
        if (mb_strlen($plainPassword) < MIN_PASSWORD_LENGTH) {
            throw new InvalidArgumentException('Password must be at least ' . MIN_PASSWORD_LENGTH . ' characters long.');
        }
        $this->passwordHash = password_hash($plainPassword, PASSWORD_BCRYPT);
        $this->mustChangePassword = $isTemporary;
        $this->passwordChangedAt = $isTemporary ? null : date('Y-m-d H:i:s');
    }

    public function changeOwnPassword(string $currentPassword, string $newPassword, string $confirmPassword): void
    {
        if (!$this->verifyPassword($currentPassword)) {
            throw new AuthenticationException('Current password is incorrect.');
        }
        if ($newPassword !== $confirmPassword) {
            throw new InvalidArgumentException('New password and confirmation do not match.');
        }
        if ($currentPassword === $newPassword) {
            throw new InvalidArgumentException('New password must be different from your current password.');
        }

        $this->setPassword($newPassword, false);
        $db = Database::getInstance();
        $db->execute(
            'UPDATE users SET password_hash = ?, must_change_password = 0, password_changed_at = ? WHERE user_id = ?',
            [$this->passwordHash, $this->passwordChangedAt, $this->id]
        );
    }

    public function isLocked(): bool
    {
        if ($this->lockedUntil === null) {
            return false;
        }
        return strtotime($this->lockedUntil) > time();
    }

    public function registerFailedLogin(): void
    {
        if ($this->id === null) {
            return;
        }
        $this->failedAttempts++;
        if ($this->failedAttempts >= MAX_LOGIN_ATTEMPTS) {
            $this->lockedUntil = date('Y-m-d H:i:s', time() + (LOCKOUT_MINUTES * 60));
        }
        $db = Database::getInstance();
        $db->execute(
            'UPDATE users SET failed_attempts = ?, locked_until = ? WHERE user_id = ?',
            [$this->failedAttempts, $this->lockedUntil, $this->id]
        );
    }

    public function registerSuccessfulLogin(): void
    {
        if ($this->id === null) {
            return;
        }
        $now = date('Y-m-d H:i:s'); // 
        $this->failedAttempts = 0;
        $this->lockedUntil = null;
        $db = Database::getInstance();
        $db->execute(
            'UPDATE users SET failed_attempts = 0, locked_until = NULL, last_login = ? WHERE user_id = ?',
            [$now, $this->id] // 
        );
    }

    abstract public function getRole(): string;
    abstract public function getDisplayName(): string;
    abstract public function can(string $action): bool;

    public function getInitials(): string
    {
        $clean = preg_replace('/^Dr\.\s*/i', '', $this->getDisplayName()); // 
        $parts = preg_split('/\s+/', trim($clean));
        if (count($parts) >= 2) {
            return mb_strtoupper(mb_substr($parts[0], 0, 1) . mb_substr(end($parts), 0, 1));
        }
        return mb_strtoupper(mb_substr($clean, 0, 2));
    }
}
