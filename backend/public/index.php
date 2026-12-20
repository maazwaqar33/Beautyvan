<?php

declare(strict_types=1);

use BeautyVan\Http\Application;
use BeautyVan\Infrastructure\Environment;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7Server\ServerRequestCreator;

require dirname(__DIR__) . '/vendor/autoload.php';

Environment::assertMockEnvironment();
$factory = new Psr17Factory();
$request = (new ServerRequestCreator($factory, $factory, $factory, $factory))->fromGlobals();
Application::create()->run($request);
