<?php

declare(strict_types=1);

namespace OuraPayment;

class Payments
{
    private Client $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /**
     * Create a payment, then send the customer to its checkout_url.
     * $params: amount (paisa), methods (esewa, khalti, fonepay) and optional currency, reference,
     * description, metadata, return_url, expires_in. A random Idempotency-Key is generated if you
     * don't pass one (e.g. your order ID).
     *
     * @param array<string,mixed> $params
     * @return array<string,mixed>
     */
    public function create(array $params, ?string $idempotencyKey = null): array
    {
        return $this->client->request(
            'POST',
            '/v1/payments',
            [],
            $params,
            $idempotencyKey ?? Client::uuid4()
        );
    }

    /** @return array<string,mixed> */
    public function retrieve(string $id): array
    {
        return $this->client->request('GET', '/v1/payments/' . rawurlencode($id));
    }

    /**
     * One page: ['data' => [...], 'has_more' => bool]. Pass the last ID as $startingAfter.
     *
     * @return array<string,mixed>
     */
    public function list(?int $limit = null, ?string $startingAfter = null): array
    {
        $query = [];
        if ($limit !== null) {
            $query['limit'] = $limit;
        }
        if ($startingAfter !== null) {
            $query['starting_after'] = $startingAfter;
        }
        return $this->client->request('GET', '/v1/payments', $query);
    }

    /**
     * Cancel a payment that is not paid yet (status created or pending).
     *
     * @return array<string,mixed>
     */
    public function cancel(string $id): array
    {
        return $this->client->request('POST', '/v1/payments/' . rawurlencode($id) . '/cancel');
    }
}
