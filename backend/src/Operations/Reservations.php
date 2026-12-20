<?php

declare(strict_types=1);

namespace BeautyVan\Operations;

use DateTimeImmutable;

final readonly class Reservations
{
    public function __construct(private Store $store)
    {
    }

    /** @return array<string, mixed> */
    public function resource(string $table, ?int $id): array
    {
        if ($id === null) {
            throw new OperationalError('invalid_input', 'Välj alla resurser som krävs för besöket.');
        }
        $known = ['services', 'customers', 'staff', 'vans', 'service_areas'];
        if (!in_array($table, $known, true)) {
            throw new \LogicException('Unregistered booking resource.');
        }
        $row = $this->store->row(
            "SELECT * FROM $table WHERE organization_id = :tenant AND id = :id AND active = TRUE",
            ['id' => $id],
        );
        return $row ?? throw new OperationalError('invalid_input', 'En vald resurs är inte tillgänglig.');
    }

    /** @param array<string, mixed> $booking
     * @param list<array<string, mixed>> $resources
     */
    public function assertAvailable(array $booking, array $resources, ?int $edited): void
    {
        $start = self::fromSql((string) $booking['starts_at']);
        $end = self::fromSql((string) $booking['ends_at']);
        $from = $start->modify('-' . $booking['before_minutes'] . ' minutes');
        $until = $end->modify('+' . $booking['after_minutes'] . ' minutes');
        foreach ($resources as $resource) {
            if (!WeeklySchedule::allows($resource['schedule'], $from, $until)) {
                throw new OperationalError('unavailable', 'Tiden ligger utanför arbetspasset eller under en paus.');
            }
        }

        $neighboring = $this->store->rows(<<<'SQL'
            SELECT * FROM appointments WHERE organization_id = :tenant
                AND starts_at < :last AND ends_at > :first AND status NOT IN ('cancelled','no_show')
                AND id <> :edited
                AND (van_id = :van OR practitioner_id IN (:p1, :d1) OR driver_id IN (:p2, :d2))
            SQL, [
                'first' => StockholmTime::sql($from->modify('-1 day')),
                'last' => StockholmTime::sql($until->modify('+1 day')),
                'edited' => $edited ?? 0, 'van' => $booking['van_id'],
                'p1' => $booking['practitioner_id'], 'p2' => $booking['practitioner_id'],
                'd1' => $booking['driver_id'], 'd2' => $booking['driver_id'],
            ]);
        foreach ($neighboring as $other) {
            $otherStart = self::fromSql((string) $other['starts_at'])
                ->modify('-' . $other['before_minutes'] . ' minutes');
            $otherEnd = self::fromSql((string) $other['ends_at'])->modify('+' . $other['after_minutes'] . ' minutes');
            $minutes = self::travel($booking, $other);
            if ($from < $otherEnd->modify("+$minutes minutes") && $until->modify("+$minutes minutes") > $otherStart) {
                throw new OperationalError('unavailable', 'Tiden krockar med ett annat besök eller dess restid.');
            }
        }
    }

    public static function fromSql(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, StockholmTime::utc());
    }

    /** @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    private static function travel(array $a, array $b): int
    {
        $buffer = max((int) $a['travel_minutes'], (int) $b['travel_minutes']);
        if ($a['latitude'] === null || $b['latitude'] === null) {
            return $a['kind'] === 'consultation' && $b['kind'] === 'consultation' ? 0 : $buffer;
        }

        // A deterministic local estimate for the simulator. Production routing is a separate adapter.
        $lat = ((float) $a['latitude'] - (float) $b['latitude']) * 111;
        $mean = deg2rad(((float) $a['latitude'] + (float) $b['latitude']) / 2);
        $lng = ((float) $a['longitude'] - (float) $b['longitude']) * 111 * cos($mean);
        return min(360, $buffer + (int) ceil(hypot($lat, $lng) * 60 / 35));
    }
}
