# ourapayment/ourapayment-php

PHP SDK for [OuraPayment](https://ourapayment.com): take eSewa, Khalti and Fonepay payments in Nepal with
one integration. Server-side: it holds your secret key. Works with plain PHP, Laravel, Symfony and others.

```bash
composer require ourapayment/ourapayment-php
```

Needs PHP 7.4 or later with the curl and json extensions.

## Take a payment

```php
use OuraPayment\Client;

$oura = new Client(getenv('OURA_SECRET_KEY')); // sk_test_... or sk_live_...

$payment = $oura->payments->create([
    'amount'     => 125050, // paisa: NPR 1,250.50
    'methods'    => ['esewa', 'khalti', 'fonepay'],
    'reference'  => 'order_1234',
    'return_url' => 'https://shop.example.com/oura/return.php',
], 'order_1234'); // optional Idempotency-Key: makes a retry return the same payment

header('Location: ' . $payment['checkout_url']);
```

Checkout shows only the methods your account can take right now. Through `khalti` the customer can also
pay with connectIPS, mobile banking or a card.

Other calls:

```php
$oura->payments->retrieve('pay_...');
$oura->payments->list(20, 'pay_...');  // ['data' => [...], 'has_more' => bool]
$oura->payments->cancel('pay_...');    // only while not paid

$oura->refunds->create('pay_...', 5000, 'damaged item');
$oura->refunds->list('pay_...');       // ['data' => [...]]
```

## Confirm the payment with the webhook

The webhook is the reliable confirmation: it arrives even if the customer closes the browser. Verify it
against the **raw** request body.

```php
use OuraPayment\OuraError;
use OuraPayment\Webhooks;

$raw = file_get_contents('php://input');
try {
    $event = Webhooks::constructEvent($raw, $_SERVER['HTTP_X_OURA_SIGNATURE'] ?? '', getenv('OURA_WEBHOOK_SECRET'));
} catch (OuraError $e) {
    http_response_code(400);
    exit;
}
if ($event['type'] === 'payment.succeeded') {
    // Mark the order $event['data']['reference'] as paid, once. Check $event['data']['amount'].
}
http_response_code(200);
```

Event types: `payment.succeeded`, `payment.failed`, `payment.expired`, `payment.cancelled`, and for refunds
`refund.succeeded`, `refund.failed` and `refund.manual_required` (eSewa and Fonepay: finish it in their portal).

## Check the return URL

When the customer comes back, OuraPayment adds signed parameters to your `return_url`. Check them before you
show "paid", and find the order by `payment_id` or `reference`, never by a parameter you added yourself.

```php
use OuraPayment\Returns;

if (!Returns::verify($_GET, getenv('OURA_WEBHOOK_SECRET'))) {
    http_response_code(400);
    exit('Invalid return');
}
// $_GET['status'] is now trustworthy for display. The webhook still marks the order paid.
```

## Errors

Every failed call throws `OuraPayment\OuraError` with `errorCode` (for example `VALIDATION_ERROR`,
`UNAUTHORIZED`, `CONFLICT`, `RATE_LIMITED`), `status`, `getMessage()` and `requestId`. Reads and calls with an
Idempotency-Key are retried twice on network errors, 429 and 5xx.

```php
new Client($key, ['base_url' => 'https://api.ourapayment.com', 'timeout' => 30, 'max_retries' => 2]);
```

## Development

```bash
php tests/run.php
```

## Links

* Docs: <https://docs.ourapayment.com/sdks/php/>
* API reference: <https://docs.ourapayment.com/api/>
* Report a security issue: security@ourapayment.com

MIT licensed. Contributions are welcome.
