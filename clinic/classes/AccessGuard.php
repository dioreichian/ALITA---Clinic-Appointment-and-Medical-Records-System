<?php
declare(strict_types=1);

/**
 * Class AccessGuard
 * Enforces session timeout, role-based access control,
 * and medical record ownership.
 */
class AccessGuard
{
    private static ?User $currentUser = null;

    /**
     * Authenticate user, enforce lockouts, renew session ID, and record audit log.
     */
    public static function login(string $username, string $password): User
    {
        $username = trim($username);
        $user = UserManager::findByUsername($username);

        if (!$user) {
            self::rejectLogin(null, 'LOGIN_FAILED', 'Failed login attempt for unknown username: ' . $username, 'Invalid username or password.');
        }

        if (!$user->isActive()) {
            self::rejectLogin($user, 'LOGIN_BLOCKED', 'Login attempt on deactivated account', 'This account has been deactivated. Contact the clinic Admin.');
        }

        if ($user->isLocked()) {
            $until = date('g:i A', strtotime((string) $user->getLockedUntil()));
            self::rejectLogin(
                $user,
                'LOGIN_LOCKED',
                'Login attempt while account locked until ' . $until,
                'Account is temporarily locked due to repeated failed attempts. Try again after ' . $until . ' or ask the Admin to unlock it.'
            );
        }

        if (!$user->verifyPassword($password)) {
            $user->registerFailedLogin();
            $remaining = max(0, MAX_LOGIN_ATTEMPTS - $user->getFailedAttempts());
            if ($user->isLocked()) {
                self::rejectLogin(
                    $user,
                    'ACCOUNT_LOCKED',
                    'Account locked for ' . LOCKOUT_MINUTES . ' minutes after ' . MAX_LOGIN_ATTEMPTS . ' failed attempts',
                    'Too many failed attempts. Account locked for ' . LOCKOUT_MINUTES . ' minutes.'
                );
            }
            self::rejectLogin(
                $user,
                'LOGIN_FAILED',
                'Invalid password (' . $remaining . ' attempt(s) left before lock)',
                'Invalid username or password.'
            );
        }

        // Capture previous login and password change timestamps before updating.
        $prevLogin = $user->getLastLogin();
        $pwdChangedAt = $user->getPasswordChangedAt();

        $user->registerSuccessfulLogin();
        session_regenerate_id(true);

        $_SESSION['user_id'] = $user->getId();
        $_SESSION['last_activity'] = time();
        $_SESSION['prev_login_notice'] = [
            'last_login' => $prevLogin,
            'password_changed_at' => $pwdChangedAt,
        ];

        self::$currentUser = $user;
        AuditLog::record($user->getId(), 'LOGIN_SUCCESS', 'User', $user->getId(), $user->getRole() . ' logged in');

        return $user;
    }


    private static function rejectLogin(?User $user, string $event, string $details, string $message): never
    {
        $userId = $user?->getId();
        AuditLog::record($userId, $event, 'User', $userId, $details);
        throw new AuthenticationException($message);
    }

    public static function logout(): void
    {
        $user = self::getCurrentUser();
        if ($user) {
            AuditLog::record($user->getId(), 'LOGOUT', 'User', $user->getId(), $user->getRole() . ' logged out');
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        self::$currentUser = null;
    }

    /**
     * Check session validity and 30-minute inactivity timeout.
     */
    public static function getCurrentUser(): ?User
    {
        if (self::$currentUser !== null) {
            return self::$currentUser;
        }

        if (empty($_SESSION['user_id'])) {
            return null;
        }

        $lastActivity = (int) ($_SESSION['last_activity'] ?? 0);
        if ($lastActivity > 0 && (time() - $lastActivity) > SESSION_TIMEOUT_SECONDS) {
            $uid = (int) $_SESSION['user_id'];
            AuditLog::record($uid, 'SESSION_TIMEOUT', 'User', $uid, 'Session expired after 30 minutes of inactivity');
            $_SESSION = [];
            session_destroy();
            session_start();
            $_SESSION['flash'] = ['type' => 'warning', 'message' => 'Your session expired after 30 minutes of inactivity. Please sign in again.'];
            return null;
        }

        $user = UserManager::findById((int) $_SESSION['user_id']);
        if (!$user || !$user->isActive()) {
            $_SESSION = [];
            return null;
        }

        $_SESSION['last_activity'] = time();
        self::$currentUser = $user;
        return $user;
    }

    public static function requireLogin(bool $allowPasswordChangePage = false): User
    {
        $user = self::getCurrentUser();
        if (!$user) {
            header('Location: ' . BASE_URL . '/index.php');
            exit;
        }

        // Force password change on temporary password
        if ($user->mustChangePassword() && !$allowPasswordChangePage) {
            header('Location: ' . BASE_URL . '/change_password.php');
            exit;
        }

        return $user;
    }

    public static function requireRole(array $allowedRoles): User
    {
        $user = self::requireLogin();
        if (!in_array($user->getRole(), $allowedRoles, true)) {
            $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Access denied: your role (' . $user->getRole() . ') cannot open that page.'];
            header('Location: ' . self::getHomeUrl($user));
            exit;
        }
        return $user;
    }

    public static function getHomeUrl(User $user): string
    {
        return match ($user->getRole()) {
            'Admin'  => BASE_URL . '/pages/admin_dashboard.php',
            'Doctor' => BASE_URL . '/pages/consult.php',
            default  => BASE_URL . '/pages/dashboard.php',
        };
    }

    /**
     * A doctor can view medical profile/history only for patients
     * who have a Booked, Arrived, or Completed appointment with that doctor.
     */
    public static function canDoctorViewPatient(DoctorUser $doctorUser, int $patientId): bool
    {
        $db = Database::getInstance();
        $row = $db->fetchOne(
            "SELECT 1 FROM appointments
             WHERE doctor_id = ? AND patient_id = ? AND status IN ('Booked','Arrived','Completed')
             LIMIT 1",
            [$doctorUser->getDoctorId(), $patientId]
        );
        return $row !== null;
    }

    public static function canViewPatientMedicalRecords(User $user, int $patientId): bool
    {
        if ($patientId <= 0) {
            return false;
        }

        if ($user instanceof DoctorUser) {
            return self::canDoctorViewPatient($user, $patientId);
        }

        if ($user instanceof StaffUser && $user->can('view_all_medical_records')) {
            $row = Database::getInstance()->fetchOne(
                'SELECT 1 FROM patients WHERE patient_id = ? LIMIT 1',
                [$patientId]
            );
            return $row !== null;
        }

        return false;
    }

}

