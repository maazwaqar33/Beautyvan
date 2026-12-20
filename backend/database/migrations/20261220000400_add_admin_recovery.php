<?php

declare(strict_types=1);

namespace BeautyVan\Database\Migrations;

use Phinx\Migration\AbstractMigration;

final class AddAdminRecovery extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
            CREATE TABLE admin_recovery (
                token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
                organization_id BIGINT UNSIGNED NOT NULL,
                account_id BIGINT UNSIGNED NOT NULL,
                attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
                expires_at DATETIME(6) NOT NULL,
                UNIQUE KEY admin_recovery_account (organization_id, account_id),
                KEY admin_recovery_expiry (expires_at),
                FOREIGN KEY (organization_id, account_id) REFERENCES admin_accounts (organization_id, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL);
        $this->execute('ALTER TABLE mock_notification_inbox ADD protected_content VARBINARY(512) NULL');
    }

    public function down(): void
    {
        $this->execute('ALTER TABLE mock_notification_inbox DROP COLUMN protected_content');
        $this->execute('DROP TABLE admin_recovery');
    }
}
