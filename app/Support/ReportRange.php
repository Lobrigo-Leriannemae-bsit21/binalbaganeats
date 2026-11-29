<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Http\Request;

/**
 * The date range of a report, read safely from the URL
 * (?range=today|7days|month|last_month|custom&from=YYYY-MM-DD&to=YYYY-MM-DD).
 * Anything invalid falls back to "This month" with a friendly warning, so a page never breaks.
 */
final class ReportRange
{
    /** The quick choices, in display order. "custom" uses the from and to dates. */
    public const PRESETS = [
        'today' => 'Today',
        '7days' => 'Last 7 days',
        'month' => 'This month',
        'last_month' => 'Last month',
    ];

    /** Longest range allowed, in days. */
    public const MAX_DAYS = 366;

    private function __construct(
        public readonly string $preset,
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
        public readonly string $label,
        public readonly string $bucket,
        public readonly int $days,
        public readonly ?string $error = null,
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        $preset = $request->query('range');

        if ($preset !== 'custom') {
            return self::preset(is_string($preset) && isset(self::PRESETS[$preset]) ? $preset : 'month');
        }

        $start = self::parseDate($request->query('from'));
        $end = self::parseDate($request->query('to'));

        if ($start === null || $end === null) {
            return self::preset('month', 'Please choose a valid start and end date. Showing this month instead.');
        }

        if ($start->gt($end)) {
            return self::preset('month', 'The start date must not be after the end date. Showing this month instead.');
        }

        if ((int) round($start->diffInDays($end, true)) + 1 > self::MAX_DAYS) {
            return self::preset('month', 'Please choose a range of at most '.self::MAX_DAYS.' days. Showing this month instead.');
        }

        return self::make('custom', $start, $end);
    }

    private static function preset(string $key, ?string $error = null): self
    {
        $today = CarbonImmutable::today();
        $lastMonth = $today->subMonthNoOverflow();

        [$start, $end] = match ($key) {
            'today' => [$today, $today],
            '7days' => [$today->subDays(6), $today],
            'last_month' => [$lastMonth->startOfMonth(), $lastMonth->endOfMonth()],
            default => [$today->startOfMonth(), $today],
        };

        return self::make($key, $start, $end, $error);
    }

    private static function make(string $preset, CarbonImmutable $start, CarbonImmutable $end, ?string $error = null): self
    {
        $start = $start->startOfDay();
        $end = $end->endOfDay();
        $days = (int) round($start->diffInDays($end->startOfDay(), true)) + 1;

        return new self(
            $preset,
            $start,
            $end,
            self::label($start, $end),
            $days <= 45 ? 'day' : 'month',
            $days,
            $error,
        );
    }

    private static function label(CarbonImmutable $start, CarbonImmutable $end): string
    {
        if ($start->isSameDay($end)) {
            return $start->format('M j, Y');
        }

        if ($start->year === $end->year) {
            return $start->format('M j').' – '.$end->format('M j, Y');
        }

        return $start->format('M j, Y').' – '.$end->format('M j, Y');
    }

    /** Accepts only a real calendar date written as YYYY-MM-DD. */
    private static function parseDate(mixed $value): ?CarbonImmutable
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