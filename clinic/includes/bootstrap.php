<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../exceptions/exceptions.php';
require_once __DIR__ . '/html_helpers.php';
require_once __DIR__ . '/error_helpers.php';

// Autoloader for config, interfaces, exceptions, and classes
spl_autoload_register(function (string $class): void {
    $dirs = [
        __DIR__ . '/../config/',
        __DIR__ . '/../interfaces/',
        __DIR__ . '/../classes/',
    ];
    foreach ($dirs as $dir) {
        $file = $dir . $class . '.php';
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});

// Secure session configuration
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    session_start();
}

function formatTime12(string $time24): string
{
    return date('g:i A', strtotime($time24));
}

function formatDateHuman(string $isoDate): string
{
    return date('M j, Y', strtotime($isoDate));
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function consumeFlash(): ?array
{
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

function renderPill(string $status): string
{
    return '<span class="pill" data-s="' . e($status) . '">' . e($status) . '</span>';
}

function alitaBrandMark(): string
{
    return '<svg class="brand-mark" viewBox="0 0 48 48" aria-hidden="true">'
        . '<rect width="48" height="48" rx="15" fill="var(--primary)"/>'
        . '<path d="M22 10h4v11h11v4H26v11h-4V25H11v-4h11z" fill="var(--primary-ink)"/>'
        . '<circle cx="37" cy="11" r="3" fill="var(--primary-ink)" opacity=".8"/>'
        . '</svg>';
}

function renderDoctorAvatar(int $doctorId, string $fullName): string
{
    $clean = preg_replace('/^Dr\.\s*/i', '', trim($fullName));
    $parts = preg_split('/\s+/', $clean);
    $initials = count($parts) >= 2
        ? mb_strtoupper(mb_substr($parts[0], 0, 1) . mb_substr(end($parts), 0, 1))
        : mb_strtoupper(mb_substr($clean, 0, 2));
    return '<span class="av" style="--c:var(--primary)" data-doctor-id="' . $doctorId . '">' . e($initials) . '</span>';
}

/**
 * Renders the Calendly-inspired interactive mini-calendar component.
 */
function renderMiniCalendar(string $selectedDate, int $year, int $month, string $baseLinkPattern, bool $allowPast = false): string
{
    $today = date('Y-m-d');
    $firstTs = mktime(0, 0, 0, $month, 1, $year);
    $firstDow = (int) date('w', $firstTs); // 0 (Sun) .. 6 (Sat)
    $daysInMonth = (int) date('t', $firstTs);
    $monthLabel = date('F Y', $firstTs);

    $prevTs = strtotime('-1 month', $firstTs);
    $nextTs = strtotime('+1 month', $firstTs);
    $prevY = (int) date('Y', $prevTs);
    $prevM = (int) date('n', $prevTs);
    $nextY = (int) date('Y', $nextTs);
    $nextM = (int) date('n', $nextTs);

    $minYm = (int) date('Y') * 12 + (int) date('n');
    $curYm = $year * 12 + $month;
    $disablePrev = !$allowPast && ($curYm <= $minYm);

    $prevUrl = str_replace(['{date}', '{y}', '{m}'], [$selectedDate, (string) $prevY, (string) $prevM], $baseLinkPattern);
    $nextUrl = str_replace(['{date}', '{y}', '{m}'], [$selectedDate, (string) $nextY, (string) $nextM], $baseLinkPattern);

    $html = '<div class="calh">';
    if ($disablePrev) {
        $html .= '<button type="button" class="ib" disabled aria-label="Previous month">‹</button>';
    } else {
        $html .= '<a class="ib d-inline-grid place-items-center text-decoration-none" href="' . e($prevUrl) . '" aria-label="Previous month">‹</a>';
    }
    $html .= '<b>' . e($monthLabel) . '</b>';
    $html .= '<a class="ib d-inline-grid place-items-center text-decoration-none" href="' . e($nextUrl) . '" aria-label="Next month">›</a>';
    $html .= '</div><div class="cal">';

    foreach (['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'] as $wd) {
        $html .= '<span>' . $wd . '</span>';
    }
    $html .= str_repeat('<i></i>', $firstDow);

    for ($d = 1; $d <= $daysInMonth; $d++) {
        $iso = sprintf('%04d-%02d-%02d', $year, $month, $d);
        $dow = (int) date('w', strtotime($iso));
        $isSunday = ($dow === 0);
        $isPast = (!$allowPast && $iso < $today);
        $classes = 'd';
        if ($iso === $today) {
            $classes .= ' today';
        }
        if ($iso === $selectedDate) {
            $classes .= ' sel';
        }
        if ($isPast || $isSunday) {
            $html .= '<button type="button" class="' . $classes . '" disabled>' . $d . '</button>';
        } else {
            $dayUrl = str_replace(['{date}', '{y}', '{m}'], [$iso, (string) $year, (string) $month], $baseLinkPattern);
            $html .= '<a class="' . $classes . ' d-inline-grid place-items-center text-decoration-none" href="' . e($dayUrl) . '" data-cal-date="' . e($iso) . '">' . $d . '</a>';
        }
    }
    $html .= '</div>';
    return $html;
}
