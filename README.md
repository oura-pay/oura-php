# oura/oura (PHP)

Official Oura payment gateway SDK for PHP (7.4+). Server-side — holds your secret
key. Works with plain PHP, Laravel, Symfony, etc.

```bash
composer require oura/oura
```

## Accept a payment

```php
use Oura\Client;

$oura = new Client('sk_live_...'); // or ['base_url' => 'http://localhost:8080'] in dev

$payment = $oura->payments->create([
    'amount'     => 1000,                       // paisa -> NPR 10.00
    'methods'    => ['esewa', 'khalti', 'ime'],
    'return_url' => 'https://shop.example.com/return',
]);

header('Location: ' . $payment['checkout_url']); // Oura's hosted checkout
```

An `Idempotency-Key` is generated automatically; pass your own for safety:

```php
$oura->payments->create($params, "order_{$orderId}");
```

Other calls:

```php
$oura->payments->retrieve('pay_123');
$oura->payments->list(20, 'pay_123');
$oura->payments->cancel('pay_123');
$oura->balance();
```

## Verify webhooks

```php
use Oura\Webhooks;
use Oura\OuraError;

$raw = file_get_contents('php://input');                 // RAW body
$sig = $_SERVER['HTTP_X_OURA_SIGNATURE'] ?? '';

try {
    $event = Webhooks::constructEvent($raw, $sig, getenv('OURA_WEBHOOK_SECRET'));
} catch (OuraError $e) {
    http_response_code(400);
    exit;
}
if ($event['type'] === 'payment.succeeded') {
    // fulfil order — $event['data']['payment_id']
}
http_response_code(200);
```

`Webhooks::verify($raw, $header, $secret, 300)` returns a bool. Both use
`hash_equals` and reject stale timestamps.

## Errors

```php
use Oura\OuraError;

try {
    $oura->payments->create(['amount' => -1, 'methods' => ['esewa']]);
} catch (OuraError $e) {
    echo $e->errorCode . ' ' . $e->status . ' ' . $e->getMessage();
}
```

## Test

```bash
composer test   # or: php tests/run.php
```
