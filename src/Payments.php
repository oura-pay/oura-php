<?php

declare(strict_types=1);

namespace Oura;

class Payments
{
    public function __construct(private Client $client)
    {
    }

    /**
     * Create a payment. Auto-generates a UUIDv4 Idempotency-Key if omitted.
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
            $idempotencyKey ?? self::uuid4()
        );
    }

    /** @return array<string,mixed> */
    public function retrieve(string $id): array
    {
        return $this->client->request('GET', '/v1/payments/' . rawurlencode($id));
    }

    /** @return array<string,mixed> */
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

    /** @return array<string,mixed> */
    public function cancel(string $id): array
    {
        return $this->client->request('POST', '/v1/payments/' . rawurlencode($id) . '/cancel');
    }

    private static function uuid4(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}
