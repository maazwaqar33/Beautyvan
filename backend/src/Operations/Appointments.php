<?php

declare(strict_types=1);

namespace BeautyVan\Operations;

use DateTimeImmutable;

final readonly class Appointments
{
    public const FIELDS = [
        'customer_id', 'service_id', 'practitioner_id', 'van_id', 'driver_id', 'address',
        'latitude', 'longitude', 'starts_at', 'addons', 'request_key', 'version',
    ];

    public function __construct(
        private Store $store,
        private Catalogue $catalogue,
        private Reservations $reservations,
        private AppointmentNotifications $notifications,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function list(AppointmentRange $range, ?int $practitioner, ?int $van, ?int $customer = null): array
    {
        $parameters = $range->bindings();
        $where = '';
        if ($practitioner !== null) {
            $where .= ' AND b.practitioner_id = :practitioner';
            $parameters['practitioner'] = $practitioner;
        }
        if ($van !== null) {
            $where .= ' AND b.van_id = :van';
            $parameters['van'] = $van;
        }
        if ($customer !== null) {
            $where .= ' AND b.customer_id = :customer';
            $parameters['customer'] = $customer;
        }
        $rows = $this->store->rows(<<<SQL
            SELECT b.id, b.customer_id, b.service_id, b.practitioner_id, b.van_id, b.driver_id, b.kind,
                b.service_name, b.addons, b.address, b.latitude, b.longitude, b.booked_ore, b.deposit_ore,
                b.starts_at, b.ends_at, b.status, b.version, c.display_name AS customer_name,
                s.display_name AS practitioner_name, v.name AS van_name, d.display_name AS driver_name,
                (SELECT operation FROM mock_payments p WHERE p.appointment_id = b.id
                    AND p.organization_id = b.organization_id ORDER BY p.id DESC LIMIT 1) AS payment_status
            FROM appointments b JOIN customers c ON c.id = b.customer_id AND c.organization_id = b.organization_id
            JOIN staff s ON s.id = b.practitioner_id AND s.organization_id = b.organization_id
            LEFT JOIN staff d ON d.id = b.driver_id AND d.organization_id = b.organization_id
            LEFT JOIN vans v ON v.id = b.van_id AND v.organization_id = b.organization_id
            WHERE b.organization_id = :tenant AND b.starts_at >= :first AND b.starts_at < :last $where
            ORDER BY b.starts_at, b.id LIMIT 500
            SQL, $parameters);
        foreach ($rows as &$row) {
            $row['addons'] = json_decode((string) $row['addons'], true, flags: JSON_THROW_ON_ERROR);
        }
        return $rows;
    }

    public function save(Input $input, ?int $id): int
    {
        $requested = $this->requested($input);
        $key = $id === null ? $input->requiredText('request_key', 36) : '';
        if ($id === null && preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D', $key) !== 1) {
            throw new OperationalError('invalid_input', 'Bokningsbegäran behöver en giltig referens.');
        }
        $fingerprint = hash('sha256', json_encode($requested, JSON_THROW_ON_ERROR));

        return $this->store->write(function () use ($requested, $key, $fingerprint, $id, $input): int {
            if ($id === null) {
                $existing = $this->store->row(<<<'SQL'
                    SELECT id, request_fingerprint FROM appointments
                    WHERE organization_id = :tenant AND idempotency_key = :key
                    SQL, ['key' => $key]);
                if ($existing !== null) {
                    if ($existing['request_fingerprint'] !== $fingerprint) {
                        throw new OperationalError('conflict', 'Referensen har redan använts för en annan bokning.');
                    }
                    return (int) $existing['id'];
                }
            }

            $old = $id === null ? null : $this->get($id);
            if (
                $old !== null && ($old['status'] !== 'scheduled'
                    || (int) $old['version'] !== $input->integer('version', 1, 2147483647))
            ) {
                throw new OperationalError('conflict', 'Bokningen har ändrats eller kan inte längre redigeras.');
            }
            $policy = $this->catalogue->policy();
            $start = Reservations::fromSql($requested['starts_at']);
            $now = new DateTimeImmutable('now', StockholmTime::utc());
            if ($start <= $now || $start > $now->modify('+' . $policy['advance_days'] . ' days')) {
                throw new OperationalError('invalid_input', 'Välj en kommande tid inom bokningsperioden.');
            }
            [$booking, $resources, $duration] = $this->plan($requested, $policy, $old);
            $booking['ends_at'] = StockholmTime::sql($start->modify("+$duration minutes"));
            $this->reservations->assertAvailable($booking, $resources, $id);
            $version = 1;
            if ($id === null) {
                $booking += ['idempotency_key' => $key, 'request_fingerprint' => $fingerprint, 'status' => 'scheduled'];
                $columns = implode(', ', array_keys($booking));
                $bindings = implode(', :', array_keys($booking));
                $this->store->query(
                    "INSERT INTO appointments (organization_id, $columns) VALUES (:tenant, :$bindings)",
                    $booking,
                );
                $id = $this->store->lastId();
            } else {
                $version += (int) ($old['version'] ?? 0);
                $assignments = array_map(static fn (string $key): string => "$key = :$key", array_keys($booking));
                $updates = implode(', ', $assignments);
                $this->store->query(
                    "UPDATE appointments SET $updates, version = :version WHERE organization_id = :tenant AND id = :id",
                    $booking + ['version' => $version, 'id' => $id],
                );
                $this->notifications->cancelPending($id);
            }
            $this->event($id, $old === null ? 'created' : 'updated');
            $this->notifications->planned(
                $id,
                $version,
                Reservations::fromSql((string) $booking['starts_at']),
                $policy,
                $old !== null,
            );
            return $id;
        });
    }

    /** @return list<string> */
    public function slots(Input $input, ?int $id): array
    {
        $requested = $this->requested($input);
        $old = $id === null ? null : $this->get($id);
        if ($old !== null && $old['status'] !== 'scheduled') {
            throw new OperationalError('conflict', 'Bokningen kan inte längre ändras.');
        }
        $policy = $this->catalogue->policy();
        [$booking, $resources, $duration] = $this->plan($requested, $policy, $old);
        $day = Reservations::fromSql($requested['starts_at'])->setTimezone(StockholmTime::local());
        $now = new DateTimeImmutable('now', StockholmTime::utc());
        $last = $now->modify('+' . $policy['advance_days'] . ' days');
        $slots = [];
        $day = $day->setTime(0, 0);
        $midnight = $day->modify('+1 day');
        for ($candidate = $day; $candidate < $midnight; $candidate = $candidate->modify('+30 minutes')) {
            if ($candidate <= $now || $candidate > $last) {
                continue;
            }
            $label = $candidate->format('Y-m-d\TH:i');
            try {
                $start = StockholmTime::appointment($label);
                $booking['starts_at'] = StockholmTime::sql($start);
                $booking['ends_at'] = StockholmTime::sql($start->modify("+$duration minutes"));
                $this->reservations->assertAvailable($booking, $resources, $id);
                $slots[] = $label;
            } catch (OperationalError $error) {
                if (!in_array($error->reason, ['unavailable', 'invalid_input'], true)) {
                    throw $error;
                }
            }
        }
        return $slots;
    }

    /** @return array<string, mixed> */
    public function get(int $id): array
    {
        return $this->store->row(
            'SELECT * FROM appointments WHERE organization_id = :tenant AND id = :id',
            ['id' => $id],
        ) ?? throw new OperationalError('missing', 'Bokningen finns inte.');
    }

    public function event(int $id, string $action): void
    {
        $this->store->query(<<<'SQL'
            INSERT INTO appointment_events (organization_id, appointment_id, account_id, action)
            VALUES (:tenant, :id, :account, :action)
            SQL, ['id' => $id, 'account' => $this->store->actor->accountId, 'action' => $action]);
        $this->store->audit('appointment_' . $action);
    }

    /** @return array<string, mixed> */
    private function requested(Input $input): array
    {
        $van = $input->id('van_id', true);
        return [
            'customer_id' => $input->integer('customer_id', 1, 2147483647),
            'service_id' => $input->integer('service_id', 1, 2147483647),
            'practitioner_id' => $input->integer('practitioner_id', 1, 2147483647),
            'van_id' => $van,
            'driver_id' => $input->id('driver_id', true),
            'starts_at' => StockholmTime::sql(StockholmTime::appointment($input->requiredText('starts_at', 16))),
            'addons' => $input->integers('addons', 1, 2147483647, 12),
            'address' => $input->text('address', 200, true),
            'latitude' => $van === null ? null : $input->coordinate('latitude', 90),
            'longitude' => $van === null ? null : $input->coordinate('longitude', 180),
        ];
    }

    /**
     * @param array<string, mixed> $requested
     * @param array<string, mixed> $policy
     * @param array<string, mixed>|null $old
     * @return array{array<string, mixed>, list<array<string, mixed>>, int}
     */
    private function plan(array $requested, array $policy, ?array $old): array
    {
        $service = $this->reservations->resource('services', $requested['service_id']);
        $practitioner = $this->reservations->resource('staff', $requested['practitioner_id']);
        $this->reservations->resource('customers', $requested['customer_id']);
        $eligibility = json_decode($service['eligible_staff'] ?? '[]', true, flags: JSON_THROW_ON_ERROR);
        if (
            !$practitioner['can_practice']
            || ($eligibility !== [] && !in_array($requested['practitioner_id'], $eligibility, true))
        ) {
            throw new OperationalError('invalid_input', 'Behandlaren är inte behörig för tjänsten.');
        }

        $resources = [$practitioner];
        $area = null;
        $physical = $service['kind'] === 'treatment';
        if ($physical) {
            $resources[] = $this->reservations->resource('vans', $requested['van_id']);
            $driver = $this->reservations->resource('staff', $requested['driver_id']);
            $resources[] = $driver;
            if (!$driver['can_drive'] || $requested['address'] === null) {
                throw new OperationalError('invalid_input', 'Välj en behörig förare och ange en testadress.');
            }
            $area = $this->store->row(<<<'SQL'
                SELECT id FROM service_areas WHERE organization_id = :tenant AND active = TRUE
                    AND :lat1 BETWEEN south AND north AND :lng1 BETWEEN west AND east ORDER BY id LIMIT 1
                SQL, ['lat1' => $requested['latitude'], 'lng1' => $requested['longitude']]);
            if ($area === null) {
                throw new OperationalError('invalid_input', 'Adressen ligger utanför ett aktivt serviceområde.');
            }
        } elseif ($requested['van_id'] !== null || $requested['driver_id'] !== null || $requested['address'] !== null) {
            throw new OperationalError('invalid_input', 'Ta bort adress, bil och förare för digital konsultation.');
        }
        $quote = $this->quote($service, $requested['addons'], $old);
        $duration = $quote['duration'];
        if ($duration > 480) {
            throw new OperationalError('invalid_input', 'Besök och tillval får ta högst åtta timmar.');
        }
        $requested['addons'] = json_encode($quote['addons'], JSON_THROW_ON_ERROR);
        $booking = $requested + [
            'kind' => (string) $service['kind'],
            'area_id' => $area === null ? null : (int) $area['id'],
            'service_name' => $quote['service_name'],
            'booked_ore' => $quote['price'],
            'deposit_ore' => min($quote['price'], (int) $policy['deposit_ore']),
            'before_minutes' => (int) $policy['preparation_minutes']
                + ($physical ? (int) $policy['parking_minutes'] : 0),
            'after_minutes' => (int) $policy['cleanup_minutes'],
            'travel_minutes' => (int) $policy['travel_minutes'],
        ];
        return [$booking, $resources, $duration];
    }

    /**
     * @param array<string, mixed> $service
     * @param list<int> $ids
     * @param array<string, mixed>|null $old
     * @return array{duration: int, addons: list<array<string, mixed>>, service_name: string, price: int}
     */
    private function quote(array $service, array $ids, ?array $old): array
    {
        if ($old !== null && (int) $old['service_id'] === (int) $service['id']) {
            $previousAddons = json_decode((string) $old['addons'], true, flags: JSON_THROW_ON_ERROR);
            if (array_column($previousAddons, 'id') === $ids) {
                $duration = Reservations::fromSql((string) $old['ends_at'])->getTimestamp()
                    - Reservations::fromSql((string) $old['starts_at'])->getTimestamp();
                return ['duration' => intdiv($duration, 60), 'addons' => $previousAddons,
                    'service_name' => (string) $old['service_name'], 'price' => (int) $old['booked_ore']];
            }
        }
        $price = (int) $service['price_ore'];
        $duration = (int) $service['duration_minutes'];
        $addons = [];
        foreach ($ids as $id) {
            $addon = $this->store->row(<<<'SQL'
                SELECT id, name, price_ore, duration_minutes FROM service_addons
                WHERE organization_id = :tenant AND id = :id AND service_id = :service AND active = TRUE
                SQL, ['id' => $id, 'service' => (int) $service['id']]);
            if ($addon === null) {
                throw new OperationalError('invalid_input', 'Ett valt tillval gäller inte för tjänsten.');
            }
            $price += (int) $addon['price_ore'];
            $duration += (int) $addon['duration_minutes'];
            $addons[] = $addon;
        }
        return [
            'duration' => $duration, 'addons' => $addons, 'price' => $price,
            'service_name' => (string) $service['name'],
        ];
    }
}
