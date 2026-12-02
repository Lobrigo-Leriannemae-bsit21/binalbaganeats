<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeImmutable;

/** Reads a date typed in a URL or form. Anything that is not a real date (YYYY-MM-DD) becomes null. */
final class DateInput
{
    public static function parse(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $problems = DateTimeImmutable::getLastErrors();

        if ($date === false
            || ($problems !== false && ($problems['warning_count'] > 0 || $problems['error_count'] > 0))) {
            return null; // for example 2026-02-31
        }

        $year = (int) $date->format('Y');

        return ($year >= 2000 && $year <= 2100) ? CarbonImmutable::instance($date)->startOfDay() : null;
    }
}