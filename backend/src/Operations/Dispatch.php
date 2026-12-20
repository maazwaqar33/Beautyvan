<?php

declare(strict_types=1);

namespace BeautyVan\Operations;

use DateTimeImmutable;

final readonly class Dispatch
{
    public function __construct(
        private Store $store,
        private Appointments $appointments,
        private Catalogue $catalogue,
        private AppointmentNotifications $notifications,
    ) {
    }

    public function transition(int $id, string $target, int $version): void
    {
        $this->store->write(function () use ($id, $target, $version): void {
            $booking = $this->appointments->get($id);
            if ((int) $booking['version'] !== $version) {
                throw new OperationalError('conflict', 'Bokningen har uppdaterats. Läs in den senaste versionen.');
            }
            $physical = $booking['kind'] === 'treatment';
            $available = match ($booking['status']) {
                'scheduled' => $physical
                    ? ['on_the_way', 'cancelled', 'no_show']
                    : ['completed', 'cancelled', 'no_show'],
                'on_the_way' => ['arrived', 'cancelled'],
                'arrived' => ['completed', 'no_show', 'cancelled'],
                default => [],
            };
            if (!in_array($target, $available, true)) {
                throw new OperationalError('conflict', 'Statusen kan inte ändras från det aktuella läget.');
            }
            $now = new DateTimeImmutable('now', StockholmTime::utc());
            if (
                in_array($target, ['completed', 'no_show'], true)
                && $now < Reservations::fromSql((string) $booking['starts_at'])
            ) {
                throw new OperationalError('conflict', 'Besökets starttid har inte passerat.');
            }
            if ($target === 'on_the_way') {
                $this->startJourney($booking, $now);
            }

            $this->store->query(<<<'SQL'
                UPDATE appointments SET status = :status, version = version + 1
                WHERE organization_id = :tenant AND id = :id
                SQL, ['id' => $id, 'status' => $target]);
            if (in_array($target, ['arrived', 'cancelled', 'completed', 'no_show'], true)) {
                $this->store->query(<<<'SQL'
                    UPDATE mock_journeys SET state = 'ended', updated_at = UTC_TIMESTAMP(6)
                    WHERE organization_id = :tenant AND appointment_id = :id AND state = 'active'
                    SQL, ['id' => $id]);
            }
            $policy = $this->catalogue->policy();
            if (in_array($target, ['cancelled', 'completed', 'no_show'], true)) {
                $this->notifications->cancelPending($id);
            }
            if ($target === 'cancelled') {
                $this->notifications->queue(
                    $id,
                    $version + 1,
                    'appointment_cancelled',
                    $policy['notification_channel'],
                );
            }
            if ($target === 'completed' && $policy['send_review'] && $this->acceptsReviews($booking)) {
                $this->notifications->queue($id, $version + 1, 'review_request', $policy['notification_channel']);
            }
            $this->appointments->event($id, $target);
        });
    }

    /** @return list<array<string, mixed>> */
    public function active(): array
    {
        return $this->store->rows(<<<'SQL'
            SELECT j.appointment_id, j.progress, j.updated_at, v.name AS van, d.display_name AS driver, a.name AS area,
                b.van_id, b.latitude, b.longitude, b.starts_at, b.version, j.valid_until,
                GREATEST(1, CEILING((100 - j.progress) * 25 / 100)) AS eta_minutes
            FROM mock_journeys j
            JOIN appointments b ON b.id = j.appointment_id AND b.organization_id = j.organization_id
            JOIN vans v ON v.id = b.van_id AND v.organization_id = b.organization_id
            JOIN staff d ON d.id = b.driver_id AND d.organization_id = b.organization_id
            JOIN service_areas a ON a.id = b.area_id AND a.organization_id = b.organization_id
            WHERE j.organization_id = :tenant AND j.state = 'active' AND j.valid_until > UTC_TIMESTAMP()
                AND b.status = 'on_the_way'
            ORDER BY j.updated_at DESC
            SQL);
    }

    public function advance(int $id): void
    {
        $this->store->write(function () use ($id): void {
            $updated = $this->store->query(<<<'SQL'
                UPDATE mock_journeys j JOIN appointments b
                    ON b.id = j.appointment_id AND b.organization_id = j.organization_id
                SET j.progress = LEAST(95, j.progress + 20), j.updated_at = UTC_TIMESTAMP(6)
                WHERE j.organization_id = :tenant AND j.appointment_id = :id AND j.state = 'active'
                    AND j.valid_until > UTC_TIMESTAMP() AND b.status = 'on_the_way'
                SQL, ['id' => $id]);
            if ($updated->rowCount() !== 1) {
                throw new OperationalError('missing', 'Det finns ingen aktiv simulerad rutt.');
            }
        });
    }

    /** @param array<string, mixed> $booking */
    private function acceptsReviews(array $booking): bool
    {
        return $this->store->row(<<<'SQL'
            SELECT id FROM customers WHERE organization_id = :tenant AND id = :id AND marketing = TRUE
            SQL, ['id' => $booking['customer_id']]) !== null;
    }

    /** @param array<string, mixed> $booking */
    private function startJourney(array $booking, DateTimeImmutable $now): void
    {
        $driver = $this->store->row(<<<'SQL'
            SELECT schedule FROM staff WHERE organization_id = :tenant AND id = :id
                AND active = TRUE AND can_drive = TRUE
            SQL, ['id' => $booking['driver_id']]);
        $van = $this->store->row(
            'SELECT schedule FROM vans WHERE organization_id = :tenant AND id = :id AND active = TRUE',
            ['id' => $booking['van_id']],
        );
        $start = Reservations::fromSql((string) $booking['starts_at']);
        $end = Reservations::fromSql((string) $booking['ends_at']);
        $limit = $now->modify('+3 hours');
        $expiry = min($end, $limit);
        if (
            $driver === null || $van === null || $expiry <= $now || $start > $limit
            || $start->setTimezone(StockholmTime::local())->format('Y-m-d')
                !== $now->setTimezone(StockholmTime::local())->format('Y-m-d')
            || !WeeklySchedule::allows($driver['schedule'], $now, $expiry)
            || !WeeklySchedule::allows($van['schedule'], $now, $expiry)
        ) {
            throw new OperationalError('unavailable', 'Starta rutten under förarens och bilens arbetspass.');
        }
        $this->store->query(<<<'SQL'
            INSERT INTO mock_journeys (organization_id, appointment_id, state, valid_until)
            VALUES (:tenant, :id, 'active', :expiry)
            SQL, ['id' => $booking['id'], 'expiry' => StockholmTime::sql($expiry)]);
    }
}
