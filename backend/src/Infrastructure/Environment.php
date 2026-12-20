<?php

declare(strict_types=1);

namespace BeautyVan\Infrastructure;

use RuntimeException;

final class Environment
{
    public static function required(string $name): string
    {
        $value = getenv($name);
        if ($value === false || $value === '') {
            throw new RuntimeException('A required setting is missing: ' . $name);
        }

        return $value;
    }

    public static function assertMockEnvironment(): void
    {
        if (
            !in_array(getenv('APP_ENV'), ['local', 'testing'], true)
            || getenv('INTEGRATION_MODE') !== 'mock'
        ) {
            throw new RuntimeException('The development stack requires local or testing mock configuration.');
        }
    }
}
