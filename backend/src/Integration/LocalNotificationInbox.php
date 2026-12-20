<?php

declare(strict_types=1);

namespace BeautyVan\Integration;

use PDO;

final readonly class LocalNotificationInbox implements NotificationDelivery
{
    public function __construct(private PDO $db)
    {
    }

    public function deliver(
        int $organizationId,
        int $jobId,
        string $channel,
        string $template,
        ?string $protectedContent = null,
    ): void {
        $statement = $this->db->prepare(<<<'SQL'
            INSERT INTO mock_notification_inbox (organization_id, job_id, channel, template, protected_content)
            VALUES (:org, :job, :channel, :template, :content)
            ON DUPLICATE KEY UPDATE job_id = mock_notification_inbox.job_id
            SQL);
        $statement->execute([
            'org' => $organizationId,
            'job' => $jobId,
            'channel' => $channel,
            'template' => $template,
            'content' => $protectedContent,
        ]);
    }
}
