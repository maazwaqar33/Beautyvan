<?php

declare(strict_types=1);

namespace BeautyVan\Database\Migrations;

use Phinx\Migration\AbstractMigration;

final class CreateLocalFoundation extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
            CREATE TABLE organizations (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                slug VARCHAR(80) NOT NULL UNIQUE,
                name VARCHAR(160) NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL);

        $this->execute(<<<'SQL'
            CREATE TABLE vans (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                organization_id BIGINT UNSIGNED NOT NULL,
                code VARCHAR(80) NOT NULL,
                name VARCHAR(160) NOT NULL,
                UNIQUE KEY vans_org_code (organization_id, code),
                UNIQUE KEY vans_org_id (organization_id, id),
                FOREIGN KEY (organization_id) REFERENCES organizations (id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL);
        $this->execute(<<<'SQL'
            CREATE TABLE staff (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                organization_id BIGINT UNSIGNED NOT NULL,
                code VARCHAR(80) NOT NULL,
                display_name VARCHAR(160) NOT NULL,
                UNIQUE KEY staff_org_code (organization_id, code),
                UNIQUE KEY staff_org_id (organization_id, id),
                FOREIGN KEY (organization_id) REFERENCES organizations (id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL);
        $this->execute(<<<'SQL'
            CREATE TABLE services (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                organization_id BIGINT UNSIGNED NOT NULL,
                slug VARCHAR(80) NOT NULL,
                name VARCHAR(160) NOT NULL,
                kind ENUM('treatment', 'consultation') NOT NULL,
                duration_minutes SMALLINT UNSIGNED NOT NULL,
                price_ore INT UNSIGNED NOT NULL,
                UNIQUE KEY services_org_slug (organization_id, slug),
                UNIQUE KEY services_org_id (organization_id, id),
                CHECK (duration_minutes > 0),
                FOREIGN KEY (organization_id) REFERENCES organizations (id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL);
        $this->execute(<<<'SQL'
            CREATE TABLE customers (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                organization_id BIGINT UNSIGNED NOT NULL,
                reference VARCHAR(80) NOT NULL,
                display_name VARCHAR(160) NOT NULL,
                UNIQUE KEY customers_org_reference (organization_id, reference),
                UNIQUE KEY customers_org_id (organization_id, id),
                FOREIGN KEY (organization_id) REFERENCES organizations (id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL);
        $this->execute(<<<'SQL'
            CREATE TABLE outbox_jobs (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                organization_id BIGINT UNSIGNED NOT NULL,
                idempotency_key VARCHAR(100) NOT NULL,
                kind VARCHAR(80) NOT NULL,
                payload JSON NOT NULL,
                state ENUM('pending', 'running', 'completed', 'dead') NOT NULL DEFAULT 'pending',
                attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
                available_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                lease_token CHAR(32) DEFAULT NULL,
                lease_expires_at DATETIME(6) DEFAULT NULL,
                UNIQUE KEY outbox_org_key (organization_id, idempotency_key),
                UNIQUE KEY outbox_org_id (organization_id, id),
                KEY outbox_pending (state, available_at, id),
                KEY outbox_lease (state, lease_expires_at, id),
                FOREIGN KEY (organization_id) REFERENCES organizations (id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL);
        $this->execute(<<<'SQL'
            CREATE TABLE mock_notification_inbox (
                job_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
                organization_id BIGINT UNSIGNED NOT NULL,
                channel ENUM('sms', 'email') NOT NULL,
                template VARCHAR(80) NOT NULL,
                recorded_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                FOREIGN KEY (organization_id, job_id) REFERENCES outbox_jobs (organization_id, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL);
    }

    public function down(): void
    {
        $this->execute(
            'DROP TABLE mock_notification_inbox, outbox_jobs, customers, services, staff, vans, organizations',
        );
    }
}
