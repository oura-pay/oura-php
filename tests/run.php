<?php

declare(strict_types=1);

// Dependency-free test runner: webhooks, return signatures, and the client against a local fake API.
foreach (['OuraError', 'Webhooks', 'Returns', 'Client', 'Payments', 'Refunds'] as $class) {
    require __DIR__ . '/../src/' . $class . '.php';
}

use OuraPayment\Client;
use OuraPayment\OuraError;
use OuraPayment\Returns;
use OuraPayment\Webhooks;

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

// --- Secret rotation: any matching v1 is valid.
$good = explode('v1=', sign('{"id":"evt_2"}', $now))[1];
$other = explode('v1=', sign('{"id":"evt_2"}', $now, 'whsec_other'))[1];
check('rotation: other then good', Webhooks::verify('{"id":"evt_2"}', "t={$now},v1={$other},v1={$good}", SECRET));
check('rotation: good then other', Webhooks::verify('{"id":"evt_2"}', "t={$now},v1={$good},v1={$other}", SECRET));
check('rotation: no match rejected', !Webhooks::verify('{"id":"evt_2"}', "t={$now},v1={$other}", SECRET));

// --- Return URL signature.
function signedReturn(array $over = []): array
{
    $p = array_merge(['payment_id' => 'pay_1', 'status' => 'succeeded', 'amount' => '12550', 'currency' => 'NPR',
        'method' => 'esewa', 'reference' => 'order_42', 'timestamp' => (string) time()], $over);
    $canonical = implode('|', [$p['payment_id'], $p['status'], $p['amount'], $p['currency'], $p['method'] ?? '', $p['reference'] ?? '', $p['timestamp']]);
    $p['signature'] = hash_hmac('sha256', $canonical, SECRET);
    return $p;
}
check('return: fresh and untouched', Returns::verify(signedReturn(), SECRET));
$noRef = signedReturn(['method' => '', 'reference' => '']);
unset($noRef['method'], $noRef['reference']);
check('return: missing method/reference sign as empty', Returns::verify($noRef, SECRET));
check('return: changed status rejected', !Returns::verify(array_merge(signedReturn(), ['status' => 'failed']), SECRET));
check('return: changed amount rejected', !Returns::verify(array_merge(signedReturn(), ['amount' => '100']), SECRET));
check('return: wrong secret rejected', !Returns::verify(signedReturn(), 'whsec_wrong'));
check('return: old timestamp rejected', !Returns::verify(signedReturn(['timestamp' => (string) (time() - 3600)]), SECRET));
check('return: array parameter rejected', !Returns::verify(array_merge(signedReturn(), ['status' => ['succeeded']]), SECRET));

// --- Client against a local fake API (php -S).
$dir = sys_get_temp_dir() . '/ourapayment-php-tests';
@mkdir($dir);
$port = 18000 + random_int(0, 999);
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$port}", __DIR__ . '/fake_api.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) {
    usleep(100000);
}
Client::$backoffScale = 0;
function scenario(array $replies): void
{
    global $dir;
    file_put_contents($dir . '/scenario.json', json_encode(['replies' => $replies]));
    @unlink($dir . '/requests.jsonl');
}
function requests(): array
{
    global $dir;
    return array_map(static fn ($l) => json_decode($l, true), file($dir . '/requests.jsonl') ?: []);
}
$oura = new Client('sk_test_abc', ['base_url' => "http://127.0.0.1:{$port}"]);

scenario([['status' => 201, 'body' => ['id' => 'pay_1']]]);
$p = $oura->payments->create(['amount' => 5000, 'methods' => ['esewa']], 'order-1');
$r = requests()[0];
check('create: returns the payment', $p['id'] === 'pay_1');
check('create: POST /v1/payments with key and Idempotency-Key', $r['method'] === 'POST' && $r['uri'] === '/v1/payments'
    && $r['headers']['authorization'] === 'Bearer sk_test_abc' && $r['headers']['idempotency-key'] === 'order-1');
check('create: user agent', strpos($r['headers']['user-agent'], 'ourapayment-php/') === 0);
check('create: JSON body', json_decode($r['body'], true) === ['amount' => 5000, 'methods' => ['esewa']]);

scenario([['status' => 400, 'headers' => ['x-request-id' => 'req_9'], 'body' => ['error' => ['code' => 'VALIDATION_ERROR', 'message' => 'bad']]]]);
try {
    $oura->payments->retrieve('pay_x');
    check('error: thrown', false);
} catch (OuraError $e) {
    check('error: code, status and request id', $e->errorCode === 'VALIDATION_ERROR' && $e->status === 400 && $e->requestId === 'req_9');
}

scenario([['status' => 503, 'body' => []], ['status' => 200, 'body' => ['data' => [], 'has_more' => false]]]);
$page = $oura->payments->list(5);
check('list: GET retried after 503', $page === ['data' => [], 'has_more' => false] && count(requests()) === 2 && requests()[1]['uri'] === '/v1/payments?limit=5');

scenario([['status' => 503, 'body' => []]]);
try {
    $oura->payments->cancel('pay_1');
} catch (OuraError $e) {
}
check('cancel: not retried (no Idempotency-Key)', count(requests()) === 1);

scenario([['status' => 201, 'body' => ['id' => 'rf_1']], ['status' => 200, 'body' => ['data' => []]]]);
$refund = $oura->refunds->create('pay_1', 1000, 'damaged');
$r = requests()[0];
check('refund: create', $refund['id'] === 'rf_1' && $r['uri'] === '/v1/payments/pay_1/refunds'
    && strlen($r['headers']['idempotency-key']) >= 8 && json_decode($r['body'], true) === ['amount' => 1000, 'reason' => 'damaged']);
check('refund: list', $oura->refunds->list('pay_1') === ['data' => []]);

$threw = false;
try {
    new Client('sk_test_abc', ['base_url' => 'http://api.example.com']);
} catch (OuraError $e) {
    $threw = true;
}
check('plain http refused (except localhost)', $threw);
proc_terminate($server);

if ($failures > 0) {
    echo "\n{$failures} test(s) failed\n";
    exit(1);
}
echo "\nAll tests passed\n";
