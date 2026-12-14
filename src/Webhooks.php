<?php

declare(strict_types=1);

namespace OuraPayment;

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

        [$rawTimestamp, $signatures] = self::parseHeader($signatureHeader);
        $timestamp = filter_var($rawTimestamp, FILTER_VALIDATE_INT);
        if ($timestamp === false || $timestamp === 0 || $signatures === []) {
            return false;
        }

        if (abs(time() - $timestamp) > $toleranceSeconds) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }
        return false;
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

    /**
     * `t=<unix>,v1=<hex>[,v1=<hex>...]`: one v1 per secret while a secret is being rotated.
     *
     * @return array{0:string,1:list<string>}
     */
    private static function parseHeader(string $header): array
    {
        $timestamp = '';
        $signatures = [];
        foreach (explode(',', $header) as $segment) {
            if (strpos($segment, '=') !== false) {
                [$key, $value] = explode('=', $segment, 2);
                $key = trim($key);
                $value = trim($value);
                if ($key === 't') {
                    $timestamp = $value;
                } elseif ($key === 'v1' && $value !== '') {
                    $signatures[] = $value;
                }
            }
        }
        return [$timestamp, $signatures];
    }
}
