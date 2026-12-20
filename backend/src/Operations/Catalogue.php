<?php

declare(strict_types=1);

namespace BeautyVan\Operations;

use PDOException;

final readonly class Catalogue
{
    private const TABLES = [
        'categories' => 'service_categories',
        'services' => 'services',
        'addons' => 'service_addons',
        'staff' => 'staff',
        'vans' => 'vans',
        'customers' => 'customers',
        'areas' => 'service_areas',
    ];
    private const FIELDS = [
        'categories' => ['name'],
        'services' => ['name', 'kind', 'category_id', 'duration_minutes', 'price_ore', 'vat_basis_points',
            'eligible_staff'],
        'addons' => ['name', 'service_id', 'duration_minutes', 'price_ore'],
        'staff' => ['display_name', 'can_practice', 'can_drive', 'schedule'],
        'vans' => ['name', 'schedule'],
        'customers' => ['display_name', 'email', 'phone', 'marketing'],
        'areas' => ['name', 'south', 'north', 'west', 'east', 'boundary', 'service_ids'],
    ];
    private const POLICY = [
        'advance_days' => 90, 'travel_minutes' => 20, 'preparation_minutes' => 5,
        'parking_minutes' => 5, 'cleanup_minutes' => 5, 'cancel_hours' => 24, 'reschedule_hours' => 24,
        'deposit_ore' => 0, 'no_show_fee_ore' => 0, 'reminder_hours' => [24, 2],
        'notification_channel' => 'email', 'send_review' => true,
    ];

    public function __construct(private Store $store)
    {
    }

    /** @return array<string, mixed> */
    public function data(): array
    {
        $data = [];
        foreach (array_keys(self::TABLES) as $resource) {
            $columns = implode(', ', ['id', 'active', 'version', ...self::FIELDS[$resource]]);
            $table = self::TABLES[$resource];
            $rows = $this->store->rows(
                "SELECT $columns FROM $table WHERE organization_id = :tenant ORDER BY active DESC, id DESC LIMIT 500",
            );
            foreach ($rows as &$row) {
                if ($resource === 'areas') {
                    $row['service_ids'] = json_decode($row['service_ids'] ?? '[]', true, flags: JSON_THROW_ON_ERROR);
                    if ($row['boundary'] !== null) {
                        $shape = json_decode($row['boundary'], true, flags: JSON_THROW_ON_ERROR);
                        $row['boundary'] = array_slice($shape['coordinates'][0], 0, -1);
                    }
                }
                if (array_key_exists('schedule', $row)) {
                    $row['schedule'] = WeeklySchedule::parse($row['schedule']);
                }
                if (array_key_exists('eligible_staff', $row)) {
                    $row['eligible_staff'] = json_decode(
                        $row['eligible_staff'] ?? '[]',
                        true,
                        flags: JSON_THROW_ON_ERROR,
                    );
                }
            }
            unset($row);
            $data[$resource] = $rows;
        }
        $data['policy'] = $this->policy();
        return $data;
    }

    /** @return list<string> */
    public static function fields(string $resource): array
    {
        if ($resource === 'policy') {
            return ['version', ...array_keys(self::POLICY)];
        }
        return ['active', 'version', ...(self::FIELDS[$resource] ?? throw new OperationalError(
            'missing',
            'Inställningen finns inte.',
        ))];
    }

    /** @return array<string, mixed> */
    public function policy(): array
    {
        $row = $this->store->row('SELECT settings, version FROM operation_policies WHERE organization_id = :tenant');
        if ($row === null) {
            return self::POLICY + ['version' => 0];
        }

        return json_decode((string) $row['settings'], true, flags: JSON_THROW_ON_ERROR)
            + self::POLICY + ['version' => (int) $row['version']];
    }

    public function savePolicy(Input $input): void
    {
        $version = $input->integer('version', 0, 2147483647);
        $settings = [
            'advance_days' => $input->integer('advance_days', 1, 365),
            'travel_minutes' => $input->integer('travel_minutes', 0, 120),
            'preparation_minutes' => $input->integer('preparation_minutes', 0, 60),
            'parking_minutes' => $input->integer('parking_minutes', 0, 60),
            'cleanup_minutes' => $input->integer('cleanup_minutes', 0, 60),
            'cancel_hours' => $input->integer('cancel_hours', 0, 168),
            'reschedule_hours' => $input->integer('reschedule_hours', 0, 168),
            'deposit_ore' => $input->integer('deposit_ore', 0, 10000000),
            'no_show_fee_ore' => $input->integer('no_show_fee_ore', 0, 10000000),
            'reminder_hours' => $input->integers('reminder_hours', 1, 168, 4),
            'notification_channel' => $input->choice('notification_channel', ['email', 'sms']),
            'send_review' => $input->boolean('send_review'),
        ];
        $encoded = json_encode($settings, JSON_THROW_ON_ERROR);
        $this->store->write(function () use ($version, $encoded): void {
            if ((int) $this->policy()['version'] !== $version) {
                throw new OperationalError('conflict', 'Reglerna har ändrats. Läs in dem igen.');
            }
            $this->store->query(<<<'SQL'
                INSERT INTO operation_policies (organization_id, settings) VALUES (:tenant, :settings)
                ON DUPLICATE KEY UPDATE settings = :update_settings, version = version + 1
                SQL, ['settings' => $encoded, 'update_settings' => $encoded]);
            $this->store->audit('operation_policy_saved');
        });
    }

    public function save(string $resource, ?int $id, Input $input): int
    {
        self::fields($resource);
        $table = self::TABLES[$resource] ?? throw new OperationalError('missing', 'Posttypen finns inte.');
        try {
            return $this->store->write(function () use ($resource, $table, $id, $input): int {
                $values = $this->values($resource, $input);
                $old = null;
                if ($id === null) {
                    $reference = match ($resource) {
                        'services' => 'slug',
                        'vans', 'staff' => 'code',
                        'customers' => 'reference',
                        default => null,
                    };
                    if ($reference !== null) {
                        $values[$reference] = 'op-' . bin2hex(random_bytes(8));
                    }
                    $columns = implode(', ', array_keys($values));
                    $bindings = implode(', :', array_keys($values));
                    $this->store->query(
                        "INSERT INTO $table (organization_id, $columns) VALUES (:tenant, :$bindings)",
                        $values,
                    );
                    $id = $this->store->lastId();
                } else {
                    $old = $this->store->row(
                        "SELECT * FROM $table WHERE organization_id = :tenant AND id = :id",
                        ['id' => $id],
                    );
                    if ($old === null) {
                        throw new OperationalError('missing', 'Posten finns inte.');
                    }
                    if ((int) $old['version'] !== $input->integer('version', 1, 2147483647)) {
                        throw new OperationalError('conflict', 'Posten har ändrats. Läs in den igen.');
                    }
                    if ($resource === 'areas') {
                        if ($old['boundary'] !== null && !$input->has('boundary')) {
                            throw new OperationalError('conflict', 'Använd zonkartan för att ändra gränsen.');
                        }
                        if (!$input->has('service_ids')) {
                            unset($values['service_ids']);
                        }
                    }
                    $assignments = array_map(static fn (string $key): string => "$key = :$key", array_keys($values));
                    $updates = implode(', ', $assignments);
                    $this->store->query(
                        "UPDATE $table SET $updates, version = version + 1"
                            . ' WHERE organization_id = :tenant AND id = :id',
                        $values + ['id' => $id],
                    );
                }
                if ($resource === 'customers' && (bool) ($old['marketing'] ?? false) !== (bool) $values['marketing']) {
                    $this->recordConsent($id, (int) $values['marketing']);
                }
                $this->store->audit('operation_' . $resource . ($old === null ? '_created' : '_updated'));
                return $id;
            });
        } catch (PDOException $error) {
            if (($error->errorInfo[1] ?? null) === 1062) {
                throw new OperationalError('conflict', 'En post med samma namn eller e-postadress finns redan.');
            }
            throw $error;
        }
    }

    /** @return array<string, scalar|null> */
    private function values(string $resource, Input $input): array
    {
        $nameField = in_array($resource, ['staff', 'customers'], true) ? 'display_name' : 'name';
        $base = [$nameField => $input->requiredText($nameField, 160), 'active' => (int) $input->boolean('active')];
        $specific = match ($resource) {
            'services' => $this->service($input),
            'addons' => [
                'service_id' => $this->reference('services', $input->id('service_id')),
                'duration_minutes' => $input->integer('duration_minutes', 0, 180),
                'price_ore' => $input->integer('price_ore', 0, 10000000),
            ],
            'customers' => $this->contact($input),
            'staff' => [
                'can_practice' => (int) $input->boolean('can_practice'),
                'can_drive' => (int) $input->boolean('can_drive'),
                'schedule' => json_encode(WeeklySchedule::fromInput($input), JSON_THROW_ON_ERROR),
            ],
            'vans' => ['schedule' => json_encode(WeeklySchedule::fromInput($input), JSON_THROW_ON_ERROR)],
            'areas' => (new ServiceZones($this->store))->values($input),
            default => [],
        };
        return $base + $specific;
    }

    /** @return array<string, scalar|null> */
    private function service(Input $input): array
    {
        $ids = $input->integers('eligible_staff', 1, 2147483647, 100);
        foreach ($ids as $id) {
            $this->reference('staff', $id);
        }
        return [
            'kind' => $input->choice('kind', ['treatment', 'consultation']),
            'category_id' => $this->reference('categories', $input->id('category_id', true)),
            'duration_minutes' => $input->integer('duration_minutes', 5, 480),
            'price_ore' => $input->integer('price_ore', 0, 10000000),
            'vat_basis_points' => $input->number('vat_basis_points', 0, 2500, true),
            'eligible_staff' => json_encode($ids, JSON_THROW_ON_ERROR),
        ];
    }

    /** @return array<string, scalar|null> */
    private function contact(Input $input): array
    {
        $email = $input->text('email', 254, true);
        $phone = $input->text('phone', 40, true);
        if (
            $email !== null
            && (!str_ends_with(strtolower($email), '.test') || filter_var($email, FILTER_VALIDATE_EMAIL) === false)
        ) {
            throw new OperationalError('invalid_input', 'Använd en giltig testadress som slutar med .test.');
        }
        if ($phone !== null && preg_match('/^[+0-9 ()-]+$/D', $phone) !== 1) {
            throw new OperationalError('invalid_input', 'Telefonnumret har ett ogiltigt format.');
        }
        return [
            'email' => $email === null ? null : strtolower($email),
            'phone' => $phone,
            'marketing' => (int) $input->boolean('marketing'),
        ];
    }

    private function reference(string $target, ?int $id): ?int
    {
        if ($id === null) {
            return null;
        }
        $table = self::TABLES[$target];
        $row = $this->store->row("SELECT id FROM $table WHERE organization_id = :tenant AND id = :id", ['id' => $id]);
        if ($row === null) {
            throw new OperationalError('invalid_input', 'Den valda posten finns inte i företaget.');
        }
        return $id;
    }

    private function recordConsent(int $customer, int $granted): void
    {
        $this->store->query(<<<'SQL'
            INSERT INTO customer_consent (organization_id, customer_id, granted) VALUES (:tenant, :customer, :granted)
            SQL, ['customer' => $customer, 'granted' => $granted]);
        $this->store->query(<<<'SQL'
            UPDATE customers SET consent_at = UTC_TIMESTAMP(6) WHERE organization_id = :tenant AND id = :customer
            SQL, ['customer' => $customer]);
    }
}
