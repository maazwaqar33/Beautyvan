<?php

declare(strict_types=1);

namespace BeautyVan\Operations;

use RuntimeException;

final readonly class Reports
{
    public const STATUSES = ['scheduled', 'on_the_way', 'arrived', 'completed', 'cancelled', 'no_show'];

    public function __construct(private Store $store)
    {
    }

    /** @return array<string, mixed> */
    public function summary(AppointmentRange $range, ?int $van, ?int $practitioner): array
    {
        $rows = $this->records($range, $van, $practitioner);
        $statuses = array_fill_keys(self::STATUSES, 0);
        $daily = [];
        $services = [];
        $vans = [];
        $staff = [];
        $booked = $paid = $refunded = 0;
        foreach ($rows as $row) {
            $status = (string) $row['status'];
            $statuses[$status]++;
            $date = Reservations::fromSql((string) $row['starts_at'])
                ->setTimezone(StockholmTime::local())->format('Y-m-d');
            $day = $daily[$date] ?? array_fill_keys(self::STATUSES, 0);
            $day[$status]++;
            $daily[$date] = $day;
            if ($status !== 'cancelled') {
                $booked += (int) $row['booked_ore'];
            }
            $paid += (int) $row['mock_paid_ore'];
            $refunded += (int) $row['mock_refunded_ore'];
            $this->group($services, (string) $row['service_name'], $row);
            $this->group($vans, (string) ($row['van_name'] ?? 'Digital konsultation'), $row);
            $this->group($staff, (string) $row['practitioner_name'], $row);
        }
        return [
            'total' => count($rows), 'statuses' => $statuses, 'daily' => $daily, 'services' => $services,
            'vans' => $vans, 'practitioners' => $staff, 'booked_ore' => $booked,
            'mock_paid_ore' => $paid, 'mock_refunded_ore' => $refunded,
            'recorded_revenue_ore' => null,
            'communications' => $this->store->rows(<<<'SQL'
                SELECT state, COUNT(*) AS count FROM outbox_jobs
                WHERE organization_id = :tenant AND appointment_id IS NOT NULL
                    AND available_at >= :first AND available_at < :last GROUP BY state
                SQL, $range->bindings()),
        ];
    }

    public function csv(AppointmentRange $range, ?int $van, ?int $practitioner): string
    {
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            throw new RuntimeException('Could not open export stream.');
        }
        try {
            fputcsv($stream, ['Reference', 'Start Stockholm', 'Service', 'Status', 'Van', 'Practitioner',
                'Booked ore', 'Mock paid ore', 'Mock refunded ore'], ',', '"', '');
            foreach ($this->records($range, $van, $practitioner) as $row) {
                $filtered = [
                    (int) $row['id'],
                    Reservations::fromSql((string) $row['starts_at'])
                        ->setTimezone(StockholmTime::local())->format('Y-m-d H:i'),
                    self::safeCell((string) $row['service_name']),
                    $row['status'],
                    self::safeCell((string) ($row['van_name'] ?? '')),
                    self::safeCell((string) $row['practitioner_name']),
                    (int) $row['booked_ore'],
                    (int) $row['mock_paid_ore'],
                    (int) $row['mock_refunded_ore'],
                ];
                fputcsv($stream, $filtered, ',', '"', '');
            }
            rewind($stream);
            return (string) stream_get_contents($stream);
        } finally {
            fclose($stream);
        }
    }

    /** @return list<array<string, mixed>> */
    private function records(AppointmentRange $range, ?int $van, ?int $practitioner): array
    {
        $params = $range->bindings();
        $filter = '';
        if ($van !== null) {
            $filter .= ' AND b.van_id = :van';
            $params['van'] = $van;
        }
        if ($practitioner !== null) {
            $filter .= ' AND b.practitioner_id = :practitioner';
            $params['practitioner'] = $practitioner;
        }
        $rows = $this->store->rows(<<<SQL
            SELECT b.id, b.starts_at, b.status, b.booked_ore, b.service_name,
                TIMESTAMPDIFF(MINUTE, b.starts_at, b.ends_at) AS minutes,
                v.name AS van_name, s.display_name AS practitioner_name,
                COALESCE((SELECT SUM(amount_ore) FROM mock_payments p WHERE p.organization_id = b.organization_id
                    AND p.appointment_id = b.id AND p.operation = 'paid'), 0) AS mock_paid_ore,
                COALESCE((SELECT SUM(amount_ore) FROM mock_payments p WHERE p.organization_id = b.organization_id
                    AND p.appointment_id = b.id AND p.operation = 'refunded'), 0) AS mock_refunded_ore
            FROM appointments b LEFT JOIN vans v ON v.id = b.van_id AND v.organization_id = b.organization_id
            JOIN staff s ON s.id = b.practitioner_id AND s.organization_id = b.organization_id
            WHERE b.organization_id = :tenant AND b.starts_at >= :first AND b.starts_at < :last $filter
            ORDER BY b.starts_at, b.id LIMIT 5001
            SQL, $params);
        if (count($rows) > 5000) {
            throw new OperationalError('invalid_input', 'Förkorta datumintervallet för att visa rapporten.');
        }
        return $rows;
    }

    /** @param array<string, array{visits: int, minutes: int}> $groups
     * @param array<string, mixed> $row
     */
    private function group(array &$groups, string $name, array $row): void
    {
        $total = $groups[$name] ?? ['visits' => 0, 'minutes' => 0];
        $total['visits']++;
        if (!in_array($row['status'], ['cancelled', 'no_show'], true)) {
            $total['minutes'] += (int) $row['minutes'];
        }
        $groups[$name] = $total;
    }

    private static function safeCell(string $text): string
    {
        return preg_match('/^[\s\x{FEFF}]*[=+@-]/u', $text) === 1 ? "'" . $text : $text;
    }
}
