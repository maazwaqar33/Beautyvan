<?php

declare(strict_types=1);

namespace BeautyVan\Tests;

use BeautyVan\Infrastructure\Database;
use BeautyVan\Infrastructure\OutboxWorker;
use BeautyVan\Integration\LocalNotificationInbox;
use PDO;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('mysql')]
final class DatabaseTest extends TestCase
{
    public function testDemoCompaniesHaveTheirOwnFixtureSets(): void
    {
        $db = Database::connect();
        $counts = $db->query(<<<'SQL'
            SELECT o.slug,
                (SELECT COUNT(*) FROM vans WHERE organization_id = o.id) AS vans,
                (SELECT COUNT(*) FROM staff WHERE organization_id = o.id) AS staff,
                (SELECT COUNT(*) FROM customers WHERE organization_id = o.id) AS customers,
                (SELECT COUNT(*) FROM services WHERE organization_id = o.id) AS services
            FROM organizations o WHERE o.slug IN ('demo-north', 'demo-south') ORDER BY o.slug
            SQL)->fetchAll(PDO::FETCH_NUM);

        self::assertSame(
            [['demo-north', 2, 2, 6, 3], ['demo-south', 2, 2, 6, 3]],
            $counts,
        );
    }

    public function testWorkerRecordsEachSyntheticNotificationExactlyOnce(): void
    {
        $db = Database::connect();
        $key = 'test-' . bin2hex(random_bytes(16));
        $insert = $db->prepare(<<<'SQL'
            INSERT INTO outbox_jobs (organization_id, idempotency_key, kind, payload)
            SELECT id, :key, 'notify', JSON_OBJECT('channel', 'sms', 'template', 'test_delivery')
            FROM organizations WHERE slug = 'demo-north'
            SQL);
        $insert->execute(['key' => $key]);
        $id = (int) $db->lastInsertId();

        try {
            $worker = new OutboxWorker($db, new LocalNotificationInbox($db));
            while ($worker->processNext()) {
                // Drain the fresh test job as well as any queued fixtures.
            }

            $query = $db->prepare(<<<'SQL'
                SELECT j.state, j.attempts, i.channel, i.template
                FROM outbox_jobs j JOIN mock_notification_inbox i
                    ON i.job_id = j.id AND i.organization_id = j.organization_id
                WHERE j.id = :id
                SQL);
            $query->execute(['id' => $id]);
            self::assertSame([['completed', 1, 'sms', 'test_delivery']], $query->fetchAll(PDO::FETCH_NUM));
            self::assertFalse($worker->processNext());
        } finally {
            $db->prepare('DELETE FROM mock_notification_inbox WHERE job_id = :id')->execute(['id' => $id]);
            $db->prepare('DELETE FROM outbox_jobs WHERE id = :id')->execute(['id' => $id]);
        }
    }
}
