<?php
declare(strict_types=1);

/**
 * Class DayOff
 * Manages scheduled days off and emergency Doctor Unavailable blocks .
 */
class DayOff implements Manageable
{
    private ?int $id = null;
    private int $doctorId;
    private string $offDate; 
    private string $startTime;
    private string $endTime;
    private ?string $reason;
    private int $createdBy;

    public function __construct(
        int $doctorId = 0,
        string $offDate = '',
        string $startTime = '00:00:00',
        string $endTime = '23:59:00',
        ?string $reason = null,
        int $createdBy = 0,
        ?int $id = null
    ) {
        $this->id = $id;
        $this->doctorId = $doctorId;
        $this->offDate = InputValidator::date($offDate, 'Off date');
        $this->startTime = Schedule::normalizeTime($startTime);
        $this->endTime = Schedule::normalizeTime($endTime);
        $this->reason = $reason !== null && trim($reason) !== '' ? InputValidator::text($reason, 'Day-off reason', 255) : null;
        $this->createdBy = $createdBy;
    }

    public function getId(): ?int { return $this->id; }
    public function getDoctorId(): int { return $this->doctorId; }
    public function getOffDate(): string { return $this->offDate; }
    public function getStartTime(): string { return $this->startTime; }
    public function getEndTime(): string { return $this->endTime; }
    public function getReason(): ?string { return $this->reason; }
    public function getCreatedBy(): int { return $this->createdBy; }

    public function isWholeDay(): bool
    {
        return $this->startTime === '00:00:00' && ($this->endTime === '23:59:00' || $this->endTime === '23:59:59');
    }

    public function overlapsWith(): bool
    {
        $db = Database::getInstance();
        $sql = 'SELECT dayoff_id FROM day_offs
                WHERE doctor_id = ? AND off_date = ? AND start_time < ? AND end_time > ?';
        $params = [$this->doctorId, $this->offDate, $this->endTime, $this->startTime];
        if ($this->id !== null) {
            $sql .= ' AND dayoff_id <> ?';
            $params[] = $this->id;
        }
        return $db->fetchOne($sql, $params) !== null;
    }

    public function create(): int
    {
        if ($this->offDate === '') {
            throw new InvalidArgumentException('Off date is required.');
        }
        if ($this->endTime <= $this->startTime) {
            throw new InvalidArgumentException('End time must be after start time.');
        }
        if ($this->overlapsWith()) {
            throw new InvalidArgumentException('This time off overlaps with an existing day-off or unavailable block (BR-20).');
        }
        $db = Database::getInstance();
        $this->id = $db->insert(
            'INSERT INTO day_offs (doctor_id, off_date, start_time, end_time, reason, created_by)
             VALUES (?, ?, ?, ?, ?, ?)',
            [$this->doctorId, $this->offDate, $this->startTime, $this->endTime, $this->reason, $this->createdBy]
        );
        return $this->id;
    }

    public function update(): bool
    {
        if ($this->id === null) {
            throw new LogicException('Cannot update day off without ID.');
        }
        if ($this->overlapsWith()) {
            throw new InvalidArgumentException('This time off overlaps with an existing block.');
        }
        $db = Database::getInstance();
        $db->execute(
            'UPDATE day_offs SET off_date = ?, start_time = ?, end_time = ?, reason = ? WHERE dayoff_id = ?',
            [$this->offDate, $this->startTime, $this->endTime, $this->reason, $this->id]
        );
        return true;
    }

    public static function delete(int $id): bool
    {
        $db = Database::getInstance();
        $db->execute('DELETE FROM day_offs WHERE dayoff_id = ?', [$id]);
        return true;
    }

    /**
     * Doctor Unavailable blocks whole day or from a chosen hour.
     * Returns affected Booked/Arrived appointments so Staff see Needs Rescheduling alert .
     */
    public static function blockDoctorUnavailable(
        User $actor,
        int $doctorId,
        string $date,
        string $mode, // 'whole_day' | 'from_time'
        string $fromTime = '08:00:00',
        ?string $reason = 'Doctor Unavailable'
    ): array {
        if (!in_array($mode, ['whole_day', 'from_time'], true)) {
            throw new InvalidArgumentException('Invalid unavailable mode.');
        }
        $date = InputValidator::date($date, 'Unavailable date');
        if ($actor instanceof DoctorUser) {
            if ($actor->getDoctorId() !== $doctorId) {
                throw new AuthenticationException('Doctors can only mark themselves unavailable (BR-21).');
            }
            if ($date !== date('Y-m-d')) {
                throw new InvalidArgumentException('Doctors can only mark themselves unavailable for today (BR-21).');
            }
        }

        if ($mode === 'whole_day') {
            $start = '00:00:00';
            $end   = '23:59:00';
        } else {
            $start = Schedule::normalizeTime($fromTime);
            $end   = '23:59:00';
        }

        // Merge/remove any overlapping blocks on that date so emergency block applies cleanly
        $db = Database::getInstance();
        $db->execute(
            'DELETE FROM day_offs WHERE doctor_id = ? AND off_date = ? AND start_time >= ?',
            [$doctorId, $date, $start]
        );

        $dayOff = new self($doctorId, $date, $start, $end, $reason ?: 'Doctor Unavailable', (int) $actor->getId());
        $dayOff->create();

        return self::findAffectedAppointments($doctorId, $date, $start, $end);
    }

    public static function findAffectedAppointments(int $doctorId, string $date, string $startTime, string $endTime): array
    {
        $db = Database::getInstance();
        return $db->fetchAll(
            "SELECT a.*, CONCAT(p.first_name, ' ', p.last_name) AS patient_name, p.contact_no,
                    CONCAT('Dr. ', d.first_name, ' ', d.last_name) AS doctor_name, s.name AS service_name
             FROM appointments a
             INNER JOIN patients p ON p.patient_id = a.patient_id
             INNER JOIN doctors d ON d.doctor_id = a.doctor_id
             INNER JOIN services s ON s.service_id = a.service_id
             WHERE a.doctor_id = ? AND a.appt_date = ?
               AND a.status IN ('Booked','Arrived')
               AND a.start_time >= ? AND a.start_time < ?
             ORDER BY a.start_time ASC",
            [$doctorId, $date, $startTime, $endTime]
        );
    }

    public static function findById(int $id): ?static
    {
        $db = Database::getInstance();
        $row = $db->fetchOne('SELECT * FROM day_offs WHERE dayoff_id = ?', [$id]);
        return $row ? self::fromRow($row) : null;
    }

    public static function findAll(): array
    {
        $db = Database::getInstance();
        $rows = $db->fetchAll(
            "SELECT df.*, CONCAT('Dr. ', d.first_name, ' ', d.last_name) AS doctor_name
             FROM day_offs df
             INNER JOIN doctors d ON d.doctor_id = df.doctor_id
             ORDER BY df.off_date DESC, df.start_time ASC"
        );
        return $rows;
    }

    public static function findForDoctorAndDate(int $doctorId, string $date): array
    {
        $db = Database::getInstance();
        $rows = $db->fetchAll(
            'SELECT * FROM day_offs WHERE doctor_id = ? AND off_date = ? ORDER BY start_time ASC',
            [$doctorId, $date]
        );
        return array_map([self::class, 'fromRow'], $rows);
    }

    public static function fromRow(array $row): static
    {
        return new static(
            (int) $row['doctor_id'],
            $row['off_date'],
            $row['start_time'],
            $row['end_time'],
            $row['reason'] ?? null,
            (int) $row['created_by'],
            (int) $row['dayoff_id']
        );
    }
}
