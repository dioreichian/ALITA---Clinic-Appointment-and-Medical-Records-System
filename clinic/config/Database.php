<?php
declare(strict_types=1);

/**
 * Database Abstraction Class (PDO Singleton)
 * Encapsulates connection management, prepared statements, and ACID transactions.
 */

class Database
{
    private static ?Database $instance = null;
    private PDO $connection;
    private int $transactionLevel = 0;

    private function __construct()
    {
        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_NAME,
            DB_CHARSET
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            $this->connection = new PDO($dsn, DB_USER, DB_PASS, $options);
            // Synchronize MySQL session timezone with Asia/Manila 
            $this->connection->exec("SET time_zone = '+08:00'");
        } catch (PDOException $e) {
            error_log('Database connection failed: ' . $e->getMessage());
            throw new RuntimeException(
                'Database connection failed. Verify XAMPP MySQL is running and the database is configured.'
            );
        }
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function getConnection(): PDO
    {
        return $this->connection;
    }

    public function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->connection->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    // Fetch all rows as an associative array
    public function fetchAll(string $sql, array $params = []): array
    {
        return $this->query($sql, $params)->fetchAll();
    }

    public function fetchOne(string $sql, array $params = []): ?array
    {
        $row = $this->query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public function insert(string $sql, array $params = []): int
    {
        $this->query($sql, $params);
        return (int) $this->connection->lastInsertId();
    }

    public function execute(string $sql, array $params = []): int
    {
        return $this->query($sql, $params)->rowCount();
    }

    public function transaction(callable $callback): mixed
    {
        $this->beginTransaction();
        try {
            $result = $callback($this);
            $this->commit();
            return $result;
        } catch (Throwable $error) {
            $this->rollBack();
            throw $error;
        }
    }

    public function beginTransaction(): bool
    {
        if ($this->transactionLevel === 0) {
            $started = $this->connection->beginTransaction();
            if ($started) {
                $this->transactionLevel = 1;
            }
            return $started;
        }

        $this->transactionLevel++;
        return $this->connection->exec('SAVEPOINT alita_tx_' . $this->transactionLevel) !== false;
    }

    public function commit(): bool
    {
        if ($this->transactionLevel === 0) {
            return true;
        }

        if ($this->transactionLevel > 1) {
            $released = $this->connection->exec('RELEASE SAVEPOINT alita_tx_' . $this->transactionLevel) !== false;
            if ($released) {
                $this->transactionLevel--;
            }
            return $released;
        }

        $committed = $this->connection->commit();
        if ($committed) {
            $this->transactionLevel = 0;
        }
        return $committed;
    }

    public function rollBack(): bool
    {
        if ($this->transactionLevel === 0) {
            return true;
        }

        if ($this->transactionLevel > 1) {
            $rolledBack = $this->connection->exec('ROLLBACK TO SAVEPOINT alita_tx_' . $this->transactionLevel) !== false;
            if ($rolledBack) {
                $released = $this->connection->exec('RELEASE SAVEPOINT alita_tx_' . $this->transactionLevel) !== false;
                if ($released) {
                    $this->transactionLevel--;
                }
                return $released;
            }
            return false;
        }

        $rolledBack = $this->connection->rollBack();
        if ($rolledBack) {
            $this->transactionLevel = 0;
        }
        return $rolledBack;
    }
}
