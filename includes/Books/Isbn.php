<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\Books;
defined('ABSPATH') || exit;

/** ISBN checksums and canonical edition identity (ISO 2108). */
final class Isbn
{
    public static function clean(string $value): string
    {
        $value = strtoupper((string) preg_replace('/[\s-]+/u', '', trim($value)));
        if (!preg_match('/^(?:97[89][0-9]{10}|[0-9]{9}[0-9X])$/D', $value)) return '';
        $length = strlen($value);
        $sum = 0;
        for ($i = 0; $i < $length; $i++) {
            $sum += ($value[$i] === 'X' ? 10 : (int) $value[$i]) * ($length === 13 ? ($i % 2 ? 3 : 1) : 10 - $i);
        }
        return $sum % ($length === 13 ? 10 : 11) === 0 ? $value : '';
    }

    public static function canonical(string $value): string
    {
        $value = self::clean($value);
        if (strlen($value) !== 10) return $value;
        $base = '978' . substr($value, 0, 9);
        $sum = 0;
        for ($i = 0; $i < 12; $i++) $sum += (int) $base[$i] * ($i % 2 ? 3 : 1);
        return $base . ((10 - $sum % 10) % 10);
    }

    public static function equivalent10(string $value): string
    {
        $value = self::canonical($value);
        if (!str_starts_with($value, '978')) return '';
        $base = substr($value, 3, 9);
        $sum = 0;
        for ($i = 0; $i < 9; $i++) $sum += (int) $base[$i] * (10 - $i);
        $digit = (11 - $sum % 11) % 11;
        return $base . ($digit === 10 ? 'X' : (string) $digit);
    }

    /** Strict match: every populated ISBN field must be valid and identify the same edition. */
    public static function matches(string $requested, array $book): bool
    {
        $expected = self::canonical($requested);
        if ($expected === '') return false;
        $found = false;
        foreach (['isbn_10', 'isbn_13'] as $field) {
            $value = trim((string) ($book[$field] ?? ''));
            if ($value === '') continue;
            if (self::canonical($value) !== $expected) return false;
            $found = true;
        }
        return $found;
    }

    /** @return string[] */
    public static function editions(array $book): array
    {
        return array_values(array_unique(array_filter(array_map([self::class, 'canonical'], [
            (string) ($book['isbn_10'] ?? ''), (string) ($book['isbn_13'] ?? ''),
        ]))));
    }
}
