<?php

declare(strict_types=1);

namespace OuraPayment;

class Client
{
    private const DEFAULT_BASE_URL = 'https://api.ourapayment.com';
    private const VERSION = '0.1.0';

    private string $apiKey;
    private string $baseUrl;
    private int $timeout;
    private int $maxRetries;
    public Payments $payments;
    public Refunds $refunds;

    /** @param array{base_url?:string,timeout?:int,max_retries?:int} $options */
    public function __construct(string $apiKey, array $options = [])
    {
        if ($apiKey === '') {
            throw new OuraError('VALIDATION_ERROR', 'An API key (sk_test_... or sk_live_...) is required', 0);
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
        $this->refunds = new Refunds($this);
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
            'User-Agent: ourapayment-php/' . self::VERSION,
        ];
        $payload = null;
        if ($body !== null) {
            $payload = json_encode($body, JSON_THROW_ON_ERROR);
            $headers[] = 'Content-Type: application/json';
        }
        if ($idempotencyKey !== null) {
            $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
        }

        // Retrying is safe only when the server can tell a retry from a new request.
        $retryable = $method === 'GET' || $idempotencyKey !== null;
        $lastErr = null;
        for ($attempt = 0; $attempt <= $this->maxRetries; $attempt++) {
            $requestId = null;
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $this->timeout,
                // TLS verification is mandatory — never disabled.
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$requestId): int {
                    if (stripos($line, 'x-request-id:') === 0) {
                        $requestId = trim(substr($line, 13));
                    }
                    return strlen($line);
                },
            ]);
            if ($payload !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            }

            $responseBody = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr = curl_error($ch);
            if (PHP_VERSION_ID < 80000) {
                curl_close($ch); // a no-op since PHP 8, deprecated in 8.5
            }

            if ($responseBody === false) {
                $lastErr = new OuraError('CONNECTION_ERROR', $curlErr ?: 'Network error', 0);
                if ($retryable && $attempt < $this->maxRetries) {
                    usleep(self::backoffMicros($attempt));
                    continue;
                }
                throw $lastErr;
            }

            $decoded = $responseBody === '' ? [] : json_decode((string) $responseBody, true);

            if ($status >= 200 && $status < 300) {
                return is_array($decoded) ? $decoded : [];
            }

            $err = self::toError($status, is_array($decoded) ? $decoded : [], $requestId);
            if ($retryable && ($status === 429 || $status >= 500) && $attempt < $this->maxRetries) {
                $lastErr = $err;
                usleep(self::backoffMicros($attempt));
                continue;
            }
            throw $err;
        }

        throw $lastErr ?? new OuraError('CONNECTION_ERROR', 'Request failed', 0);
    }

    /** @param array<string,mixed> $decoded */
    private static function toError(int $status, array $decoded, ?string $requestId): OuraError
    {
        $error = $decoded['error'] ?? [];
        return new OuraError(
            $error['code'] ?? 'INTERNAL',
            $error['message'] ?? "HTTP {$status}",
            $status,
            $error['details'] ?? null,
            $requestId
        );
    }

    /** A random UUIDv4, used as the Idempotency-Key when the caller gives none. */
    public static function uuid4(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    public static int $backoffScale = 1; // tests set 0

    private static function backoffMicros(int $attempt): int
    {
        return (int) (min(1.0 * (2 ** $attempt), 4.0) * 1_000_000) * self::$backoffScale;
    }
}
