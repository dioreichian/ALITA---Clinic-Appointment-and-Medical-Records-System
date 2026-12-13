<?php
declare(strict_types=1);

/**
 * Enum AppointmentStatus
 * Enforces valid visit status transitions .
 */
enum AppointmentStatus: string
{
    case Booked    = 'Booked';
    case Arrived   = 'Arrived';
    case Completed = 'Completed';
    case Cancelled = 'Cancelled';
    case NoShow    = 'No-Show';

    /**
     * Check whether transitioning from the current status to $target is valid.
     * Note: Same-day restriction for No-Show -> Arrived  is also checked in Appointment::undoNoShow.
     */
    public function canTransitionTo(self $target, bool $isSameDay = true): bool
    {
        return match ($this) {
            self::Booked    => in_array($target, [self::Booked, self::Arrived, self::Completed, self::Cancelled, self::NoShow], true),
            self::Arrived   => in_array($target, [self::Completed, self::Cancelled], true),
            self::NoShow    => $target === self::Arrived && $isSameDay, 
            self::Completed,
            self::Cancelled => false, // Final statuses
        };
    }

    /**
     * Active statuses hold the 30-minute slot (active_slot = 1 in MySQL).
     */
    public function holdsSlot(): bool
    {
        return match ($this) {
            self::Booked, self::Arrived, self::Completed => true,
            self::Cancelled, self::NoShow                => false,
        };
    }

    public function cssKey(): string
    {
        return match ($this) {
            self::Booked    => 'booked',
            self::Arrived   => 'arrived',
            self::Completed => 'completed',
            self::Cancelled => 'cancelled',
            self::NoShow    => 'noshow',
        };
    }
}
