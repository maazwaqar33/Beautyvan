<?php

declare(strict_types=1);

use BeautyVan\Identity\AdminEnrollment;
use BeautyVan\Identity\AdminRole;
use BeautyVan\Identity\AdminSecrets;
use BeautyVan\Infrastructure\Database;
use BeautyVan\Infrastructure\Environment;

require dirname(__DIR__) . '/vendor/autoload.php';

Environment::assertMockEnvironment();
$arguments = $argv ?? [];
$role = AdminRole::tryFrom($arguments[4] ?? '');
if (count($arguments) !== 5 || $role === null) {
    fwrite(STDERR, "Usage: php bin/create-admin.php <demo-company> <staff-code> <email> <role>\n");
    exit(2);
}

$password = rtrim(stream_get_contents(STDIN, 130) ?: '', "\r\n");
try {
    $enrollment = new AdminEnrollment(Database::connect(), AdminSecrets::fromEnvironment());
    $totp = $enrollment->createDemoAccount(
        $arguments[1],
        $arguments[2],
        strtolower($arguments[3]),
        $role,
        $password,
    );
} catch (InvalidArgumentException $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(2);
} catch (PDOException) {
    fwrite(STDERR, "The account could not be created. Check for an existing enrollment.\n");
    exit(1);
}

echo 'Authenticator setup URI: ', $totp->getProvisioningUri(), PHP_EOL;
