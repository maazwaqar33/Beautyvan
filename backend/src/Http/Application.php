<?php

declare(strict_types=1);

namespace BeautyVan\Http;

use BeautyVan\Operations\OperationalError;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\App;
use Slim\Exception\HttpMethodNotAllowedException;
use Slim\Exception\HttpNotFoundException;
use Slim\Factory\AppFactory;
use Throwable;

final class Application
{
    /**
     * @return App<\Psr\Container\ContainerInterface|null>
     */
    public static function create(): App
    {
        $factory = new Psr17Factory();
        $app = AppFactory::create($factory);

        $app->get('/api/v1/health', static function (
            ServerRequestInterface $request,
            ResponseInterface $response,
        ): ResponseInterface {
            return JsonResponse::write($response, ['status' => 'ok']);
        });
        (new AdminRoutes())->mount($app);
        (new MobileRoutes())->mount($app);

        $app->addRoutingMiddleware();
        $errors = $app->addErrorMiddleware(false, false, false);
        $errors->setDefaultErrorHandler(static function (
            ServerRequestInterface $request,
            Throwable $error,
        ) use ($factory): ResponseInterface {
            [$status, $code, $message] = match (true) {
                $error instanceof OperationalError => [
                    match ($error->reason) {
                        'missing' => 404,
                        'forbidden' => 403,
                        'conflict', 'unavailable' => 409,
                        default => 422,
                    },
                    $error->reason,
                    $error->getMessage(),
                ],
                $error instanceof HttpProblem => [$error->status, $error->errorCode, $error->getMessage()],
                $error instanceof HttpNotFoundException => [404, 'not_found', 'Route not found.'],
                $error instanceof HttpMethodNotAllowedException => [405, 'method_not_allowed', 'Unsupported method.'],
                default => [500, 'internal_error', 'An internal error occurred.'],
            };

            $response = $factory->createResponse($status);
            if ($error instanceof HttpMethodNotAllowedException) {
                $response = $response->withHeader('Allow', implode(', ', $error->getAllowedMethods()));
            }
            if ($status === 429) {
                $response = $response->withHeader('Retry-After', '600');
            }
            if ($status === 500) {
                error_log('Beauty Van API internal error, request ' . (string) $request->getAttribute('requestId'));
            }

            return JsonResponse::write($response, [
                'code' => $code,
                'message' => $message,
                'requestId' => (string) $request->getAttribute('requestId'),
            ]);
        });
        $app->add(static function (
            ServerRequestInterface $request,
            RequestHandlerInterface $handler,
        ): ResponseInterface {
            $requestId = bin2hex(random_bytes(16));
            return $handler->handle($request->withAttribute('requestId', $requestId))
                ->withHeader('X-Request-Id', $requestId)
                ->withHeader('X-Content-Type-Options', 'nosniff')
                ->withHeader('Cache-Control', 'no-store')
                ->withHeader('Referrer-Policy', 'no-referrer')
                ->withHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
        });

        return $app;
    }
}
