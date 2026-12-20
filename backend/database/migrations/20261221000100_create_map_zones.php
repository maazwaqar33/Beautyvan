<?php

declare(strict_types=1);

namespace BeautyVan\Database\Migrations;

use Phinx\Migration\AbstractMigration;

final class CreateMapZones extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
            ALTER TABLE service_areas ADD boundary JSON NULL, ADD service_ids JSON NULL,
                ADD fixture_key VARCHAR(40) NULL, ADD UNIQUE KEY area_fixture (organization_id, fixture_key)
            SQL);
        $this->execute(<<<'SQL'
            UPDATE service_areas a JOIN organizations o ON o.id = a.organization_id
            SET a.fixture_key = 'centre'
            WHERE o.slug IN ('demo-north','demo-south') AND a.name = 'Stockholm testområde'
            SQL);
    }

    public function down(): void
    {
        $this->execute(<<<'SQL'
            ALTER TABLE service_areas DROP INDEX area_fixture, DROP COLUMN fixture_key,
                DROP COLUMN boundary, DROP COLUMN service_ids
            SQL);
    }
}
