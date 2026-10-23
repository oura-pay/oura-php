<?php

declare(strict_types=1);

namespace Oura;

final class Webhooks
{
    public const DEFAULT_TOLERANCE_SECONDS = 300;

    /**
     * Returns true only if the signature is valid AND fresh. Uses hash_equals
     * (constant time) and rejects timestamps outside the tolerance window.
     * Fails closed. $payload MUST be the raw request body.
     */
    public static function verify(
        string $payload,
        string $signatureHeader,
        string $secret,
        int $toleranceSeconds = self::DEFAULT_TOLERANCE_SECONDS
    ): bool {
        if ($payload === '' || $signatureHeader === '' || $secret === '') {
            return false;
        }

        $parts = self::parseHeader($signatureHeader);
        $timestamp = isset($parts['t']) ? filter_var($parts['t'], FILTER_VALIDATE_INT) : false;
        $presented = $parts['v1'] ?? '';
        if ($timestamp === false || $timestamp === 0 || $presented === '') {
            return false;
        }

        if (abs(time() - $timestamp) > $toleranceSeconds) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
        return hash_equals($expected, $presented);
    }

    /**
     * Verify and decode a webhook. Throws OuraError on failure.
     *
     * @return array<string,mixed>
     */
    public static function constructEvent(
        string $payload,
        string $signatureHeader,
        string $secret,
        int $toleranceSeconds = self::DEFAULT_TOLERANCE_SECONDS
    ): array {
        if (!self::verify($payload, $signatureHeader, $secret, $toleranceSeconds)) {
            throw new OuraError('INVALID_SIGNATURE', 'Webhook signature verification failed', 400);
        }
        return json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array<string,string> */
    private static function parseHeader(string $header): array
    {
        $parts = [];
        foreach (explode(',', $header) as $segment) {
            if (strpos($segment, '=') !== false) {
                [$key, $value] = explode('=', $segment, 2);
                $parts[trim($key)] = trim($value);
            }
        }
        return $parts;
    }
}
