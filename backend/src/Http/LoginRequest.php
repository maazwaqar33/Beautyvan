<?php

declare(strict_types=1);

namespace BeautyVan\Http;

use BeautyVan\Identity\AdminAccess;
use BeautyVan\Identity\LoginRateLimited;
use BeautyVan\Identity\SessionAudience;
use Psr\Http\Message\ServerRequestInterface;
use SensitiveParameter;

final readonly class LoginRequest
{
    private function __construct(
        private string $organization,
        private string $email,
        #[SensitiveParameter] private string $password,
        #[SensitiveParameter] private string $code,
    ) {
    }

    public static function parse(ServerRequestInterface $request): self
    {
        $body = JsonRequest::object($request, ['organization', 'email', 'password', 'code']);
        $organization = $body['organization'] ?? null;
        $email = $body['email'] ?? null;
        $password = $body['password'] ?? null;
        $code = $body['code'] ?? null;
        if (
            !is_string($organization) || preg_match('/^[a-z0-9-]{1,80}$/D', $organization) !== 1
            || !is_string($email) || strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || !is_string($password) || strlen($password) < 1 || strlen($password) > 128
            || !is_string($code) || preg_match('/^[0-9]{6}$/D', $code) !== 1
        ) {
            throw new HttpProblem(
                422,
                'invalid_login_fields',
                'Enter a company, a valid email, a password and a code.',
            );
        }

        return new self($organization, strtolower($email), $password, $code);
    }

    public function authenticate(AdminAccess $accounts, SessionAudience $audience): string
    {
        try {
            $token = $accounts->login($this->organization, $this->email, $this->password, $this->code, $audience);
        } catch (LoginRateLimited) {
            throw new HttpProblem(429, 'login_rate_limited', 'Too many sign-in attempts. Try again later.');
        }

        return $token ?? throw new HttpProblem(401, 'invalid_credentials', 'Sign-in failed.');
    }
}
