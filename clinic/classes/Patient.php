<?php
declare(strict_types=1);

/**
 * Class Patient
 * Inherits from Person and implements Manageable .
 */
class Patient extends Person implements Manageable
{
    private string $birthDate = '';
    private bool $isActive = true;
    private ?string $createdAt = null;
    private ?string $lastVisit = null;

    public function __construct(
        string $firstName = '',
        string $lastName = '',
        string $contactNo = '',
        string $birthDate = '',
        bool $isActive = true,
        ?int $id = null,
        ?string $createdAt = null,
        ?string $lastVisit = null
    ) {
        parent::__construct($firstName, $lastName, $contactNo, $id);
        $this->setContactNo($contactNo);
        $this->setBirthDate($birthDate);
        $this->isActive = $isActive;
        $this->createdAt = $createdAt;
        $this->lastVisit = $lastVisit;
    }

    public function setContactNo(?string $contactNo): void
    {
        $this->contactNo = InputValidator::phone($contactNo, true);
    }

    public function getBirthDate(): string
    {
        return $this->birthDate;
    }

    public function setBirthDate(string $birthDate): void
    {
        $clean = InputValidator::date($birthDate, 'Birth date');
        if ($clean > date('Y-m-d')) {
            throw new InvalidArgumentException('Birth date cannot be in the future.');
        }
        $this->birthDate = $clean;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): void
    {
        $this->isActive = $isActive;
    }

    public function getCreatedAt(): ?string { return $this->createdAt; }

    public function getLastVisit(): ?string
    {
        return $this->lastVisit;
    }

    public function getDisplayLabel(): string
    {
        $code = $this->id !== null ? sprintf('PT-%04d', $this->id) : 'NEW';
        return sprintf('%s (%s · %s)', $this->getFullName(), $code, $this->birthDate);
    }

    public function create(): int
    {
        $db = Database::getInstance();
        $this->id = $db->insert(
            'INSERT INTO patients (first_name, last_name, contact_no, birth_date, is_active) VALUES (?, ?, ?, ?, ?)',
            [$this->firstName, $this->lastName, $this->contactNo, $this->birthDate, $this->isActive ? 1 : 0]
        );
        return $this->id;
    }

    public function update(): bool
    {
        if ($this->id === null) {
            throw new LogicException('Cannot update patient without an ID.');
        }
        $db = Database::getInstance();
        $db->execute(
            'UPDATE patients SET first_name = ?, last_name = ?, contact_no = ?, birth_date = ?, is_active = ? WHERE patient_id = ?',
            [$this->firstName, $this->lastName, $this->contactNo, $this->birthDate, $this->isActive ? 1 : 0, $this->id]
        );
        return true;
    }

    /**
     * Delete patient (along with empty medical profile) if no appointments exist;
     * otherwise archive (is_active = 0).
     * Returns true if deleted, false if archived.
     */
    public static function deleteOrArchive(int $id): string
    {
        $db = Database::getInstance();
        $countRow = $db->fetchOne('SELECT COUNT(*) AS cnt FROM appointments WHERE patient_id = ?', [$id]);
        $apptCount = (int) ($countRow['cnt'] ?? 0);

        if ($apptCount > 0) {
            $db->execute('UPDATE patients SET is_active = 0 WHERE patient_id = ?', [$id]);
            return 'archived';
        }

        $db->transaction(function (Database $db) use ($id): void {
            $db->execute('DELETE FROM medical_profiles WHERE patient_id = ?', [$id]);
            $db->execute('DELETE FROM patients WHERE patient_id = ?', [$id]);
        });
        return 'deleted';
    }



    public function restore(): bool
    {
        if ($this->id === null) {
            return false;
        }
        $this->isActive = true;
        return $this->update();
    }

    /**
     * Warn if a patient with the same name and birth date already exists.
     */
    public static function findPossibleDuplicates(string $firstName, string $lastName, string $birthDate, ?int $excludeId = null): array
    {
        $db = Database::getInstance();
        $sql = 'SELECT * FROM patients WHERE LOWER(first_name) = LOWER(?) AND LOWER(last_name) = LOWER(?) AND birth_date = ?';
        $params = [trim($firstName), trim($lastName), trim($birthDate)];
        if ($excludeId !== null) {
            $sql .= ' AND patient_id <> ?';
            $params[] = $excludeId;
        }
        $rows = $db->fetchAll($sql, $params);
        return array_map([self::class, 'fromRow'], $rows);
    }

