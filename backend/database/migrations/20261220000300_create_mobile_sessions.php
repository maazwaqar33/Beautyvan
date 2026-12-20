<?php

declare(strict_types=1);

namespace BeautyVan\Database\Migrations;

use Phinx\Migration\AbstractMigration;

final class CreateMobileSessions extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
            CREATE TABLE mobile_sessions (
                token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
                organization_id BIGINT UNSIGNED NOT NULL,
                account_id BIGINT UNSIGNED NOT NULL,
                expires_at DATETIME(6) NOT NULL,
                KEY mobile_session_expiry (expires_at),
                KEY mobile_session_account (organization_id, account_id),
                FOREIGN KEY (organization_id, account_id) REFERENCES admin_accounts (organization_id, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE mobile_sessions');
    }
}
