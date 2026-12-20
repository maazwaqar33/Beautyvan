<?php

declare(strict_types=1);

namespace BeautyVan\Tests;

use BeautyVan\Http\Application;
use BeautyVan\Identity\AdminEnrollment;
use BeautyVan\Identity\AdminRole;
use BeautyVan\Identity\AdminSecrets;
use BeautyVan\Infrastructure\Database;
use BeautyVan\Infrastructure\OutboxWorker;
use BeautyVan\Integration\LocalNotificationInbox;
use BeautyVan\Operations\StockholmTime;
use Nyholm\Psr7\ServerRequest;
use OTPHP\TOTP;
use PDO;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

#[Group('mysql')]
final class AdminApiTest extends TestCase
{
    private const ORIGIN = 'http://127.0.0.1:5173';
    private PDO $db;
    private AdminSecrets $secrets;
    /** @var list<array{id: int, slug: string, email: string}> */
    private array $tenants = [];

    protected function setUp(): void
    {
        $this->db = Database::connect();
        $this->secrets = AdminSecrets::fromEnvironment();
    }

    protected function tearDown(): void
    {
        foreach ($this->tenants as $tenant) {
            $this->db->prepare('DELETE FROM admin_login_limits WHERE bucket = :bucket')
                ->execute(['bucket' => $this->secrets->loginBucket($tenant['slug'], $tenant['email'])]);
            $this->db->prepare('DELETE FROM admin_login_limits WHERE bucket = :bucket')->execute([
                'bucket' => $this->secrets->loginBucket($tenant['slug'], $tenant['email'], 'recovery'),
            ]);
            $tables = [
                'mobile_sessions', 'admin_sessions', 'admin_audit', 'organization_appearance',
                'mock_notification_inbox', 'outbox_jobs', 'mock_journeys', 'mock_payments', 'appointment_events',
                'appointments', 'customer_consent', 'service_addons', 'services', 'service_categories', 'service_areas',
                'operation_policies', 'admin_recovery', 'admin_accounts', 'customers', 'vans', 'staff',
            ];
            foreach ($tables as $table) {
                $this->db->prepare('DELETE FROM ' . $table . ' WHERE organization_id = :id')
                    ->execute(['id' => $tenant['id']]);
            }
            $this->db->prepare('DELETE FROM organizations WHERE id = :id')->execute(['id' => $tenant['id']]);
        }
    }

    public function testOverviewUsesTheAuthorizedCompanyAndRole(): void
    {
        $north = $this->enroll(AdminRole::Owner, true);
        $south = $this->enroll(AdminRole::Operations);

        self::assertSame(401, $this->request('GET', 'overview')->getStatusCode());
        $northResponse = $this->login($north);
        $southResponse = $this->login($south);
        self::assertSame(200, $northResponse->getStatusCode());
        self::assertSame(200, $southResponse->getStatusCode());
        self::assertStringContainsString('HttpOnly; SameSite=Strict', $northResponse->getHeaderLine('Set-Cookie'));
        $northOverview = $this->request('GET', 'overview', token: $this->token($northResponse));
        $southOverview = $this->request('GET', 'overview', token: $this->token($southResponse));
        self::assertSame(1, $this->payload($northOverview)['vans']);
        self::assertSame(0, $this->payload($southOverview)['vans']);
        $foreign = $this->request(
            'GET',
            'overview',
            token: $this->token($southResponse),
            query: ['company' => $north['slug']],
        );
        self::assertSame(400, $foreign->getStatusCode());
        self::assertSame(403, $this->request(
            'PUT',
            'appearance',
            ['palette' => 'slate', 'version' => 0],
            $this->token($southResponse),
            (string) $this->payload($southResponse)['csrfToken'],
        )->getStatusCode());
    }

