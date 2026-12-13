<?php
declare(strict_types=1);

/**
 * Interface Manageable
 * Demonstrates Polymorphism across Patient, Doctor, Service, Schedule, DayOff, and User entities.
 */
interface Manageable
{
    public function create(): int;
    public function update(): bool;
    public static function findById(int $id): ?static;
    public static function findAll(): array;
}
