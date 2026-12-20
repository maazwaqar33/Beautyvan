<?php

declare(strict_types=1);

namespace BeautyVan\Http;

use BeautyVan\Admin\AdminPortal;
use BeautyVan\Identity\AdminAccess;
use BeautyVan\Identity\AdminPrincipal;
use BeautyVan\Identity\AdminRecovery;
use BeautyVan\Identity\AdminSecrets;
use BeautyVan\Identity\SessionAudience;
use BeautyVan\Infrastructure\Database;
use BeautyVan\Operations\Store;
use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;
use Slim\Interfaces\RouteCollectorProxyInterface;

final class AdminRoutes
{
    private const COOKIE = 'bv_admin';
    private ?PDO $db = null;
    private ?AdminAccess $access = null;

    /** @param App<\Psr\Container\ContainerInterface|null> $app */
    public function mount(App $app): void
    {
        $app->group('/api/v1/admin', function (RouteCollectorProxyInterface $group): void {
            $group->post('/session', $this->login(...));
            $group->get('/session', $this->session(...));
            $group->delete('/session', $this->logout(...));
            $group->post('/recovery', $this->requestRecovery(...));
            $group->put('/recovery', $this->completeRecovery(...));
            $group->get('/overview', $this->overview(...));
            $group->get('/appearance', $this->appearance(...));
            $group->put('/appearance', $this->saveAppearance(...));
            (new OperationsRoutes(fn (ServerRequestInterface $request, bool $write): Store => new Store(
                $this->db ??= Database::connect(),
                $write ? $this->authorizeWrite($request) : $this->principal($request),
                $this->access(),
            )))->mount($group);
        });
    }

    private function login(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $this->requireOrigin($request);
        $token = LoginRequest::parse($request)->authenticate($this->access(), SessionAudience::Admin);
        $principal = $this->access()->current($token)
            ?? throw new HttpProblem(401, 'invalid_credentials', 'Sign-in failed.');
        return JsonResponse::write($response, $principal->browserProfile())
            ->withHeader('Set-Cookie', $this->cookie($token));
    }

    private function session(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return JsonResponse::write($response, $this->principal($request)->browserProfile());
    }

    private function logout(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $principal = $this->authorizeWrite($request);
        $this->access()->logout($this->token($request), $principal);
        return $response->withStatus(204)->withHeader('Set-Cookie', $this->cookie('', true));
    }

    private function requestRecovery(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $this->requireOrigin($request);
        $data = JsonRequest::object($request, ['organization', 'email']);
        $organization = $data['organization'] ?? null;
        $email = $data['email'] ?? null;
        if (
            !is_string($organization) || preg_match('/^[a-z0-9-]{1,80}$/D', $organization) !== 1
            || !is_string($email) || strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false
        ) {
            throw new HttpProblem(422, 'invalid_recovery_fields', 'Enter a company and a valid email.');
        }

        $this->recovery()->request($organization, strtolower($email));
        return JsonResponse::write($response->withStatus(202), ['status' => 'accepted']);
    }

    private function completeRecovery(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $this->requireOrigin($request);
        $data = JsonRequest::object($request, ['token', 'password', 'code']);
        $token = $data['token'] ?? null;
        $password = $data['password'] ?? null;
        $code = $data['code'] ?? null;
        if (
            !is_string($token) || preg_match('/^[0-9a-f]{64}$/D', $token) !== 1
            || !is_string($password) || strlen($password) < 12 || strlen($password) > 128
            || !is_string($code) || preg_match('/^[0-9]{6}$/D', $code) !== 1
        ) {
            throw new HttpProblem(
                422,
                'invalid_recovery_fields',
                'Enter a recovery token, a new password and an authenticator code.',
            );
        }

        if (!$this->recovery()->complete($token, $password, $code)) {
            throw new HttpProblem(401, 'recovery_denied', 'The recovery request could not be verified.');
        }

        return $response->withStatus(204)->withHeader('Set-Cookie', $this->cookie('', true));
    }

    private function overview(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $principal = $this->principal($request);
        if ($request->getQueryParams() !== []) {
            throw new HttpProblem(400, 'unsupported_parameters', 'The overview uses the current company.');
        }

        return JsonResponse::write($response, $this->portal()->overview($principal->organizationId));
    }

    private function appearance(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return JsonResponse::write(
            $response,
            $this->portal()->appearance($this->principal($request)->organizationId),
        );
    }

    private function saveAppearance(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $principal = $this->authorizeWrite($request);
        if (!$principal->role->canManageAppearance()) {
            throw new HttpProblem(403, 'forbidden', 'This role cannot publish appearance settings.');
        }

        $body = JsonRequest::object($request, ['palette', 'version']);
        $palette = $body['palette'] ?? null;
        $version = $body['version'] ?? null;
        if (!in_array($palette, ['sage', 'champagne', 'slate'], true) || !is_int($version) || $version < 0) {
            throw new HttpProblem(422, 'invalid_appearance', 'Choose a supported palette and an appearance version.');
        }

        $saved = $this->portal()->publishAppearance(
            $principal->organizationId,
            $principal->accountId,
            $palette,
            $version,
        );
        if ($saved === null) {
            throw new HttpProblem(409, 'appearance_changed', 'Appearance settings changed. Reload and try again.');
        }

        return JsonResponse::write($response, $saved);
    }

    private function principal(ServerRequestInterface $request): AdminPrincipal
    {
        $token = $this->token($request);
        if ($token === '') {
            throw new HttpProblem(401, 'sign_in_required', 'Sign in to continue.');
        }

        return $this->access()->current($token)
            ?? throw new HttpProblem(401, 'sign_in_required', 'Sign in to continue.');
    }

    private function authorizeWrite(ServerRequestInterface $request): AdminPrincipal
    {
        $this->requireOrigin($request);
        $principal = $this->principal($request);
        if (!hash_equals($principal->csrfToken, $request->getHeaderLine('X-CSRF-Token'))) {
            throw new HttpProblem(403, 'invalid_csrf_token', 'Reload the page and try again.');
        }

        return $principal;
    }

    private function requireOrigin(ServerRequestInterface $request): void
    {
        $allowed = getenv('ADMIN_ORIGIN') ?: 'http://127.0.0.1:5173';
        if ($request->getHeaderLine('Origin') !== $allowed) {
            throw new HttpProblem(403, 'origin_denied', 'The request origin is not authorized.');
        }
    }

    private function token(ServerRequestInterface $request): string
    {
        $cookie = $request->getCookieParams()[self::COOKIE] ?? '';
        return is_string($cookie) ? $cookie : '';
    }

    private function cookie(string $token, bool $expired = false): string
    {
        $cookie = self::COOKIE . '=' . $token . '; Path=/api/v1/admin; HttpOnly; SameSite=Strict';
        if (str_starts_with(getenv('ADMIN_ORIGIN') ?: '', 'https://')) {
            $cookie .= '; Secure';
        }
        return $expired ? $cookie . '; Max-Age=0' : $cookie;
    }

    private function access(): AdminAccess
    {
        return $this->access ??= new AdminAccess($this->db ??= Database::connect(), AdminSecrets::fromEnvironment());
    }

    private function portal(): AdminPortal
    {
        return new AdminPortal($this->db ??= Database::connect(), $this->access());
    }

    private function recovery(): AdminRecovery
    {
        return new AdminRecovery($this->db ??= Database::connect(), $this->access(), AdminSecrets::fromEnvironment());
    }
}
