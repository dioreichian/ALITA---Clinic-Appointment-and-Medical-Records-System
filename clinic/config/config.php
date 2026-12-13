<?php
declare(strict_types=1);

// Enforce clinic timezone
date_default_timezone_set('Asia/Manila');

// Application Identity
define('APP_NAME', 'ALITA');
define('APP_SUBTITLE', 'Healthcare Scheduling & Medical Records');

// Database Credentials (limited application user, not root)
define('DB_HOST', 'localhost');
define('DB_NAME', 'clinic_system');
define('DB_USER', 'clinic_app');
define('DB_PASS', 'ChangeThisPassword!1');
define('DB_CHARSET', 'utf8mb4');

// Security and session settings
define('SESSION_TIMEOUT_SECONDS', 1800);   // 30 minutes inactivity timeout
define('MAX_LOGIN_ATTEMPTS', 5);           // Lock after 5 failed attempts
define('LOCKOUT_MINUTES', 15);             // 15-minute account lock
define('MIN_PASSWORD_LENGTH', 8);          // Minimum 8 characters
define('POLL_INTERVAL_MS', 20000);         // 20-second dashboard/schedule live refresh

// Base URL auto-detection (works under http://localhost/clinic or custom virtual host)
$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$basePath = preg_replace('#/(pages|api)$#', '', dirname($scriptName));
if ($basePath === '/' || $basePath === '\\' || $basePath === '.') {
    $basePath = '';
}
define('BASE_URL', rtrim($basePath, '/'));
