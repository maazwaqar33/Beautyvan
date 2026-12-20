<?php

declare(strict_types=1);

namespace BeautyVan\Operations;

use DateTimeImmutable;

final readonly class AppointmentNotifications
{
    public function __construct(private Store $store)
    {
    }

    public function cancelPending(int $id): void
    {
        $this->store->query(<<<'SQL'
            UPDATE outbox_jobs SET state = 'cancelled', lease_token = NULL, lease_expires_at = NULL
            WHERE organization_id = :tenant AND appointment_id = :id AND state IN ('pending','running')
            SQL, ['id' => $id]);
    }

    /** @param array<string, mixed> $policy */
    public function planned(int $id, int $version, DateTimeImmutable $start, array $policy, bool $rescheduled): void
    {
        $channel = (string) $policy['notification_channel'];
        $this->queue($id, $version, $rescheduled ? 'appointment_updated' : 'appointment_confirmed', $channel);
        foreach ($policy['reminder_hours'] as $hours) {
            $time = $start->modify('-' . (int) $hours . ' hours');
            if ($time > new DateTimeImmutable('now', StockholmTime::utc())) {
                $this->queue($id, $version, 'appointment_reminder', $channel, $time, '-' . $hours);
            }
        }
    }

    public function queue(
        int $id,
        int $version,
        string $template,
        string $channel,
        ?DateTimeImmutable $time = null,
        string $suffix = '',
    ): void {
        $this->store->query(<<<'SQL'
            INSERT INTO outbox_jobs (organization_id, appointment_id, idempotency_key, kind, payload, available_at)
            VALUES (:tenant, :id, :key, 'notify', JSON_OBJECT('channel', :channel, 'template', :template),
                COALESCE(:available, UTC_TIMESTAMP(6)))
            ON DUPLICATE KEY UPDATE id = outbox_jobs.id
            SQL, [
                'id' => $id, 'key' => "appt-$id-$version-$template$suffix", 'channel' => $channel,
                'template' => $template, 'available' => $time === null ? null : StockholmTime::sql($time),
            ]);
    }
}
