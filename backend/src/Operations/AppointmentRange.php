<?php

declare(strict_types=1);

namespace BeautyVan\Operations;

use DateTimeImmutable;

final readonly class AppointmentRange
{
    public DateTimeImmutable $first;
    public DateTimeImmutable $afterLast;

    public function __construct(string $first, string $last)
    {
        $this->first = StockholmTime::date($first);
        $this->afterLast = StockholmTime::date($last)->modify('+1 day');
        $days = (int) $this->first->diff($this->afterLast)->format('%r%a');
        if ($days < 1 || $days > 93) {
            throw new OperationalError('invalid_input', 'Välj ett datumintervall på högst 93 dagar.');
        }
    }

    /** @return array{first: string, last: string} */
    public function bindings(): array
    {
        return ['first' => StockholmTime::sql($this->first), 'last' => StockholmTime::sql($this->afterLast)];
    }
}