    public function testBranchSummaryRequiresOwnerAndExplicitGrants(): void
    {
        $owner = $this->token($this->login($this->enroll(AdminRole::Owner)));
        $other = $this->token($this->login($this->enroll(AdminRole::Operations, true)));
        $this->enroll(AdminRole::Owner);
        $endpoint = 'operations/branches';
        self::assertSame(401, $this->request('GET', $endpoint)->getStatusCode());
        self::assertSame(403, $this->request('GET', $endpoint, token: $other)->getStatusCode());
        self::assertSame(400, $this->request('GET', $endpoint, token: $owner, query: ['company' => '1'])
            ->getStatusCode());
        $read = fn (): array => $this->payload($this->request('GET', $endpoint, token: $owner))['branches'];
        self::assertCount(1, $read());
        $home = $this->tenants[0]['id'];
        $this->db->prepare(<<<'SQL'
            INSERT INTO branch_report_grants (organization_id, account_id, branch_id)
            SELECT organization_id, id, :branch FROM admin_accounts WHERE organization_id = :home
            SQL)->execute(['home' => $home, 'branch' => $this->tenants[1]['id']]);
        $rows = $read();
        self::assertSame([0, 1], array_column($rows, 'vans'));
        self::assertArrayNotHasKey('customer_id', $rows[1]);
        $this->db->prepare('DELETE FROM branch_report_grants WHERE organization_id = ?')->execute([$home]);
        self::assertCount(1, $read());
    }

    public function testAppearanceAndLogoutEnforceOriginCsrfAndVersion(): void
    {
        $enrollment = $this->enroll(AdminRole::Owner);
        $session = $this->login($enrollment);
        self::assertSame(200, $session->getStatusCode());
        $token = $this->token($session);
        $csrf = (string) $this->payload($session)['csrfToken'];
        $update = ['palette' => 'champagne', 'version' => 0];

        self::assertSame(403, $this->request('PUT', 'appearance', $update, $token)->getStatusCode());
        self::assertSame(403, $this->request(
            'PUT',
            'appearance',
            $update,
            $token,
            $csrf,
            'http://127.0.0.1:5174',
        )->getStatusCode());
        $published = $this->request('PUT', 'appearance', $update, $token, $csrf);
        self::assertSame(200, $published->getStatusCode());
        self::assertSame(['palette' => 'champagne', 'version' => 1], $this->payload($published));
        self::assertSame(409, $this->request('PUT', 'appearance', $update, $token, $csrf)->getStatusCode());
        self::assertSame(204, $this->request('DELETE', 'session', token: $token, csrf: $csrf)->getStatusCode());
        self::assertSame(401, $this->request('GET', 'session', token: $token)->getStatusCode());
    }

