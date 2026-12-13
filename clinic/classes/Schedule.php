<?php
declare(strict_types=1);

/**
 * Class Schedule
 * Weekly working blocks per doctor .
 */
class Schedule implements Manageable
{
    private ?int $id = null;
    private int $doctorId;
    private int $dayOfWeek; // 1 = Monday ... 7 = Sunday
    private string $startTime;
    private string $endTime;

    public function __construct(int $doctorId = 0, int $dayOfWeek = 1, string $startTime = '08:00:00', string $endTime = '12:00:00', ?int $id = null)
    {
        $this->id = $id;
        $this->doctorId = $doctorId;
        $this->setDayOfWeek($dayOfWeek);
        $this->setTimeRange($startTime, $endTime);
    }

    public function getId(): ?int { return $this->id; }
    public function getDoctorId(): int { return $this->doctorId; }
    public function getDayOfWeek(): int { return $this->dayOfWeek; }
    public function getStartTime(): string { return $this->startTime; }
    public function getEndTime(): string { return $this->endTime; }

    public function setDayOfWeek(int $dow): void
    {
        if ($dow < 1 || $dow > 7) {
            throw new InvalidArgumentException('Day of week must be between 1 (Monday) and 7 (Sunday).');
        }
        $this->dayOfWeek = $dow;
    }

    /**
     * Schedule blocks must start and end at :00 or :30, with end_time > start_time.
     */
    public function setTimeRange(string $start, string $end): void
    {
        $s = self::normalizeTime($start);
        $e = self::normalizeTime($end);
        if (!self::isHalfHourAligned($s) || !self::isHalfHourAligned($e)) {
            throw new InvalidArgumentException('Schedule blocks must start and end on :00 or :30 (BR-19).');
        }
        if ($e <= $s) {
            throw new InvalidArgumentException('End time must be after start time.');
        }
        $this->startTime = $s;
        $this->endTime = $e;
    }

    public static function normalizeTime(string $t): string
    {
        return InputValidator::time($t, 'Time');
    }

    public static function isHalfHourAligned(string $time): bool
    {
        try {
            $normalized = self::normalizeTime($time);
        } catch (InvalidArgumentException) {
            return false;
        }
        return in_array(substr($normalized, 3, 2), ['00', '30'], true);
    }

    public function overlapsWith(): bool
    {
        $db = Database::getInstance();
        $sql = 'SELECT schedule_id FROM doctor_schedules
                WHERE doctor_id = ? AND day_of_week = ? AND start_time < ? AND end_time > ?';
        $params = [$this->doctorId, $this->dayOfWeek, $this->endTime, $this->startTime];
        if ($this->id !== null) {
            $sql .= ' AND schedule_id <> ?';
            $params[] = $this->id;
        }
        return $db->fetchOne($sql, $params) !== null;
    }

    public function create(): int
    {
        if ($this->overlapsWith()) {
            throw new InvalidArgumentException('This schedule block overlaps with an existing block for this doctor (BR-19).');
        }
        $db = Database::getInstance();
        $this->id = $db->insert(
            'INSERT INTO doctor_schedules (doctor_id, day_of_week, start_time, end_time) VALUES (?, ?, ?, ?)',
            [$this->doctorId, $this->dayOfWeek, $this->startTime, $this->endTime]
        );
        return $this->id;
    }

    public function update(): bool
    {
        if ($this->id === null) {
            throw new LogicException('Cannot update schedule without ID.');
        }
        if ($this->overlapsWith()) {
            throw new InvalidArgumentException('This schedule block overlaps with an existing block (BR-19).');
        }
        $db = Database::getInstance();
        $db->execute(
            'UPDATE doctor_schedules SET day_of_week = ?, start_time = ?, end_time = ? WHERE schedule_id = ?',
            [$this->dayOfWeek, $this->startTime, $this->endTime, $this->id]
        );
        return true;
    }

    public static function delete(int $id): bool
    {
        $db = Database::getInstance();
        $db->execute('DELETE FROM doctor_schedules WHERE schedule_id = ?', [$id]);
        return true;
    }

    public static function findById(int $id): ?static
    {
        $db = Database::getInstance();
        $row = $db->fetchOne('SELECT * FROM doctor_schedules WHERE schedule_id = ?', [$id]);
        return $row ? self::fromRow($row) : null;
    }

    public static function findByDoctor(int $doctorId): array
    {
        $db = Database::getInstance();
        $rows = $db->fetchAll(
            'SELECT * FROM doctor_schedules WHERE doctor_id = ? ORDER BY day_of_week ASC, start_time ASC',
            [$doctorId]
        );
        return array_map([self::class, 'fromRow'], $rows);
    }

    public static function findAll(): array
    {
        $db = Database::getInstance();
        $rows = $db->fetchAll('SELECT * FROM doctor_schedules ORDER BY doctor_id ASC, day_of_week ASC, start_time ASC');
        return array_map([self::class, 'fromRow'], $rows);
    }

    public static function fromRow(array $row): static
    {
        return new static(
            (int) $row['doctor_id'],
            (int) $row['day_of_week'],
            $row['start_time'],
            $row['end_time'],
            (int) $row['schedule_id']
        );
    }

    public static function dayName(int $dow): string
    {
        return match ($dow) {
            1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun',
            default => 'Day ' . $dow,
        };
    }
}
