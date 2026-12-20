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
            INSERT INTO service_areas (organization_id, name, south, north, west, east, fixture_key)
            SELECT id, 'Stockholm testområde', 59.20, 59.44, 17.78, 18.26, 'centre'
            FROM organizations WHERE slug IN ('demo-north','demo-south')
            ON DUPLICATE KEY UPDATE id = service_areas.id
            SQL);
        $this->execute(<<<'SQL'
            UPDATE service_areas a JOIN organizations o ON o.id = a.organization_id
            SET a.south = 59.324, a.north = 59.355, a.west = 18.025, a.east = 18.113,
                a.boundary = '{"type":"Polygon","coordinates":[[[18.025,59.337],[18.04,59.355],
                    [18.084,59.354],[18.113,59.338],[18.075,59.324],[18.036,59.329],[18.025,59.337]]]}'
            WHERE o.slug IN ('demo-north','demo-south') AND a.fixture_key = 'centre'
                AND a.version = 1 AND a.boundary IS NULL
            SQL);
        $this->execute(<<<'SQL'
            INSERT INTO services (organization_id, slug, name, kind, duration_minutes, price_ore, category_id)
            SELECT o.id, 'demo-facial', 'Glow facial (Demo)', 'treatment', 60, 85000, c.id
            FROM organizations o JOIN service_categories c ON c.organization_id = o.id
            WHERE o.slug IN ('demo-north','demo-south') AND c.name = 'Testtjänster'
            ON DUPLICATE KEY UPDATE category_id = IF(services.version = 1, c.id, services.category_id)
            SQL);
        $this->execute(<<<'SQL'
            INSERT INTO service_areas (organization_id, name, south, north, west, east,
                fixture_key, boundary, service_ids)
            SELECT o.id, 'Södermalm', 59.296, 59.322, 18.028, 18.109, 'south',
                '{"type":"Polygon","coordinates":[[[18.028,59.316],[18.067,59.322],[18.109,59.314],
                    [18.088,59.296],[18.048,59.302],[18.028,59.316]]]}', JSON_ARRAY(s.id)
            FROM organizations o JOIN services s ON s.organization_id = o.id AND s.slug = 'demo-facial'
            WHERE o.slug IN ('demo-north','demo-south')
            ON DUPLICATE KEY UPDATE id = service_areas.id
            SQL);
        $this->execute(<<<'SQL'
            INSERT INTO service_areas (organization_id, name, south, north, west, east, fixture_key, boundary)
            SELECT id, 'Solna', 59.351, 59.387, 17.956, 18.034, 'north',
                '{"type":"Polygon","coordinates":[[[17.956,59.368],[17.978,59.387],[18.025,59.378],
                    [18.034,59.359],[18.002,59.351],[17.965,59.355],[17.956,59.368]]]}'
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
            JOIN service_areas a ON a.organization_id = o.id AND a.fixture_key = 'centre'
            WHERE o.slug IN ('demo-north','demo-south')
            ON DUPLICATE KEY UPDATE id = appointments.id
            SQL);
    }
}
