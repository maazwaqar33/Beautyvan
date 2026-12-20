<?php

declare(strict_types=1);

namespace BeautyVan\Tests;

use BeautyVan\Http\Application;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;

final class HttpTest extends TestCase
{
    public function testHealthIsPublicAndReturnsOnlyStatus(): void
    {
        $response = Application::create()->handle(new ServerRequest('GET', '/api/v1/health'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('{"status":"ok"}', (string) $response->getBody());
    }

    public function testUnregisteredRouteReturnsSafeErrorWithMatchingRequestId(): void
    {
        $response = Application::create()->handle(new ServerRequest('GET', '/api/v1/admin/customers'));
        $data = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('not_found', $data['code']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $data['requestId']);
        self::assertSame($data['requestId'], $response->getHeaderLine('X-Request-Id'));
    }

    public function testUnsupportedMethodReturnsAllowedMethods(): void
    {
        $response = Application::create()->handle(new ServerRequest('POST', '/api/v1/health'));

        self::assertSame(405, $response->getStatusCode());
        self::assertStringContainsString('GET', $response->getHeaderLine('Allow'));
    }
}
