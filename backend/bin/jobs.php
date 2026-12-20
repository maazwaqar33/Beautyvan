<?php

declare(strict_types=1);

use BeautyVan\Infrastructure\Database;
use BeautyVan\Infrastructure\Environment;
use BeautyVan\Infrastructure\OutboxWorker;
use BeautyVan\Integration\LocalNotificationInbox;

require dirname(__DIR__) . '/vendor/autoload.php';

Environment::assertMockEnvironment();
$mode = $argv[1] ?? '';
if (!in_array($mode, ['worker', 'scheduler', 'inbox'], true)) {
    fwrite(STDERR, "Usage: php bin/jobs.php worker|scheduler|inbox [--watch]\n");
    exit(2);
}

$db = Database::connect();
if ($mode === 'inbox') {
    $inbox = $db->prepare(<<<'SQL'
        SELECT organization_id, job_id, channel, template, recorded_at
        FROM mock_notification_inbox ORDER BY job_id DESC LIMIT 50
        SQL);
    $inbox->execute();
    $messages = $inbox->fetchAll();
    echo json_encode($messages, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
    exit(0);
}

$worker = new OutboxWorker($db, new LocalNotificationInbox($db));
$watch = ($argv[2] ?? '') === '--watch';
do {
    if ($mode === 'scheduler') {
        $worker->releaseExpiredLeases();
    } else {
        while ($worker->processNext()) {
            // Drain jobs that are ready now.
        }
    }

    if ($watch) {
        sleep($mode === 'scheduler' ? 15 : 2);
    }
} while ($watch);
