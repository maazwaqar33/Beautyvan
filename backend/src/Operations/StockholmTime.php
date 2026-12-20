<?php

declare(strict_types=1);

namespace BeautyVan\Operations;

use DateTimeImmutable;
use DateTimeZone;

final class StockholmTime
{
    public static function local(): DateTimeZone
    {
        return new DateTimeZone('Europe/Stockholm');
    }

    public static function utc(): DateTimeZone
    {
        return new DateTimeZone('UTC');
    }

    public static function date(string $date): DateTimeImmutable
    {
        $value = DateTimeImmutable::createFromFormat('!Y-m-d', $date, self::local());
        if (!$value || $value->format('Y-m-d') !== $date) {
            throw new OperationalError('invalid_input', 'Välj ett giltigt datum.');
        }
        return $value;
    }

    public static function appointment(string $value): DateTimeImmutable
    {
        $time = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, self::local());
        if (!$time || $time->format('Y-m-d\TH:i') !== $value) {
            throw new OperationalError('invalid_input', 'Välj en giltig lokal tid.');
        }
        if (
            $time->setTimestamp($time->getTimestamp() - 3600)->format('Y-m-d\TH:i') === $value
            || $time->setTimestamp($time->getTimestamp() + 3600)->format('Y-m-d\TH:i') === $value
        ) {
            throw new OperationalError('invalid_input', 'Välj en entydig tid vid övergången till vintertid.');
        }
        return $time->setTimezone(self::utc());
    }

    public static function sql(DateTimeImmutable $value): string
    {
        return $value->setTimezone(self::utc())->format('Y-m-d H:i:s');
    }
}
