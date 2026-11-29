<?php

declare(strict_types=1);

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;

final class Timezone
{
    public const string DEFAULT_TIMEZONE = 'Africa/Johannesburg';

    /**
     * Resolves a configured IANA timezone identifier, falling back to DEFAULT_TIMEZONE
     * if empty or invalid so a misconfigured .env never crashes the application.
     */
    public static function resolve(?string $configured): string
    {
        $candidate = trim((string) $configured);
        if ($candidate !== '' && in_array($candidate, DateTimeZone::listIdentifiers(), true)) {
            return $candidate;
        }

        return self::DEFAULT_TIMEZONE;
    }

    /**
     * Applies the resolved timezone to PHP's default timezone and returns the active identifier.
     */
    public static function apply(?string $configured): string
    {
        $resolved = self::resolve($configured);
        date_default_timezone_set($resolved);

        return $resolved;
    }

    /**
     * Returns the numeric UTC offset (e.g. "+02:00") for MySQL SET time_zone,
     * which works reliably even when MySQL timezone name tables are not loaded.
     */
    public static function mysqlOffset(?string $timezone = null): string
    {
        $resolved = self::resolve($timezone);

        return (new DateTimeImmutable('now', new DateTimeZone($resolved)))->format('P');
    }

    /**
     * Returns a concise display abbreviation for invoices/statements (e.g. "SAST").
     */
    public static function label(?string $timezone = null): string
    {
        $resolved = self::resolve($timezone);
        $now = new DateTimeImmutable('now', new DateTimeZone($resolved));
        $abbr = $now->format('T');

        return preg_match('/^[A-Z]{2,5}$/', $abbr) === 1
            ? $abbr
            : 'UTC' . $now->format('P');
    }
}
