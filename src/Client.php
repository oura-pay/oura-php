<?php

declare(strict_types=1);

namespace Oura;

class Client
{
    private const DEFAULT_BASE_URL = 'https://api.oura.com';
    private const VERSION = '0.1.0';

    private string $apiKey;
    private string $baseUrl;
    private int $timeout;
    private int $maxRetries;
    public Payments $payments;

    /** @param array{base_url?:string,timeout?:int,max_retries?:int} $options */
    public function __construct(string $apiKey, array $options = [])
    {
        if ($apiKey === '') {
            throw new OuraError('VALIDATION_ERROR', 'An Oura API key is required', 0);
        }
        $this->apiKey = $apiKey;
        $base = rtrim($options['base_url'] ?? self::DEFAULT_BASE_URL, '/');
        if (strpos($base, 'https://') !== 0
            && strpos($base, 'http://localhost') !== 0
            && strpos($base, 'http://127.0.0.1') !== 0) {
            throw new OuraError('VALIDATION_ERROR', 'base_url must use https (localhost may use http)', 0);
        }
        $this->baseUrl = $base;
        $this->timeout = $options['timeout'] ?? 30;
        $this->maxRetries = $options['max_retries'] ?? 2;
        $this->payments = new Payments($this);
    }

    /** @return array<string,mixed> */
    public function balance(): array
    {
        return $this->request('GET', '/v1/merchants/me/balance');
    }

    /**
     * @param array<string,scalar|null> $query
     * @param array<string,mixed>|null  $body
     * @return array<string,mixed>
     */
    public function request(string $method, string $path, array $query = [], ?array $body = null, ?string $idempotencyKey = null): array
    {
        $url = $this->baseUrl . $path;
        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        $headers = [
            'Authorization: Bearer ' . $this->apiKey,
            'Accept: application/json',
            'User-Agent: oura-php/' . self::VERSION,
        ];
        $payload = null;
        if ($body !== null) {
            $payload = json_encode($body, JSON_THROW_ON_ERROR);
            $headers[] = 'Content-Type: application/json';
        }
        if ($idempotencyKey !== null) {
            $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
        }

        $lastErr = null;
        for ($attempt = 0; $attempt <= $this->maxRetries; $attempt++) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $this->timeout,
                // TLS verification is mandatory — never disabled.
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            if ($payload !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            }

            $responseBody = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr = curl_error($ch);
            curl_close($ch);

            if ($responseBody === false) {
                $lastErr = new OuraError('CONNECTION_ERROR', $curlErr ?: 'Network error', 0);
                if ($attempt < $this->maxRetries) {
                    usleep(self::backoffMicros($attempt));
                    continue;
                }
                throw $lastErr;
            }

            $decoded = $responseBody === '' ? [] : json_decode((string) $responseBody, true);

            if ($status >= 200 && $status < 300) {
                return is_array($decoded) ? $decoded : [];
            }

            $err = self::toError($status, is_array($decoded) ? $decoded : []);
            if (($status === 429 || $status >= 500) && $attempt < $this->maxRetries) {
                $lastErr = $err;
                usleep(self::backoffMicros($attempt));
                continue;
            }
            throw $err;
        }

        throw $lastErr ?? new OuraError('CONNECTION_ERROR', 'Request failed', 0);
    }

    /** @param array<string,mixed> $decoded */
    private static function toError(int $status, array $decoded): OuraError
    {
        $error = $decoded['error'] ?? [];
        return new OuraError(
            $error['code'] ?? 'INTERNAL',
            $error['message'] ?? "HTTP {$status}",
            $status,
            $error['details'] ?? null
        );
    }

    private static function backoffMicros(int $attempt): int
    {
        return (int) (min(1.0 * (2 ** $attempt), 4.0) * 1_000_000);
    }
}