    public function testSignInEnforcesMfaReplayProtectionAndRateLimit(): void
    {
        $enrollment = $this->enroll(AdminRole::Owner);
        if (time() % 30 > 27) {
            sleep(3);
        }
        $code = $enrollment['totp']->now();
        $wrongCode = $code === '000000' ? '000001' : '000000';
        self::assertSame(401, $this->login($enrollment, $wrongCode)->getStatusCode());
        self::assertSame(200, $this->login($enrollment, $code)->getStatusCode());
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            self::assertSame(401, $this->login($enrollment, $code)->getStatusCode());
        }
        $limited = $this->login($enrollment, $code);
        self::assertSame(429, $limited->getStatusCode());
        self::assertSame('600', $limited->getHeaderLine('Retry-After'));
    }

    public function testStaffWithoutAnAdminRoleCannotCreateAnAdminSession(): void
    {
        self::assertSame(401, $this->login($this->enroll(AdminRole::Driver))->getStatusCode());
    }

    public function testDriverCredentialIsShortLivedRevocableAndCannotOpenAdmin(): void
    {
        $enrollment = $this->enroll(AdminRole::Driver);
        $login = $this->mobile('POST', [
            'organization' => $enrollment['slug'],
            'email' => $enrollment['email'],
            'password' => $enrollment['password'],
            'code' => $enrollment['totp']->now(),
        ]);
        self::assertSame(200, $login->getStatusCode());
        self::assertSame('', $login->getHeaderLine('Set-Cookie'));
        $details = $this->payload($login);
        $token = (string) $details['accessToken'];
        self::assertSame(1200, $details['expiresIn']);
        self::assertSame(['appointments:assigned:read', 'journeys:assigned:write'], $details['scopes']);
        self::assertSame(401, $this->request('GET', 'overview', token: $token)->getStatusCode());
        self::assertSame(200, $this->mobile('GET', token: $token)->getStatusCode());
        self::assertSame(204, $this->mobile('DELETE', token: $token)->getStatusCode());
        self::assertSame(401, $this->mobile('GET', token: $token)->getStatusCode());
    }

    public function testExpiredMobileCredentialAndBrowserOriginAreDenied(): void
    {
        $enrollment = $this->enroll(AdminRole::Practitioner);
        $body = [
            'organization' => $enrollment['slug'],
            'email' => $enrollment['email'],
            'password' => $enrollment['password'],
            'code' => $enrollment['totp']->now(),
        ];
        self::assertSame(403, $this->mobile('POST', $body, browser: true)->getStatusCode());
        $login = $this->mobile('POST', $body);
        self::assertSame(200, $login->getStatusCode());
        $details = $this->payload($login);
        self::assertSame(['appointments:assigned:read'], $details['scopes']);
        $token = (string) $details['accessToken'];
        $this->db->prepare(<<<'SQL'
            UPDATE mobile_sessions SET expires_at = UTC_TIMESTAMP() - INTERVAL 1 SECOND WHERE token_hash = :hash
            SQL)->execute(['hash' => hash('sha256', $token)]);
        self::assertSame(401, $this->mobile('GET', token: $token)->getStatusCode());
    }

    public function testRecoveryUsesTheMockInboxOnceAndRevokesThePreviousSession(): void
    {
        $enrollment = $this->enroll(AdminRole::Owner);
        $previous = bin2hex(random_bytes(32));
        $query = $this->db->prepare(<<<'SQL'
            INSERT INTO admin_sessions (token_hash, organization_id, account_id, csrf_token, expires_at)
            SELECT :token, a.organization_id, a.id, :csrf, UTC_TIMESTAMP(6) + INTERVAL 1 HOUR
            FROM admin_accounts a JOIN organizations o ON o.id = a.organization_id
            WHERE o.slug = :slug AND a.email = :email
            SQL);
        $query->execute([
            'token' => hash('sha256', $previous), 'csrf' => bin2hex(random_bytes(32)),
            'slug' => $enrollment['slug'], 'email' => $enrollment['email'],
        ]);
        self::assertSame(200, $this->request('GET', 'session', token: $previous)->getStatusCode());

        $request = ['organization' => $enrollment['slug'], 'email' => $enrollment['email']];
        self::assertSame(202, $this->request('POST', 'recovery', $request)->getStatusCode());
        self::assertSame(202, $this->request('POST', 'recovery', $request)->getStatusCode());
        $worker = new OutboxWorker($this->db, new LocalNotificationInbox($this->db));
        while ($worker->processNext()) {
            // Deliver the synthetic recovery message alongside any ordinary fixture jobs.
        }

        $inbox = $this->db->prepare(<<<'SQL'
            SELECT protected_content FROM mock_notification_inbox i JOIN organizations o ON o.id = i.organization_id
            WHERE o.slug = :slug AND i.template = 'admin_password_recovery'
            SQL);
        $inbox->execute(['slug' => $enrollment['slug']]);
        $messages = $inbox->fetchAll(PDO::FETCH_COLUMN);
        self::assertCount(1, $messages);
        $decoded = base64_decode((string) $messages[0], true);
        self::assertIsString($decoded);
        $token = $this->secrets->decrypt($decoded);
        $password = bin2hex(random_bytes(12));
        $complete = ['token' => $token, 'password' => $password, 'code' => $enrollment['totp']->now()];

        self::assertSame(204, $this->request('PUT', 'recovery', $complete)->getStatusCode());
        self::assertSame(401, $this->request('PUT', 'recovery', $complete)->getStatusCode());
        self::assertSame(401, $this->request('GET', 'session', token: $previous)->getStatusCode());
        $account = $this->db->prepare('SELECT password_hash FROM admin_accounts WHERE email = :email');
        $account->execute(['email' => $enrollment['email']]);
        self::assertTrue(password_verify($password, (string) $account->fetchColumn()));
    }

    public function testOperationsCalendarEnforcesTravelCoverageAndIdempotency(): void
    {
        $fixture = $this->operationsFixture();
        $booking = $fixture['booking'];
        $token = $fixture['token'];
        $csrf = $fixture['csrf'];
        $operation = fn (array $fields): ResponseInterface =>
            $this->request('POST', 'operations/appointments', $fields, $token, $csrf);
        $first = $operation($booking);
        self::assertSame(201, $first->getStatusCode(), (string) $first->getBody());
        $id = (int) $this->payload($first)['id'];
        self::assertSame($id, $this->payload($operation($booking))['id']);
        self::assertSame(409, $operation(array_replace($booking, [
            'starts_at' => $fixture['day'] . 'T11:00',
        ]))->getStatusCode());

        self::assertSame(409, $operation(array_replace($booking, [
            'request_key' => '10000000-0000-4000-8000-000000000002',
            'starts_at' => $fixture['day'] . 'T10:45',
        ]))->getStatusCode());
        $availability = $this->request('POST', 'operations/availability', $booking, $token, $csrf);
        self::assertSame(200, $availability->getStatusCode());
        $slots = $this->payload($availability)['slots'];
        self::assertNotContains($fixture['day'] . 'T10:30', $slots);
        self::assertContains($fixture['day'] . 'T12:00', $slots);
        self::assertSame(409, $this->request('POST', "operations/appointments/$id/status", [
            'status' => 'on_the_way', 'version' => 1,
        ], $token, $csrf)->getStatusCode());
        self::assertSame(422, $operation(array_replace($booking, [
            'request_key' => '10000000-0000-4000-8000-000000000003',
            'latitude' => 50.50,
            'starts_at' => $fixture['day'] . 'T13:00',
        ]))->getStatusCode());
        $consult = $operation(array_replace($booking, [
            'service_id' => $fixture['consultation'], 'request_key' => '10000000-0000-4000-8000-000000000004',
            'starts_at' => $fixture['day'] . 'T13:00', 'van_id' => null, 'driver_id' => null, 'address' => null,
            'latitude' => null, 'longitude' => null, 'addons' => [],
        ]));
        self::assertSame(201, $consult->getStatusCode(), (string) $consult->getBody());

        $range = ['first' => $fixture['day'], 'last' => $fixture['day']];
        $calendar = $this->request('GET', 'operations/appointments', token: $token, query: $range);
        self::assertSame(200, $calendar->getStatusCode());
        $visits = $this->payload($calendar)['appointments'];
        self::assertSame(['treatment', 'consultation'], array_column($visits, 'kind'));
        self::assertNull($visits[1]['van_id']);

        $money = $this->request('POST', "operations/appointments/$id/payments", [
            'operation' => 'paid', 'channel' => 'swish',
        ], $token, $csrf);
        self::assertSame(204, $money->getStatusCode(), (string) $money->getBody());
        self::assertSame(204, $this->request('POST', "operations/appointments/$id/payments", [
            'operation' => 'refunded', 'channel' => 'swish',
        ], $token, $csrf)->getStatusCode());
        $report = $this->payload($this->request('GET', 'operations/reports', token: $token, query: $range));
        self::assertSame(2, $report['total']);
        self::assertSame($report['booked_ore'], $report['daily_value_ore'][$fixture['day']]);
        self::assertSame(2500, $report['daily_paid_ore'][$fixture['day']]);
        self::assertSame(2500, $report['daily_refunded_ore'][$fixture['day']]);
        self::assertSame(2500, $report['mock_paid_ore']);
        self::assertSame(2500, $report['mock_refunded_ore']);
        $csv = $this->request('GET', 'operations/reports.csv', token: $token, query: $range);
        self::assertStringContainsString("'=Fixture treatment", (string) $csv->getBody());

        self::assertSame(204, $this->request('POST', "operations/appointments/$id/status", [
            'status' => 'cancelled', 'version' => 1,
        ], $token, $csrf)->getStatusCode());
        $messages = $this->payload($this->request('GET', 'operations/notifications', token: $token));
        $messagesForBooking = array_values(array_filter(
            $messages['messages'],
            static fn (array $message): bool => $message['appointment_id'] === $id,
        ));
        self::assertSame('appointment_cancelled', $messagesForBooking[0]['template']);
        self::assertContains('cancelled', array_column($messagesForBooking, 'state'));
    }

    public function testPolygonCoverageMatchesBookingRules(): void
    {
        $fixture = $this->operationsFixture();
        $token = $fixture['token'];
        $csrf = $fixture['csrf'];
        $booking = $fixture['booking'];
        $data = $this->payload($this->request('GET', 'operations/data', token: $token));
        $id = $data['areas'][0]['id'];
        $zone = [
            'name' => 'Test zone', 'active' => true, 'version' => 1, 'service_ids' => [$booking['service_id']],
            'boundary' => [[18.0, 59.30], [18.2, 59.30], [18.2, 59.40], [18.1, 59.35], [18.0, 59.40]],
        ];
        $save = fn (array $body): ResponseInterface =>
            $this->request('PUT', "operations/records/areas/$id", $body, $token, $csrf);
        $invalid = $zone;
        $invalid['boundary'] = [[18, 59], [19, 60], [18, 60], [19, 59]];
        self::assertSame(422, $save($invalid)->getStatusCode());
        $invalid['boundary'] = [['x' => 18, 'y' => 59], [19, 60], [20, 61]];
        self::assertSame(422, $save($invalid)->getStatusCode());
        $invalid['boundary'] = [[18, 59], [19, 60], [20, 61]];
        self::assertSame(422, $save($invalid)->getStatusCode());
        $invalid = $zone;
        $invalid['service_ids'] = [$fixture['consultation']];
        self::assertSame(422, $save($invalid)->getStatusCode());
        $saved = $save($zone);
        self::assertSame(200, $saved->getStatusCode(), (string) $saved->getBody());
        self::assertSame(409, $save($zone)->getStatusCode());
        $coverage = fn (float $lat, float $lng): array => $this->payload($this->request('POST', 'operations/coverage', [
            'latitude' => $lat, 'longitude' => $lng, 'service_id' => $booking['service_id'],
        ], $token, $csrf))['areas'];
        self::assertCount(1, $coverage(59.34, 18.06));
        self::assertCount(1, $coverage(59.35, 18.1));
        self::assertCount(0, $coverage(59.39, 18.1));
        $outside = array_replace($booking, ['latitude' => 59.39, 'longitude' => 18.1]);
        foreach (['appointments', 'availability'] as $endpoint) {
            self::assertSame(422, $this->request('POST', 'operations/' . $endpoint, $outside, $token, $csrf)
                ->getStatusCode());
        }
        self::assertSame(201, $this->request('POST', 'operations/appointments', $booking, $token, $csrf)
            ->getStatusCode());
        $zone['version'] = 2;
        $zone['active'] = false;
        self::assertSame(200, $save($zone)->getStatusCode());
        self::assertCount(0, $coverage(59.34, 18.06));
    }

    public function testOperationsEnforceTenantAndWritePermissions(): void
    {
        $fixture = $this->operationsFixture();
        $account = $this->enroll(AdminRole::Accountant);
        $session = $this->login($account);
        $token = $this->token($session);
        $csrf = (string) $this->payload($session)['csrfToken'];
        self::assertSame(403, $this->request('GET', 'operations/data', token: $token)->getStatusCode());
        $point = ['latitude' => 59.34, 'longitude' => 18.06, 'service_id' => $fixture['booking']['service_id']];
        self::assertSame(403, $this->request('POST', 'operations/coverage', $point, $token, $csrf)->getStatusCode());
        $withoutCsrf = $this->request('POST', 'operations/coverage', $point, $fixture['token']);
        self::assertSame(403, $withoutCsrf->getStatusCode());
        $denied = $this->request('POST', 'operations/records/services', [], $token, $csrf);
        self::assertSame(403, $denied->getStatusCode());
        self::assertSame(200, $this->request('GET', 'operations/reports', token: $token)->getStatusCode());
        self::assertSame(403, $this->request(
            'POST',
            'operations/records/categories',
            ['name' => 'Tests', 'active' => true],
            $fixture['token'],
        )->getStatusCode());
        $reception = $this->login($this->enroll(AdminRole::Reception));
        $receptionToken = $this->token($reception);
        $receptionCsrf = (string) $this->payload($reception)['csrfToken'];
        $foreign = $this->request('POST', 'operations/coverage', $point, $receptionToken, $receptionCsrf);
        self::assertSame(422, $foreign->getStatusCode());
        self::assertSame(422, $this->request(
            'POST',
            'operations/appointments',
            $fixture['booking'],
            $receptionToken,
            $receptionCsrf,
        )->getStatusCode());
    }

    /** @return array{token: string, csrf: string, day: string, consultation: int, booking: array<string, mixed>} */
    private function operationsFixture(): array
    {
        $owner = $this->enroll(AdminRole::Owner);
        $session = $this->login($owner);
        $token = $this->token($session);
        $csrf = (string) $this->payload($session)['csrfToken'];
        $add = function (string $name, array $fields) use ($token, $csrf): int {
            $record = $fields + ['active' => true];
            $response = $this->request('POST', 'operations/records/' . $name, $record, $token, $csrf);
            self::assertSame(201, $response->getStatusCode(), (string) $response->getBody());
            return (int) $this->payload($response)['id'];
        };
        $schedule = [
            'days' => [1, 2, 3, 4, 5, 6, 7], 'open' => '08:00', 'close' => '20:00',
            'breakStart' => null, 'breakEnd' => null, 'closedDates' => [],
        ];
        $staff = $add('staff', ['display_name' => 'Fixture Operations', 'schedule' => $schedule,
            'can_practice' => true, 'can_drive' => true]);
        $van = $add('vans', ['name' => 'Fixture vehicle', 'schedule' => $schedule]);
        $customer = $add('customers', ['display_name' => 'Fixture Customer', 'email' => $owner['email'],
            'phone' => null, 'marketing' => true]);
        $category = $add('categories', ['name' => 'Fixture category']);
        $serviceFields = [
            'category_id' => $category, 'duration_minutes' => 30, 'price_ore' => 10000,
            'vat_basis_points' => null, 'eligible_staff' => [$staff],
        ];
        $service = $add('services', ['name' => '=Fixture treatment', 'kind' => 'treatment'] + $serviceFields);
        $consultation = $add('services', ['name' => 'Fixture consultation', 'kind' => 'consultation'] + $serviceFields);
        $addon = $add('addons', ['name' => 'Fixture extra', 'service_id' => $service,
            'duration_minutes' => 10, 'price_ore' => 500]);
        $add('areas', [
            'name' => 'Fixture Stockholm', 'south' => 59.20, 'north' => 59.44, 'west' => 17.8, 'east' => 18.3,
        ]);
        $data = $this->payload($this->request('GET', 'operations/data', token: $token));
        $policy = $data['policy'];
        $policy['deposit_ore'] = 2500;
        self::assertSame(200, $this->request('PUT', 'operations/policy', $policy, $token, $csrf)->getStatusCode());
        $day = new \DateTimeImmutable('tomorrow', StockholmTime::local())->format('Y-m-d');
        return [
            'token' => $token, 'csrf' => $csrf, 'day' => $day, 'consultation' => $consultation,
            'booking' => [
                'customer_id' => $customer, 'service_id' => $service, 'practitioner_id' => $staff,
                'van_id' => $van, 'driver_id' => $staff, 'address' => 'Fixture stop',
                'latitude' => 59.34, 'longitude' => 18.06, 'starts_at' => $day . 'T10:00',
                'addons' => [$addon], 'request_key' => '10000000-0000-4000-8000-000000000001',
            ],
        ];
    }

    /** @return array{slug: string, email: string, password: string, totp: TOTP} */
    private function enroll(AdminRole $role, bool $withVan = false): array
    {
        $suffix = bin2hex(random_bytes(5));
        $slug = 'demo-admin-' . $suffix;
        $email = $suffix . '@example.test';
        $password = bin2hex(random_bytes(12));
        $this->db->prepare('INSERT INTO organizations (slug, name) VALUES (:slug, :name)')
            ->execute(['slug' => $slug, 'name' => 'Demo Admin ' . $suffix]);
        $id = (int) $this->db->lastInsertId();
        $this->tenants[] = ['id' => $id, 'slug' => $slug, 'email' => $email];
        $this->db->prepare('INSERT INTO staff (organization_id, code, display_name) VALUES (:id, :code, :name)')
            ->execute(['id' => $id, 'code' => 'test-staff', 'name' => 'Test Admin']);
        if ($withVan) {
            $this->db->prepare('INSERT INTO vans (organization_id, code, name) VALUES (:id, :code, :name)')
                ->execute(['id' => $id, 'code' => 'test-van', 'name' => 'Test Van']);
        }

        $totp = (new AdminEnrollment($this->db, $this->secrets))
            ->createDemoAccount($slug, 'test-staff', $email, $role, $password);
        return ['slug' => $slug, 'email' => $email, 'password' => $password, 'totp' => $totp];
    }

    /** @param array{slug: string, email: string, password: string, totp: TOTP} $enrollment */
    private function login(array $enrollment, ?string $code = null): ResponseInterface
    {
        return $this->request('POST', 'session', [
            'organization' => $enrollment['slug'],
            'email' => $enrollment['email'],
            'password' => $enrollment['password'],
            'code' => $code ?? $enrollment['totp']->now(),
        ]);
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, string> $query
     */
    private function request(
        string $method,
        string $path,
        array $body = [],
        string $token = '',
        string $csrf = '',
        string $origin = self::ORIGIN,
        array $query = [],
    ): ResponseInterface {
        $request = new ServerRequest(
            $method,
            '/api/v1/admin/' . $path,
            ['Content-Type' => 'application/json', 'Origin' => $origin, 'X-CSRF-Token' => $csrf],
            json_encode($body, JSON_THROW_ON_ERROR),
        );
        return Application::create()->handle(
            $request->withCookieParams(['bv_admin' => $token])->withQueryParams($query),
        );
    }

    /** @param array<string, string> $body */
    private function mobile(
        string $method,
        array $body = [],
        string $token = '',
        bool $browser = false,
    ): ResponseInterface {
        $headers = ['Content-Type' => 'application/json'];
        if ($token !== '') {
            $headers['Authorization'] = 'Bearer ' . $token;
        }
        if ($browser) {
            $headers['Origin'] = self::ORIGIN;
        }

        return Application::create()->handle(new ServerRequest(
            $method,
            '/api/v1/mobile/session',
            $headers,
            json_encode($body, JSON_THROW_ON_ERROR),
        ));
    }

    /** @return array<string, mixed> */
    private function payload(ResponseInterface $response): array
    {
        return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function token(ResponseInterface $response): string
    {
        preg_match('/^bv_admin=([a-f0-9]{64});/', $response->getHeaderLine('Set-Cookie'), $matches);
        self::assertArrayHasKey(1, $matches);
        return $matches[1];
    }
}
