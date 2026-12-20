<?php

declare(strict_types=1);

namespace BeautyVan\Database\Fixtures;

use Phinx\Seed\AbstractSeed;

final class SyntheticOperations extends AbstractSeed
{
    public function run(): void
    {
        $this->execute(<<<'SQL'
            UPDATE staff s JOIN organizations o ON o.id = s.organization_id
            SET s.can_drive = TRUE, s.can_practice = FALSE
            WHERE o.slug IN ('demo-north','demo-south') AND s.code = 'staff-02' AND s.version = 1
            SQL);
        $this->execute(<<<'SQL'
            INSERT INTO service_categories (organization_id, name)
            SELECT id, 'Testtjänster' FROM organizations WHERE slug IN ('demo-north','demo-south')
            ON DUPLICATE KEY UPDATE id = service_categories.id
            SQL);
        $this->execute(<<<'SQL'
            UPDATE services s JOIN service_categories c ON c.organization_id = s.organization_id
            SET s.category_id = c.id
            WHERE s.slug IN ('demo-treatment','demo-consultation') AND c.name = 'Testtjänster'
                AND s.category_id IS NULL AND s.version = 1
            SQL);
        $this->execute(<<<'SQL'
            INSERT INTO service_addons (organization_id, service_id, name, duration_minutes, price_ore)
            SELECT s.organization_id, s.id, 'Extra tid (test)', 15, 1500 FROM services s
            JOIN organizations o ON o.id = s.organization_id
            WHERE s.slug = 'demo-treatment' AND o.slug IN ('demo-north','demo-south')
            ON DUPLICATE KEY UPDATE id = service_addons.id
            SQL);
        $this->execute(<<<'SQL'
            INSERT INTO service_areas (organization_id, name, south, north, west, east)
            SELECT id, 'Stockholm testområde', 59.20, 59.44, 17.78, 18.26
            FROM organizations WHERE slug IN ('demo-north','demo-south')
            ON DUPLICATE KEY UPDATE id = service_areas.id
            SQL);
        $this->execute(<<<'SQL'
            INSERT INTO operation_policies (organization_id, settings)
            SELECT id, JSON_OBJECT('deposit_ore', 2500) FROM organizations WHERE slug IN ('demo-north','demo-south')
            ON DUPLICATE KEY UPDATE organization_id = operation_policies.organization_id
            SQL);
        $this->execute(<<<'SQL'
            INSERT INTO appointments (organization_id, customer_id, service_id, practitioner_id, van_id, driver_id,
                area_id, address, latitude, longitude, starts_at, ends_at, status, kind, service_name, addons,
                booked_ore, deposit_ore, before_minutes, after_minutes, travel_minutes, idempotency_key,
                request_fingerprint)
            SELECT o.id, c.id, s.id, p.id, v.id, d.id, a.id, 'Testhållplats 1', 59.34, 18.06,
                TIMESTAMP(DATE_ADD(UTC_DATE(), INTERVAL 1 DAY), '10:00:00'),
                TIMESTAMP(DATE_ADD(UTC_DATE(), INTERVAL 1 DAY), '10:45:00'), 'scheduled', 'treatment',
                s.name, JSON_ARRAY(), s.price_ore, LEAST(s.price_ore, 2500), 10, 5, 20,
                '10000000-0000-4000-8000-000000000001', SHA2('synthetic-treatment', 256)
            FROM organizations o
            JOIN customers c ON c.organization_id = o.id AND c.reference = 'example-01'
            JOIN services s ON s.organization_id = o.id AND s.slug = 'demo-treatment'
            JOIN staff p ON p.organization_id = o.id AND p.code = 'staff-01'
            JOIN staff d ON d.organization_id = o.id AND d.code = 'staff-02'
            JOIN vans v ON v.organization_id = o.id AND v.code = 'van-01'
            JOIN service_areas a ON a.organization_id = o.id AND a.name = 'Stockholm testområde'
            WHERE o.slug IN ('demo-north','demo-south')
            ON DUPLICATE KEY UPDATE id = appointments.id
            SQL);
    }
}
