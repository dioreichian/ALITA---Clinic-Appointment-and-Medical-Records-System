<?php
declare(strict_types=1);

class Service implements Manageable
{
    private ?int $id = null;
    private string $name = '';
    private float $price = 0.0;
    private bool $isActive = true;

    public function __construct(string $name = '', float $price = 0.0, bool $isActive = true, ?int $id = null)
    {
        $this->id = $id;
        $this->setName($name);
        $this->setPrice($price);
        $this->isActive = $isActive;
    }

    public function getId(): ?int { return $this->id; }
    public function getName(): string { return $this->name; }
    public function getPrice(): float { return $this->price; }
    public function isActive(): bool { return $this->isActive; }

    public function setName(string $name): void
    {
        $this->name = InputValidator::plainText($name, 'Service name', 100);
    }

    public function setPrice(float $price): void
    {
        if (!is_finite($price) || $price < 0 || $price > 99999999.99 || $price !== round($price, 2)) {
            throw new InvalidArgumentException('Service price must be a non-negative amount with at most two decimal places.');
        }
        $this->price = round($price, 2);
    }

    public function setIsActive(bool $isActive): void
    {
        $this->isActive = $isActive;
    }

    public function create(): int
    {
        $this->requireName();
        $db = Database::getInstance();
        $this->id = $db->insert(
            'INSERT INTO services (name, price, is_active) VALUES (?, ?, ?)',
            [$this->name, $this->price, $this->isActive ? 1 : 0] 
        );
        return $this->id;
    }

    public function update(): bool
    {
        $this->requireId();
        $this->requireName();
        $db = Database::getInstance();
        $db->execute(
            'UPDATE services SET name = ?, price = ?, is_active = ? WHERE service_id = ?',
            [$this->name, $this->price, $this->isActive ? 1 : 0, $this->id]
        );
        return true;
    }

    public static function deleteOrDeactivate(int $id): string
    {
        $db = Database::getInstance();
        $used = $db->fetchOne('SELECT 1 FROM appointments WHERE service_id = ? LIMIT 1', [$id]) !== null;
        if ($used) {
            $db->execute('UPDATE services SET is_active = 0 WHERE service_id = ?', [$id]);
            return 'deactivated';
        }

        $db->transaction(function (Database $db) use ($id): void {
            $db->execute('DELETE FROM doctor_services WHERE service_id = ?', [$id]);
            $db->execute('DELETE FROM services WHERE service_id = ?', [$id]);
        });
        return 'deleted';
    }


    public static function findById(int $id): ?static
    {
        $db = Database::getInstance();
        $row = $db->fetchOne('SELECT * FROM services WHERE service_id = ?', [$id]);
        return $row ? self::fromRow($row) : null;
    }

    public static function findAll(bool $activeOnly = false): array
    {
        $db = Database::getInstance();
        $sql = 'SELECT * FROM services';
        if ($activeOnly) {
            $sql .= ' WHERE is_active = 1';
        }
        $sql .= ' ORDER BY is_active DESC, service_id ASC';
        return array_map([self::class, 'fromRow'], $db->fetchAll($sql));
    }

    public static function fromRow(array $row): static
    {
        return new static(
            $row['name'],
            (float) $row['price'],
            (bool) $row['is_active'],
            (int) $row['service_id']
        );
    }

    private function requireId(): void
    {
        if ($this->id === null) {
            throw new LogicException('Cannot update service without ID.');
        }
    }

    private function requireName(): void
    {
        if (trim($this->name) === '') {
            throw new InvalidArgumentException('Service name is required.');
        }
    }
}
