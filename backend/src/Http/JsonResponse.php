<?php

declare(strict_types=1);

namespace BeautyVan\Http;

use Psr\Http\Message\ResponseInterface;

final class JsonResponse
{
    /** @param array<string, mixed> $payload */
    public static function write(ResponseInterface $response, array $payload): ResponseInterface
    {
        $response->getBody()->write(json_encode($payload, JSON_THROW_ON_ERROR));
        return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
    }
}
