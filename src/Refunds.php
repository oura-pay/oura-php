<?php

declare(strict_types=1);

namespace OuraPayment;

class Refunds
{
    private Client $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /**
     * Refund part or all of a succeeded payment (amount in paisa).
     *
     * @return array<string,mixed>
     */
    public function create(string $paymentId, int $amount, ?string $reason = null, ?string $idempotencyKey = null): array
    {
        $body = ['amount' => $amount];
        if ($reason !== null) {
            $body['reason'] = $reason;
        }
        return $this->client->request(
            'POST',
            '/v1/payments/' . rawurlencode($paymentId) . '/refunds',
            [],
            $body,
            $idempotencyKey ?? Client::uuid4()
        );
    }

    /** @return array<string,mixed> ['data' => [...]] */
    public function list(string $paymentId): array
    {
        return $this->client->request('GET', '/v1/payments/' . rawurlencode($paymentId) . '/refunds');
    }
}
