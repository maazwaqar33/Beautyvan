<?php

declare(strict_types=1);

namespace BeautyVan\Integration;

interface NotificationDelivery
{
    public function deliver(
        int $organizationId,
        int $jobId,
        string $channel,
        string $template,
        ?string $protectedContent = null,
    ): void;
}
