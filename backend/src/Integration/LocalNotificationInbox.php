<?php

declare(strict_types=1);

namespace BeautyVan\Integration;

use PDO;

final readonly class LocalNotificationInbox implements NotificationDelivery
{
    public function __construct(private PDO $db)
    {
    }

    public function deliver(int $organizationId, int $jobId, string $channel, string $template): void
    {
        $statement = $this->db->prepare(<<<'SQL'
            INSERT INTO mock_notification_inbox (organization_id, job_id, channel, template)
            VALUES (:org, :job, :channel, :template)
            ON DUPLICATE KEY UPDATE job_id = mock_notification_inbox.job_id
            SQL);
        $statement->execute([
            'org' => $organizationId,
            'job' => $jobId,
            'channel' => $channel,
            'template' => $template,
        ]);
    }
}
