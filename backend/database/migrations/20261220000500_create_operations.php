<?php

declare(strict_types=1);

namespace BeautyVan\Database\Migrations;

use Phinx\Migration\AbstractMigration;

final class CreateOperations extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
            CREATE TABLE service_categories (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                organization_id BIGINT UNSIGNED NOT NULL,
                name VARCHAR(160) NOT NULL,
                active BOOLEAN NOT NULL DEFAULT TRUE,
                version INT UNSIGNED NOT NULL DEFAULT 1,
                UNIQUE KEY category_org_id (organization_id, id),
                UNIQUE KEY category_org_name (organization_id, name),
                FOREIGN KEY (organization_id) REFERENCES organizations (id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL);
        $this->execute(<<<'SQL'
            ALTER TABLE services ADD category_id BIGINT UNSIGNED NULL,
                ADD active BOOLEAN NOT NULL DEFAULT TRUE,
                ADD vat_basis_points SMALLINT UNSIGNED NULL,
                ADD eligible_staff JSON NULL,
                ADD version INT UNSIGNED NOT NULL DEFAULT 1,
                ADD CONSTRAINT service_category_ref
                    FOREIGN KEY (organization_id, category_id) REFERENCES service_categories (organization_id, id)
            SQL);
        $this->execute(<<<'SQL'
            CREATE TABLE service_addons (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                organization_id BIGINT UNSIGNED NOT NULL,
                service_id BIGINT UNSIGNED NOT NULL,
                name VARCHAR(160) NOT NULL,
                duration_minutes SMALLINT UNSIGNED NOT NULL,
                price_ore INT UNSIGNED NOT NULL,
                active BOOLEAN NOT NULL DEFAULT TRUE,
                version INT UNSIGNED NOT NULL DEFAULT 1,
                UNIQUE KEY addon_org_service_name (organization_id, service_id, name),
                FOREIGN KEY (organization_id, service_id) REFERENCES services (organization_id, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL);
        $this->execute(<<<'SQL'
            ALTER TABLE staff ADD active BOOLEAN NOT NULL DEFAULT TRUE,
                ADD can_practice BOOLEAN NOT NULL DEFAULT TRUE,
                ADD can_drive BOOLEAN NOT NULL DEFAULT FALSE,
                ADD schedule JSON NULL,
                ADD version INT UNSIGNED NOT NULL DEFAULT 1
            SQL);
        $this->execute("UPDATE staff SET can_practice = FALSE, can_drive = TRUE WHERE code = 'staff-02'");
        $this->execute(<<<'SQL'
            ALTER TABLE vans ADD active BOOLEAN NOT NULL DEFAULT TRUE, ADD schedule JSON NULL,
                ADD version INT UNSIGNED NOT NULL DEFAULT 1
            SQL);
        $this->execute(<<<'SQL'
            ALTER TABLE customers ADD email VARCHAR(254) NULL, ADD phone VARCHAR(40) NULL,
                ADD marketing BOOLEAN NOT NULL DEFAULT FALSE, ADD consent_at DATETIME(6) NULL,
                ADD active BOOLEAN NOT NULL DEFAULT TRUE, ADD version INT UNSIGNED NOT NULL DEFAULT 1,
                ADD UNIQUE KEY customer_org_email (organization_id, email)
            SQL);
        $this->execute(<<<'SQL'
            CREATE TABLE customer_consent (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                organization_id BIGINT UNSIGNED NOT NULL,
                customer_id BIGINT UNSIGNED NOT NULL,
                granted BOOLEAN NOT NULL,
                recorded_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                FOREIGN KEY (organization_id, customer_id) REFERENCES customers (organization_id, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL);
        $this->execute(<<<'SQL'
            CREATE TABLE service_areas (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                organization_id BIGINT UNSIGNED NOT NULL,
                name VARCHAR(160) NOT NULL,
                south DECIMAL(9,6) NOT NULL,
                north DECIMAL(9,6) NOT NULL,
                west DECIMAL(9,6) NOT NULL,
                east DECIMAL(9,6) NOT NULL,
                active BOOLEAN NOT NULL DEFAULT TRUE,
                version INT UNSIGNED NOT NULL DEFAULT 1,
                UNIQUE KEY area_org_id (organization_id, id),
                UNIQUE KEY area_org_name (organization_id, name),
                CHECK (south < north AND west < east),
                FOREIGN KEY (organization_id) REFERENCES organizations (id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL);
        $this->execute(<<<'SQL'
            CREATE TABLE operation_policies (
                organization_id BIGINT UNSIGNED PRIMARY KEY,
                settings JSON NOT NULL,
                version INT UNSIGNED NOT NULL DEFAULT 1,
                FOREIGN KEY (organization_id) REFERENCES organizations (id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL);
        $this->execute(<<<'SQL'
            CREATE TABLE appointments (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                organization_id BIGINT UNSIGNED NOT NULL,
                customer_id BIGINT UNSIGNED NOT NULL,
                service_id BIGINT UNSIGNED NOT NULL,
                practitioner_id BIGINT UNSIGNED NOT NULL,
                van_id BIGINT UNSIGNED NULL,
                driver_id BIGINT UNSIGNED NULL,
                area_id BIGINT UNSIGNED NULL,
                address VARCHAR(200) NULL,
                latitude DECIMAL(9,6) NULL,
                longitude DECIMAL(9,6) NULL,
                starts_at DATETIME NOT NULL,
                ends_at DATETIME NOT NULL,
                status ENUM('scheduled','on_the_way','arrived','completed','cancelled','no_show') NOT NULL,
                kind ENUM('treatment','consultation') NOT NULL,
                service_name VARCHAR(160) NOT NULL,
                addons JSON NOT NULL,
                booked_ore INT UNSIGNED NOT NULL,
                deposit_ore INT UNSIGNED NOT NULL,
                before_minutes SMALLINT UNSIGNED NOT NULL,
                after_minutes SMALLINT UNSIGNED NOT NULL,
                travel_minutes SMALLINT UNSIGNED NOT NULL,
                idempotency_key CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                request_fingerprint CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                version INT UNSIGNED NOT NULL DEFAULT 1,
                UNIQUE KEY appointment_org_id (organization_id, id),
                UNIQUE KEY appointment_request (organization_id, idempotency_key),
                KEY appointment_calendar (organization_id, starts_at, id),
                KEY appointment_practitioner (organization_id, practitioner_id, starts_at),
                KEY appointment_van (organization_id, van_id, starts_at),
                KEY appointment_driver (organization_id, driver_id, starts_at),
                FOREIGN KEY (organization_id, customer_id) REFERENCES customers (organization_id, id),
                FOREIGN KEY (organization_id, service_id) REFERENCES services (organization_id, id),
                FOREIGN KEY (organization_id, practitioner_id) REFERENCES staff (organization_id, id),
                FOREIGN KEY (organization_id, driver_id) REFERENCES staff (organization_id, id),
                FOREIGN KEY (organization_id, van_id) REFERENCES vans (organization_id, id),
                FOREIGN KEY (organization_id, area_id) REFERENCES service_areas (organization_id, id),
                CHECK (starts_at < ends_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL);
        $this->execute(<<<'SQL'
            CREATE TABLE appointment_events (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                organization_id BIGINT UNSIGNED NOT NULL,
                appointment_id BIGINT UNSIGNED NOT NULL,
                account_id BIGINT UNSIGNED NOT NULL,
                action VARCHAR(32) NOT NULL,
                occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                FOREIGN KEY (organization_id, appointment_id) REFERENCES appointments (organization_id, id),
                FOREIGN KEY (organization_id, account_id) REFERENCES admin_accounts (organization_id, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL);
        $this->execute(<<<'SQL'
            CREATE TABLE mock_journeys (
                organization_id BIGINT UNSIGNED NOT NULL,
                appointment_id BIGINT UNSIGNED PRIMARY KEY,
                state ENUM('active','ended') NOT NULL,
                progress SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                valid_until DATETIME NOT NULL,
                updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                CHECK (progress <= 100),
                FOREIGN KEY (organization_id, appointment_id) REFERENCES appointments (organization_id, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL);
        $this->execute(<<<'SQL'
            CREATE TABLE mock_payments (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                organization_id BIGINT UNSIGNED NOT NULL,
                appointment_id BIGINT UNSIGNED NOT NULL,
                operation ENUM('paid','declined','refunded') NOT NULL,
                channel ENUM('card','swish') NOT NULL,
                amount_ore INT UNSIGNED NOT NULL,
                occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                UNIQUE KEY mock_payment_operation (appointment_id, operation),
                FOREIGN KEY (organization_id, appointment_id) REFERENCES appointments (organization_id, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL);
        $this->execute(<<<'SQL'
            ALTER TABLE outbox_jobs ADD appointment_id BIGINT UNSIGNED NULL,
                MODIFY state ENUM('pending','running','completed','dead','cancelled') NOT NULL DEFAULT 'pending',
                ADD CONSTRAINT outbox_appointment_ref
                    FOREIGN KEY (organization_id, appointment_id) REFERENCES appointments (organization_id, id)
            SQL);
    }

    public function down(): void
    {
        $this->execute('ALTER TABLE outbox_jobs DROP FOREIGN KEY outbox_appointment_ref, DROP COLUMN appointment_id');
        $this->execute("UPDATE outbox_jobs SET state = 'dead' WHERE state = 'cancelled'");
        $this->execute(<<<'SQL'
            ALTER TABLE outbox_jobs MODIFY state ENUM('pending','running','completed','dead') NOT NULL DEFAULT 'pending'
            SQL);
        $this->execute('DROP TABLE mock_payments, mock_journeys, appointment_events, appointments');
        $this->execute('DROP TABLE operation_policies, service_areas, customer_consent, service_addons');
        $this->execute(<<<'SQL'
            ALTER TABLE services DROP FOREIGN KEY service_category_ref, DROP COLUMN category_id, DROP COLUMN active,
                DROP COLUMN vat_basis_points, DROP COLUMN eligible_staff, DROP COLUMN version
            SQL);
        $this->execute('DROP TABLE service_categories');
        $this->execute('ALTER TABLE vans DROP COLUMN active, DROP COLUMN schedule, DROP COLUMN version');
        $this->execute(<<<'SQL'
            ALTER TABLE staff DROP COLUMN active, DROP COLUMN can_practice, DROP COLUMN can_drive,
                DROP COLUMN schedule, DROP COLUMN version
            SQL);
        $this->execute(<<<'SQL'
            ALTER TABLE customers DROP INDEX customer_org_email, DROP COLUMN email, DROP COLUMN phone,
                DROP COLUMN marketing, DROP COLUMN consent_at, DROP COLUMN active, DROP COLUMN version
            SQL);
    }
}
