<?php

declare(strict_types=1);

namespace BeautyVan\Database\Migrations;

use Phinx\Migration\AbstractMigration;

final class CreateBranchReporting extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
            CREATE TABLE branch_report_grants (
                organization_id BIGINT UNSIGNED NOT NULL,
                account_id BIGINT UNSIGNED NOT NULL,
                branch_id BIGINT UNSIGNED NOT NULL,
                PRIMARY KEY (organization_id, account_id, branch_id),
                FOREIGN KEY (organization_id, account_id) REFERENCES admin_accounts (organization_id, id)
                    ON DELETE CASCADE,
                FOREIGN KEY (branch_id) REFERENCES organizations (id) ON DELETE CASCADE,
                CHECK (organization_id <> branch_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE branch_report_grants');
    }
}
