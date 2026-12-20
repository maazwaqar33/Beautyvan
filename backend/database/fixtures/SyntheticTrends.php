<?php

declare(strict_types=1);

namespace BeautyVan\Database\Fixtures;

use BeautyVan\Operations\StockholmTime;
use DateTimeImmutable;
use Phinx\Seed\AbstractSeed;

final class SyntheticTrends extends AbstractSeed
{
    public function run(): void
    {
        $this->execute(<<<'SQL'
            INSERT INTO customers (organization_id, reference, display_name)
            SELECT o.id, sample.ref, sample.name FROM organizations o
            CROSS JOIN (
                SELECT 'trend-1' AS ref, 'Liv Lind (Demo)' AS name
                UNION ALL SELECT 'trend-2', 'Mira Dahl (Demo)'
                UNION ALL SELECT 'trend-3', 'Alva Ek (Demo)'
                UNION ALL SELECT 'trend-4', 'Elin Berg (Demo)'
                UNION ALL SELECT 'trend-5', 'Vera Lund (Demo)'
            ) sample WHERE o.slug IN ('demo-north','demo-south')
            ON DUPLICATE KEY UPDATE id = customers.id
            SQL);

        // Import a single, repeatable example history. Leave days with existing bookings intact.
        $today = new DateTimeImmutable('today', StockholmTime::local());
        $insert = $this->getAdapter()->getConnection()->prepare(<<<'SQL'
            INSERT INTO appointments (organization_id, customer_id, service_id, practitioner_id, van_id, driver_id,
                area_id, address, latitude, longitude, starts_at, ends_at, status, kind, service_name, addons,
                booked_ore, deposit_ore, before_minutes, after_minutes, travel_minutes, idempotency_key,
                request_fingerprint)
            SELECT o.id, c.id, s.id, p.id, v.id, d.id, a.id, 'Testhållplats 2', 59.34, 18.06, :start, :end,
                :status, 'treatment', s.name, JSON_ARRAY(), s.price_ore, LEAST(s.price_ore, 2500), 10, 5, 20,
                :reference, SHA2(:fingerprint, 256)
            FROM organizations o
            JOIN customers c ON c.organization_id = o.id AND c.reference = :customer
            JOIN services s ON s.organization_id = o.id AND s.slug = 'demo-treatment'
            JOIN staff p ON p.organization_id = o.id AND p.code = 'staff-01'
            JOIN staff d ON d.organization_id = o.id AND d.code = 'staff-02'
            JOIN vans v ON v.organization_id = o.id AND v.code = :van
            JOIN service_areas a ON a.organization_id = o.id AND a.name = 'Stockholm testområde'
            WHERE o.slug = :company AND NOT EXISTS (
                SELECT 1 FROM appointments b WHERE b.organization_id = o.id
                AND b.starts_at >= :first AND b.starts_at < :last AND b.idempotency_key NOT LIKE 'trend-%'
            )
            ON DUPLICATE KEY UPDATE id = appointments.id
            SQL);
        foreach (['demo-north', 'demo-south'] as $index => $company) {
            $pattern = [3, 2, 4, 3, 5, 4, 2, 3, 1, 3, 4, 2, 3, 2];
            foreach ([...range(1, 59), -2] as $offset) {
                $day = $today->modify(-$offset . ' days');
                $visits = $offset < 0 ? 3 : $pattern[($offset - 1 + $index * 4) % 14];
                for ($slot = 0; $slot < $visits; $slot++) {
                    $start = $day->setTime(9 + 2 * $slot, 0);
                    $reference = 'trend-' . $offset . '-' . $slot;
                    $status = match (true) {
                        $offset < 0 => 'scheduled',
                        ($offset + $index) % 3 === 0 && $slot === 1 => 'cancelled',
                        $offset % 5 === 0 && $slot === 0 => 'no_show',
                        default => 'completed',
                    };
                    $insert->execute([
                        'company' => $company, 'reference' => $reference, 'fingerprint' => $reference,
                        'customer' => 'trend-' . (1 + ($slot + abs($offset)) % 5),
                        'van' => $slot % 2 ? 'van-02' : 'van-01', 'status' => $status,
                        'start' => StockholmTime::sql($start),
                        'end' => StockholmTime::sql($start->modify('+45 minutes')),
                        'first' => StockholmTime::sql($day), 'last' => StockholmTime::sql($day->modify('+1 day')),
                    ]);
                }
            }
        }
    }
}