    public static function search(string $query = '', bool $includeArchived = true): array
    {
        $db = Database::getInstance();
        $q = trim($query);
        $sql = "SELECT p.*,
                (SELECT MAX(a.appt_date) FROM appointments a WHERE a.patient_id = p.patient_id AND a.status IN ('Booked','Arrived','Completed')) AS last_visit
                FROM patients p WHERE 1=1";
        $params = [];

        if (!$includeArchived) {
            $sql .= ' AND p.is_active = 1';
        }

        self::appendSearchFilter($sql, $params, $q);

        $sql .= ' ORDER BY p.is_active DESC, p.last_name ASC, p.first_name ASC';
        return array_map([self::class, 'fromRow'], $db->fetchAll($sql, $params));
    }

    public static function searchPage(string $query = '', bool $includeArchived = true, int $limit = 20, int $offset = 0): array
    {
        $db = Database::getInstance();
        $q = trim($query);
        $limit = max(1, $limit);
        $offset = max(0, $offset);
        $sql = "SELECT p.*,
                (SELECT MAX(a.appt_date) FROM appointments a WHERE a.patient_id = p.patient_id AND a.status IN ('Booked','Arrived','Completed')) AS last_visit
                FROM patients p WHERE 1=1";
        $params = [];

        if (!$includeArchived) {
            $sql .= ' AND p.is_active = 1';
        }

        self::appendSearchFilter($sql, $params, $q);
        $sql .= ' ORDER BY p.is_active DESC, p.last_name ASC, p.first_name ASC';
        $sql .= ' LIMIT ' . $limit . ' OFFSET ' . $offset;

        return array_map([self::class, 'fromRow'], $db->fetchAll($sql, $params));
    }

    public static function countSearch(string $query = '', bool $includeArchived = true): int
    {
        $db = Database::getInstance();
        $sql = 'SELECT COUNT(*) AS total FROM patients p WHERE 1=1';
        $params = [];

        if (!$includeArchived) {
            $sql .= ' AND p.is_active = 1';
        }

        self::appendSearchFilter($sql, $params, trim($query));
        $row = $db->fetchOne($sql, $params);
        return (int) ($row['total'] ?? 0);
    }

    public static function searchForMedicalRecords(User $user, string $query = ''): array
    {
        $doctorId = null;
        if ($user instanceof DoctorUser) {
            $doctorId = $user->getDoctorId();
        } elseif (!($user instanceof StaffUser) || !$user->can('view_all_medical_records')) {
            throw new AuthenticationException('You do not have permission to search patient medical records.');
        }

        $db = Database::getInstance();
        $sql = "SELECT p.*,
                       (SELECT MAX(a.appt_date)
                        FROM appointments a
                        WHERE a.patient_id = p.patient_id
                          AND a.status IN ('Booked','Arrived','Completed')) AS last_visit
                FROM patients p WHERE 1=1";
        $params = [];
        if ($doctorId !== null) {
            $sql .= " WHERE EXISTS (
                          SELECT 1
                          FROM appointments access_appt
                          WHERE access_appt.patient_id = p.patient_id
                            AND access_appt.doctor_id = ?
                            AND access_appt.status IN ('Booked','Arrived','Completed')
                      )";
            $params[] = $doctorId;
        }

        self::appendSearchFilter($sql, $params, $query);

        $sql .= ' ORDER BY p.is_active DESC, p.last_name ASC, p.first_name ASC';
        return array_map([self::class, 'fromRow'], $db->fetchAll($sql, $params));
    }

    private static function appendSearchFilter(string &$sql, array &$params, string $query): void
    {
        $query = trim($query);
        if ($query === '') {
            return;
        }

        $like = '%' . $query . '%';
        $sql .= ' AND (';
        $sql .= "CONCAT(p.first_name, ' ', p.last_name) LIKE ?
            OR p.last_name LIKE ?
            OR p.first_name LIKE ?
            OR p.contact_no LIKE ?
            OR p.birth_date LIKE ?
            OR CONCAT('PT-', LPAD(p.patient_id, 4, '0')) LIKE ?)";
        array_push($params, ...array_fill(0, 6, $like));
    }

    public static function findById(int $id): ?static
    {
        $db = Database::getInstance();
        $row = $db->fetchOne(
            "SELECT p.*,
             (SELECT MAX(a.appt_date) FROM appointments a WHERE a.patient_id = p.patient_id AND a.status IN ('Booked','Arrived','Completed')) AS last_visit
             FROM patients p WHERE p.patient_id = ?",
            [$id]
        );
        return $row ? self::fromRow($row) : null;
    }

    public static function findAll(): array
    {
        return self::search('', true);
    }

    public static function fromRow(array $row): static
    {
        return new static(
            $row['first_name'],
            $row['last_name'],
            $row['contact_no'],
            $row['birth_date'],
            (bool) $row['is_active'],
            (int) $row['patient_id'],
            $row['created_at'] ?? null,
            $row['last_visit'] ?? null
        );
    }
}
