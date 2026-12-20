<?php

declare(strict_types=1);

namespace BeautyVan\Operations;

use RuntimeException;

final class OperationalError extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
