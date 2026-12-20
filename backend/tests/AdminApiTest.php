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
                'mock_notification_inbox', 'outbox_jobs', 'admin_recovery', 'admin_accounts', 'vans', 'staff',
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
     * @param array<string, string|int> $body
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
