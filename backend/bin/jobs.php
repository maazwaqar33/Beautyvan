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
        $db->exec(<<<'SQL'
            DELETE FROM admin_sessions WHERE expires_at <= UTC_TIMESTAMP(6)
                OR last_used_at <= UTC_TIMESTAMP(6) - INTERVAL 30 MINUTE
            SQL);
        $db->exec('DELETE FROM admin_login_limits WHERE window_started < UTC_TIMESTAMP(6) - INTERVAL 1 DAY');
        $db->exec('DELETE FROM mobile_sessions WHERE expires_at <= UTC_TIMESTAMP(6)');
        $db->exec('DELETE FROM admin_recovery WHERE expires_at <= UTC_TIMESTAMP(6)');
        $db->exec(<<<'SQL'
            UPDATE mock_notification_inbox SET protected_content = NULL WHERE template = 'admin_password_recovery'
                AND protected_content IS NOT NULL AND recorded_at < UTC_TIMESTAMP(6) - INTERVAL 20 MINUTE
            SQL);
        $db->exec(<<<'SQL'
            UPDATE outbox_jobs SET payload = JSON_REMOVE(payload, '$.protectedContent')
            WHERE kind = 'notify' AND JSON_UNQUOTE(JSON_EXTRACT(payload, '$.template')) = 'admin_password_recovery'
                AND JSON_CONTAINS_PATH(payload, 'one', '$.protectedContent')
                AND available_at < UTC_TIMESTAMP(6) - INTERVAL 20 MINUTE AND state IN ('completed', 'dead')
            SQL);
    } else {
        while ($worker->processNext()) {
            // Drain jobs that are ready now.
        }
    }

    if ($watch) {
        sleep($mode === 'scheduler' ? 15 : 2);
    }
} while ($watch);
