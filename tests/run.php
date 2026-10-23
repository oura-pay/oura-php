<?php

declare(strict_types=1);

// Minimal dependency-free test runner for the webhook verifier.
require __DIR__ . '/../src/OuraError.php';
require __DIR__ . '/../src/Webhooks.php';

use Oura\OuraError;
use Oura\Webhooks;

const SECRET = 'whsec_test_secret_key_123456789';

function sign(string $payload, int $ts, string $secret = SECRET): string
{
    $v1 = hash_hmac('sha256', $ts . '.' . $payload, $secret);
    return "t={$ts},v1={$v1}";
}

$failures = 0;
function check(string $name, bool $cond): void
{
    global $failures;
    if ($cond) {
        echo "  ok   {$name}\n";
    } else {
        echo "  FAIL {$name}\n";
        $failures++;
    }
}

$now = time();

check('accepts valid fresh', Webhooks::verify('{"id":"evt_1"}', sign('{"id":"evt_1"}', $now), SECRET));
check('rejects tampered', !Webhooks::verify('{"id":"evt_1"} ', sign('{"id":"evt_1"}', $now), SECRET));
check('rejects wrong secret', !Webhooks::verify('{}', sign('{}', $now), 'wrong'));
check('rejects expired', !Webhooks::verify('{}', sign('{}', $now - 600), SECRET));
check('rejects malformed', !Webhooks::verify('{}', 'garbage', SECRET));
check('rejects empty header', !Webhooks::verify('{}', '', SECRET));

$event = Webhooks::constructEvent('{"id":"evt_9","type":"payment.failed"}', sign('{"id":"evt_9","type":"payment.failed"}', $now), SECRET);
check('constructEvent parses', $event['id'] === 'evt_9');

$threw = false;
try {
    Webhooks::constructEvent('{}', 't=1,v1=deadbeef', SECRET);
} catch (OuraError $e) {
    $threw = true;
}
check('constructEvent throws on bad sig', $threw);

if ($failures > 0) {
    echo "\n{$failures} test(s) failed\n";
    exit(1);
}
echo "\nAll tests passed\n";
