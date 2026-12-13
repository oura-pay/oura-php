<?php

declare(strict_types=1);

namespace OuraPayment;

final class Returns
{
    public const DEFAULT_TOLERANCE_SECONDS = 600;
    private const FIELDS = ['payment_id', 'status', 'amount', 'currency', 'method', 'reference', 'timestamp'];

    /**
     * Check the signed query parameters OuraPayment adds to your return_url (pass $_GET). The
     * secret is your webhook secret. Only trust `status` when this returns true, and still let
     * the webhook mark the order paid. Find the order by payment_id or reference.
     *
     * @param array<string,mixed> $params
     */
    public static function verify(array $params, string $secret, int $toleranceSeconds = self::DEFAULT_TOLERANCE_SECONDS): bool
    {
        if ($secret === '') {
            return false;
        }
        foreach (array_merge(self::FIELDS, ['signature']) as $key) {
            if (isset($params[$key]) && !is_string($params[$key])) {
                return false; // e.g. ?status[]=...
            }
        }
        $timestamp = filter_var($params['timestamp'] ?? '', FILTER_VALIDATE_INT);
        $signature = $params['signature'] ?? '';
        if ($timestamp === false || $timestamp <= 0 || $signature === '' || abs(time() - $timestamp) > $toleranceSeconds) {
            return false;
        }
        $canonical = implode('|', array_map(static fn (string $k): string => $params[$k] ?? '', self::FIELDS));
        return hash_equals(hash_hmac('sha256', $canonical, $secret), $signature);
    }
}
