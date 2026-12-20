<?php

declare(strict_types=1);

use BeautyVan\Identity\AdminSecrets;
use BeautyVan\Infrastructure\Database;
use BeautyVan\Infrastructure\Environment;

require dirname(__DIR__) . '/vendor/autoload.php';

Environment::assertMockEnvironment();
$organization = $argv[1] ?? '';
$email = strtolower($argv[2] ?? '');
if (!str_starts_with($organization, 'demo-') || !str_ends_with($email, '.test')) {
    fwrite(STDERR, "Usage: php bin/recovery-inbox.php <demo-company> <email-address.test>\n");
    exit(2);
}

$query = Database::connect()->prepare(<<<'SQL'
    SELECT i.protected_content FROM admin_recovery r
    JOIN admin_accounts a ON a.id = r.account_id AND a.organization_id = r.organization_id
    JOIN organizations o ON o.id = a.organization_id
    JOIN outbox_jobs j ON j.organization_id = r.organization_id
        AND j.idempotency_key = CONCAT('admin-recovery-', r.token_hash)
    JOIN mock_notification_inbox i ON i.job_id = j.id AND i.organization_id = j.organization_id
    WHERE o.slug = :organization AND a.email = :email AND r.expires_at > UTC_TIMESTAMP(6)
        AND r.attempts < 5
    SQL);
$query->execute(['organization' => $organization, 'email' => $email]);
$protected = $query->fetchColumn();
$encrypted = is_string($protected) ? base64_decode($protected, true) : false;
if ($encrypted === false) {
    fwrite(STDERR, "No active recovery message in the local inbox. Check the worker.\n");
    exit(1);
}

echo AdminSecrets::fromEnvironment()->decrypt($encrypted), PHP_EOL;
