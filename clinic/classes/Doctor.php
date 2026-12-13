<?php
declare(strict_types=1);

/**
 * Class Doctor
 * Inherits from Person and implements Manageable .
 */
class Doctor extends Person implements Manageable
{
    private ?string $specialty = null;
    private bool $isActive = true;


    public function __construct(
        string $firstName = '',
        string $lastName = '',
        ?string $contactNo = null,
        ?string $specialty = null,
        bool $isActive = true,
        ?int $id = null
    ) {
        parent::__construct($firstName, $lastName, $contactNo, $id);
        $this->setSpecialty($specialty);
        $this->isActive = $isActive;
    }

    public function getSpecialty(): ?string
    {
        return $this->specialty;
    }

    public function setSpecialty(?string $specialty): void
    {
        $clean = trim((string) $specialty);
        $this->specialty = $clean === '' ? null : InputValidator::plainText($clean, 'Specialty', 80);
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): void
    {
        $this->isActive = $isActive;
    }


    public function getDisplayLabel(): string
    {
        $name = 'Dr. ' . $this->getFullName();
        return $this->specialty ? sprintf('%s (%s)', $name, $this->specialty) : $name;
    }

    public function getDoctorTitle(): string
    {
        return 'Dr. ' . $this->getFullName();
    }

    public function create(): int
    {
        $db = Database::getInstance();
        $this->id = $db->insert(
            'INSERT INTO doctors (first_name, last_name, contact_no, specialty, is_active) VALUES (?, ?, ?, ?, ?)',
            [$this->firstName, $this->lastName, $this->contactNo, $this->specialty, $this->isActive ? 1 : 0]
        );
        return $this->id;
    }

    public function update(): bool
    {
        if ($this->id === null) {
            throw new LogicException('Cannot update doctor without an ID.');
        }
        $db = Database::getInstance();
        $db->execute(
            'UPDATE doctors SET first_name = ?, last_name = ?, contact_no = ?, specialty = ?, is_active = ? WHERE doctor_id = ?',
            [$this->firstName, $this->lastName, $this->contactNo, $this->specialty, $this->isActive ? 1 : 0, $this->id]
        );
        return true;
    }

    /**
     * Delete doctor with no history; otherwise deactivate.
     */
    public static function deleteOrDeactivate(int $id): string
    {
        $db = Database::getInstance();
        $hasAppts = (int) ($db->fetchOne('SELECT COUNT(*) AS c FROM appointments WHERE doctor_id = ?', [$id])['c'] ?? 0);
        $hasUser  = (int) ($db->fetchOne('SELECT COUNT(*) AS c FROM users WHERE doctor_id = ?', [$id])['c'] ?? 0);

        if ($hasAppts > 0 || $hasUser > 0) {
            $db->execute('UPDATE doctors SET is_active = 0 WHERE doctor_id = ?', [$id]);
            return 'deactivated';
        }

        $db->transaction(function (Database $db) use ($id): void {
            $db->execute('DELETE FROM doctor_services WHERE doctor_id = ?', [$id]);
            $db->execute('DELETE FROM doctor_schedules WHERE doctor_id = ?', [$id]);
            $db->execute('DELETE FROM day_offs WHERE doctor_id = ?', [$id]);
            $db->execute('DELETE FROM doctors WHERE doctor_id = ?', [$id]);
        });
        return 'deleted';
    }


    public function getServices(): array
    {
        if ($this->id === null) {
            return [];
        }
        $db = Database::getInstance();
        $rows = $db->fetchAll(
            'SELECT s.* FROM services s
             INNER JOIN doctor_services ds ON ds.service_id = s.service_id
             WHERE ds.doctor_id = ? AND s.is_active = 1
             ORDER BY s.name ASC',
            [$this->id]
        );
        return array_map([Service::class, 'fromRow'], $rows);
    }

    public function getServiceIds(): array
    {
        if ($this->id === null) {
            return [];
        }
        $db = Database::getInstance();
        $rows = $db->fetchAll('SELECT service_id FROM doctor_services WHERE doctor_id = ?', [$this->id]);
        return array_map(static fn(array $r): int => (int) $r['service_id'], $rows);
    }

    public function syncServices(array $serviceIds): void
    {
        if ($this->id === null) {
            return;
        }
        $db = Database::getInstance();
        $db->transaction(function (Database $db) use ($serviceIds): void {
            $db->execute('DELETE FROM doctor_services WHERE doctor_id = ?', [$this->id]);
            foreach (array_unique(array_map('intval', $serviceIds)) as $sid) {
                if ($sid > 0) {
                    $db->insert('INSERT INTO doctor_services (doctor_id, service_id) VALUES (?, ?)', [$this->id, $sid]);
                }
            }
        });
    }

    public function offersService(int $serviceId): bool
    {
        if ($this->id === null) {
            return false;
        }
        $db = Database::getInstance();
        $row = $db->fetchOne(
            'SELECT 1 FROM doctor_services ds
             INNER JOIN services s ON s.service_id = ds.service_id
             WHERE ds.doctor_id = ? AND ds.service_id = ? AND s.is_active = 1',
            [$this->id, $serviceId]
        );
        return $row !== null;
    }

    public static function findById(int $id): ?static
    {
        $db = Database::getInstance();
        $row = $db->fetchOne('SELECT * FROM doctors WHERE doctor_id = ?', [$id]);
        return $row ? self::fromRow($row) : null;
    }

    public static function findAll(bool $activeOnly = false): array
    {
        $db = Database::getInstance();
        $sql = 'SELECT * FROM doctors';
        if ($activeOnly) {
            $sql .= ' WHERE is_active = 1';
        }
        $sql .= ' ORDER BY is_active DESC, doctor_id ASC';
        return array_map([self::class, 'fromRow'], $db->fetchAll($sql));
    }

    public static function fromRow(array $row): static
    {
        return new static(
            $row['first_name'],
            $row['last_name'],
            $row['contact_no'] ?? null,
            $row['specialty'] ?? null,
            (bool) $row['is_active'],
            (int) $row['doctor_id']
        );
    }
}
