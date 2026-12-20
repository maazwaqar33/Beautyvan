<?php

declare(strict_types=1);

namespace BeautyVan\Operations;

use DateTimeImmutable;

final class WeeklySchedule
{
    private const DEFAULT = [
        'days' => [1, 2, 3, 4, 5, 6, 7],
        'open' => '08:00',
        'close' => '20:00',
        'breakStart' => null,
        'breakEnd' => null,
        'closedDates' => [],
    ];

    /**
     * @return array{days: list<int>, open: string, close: string,
     *     breakStart: ?string, breakEnd: ?string, closedDates: list<string>}
     */
    public static function parse(?string $stored): array
    {
        return $stored === null ? self::DEFAULT : json_decode($stored, true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    public static function fromInput(Input $input): array
    {
        $schedule = $input->object('schedule', array_keys(self::DEFAULT));
        $days = $schedule->integers('days', 1, 7, 7);
        $open = $schedule->requiredText('open', 5);
        $close = $schedule->requiredText('close', 5);
        $breakStart = $schedule->text('breakStart', 5, true);
        $breakEnd = $schedule->text('breakEnd', 5, true);
        foreach (array_filter([$open, $close, $breakStart, $breakEnd]) as $time) {
            if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $time) !== 1) {
                throw new OperationalError('invalid_input', 'Ange tid som TT:MM.');
            }
        }
        if (
            $open >= $close || ($breakStart === null) !== ($breakEnd === null)
            || ($breakStart !== null && ($breakStart >= $breakEnd || $breakStart < $open || $breakEnd > $close))
        ) {
            throw new OperationalError('invalid_input', 'Pausen och öppettiderna måste vara i rätt ordning.');
        }

        $dates = [];
        foreach ($schedule->list('closedDates', 60) as $date) {
            if (!is_string($date) || in_array($date, $dates, true)) {
                throw new OperationalError('invalid_input', 'Kontrollera listan över stängda datum.');
            }
            StockholmTime::date($date);
            $dates[] = $date;
        }

        return ['days' => $days, 'open' => $open, 'close' => $close, 'breakStart' => $breakStart,
            'breakEnd' => $breakEnd, 'closedDates' => $dates];
    }

    public static function allows(?string $stored, DateTimeImmutable $start, DateTimeImmutable $end): bool
    {
        $schedule = self::parse($stored);
        $start = $start->setTimezone(StockholmTime::local());
        $end = $end->setTimezone(StockholmTime::local());
        $day = $start->format('Y-m-d');
        $opening = $start->format('H:i');
        $closing = $end->format('H:i');
        return $day === $end->format('Y-m-d')
            && in_array((int) $start->format('N'), $schedule['days'], true)
            && !in_array($day, $schedule['closedDates'], true)
            && $opening >= $schedule['open'] && $closing <= $schedule['close']
            && ($schedule['breakStart'] === null || $opening >= $schedule['breakEnd']
                || $closing <= $schedule['breakStart']);
    }
}
