<?php
declare(strict_types=1);

final class InputValidator
{
    public static function name(string $value, string $fieldName, int $maxLength = 50): string
    {
        $clean = trim($value);
        if ($clean === '') {
            throw new InvalidArgumentException($fieldName . ' is required.');
        }
        if (mb_strlen($clean) > $maxLength) {
            throw new InvalidArgumentException($fieldName . ' must be no more than ' . $maxLength . ' characters.');
        }
        if (!preg_match("/^[\p{L}\p{M}][\p{L}\p{M}' .-]*$/u", $clean)) {
            throw new InvalidArgumentException($fieldName . ' contains unsupported characters.');
        }
        return $clean;
    }

    public static function phone(?string $value, bool $required = false): ?string
    {
        $clean = trim((string) $value);
        if ($clean === '') {
            if ($required) {
                throw new InvalidArgumentException('Contact number is required.');
            }
            return null;
        }
        if (mb_strlen($clean) > 20) {
            throw new InvalidArgumentException('Contact number must be no more than 20 characters.');
        }
        if (!preg_match('/^[+0-9 ()-]+$/', $clean)) {
            throw new InvalidArgumentException('Contact number contains unsupported characters.');
        }
        return $clean;
    }

    public static function date(string $value, string $fieldName): string
    {
        $clean = trim($value);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $clean)) {
            throw new InvalidArgumentException($fieldName . ' must use YYYY-MM-DD format.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $clean);
        if (!$date || $date->format('Y-m-d') !== $clean) {
            throw new InvalidArgumentException($fieldName . ' is not a valid calendar date.');
        }
        return $clean;
    }

    public static function time(string $value, string $fieldName): string
    {
        $clean = trim($value);
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $clean)) {
            throw new InvalidArgumentException($fieldName . ' must be a valid 24-hour time.');
        }
        return strlen($clean) === 5 ? $clean . ':00' : $clean;
    }

    public static function text(string $value, string $fieldName, int $maxBytes): string
    {
        $clean = trim($value);
        if (strlen($clean) > $maxBytes) {
            throw new InvalidArgumentException($fieldName . ' must be no more than ' . $maxBytes . ' bytes.');
        }
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $clean)) {
            throw new InvalidArgumentException($fieldName . ' contains unsupported control characters.');
        }
        return $clean;
    }

    public static function plainText(string $value, string $fieldName, int $maxLength): string
    {
        $clean = self::text($value, $fieldName, $maxLength);
        if ($clean === '') {
            throw new InvalidArgumentException($fieldName . ' is required.');
        }
        if (mb_strlen($clean) > $maxLength || str_contains($clean, '<') || str_contains($clean, '>')) {
            throw new InvalidArgumentException($fieldName . ' contains unsupported characters or is too long.');
        }
        return $clean;
    }

    public static function money(string $value, string $fieldName = 'Amount'): float
    {
        $clean = trim($value);
        if (!preg_match('/^(?:0|[1-9]\d*)(?:\.\d{1,2})?$/', $clean)) {
            throw new InvalidArgumentException($fieldName . ' must be a non-negative number with at most two decimal places.');
        }
        $amount = (float) $clean;
        if ($amount > 99999999.99) {
            throw new InvalidArgumentException($fieldName . ' exceeds the supported maximum.');
        }
        return round($amount, 2);
    }

    public static function positiveId(mixed $value, string $fieldName): int
    {
        if (!is_int($value) && !(is_string($value) && preg_match('/^[1-9]\d*$/', $value))) {
            throw new InvalidArgumentException($fieldName . ' is invalid.');
        }
        $id = (int) $value;
        if ($id <= 0) {
            throw new InvalidArgumentException($fieldName . ' is invalid.');
        }
        return $id;
    }
}
