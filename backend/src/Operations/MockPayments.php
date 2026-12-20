<?php

declare(strict_types=1);

namespace BeautyVan\Operations;

final readonly class MockPayments
{
    public function __construct(private Store $store, private Appointments $appointments)
    {
    }

    public function register(int $id, string $operation, string $channel): void
    {
        $this->store->write(function () use ($id, $operation, $channel): void {
            $booking = $this->appointments->get($id);
            $payment = $this->store->row(<<<'SQL'
                SELECT operation, channel, amount_ore FROM mock_payments
                WHERE organization_id = :tenant AND appointment_id = :id ORDER BY id DESC LIMIT 1
                SQL, ['id' => $id]);
            $previous = $payment['operation'] ?? null;
            $previousChannel = $payment['channel'] ?? null;
            if ($previous === $operation && $previousChannel === $channel) {
                return;
            }
            $valid = match ($operation) {
                'paid' => in_array($previous, [null, 'declined'], true),
                'declined' => $previous === null,
                'refunded' => $previous === 'paid' && $previousChannel === $channel,
                default => false,
            };
            $open = in_array($booking['status'], ['scheduled', 'on_the_way', 'arrived'], true);
            if (!$valid || (int) $booking['deposit_ore'] === 0 || ($operation !== 'refunded' && !$open)) {
                throw new OperationalError('conflict', 'Testbetalningen är inte tillåten för den aktuella bokningen.');
            }
            $this->store->query(<<<'SQL'
                INSERT INTO mock_payments (organization_id, appointment_id, operation, channel, amount_ore)
                VALUES (:tenant, :id, :operation, :channel, :amount)
                SQL, ['id' => $id, 'operation' => $operation, 'channel' => $channel,
                'amount' => $operation === 'refunded' ? (int) ($payment['amount_ore'] ?? 0)
                    : (int) $booking['deposit_ore']]);
            $this->appointments->event($id, 'mock_payment_' . $operation);
        });
    }
}
