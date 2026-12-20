<?php

declare(strict_types=1);

namespace BeautyVan\Http;

use BeautyVan\Identity\AdminAccess;
use BeautyVan\Identity\AdminSecrets;
use BeautyVan\Identity\MobileAccess;
use BeautyVan\Identity\SessionAudience;
use BeautyVan\Infrastructure\Database;
use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;
use Slim\Interfaces\RouteCollectorProxyInterface;

final class MobileRoutes
{
    private ?PDO $db = null;
    private ?AdminAccess $accounts = null;

    /** @param App<\Psr\Container\ContainerInterface|null> $app */
    public function mount(App $app): void
    {
        $app->group('/api/v1/mobile', function (RouteCollectorProxyInterface $group): void {
            $group->post('/session', $this->login(...));
            $group->get('/session', $this->session(...));
            $group->delete('/session', $this->logout(...));
        });
    }

    private function login(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        if ($request->hasHeader('Origin')) {
            throw new HttpProblem(403, 'origin_denied', 'Use the mobile application to sign in.');
        }
        $token = LoginRequest::parse($request)->authenticate($this->accounts(), SessionAudience::Mobile);
        $user = $this->access()->current($token)
            ?? throw new HttpProblem(401, 'invalid_credentials', 'Sign-in failed.');

        return JsonResponse::write($response, [
            'accessToken' => $token,
            'tokenType' => 'Bearer',
            'expiresIn' => 1200,
        ] + $this->publicProfile($user));
    }

    private function session(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return JsonResponse::write($response, $this->publicProfile($this->principal($this->token($request))));
    }

    private function logout(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $token = $this->token($request);
        $user = $this->principal($token);
        $this->access()->revoke($token, $user['organizationId'], $user['accountId']);
        return $response->withStatus(204);
    }

    /** @return array{organizationId: int, accountId: int, staffId: int, displayName: string, role: string} */
    private function principal(string $token): array
    {
        return $this->access()->current($token)
            ?? throw new HttpProblem(401, 'sign_in_required', 'Sign in to continue.');
    }

    /**
     * @param array{displayName: string, role: string} $user
     * @return array{displayName: string, role: string, scopes: list<string>}
     */
    private function publicProfile(array $user): array
    {
        $scopes = $user['role'] === 'driver'
            ? ['appointments:assigned:read', 'journeys:assigned:write']
            : ['appointments:assigned:read'];
        return ['displayName' => $user['displayName'], 'role' => $user['role'], 'scopes' => $scopes];
    }

    private function token(ServerRequestInterface $request): string
    {
        if (preg_match('/^Bearer ([0-9a-f]{64})$/Di', $request->getHeaderLine('Authorization'), $match) !== 1) {
            throw new HttpProblem(401, 'sign_in_required', 'Sign in to continue.');
        }

        return $match[1];
    }

    private function accounts(): AdminAccess
    {
        return $this->accounts ??= new AdminAccess($this->db ??= Database::connect(), AdminSecrets::fromEnvironment());
    }

    private function access(): MobileAccess
    {
        return new MobileAccess($this->db ??= Database::connect(), $this->accounts());
    }
}
