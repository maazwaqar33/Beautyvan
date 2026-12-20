<?php

declare(strict_types=1);

namespace BeautyVan\Infrastructure;

use BeautyVan\Integration\NotificationDelivery;
use PDO;
use Throwable;
use UnexpectedValueException;

final readonly class OutboxWorker
{
    private const MAX_ATTEMPTS = 4;

    public function __construct(private PDO $db, private NotificationDelivery $notifications)
    {
    }

    public function processNext(): bool
    {
        $token = bin2hex(random_bytes(16));
        $this->db->beginTransaction();
        try {
            $next = $this->db->prepare(<<<'SQL'
                SELECT id, organization_id, kind, payload, attempts
                FROM outbox_jobs WHERE state = 'pending' AND available_at <= UTC_TIMESTAMP(6)
                ORDER BY available_at, id LIMIT 1 FOR UPDATE SKIP LOCKED
                SQL);
            $next->execute();
            $job = $next->fetch();
            if (!is_array($job)) {
                $this->db->commit();
                return false;
            }

            $id = (int) $job['id'];
            $organizationId = (int) $job['organization_id'];
            $claim = $this->db->prepare(<<<'SQL'
                UPDATE outbox_jobs SET state = 'running', attempts = attempts + 1,
                    lease_token = :lease, lease_expires_at = UTC_TIMESTAMP(6) + INTERVAL 60 SECOND
                WHERE id = :id AND organization_id = :org
                SQL);
            $claim->execute(['id' => $id, 'org' => $organizationId, 'lease' => $token]);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }

        $scope = ['id' => $id, 'org' => $organizationId, 'lease' => $token];
        $this->db->beginTransaction();
        try {
            $locked = $this->db->prepare(<<<'SQL'
                SELECT id FROM outbox_jobs
                WHERE id = :id AND organization_id = :org AND state = 'running'
                    AND lease_token = :lease AND lease_expires_at > UTC_TIMESTAMP(6) FOR UPDATE
                SQL);
            $locked->execute($scope);
            if ($locked->fetchColumn() !== false) {
                $payload = json_decode((string) $job['payload'], true, flags: JSON_THROW_ON_ERROR);
                if (
                    $job['kind'] !== 'notify' || !is_array($payload)
                    || !in_array($payload['channel'] ?? null, ['email', 'sms'], true)
                    || !is_string($payload['template'] ?? null)
                    || preg_match('/^[a-z_]{1,80}$/D', $payload['template']) !== 1
                ) {
                    throw new UnexpectedValueException('Unsupported mock outbox event.');
                }

                $protected = $payload['protectedContent'] ?? null;
                if ($protected !== null && (!is_string($protected) || strlen($protected) > 512)) {
                    throw new UnexpectedValueException('Invalid protected mock delivery content.');
                }

                $this->notifications->deliver(
                    $organizationId,
                    $id,
                    $payload['channel'],
                    $payload['template'],
                    $protected,
                );
                $finish = $this->db->prepare(<<<'SQL'
                    UPDATE outbox_jobs SET state = 'completed', lease_token = NULL, lease_expires_at = NULL
                    WHERE id = :id AND organization_id = :org AND lease_token = :lease
                    SQL);
                $finish->execute($scope);
            }
            $this->db->commit();
        } catch (Throwable) {
            $this->db->rollBack();
            $attempt = (int) $job['attempts'] + 1;
            $retry = $this->db->prepare(<<<'SQL'
                UPDATE outbox_jobs SET state = :state, lease_token = NULL, lease_expires_at = NULL,
                    available_at = TIMESTAMPADD(SECOND, :delay, UTC_TIMESTAMP(6))
                WHERE id = :id AND organization_id = :org AND lease_token = :lease
                SQL);
            $retry->execute($scope + [
                'state' => $attempt >= self::MAX_ATTEMPTS ? 'dead' : 'pending',
                'delay' => 2 ** $attempt,
            ]);
            error_log('Beauty Van outbox delivery failed for job ' . $id);
        }

        return true;
    }

    public function releaseExpiredLeases(): void
    {
        $statement = $this->db->prepare(<<<'SQL'
            UPDATE outbox_jobs SET state = CASE WHEN attempts >= :maximum THEN 'dead' ELSE 'pending' END,
                lease_token = NULL, lease_expires_at = NULL
            WHERE state = 'running' AND lease_expires_at <= UTC_TIMESTAMP(6)
            SQL);
        $statement->execute(['maximum' => self::MAX_ATTEMPTS]);
    }
}
