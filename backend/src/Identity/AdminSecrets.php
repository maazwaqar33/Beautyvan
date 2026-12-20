<?php

declare(strict_types=1);

namespace BeautyVan\Identity;

use BeautyVan\Infrastructure\Environment;
use RuntimeException;
use SensitiveParameter;

final readonly class AdminSecrets
{
    public function __construct(#[SensitiveParameter] private string $key)
    {
        if (strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('Invalid admin encryption key configuration.');
        }
    }

    public static function fromEnvironment(): self
    {
        $key = Environment::required('ADMIN_SECRET_KEY');
        if (preg_match('/^[a-f0-9]{64}$/Di', $key) !== 1) {
            throw new RuntimeException('Invalid admin encryption key configuration.');
        }

        return new self(sodium_hex2bin($key));
    }

    public function encrypt(#[SensitiveParameter] string $secret): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return $nonce . sodium_crypto_secretbox($secret, $nonce, $this->key);
    }

    /** @return non-empty-string */
    public function decrypt(#[SensitiveParameter] string $encrypted): string
    {
        $nonce = substr($encrypted, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $secret = sodium_crypto_secretbox_open(
            substr($encrypted, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $nonce,
            $this->key,
        );
        if ($secret === false || $secret === '') {
            throw new RuntimeException('Could not read the admin MFA enrollment.');
        }

        return $secret;
    }

    public function loginBucket(string $organization, string $email, string $purpose = 'sign-in'): string
    {
        return hash_hmac('sha256', 'admin-' . $purpose . "\0" . $organization . "\0" . $email, $this->key);
    }
}
