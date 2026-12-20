<?php

declare(strict_types=1);

namespace BeautyVan\Database\Migrations;

use Phinx\Migration\AbstractMigration;

final class CreateAdminIdentity extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
            CREATE TABLE admin_accounts (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                organization_id BIGINT UNSIGNED NOT NULL,
                staff_id BIGINT UNSIGNED NOT NULL,
                email VARCHAR(254) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
                role ENUM('owner', 'operations', 'reception', 'accountant', 'practitioner', 'driver') NOT NULL,
                password_hash VARCHAR(255) NOT NULL,
                mfa_secret VARBINARY(256) NOT NULL,
                last_totp_step BIGINT UNSIGNED NOT NULL DEFAULT 0,
                enabled BOOLEAN NOT NULL DEFAULT TRUE,
                UNIQUE KEY admin_org_email (organization_id, email),
                UNIQUE KEY admin_org_staff (organization_id, staff_id),
                UNIQUE KEY admin_org_id (organization_id, id),
                FOREIGN KEY (organization_id, staff_id) REFERENCES staff (organization_id, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL);
        $this->execute(<<<'SQL'
            CREATE TABLE admin_sessions (
                token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
                organization_id BIGINT UNSIGNED NOT NULL,
                account_id BIGINT UNSIGNED NOT NULL,
                csrf_token CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                expires_at DATETIME(6) NOT NULL,
                last_used_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                KEY admin_session_expiry (expires_at),
                KEY admin_session_account (organization_id, account_id),
                FOREIGN KEY (organization_id, account_id) REFERENCES admin_accounts (organization_id, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL);
        $this->execute(<<<'SQL'
            CREATE TABLE admin_login_limits (
                bucket CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
                attempts TINYINT UNSIGNED NOT NULL,
                window_started DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                KEY admin_login_window (window_started)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL);
        $this->execute(<<<'SQL'
            CREATE TABLE admin_audit (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                organization_id BIGINT UNSIGNED NOT NULL,
                account_id BIGINT UNSIGNED NOT NULL,
                action VARCHAR(48) NOT NULL,
                occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                KEY admin_audit_org_account (organization_id, account_id, occurred_at),
                FOREIGN KEY (organization_id, account_id) REFERENCES admin_accounts (organization_id, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL);
        $this->execute(<<<'SQL'
            CREATE TABLE organization_appearance (
                organization_id BIGINT UNSIGNED PRIMARY KEY,
                palette ENUM('sage', 'champagne', 'slate') NOT NULL DEFAULT 'sage',
                version INT UNSIGNED NOT NULL DEFAULT 0,
                FOREIGN KEY (organization_id) REFERENCES organizations (id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL);
    }

    public function down(): void
    {
        $this->execute(
            'DROP TABLE organization_appearance, admin_audit, admin_login_limits, admin_sessions, admin_accounts',
        );
    }
}
