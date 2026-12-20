<?php

declare(strict_types=1);

namespace BeautyVan\Database\Fixtures;

use Phinx\Seed\AbstractSeed;

final class SyntheticFoundation extends AbstractSeed
{
    public function run(): void
    {
        $this->execute(<<<'SQL'
            INSERT INTO organizations (slug, name)
            VALUES ('demo-north', 'North Demo Company'), ('demo-south', 'South Demo Company')
            ON DUPLICATE KEY UPDATE slug = organizations.slug
            SQL);
        $this->execute(<<<'SQL'
            INSERT INTO vans (organization_id, code, name)
            SELECT id, demo.code, demo.name FROM organizations
            CROSS JOIN (
                SELECT 'van-01' AS code, 'Demo Van 01' AS name
                UNION ALL SELECT 'van-02', 'Demo Van 02'
            ) AS demo
            WHERE slug IN ('demo-north', 'demo-south')
            ON DUPLICATE KEY UPDATE code = vans.code
            SQL);
        $this->execute(<<<'SQL'
            INSERT INTO staff (organization_id, code, display_name)
            SELECT id, demo.code, demo.name FROM organizations
            CROSS JOIN (
                SELECT 'staff-01' AS code, 'Demo Practitioner' AS name
                UNION ALL SELECT 'staff-02', 'Demo Driver'
            ) AS demo
            WHERE slug IN ('demo-north', 'demo-south')
            ON DUPLICATE KEY UPDATE code = staff.code
            SQL);
        $this->execute(<<<'SQL'
            INSERT INTO customers (organization_id, reference, display_name)
            SELECT id, 'example-01', 'Fixture Customer 01' FROM organizations
            WHERE slug IN ('demo-north', 'demo-south')
            ON DUPLICATE KEY UPDATE reference = customers.reference
            SQL);
        $this->execute(<<<'SQL'
            INSERT INTO services (organization_id, slug, name, kind, duration_minutes, price_ore)
            SELECT id, 'demo-consultation', 'Demo Consultation', 'consultation', 15, 0 FROM organizations
            WHERE slug IN ('demo-north', 'demo-south')
            ON DUPLICATE KEY UPDATE slug = services.slug
            SQL);
        $this->execute(<<<'SQL'
            INSERT INTO services (organization_id, slug, name, kind, duration_minutes, price_ore)
            SELECT id, 'demo-treatment', 'Demo Treatment', 'treatment', 45, 10000 FROM organizations
            WHERE slug IN ('demo-north', 'demo-south')
            ON DUPLICATE KEY UPDATE slug = services.slug
            SQL);
        $this->execute(<<<'SQL'
            INSERT INTO outbox_jobs (organization_id, idempotency_key, kind, payload)
            SELECT id, 'foundation-check', 'notify', JSON_OBJECT('channel', 'email', 'template', 'foundation_check')
            FROM organizations WHERE organizations.slug IN ('demo-north', 'demo-south')
            ON DUPLICATE KEY UPDATE idempotency_key = outbox_jobs.idempotency_key
            SQL);
    }
}
