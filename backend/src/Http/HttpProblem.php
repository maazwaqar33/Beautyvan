<?php

declare(strict_types=1);

namespace BeautyVan\Http;

use RuntimeException;

final class HttpProblem extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }
}
