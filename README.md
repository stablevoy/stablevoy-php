# Stablevoy PHP SDK

[![CI](https://github.com/stablevoy/stablevoy-php/actions/workflows/ci.yml/badge.svg)](https://github.com/stablevoy/stablevoy-php/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/stablevoy/stablevoy-php)](https://packagist.org/packages/stablevoy/stablevoy-php)

PHP client for [Stablevoy](https://stablevoy.com), the non-custodial gateway for USDT and USDC payments. Customers pay on chain and the money goes straight to your own wallet: USDC on Base, USDC and USDT on Arbitrum, Optimism, Polygon, BNB Chain and Avalanche, and USDT (TRC20) on Tron with no fee.

The library creates invoices, reads them, and verifies the signed webhooks that tell your shop an order is paid. It talks to the API over ext-curl, or over any PSR-18 HTTP client you pass, and needs PHP 8.1 or newer.

## Install

```bash
composer require stablevoy/stablevoy-php
```

The library needs PSR-17 HTTP message factories. Projects with Guzzle or Symfony already have them; otherwise add `composer require nyholm/psr7`.

## Create an invoice and send the buyer to pay

Create an API key for your store in the [Stablevoy dashboard](https://stablevoy.com/app/).

```php
use Stablevoy\Client;
use Stablevoy\Model\CreateInvoice;

$stablevoy = Client::create($_ENV['STABLEVOY_API_KEY']);

$created = $stablevoy->invoices()->create(
    new CreateInvoice(
        amountUsdCents: 2599,                 // $25.99
        externalReference: 'order-1042',      // your order id, sent back in webhooks
        returnUrl: 'https://shop.example/orders/1042',
    ),
    idempotencyKey: 'order-1042',             // a retry returns the same invoice, never a second one
);

header('Location: ' . $created->checkoutUrl);
```

The buyer has the store's payment window to pay, or the platform default when the store sets none (`$stablevoy->platform()->limits()` gives it and the bounds). Pass `expiresInMinutes` (15 to 10080, that is 7 days) to set it for one invoice, for example a day or more for an invoice you send by email.

The buyer pays on the hosted payment page. Read an invoice at any time with `$stablevoy->invoices()->get($id)`, or list them:

```php
foreach ($stablevoy->invoices()->all(status: 'paid') as $invoice) {
    echo $invoice->externalReference, ' ', $invoice->amountUsdCents, PHP_EOL;
}
```

Narrow the list by source, created days (UTC, both ends included) or a search by invoice id or the start of your order reference. Each invoice says where it came from:

```php
use Stablevoy\Model\InvoiceFilter;
use Stablevoy\Model\InvoiceSource;

$filter = new InvoiceFilter(source: InvoiceSource::PAYMENT_LINK, createdFrom: '2026-11-01', createdTo: '2026-11-30');
foreach ($stablevoy->invoices()->all(filter: $filter) as $invoice) {
    echo $invoice->id, ' ', $invoice->source->kind, PHP_EOL;
}
```

## Confirm the payout wallet in the payment link

Put the payout wallets your shop confirmed into the payment link, and the Stablevoy payment page refuses any other wallet, even one a compromised server would name. Save the wallets when the merchant confirms them in your shop; never take them from an API answer or a webhook.

```php
use Stablevoy\Checkout\CheckoutLink;
use Stablevoy\Checkout\PayoutAnchor;
use Stablevoy\Exception\PayoutMismatchException;

$anchor = new PayoutAnchor(evm: $confirmedEvmWallet, tron: $confirmedTronWallet);
try {
    $link = (new CheckoutLink())->for($created, $anchor);
    if ($link->mismatchedNetworks !== []) {
        // The payout wallet changed for these networks: ask the merchant to confirm the new one.
    }
    header('Location: ' . $link->url);
} catch (PayoutMismatchException $e) {
    // No network pays to a confirmed wallet: do not send the buyer, tell the merchant.
}
```

When the merchant changes a payout wallet, every store using it gets a `store.payout_changed` webhook: show the merchant the new wallet and save it only after they confirm it in your shop.

## Prices in your own currency

A shop that prices in EUR, GBP, JPY or another supported currency sends the price as it is, in the smallest unit of the currency, instead of `amountUsdCents`:

```php
$created = $stablevoy->invoices()->create(CreateInvoice::inCurrency(4999, 'EUR', 'order-1043')); // 49.99 EUR

$created->invoice->amountUsdCents; // the price converted once, at creation, rounded up to the cent
$created->invoice->pricing;        // InvoicePricing: currency, amount, exponent, usdPerUnit '1.0992', rateSource 'ecb', rateAt
```

The buyer pays USDC or USDT for `amountUsdCents`; the rate is kept with the invoice and sent in every webhook. `pricing` is null on an invoice priced in USD. `$stablevoy->currencies()->list()` gives the supported currencies with their exponent and the market rate (ECB reference rates, checked against Coinbase); `$stablevoy->currencies()->forStore($storeId)` adds the store's own fixed rates, set in the dashboard, and `effective`, the rate an invoice would use now. With no usable rate the API refuses the invoice with `ApiException::EXCHANGE_RATE_UNAVAILABLE`.

A currency that is not in the list, such as the coins of a game or TZS, is added by the store in the dashboard (Settings, Invoices) with its code, decimals and price in US dollars. After that its code works like any other, in invoices, subscriptions and refunds:

```php
$stablevoy->invoices()->create(CreateInvoice::inCurrency(500, 'COINS', 'order-1044')); // 500 COINS at 0.01 USD is 5.00 USD
```

`currencies()->forStore($storeId)` returns it with `custom` true and the `name` the store gave it. A code the store has not added is refused with `ApiException::CURRENCY_NOT_SUPPORTED`.

To check a cart total against the store's invoice range before creating the invoice, convert it the way the API does:

```php
$eur = null;
foreach ($stablevoy->currencies()->forStore($storeId) as $currency) {
    if ($currency->code === 'EUR') {
        $eur = $currency;
    }
}
$cents = $eur?->estimateUsdCents(4999);
if ($cents === null || !$store->invoiceRange->contains($cents)) {
    // No usable rate now, or outside the amounts the store accepts: hide the payment method for this order.
}
```

`estimateUsdCents()` uses exact integer math (no bcmath or gmp needed) and rounds up to the cent, so at the rate in `effective` it gives the API's amount exactly; it returns null when `effective` is null. The API still converts the real price when it creates the invoice, and the rate may have moved by then.

## Subscriptions

A subscription bills a fixed price every period by invoice: when a period starts the API creates its invoice and sends `subscription.invoice_created`, and your shop sends the buyer the payment link. Nothing is taken from the buyer's wallet on its own. The price is in USD cents or, as for invoices, in another currency (`CreateSubscription::inCurrency()`), converted when each period invoice is created.

```php
use Stablevoy\Checkout\CheckoutLink;
use Stablevoy\Model\CreateSubscription;
use Stablevoy\Model\SubscriptionInterval;

$created = $stablevoy->subscriptions()->create(
    new CreateSubscription(1999, SubscriptionInterval::MONTH, externalReference: 'customer-77-gold'),
    "subscription-order-$orderId",
);
if ($created->invoice !== null) {
    // A subscription that starts now carries its first invoice, which gets no subscription.invoice_created event.
    $link = (new CheckoutLink())->for($created->invoice, $anchor);
}
```

Take the idempotency key from the order that started this subscription, not from the customer: a key used before returns the subscription it made, also a cancelled one, so a customer who comes back would get no new one.

Also `intervalCount` (every 2 weeks), `startsAt` (a later start, up to a year ahead; the first invoice then comes with the event), `endsAfter` (a number of periods) or `endsAt`, `paymentWindowMinutes` (how long each period invoice stays payable, shorter than one period) and `returnUrl`. Read one with `$stablevoy->subscriptions()->get($id)`, which gives the subscription and its last 24 `periods` with their invoices, or walk them with `$stablevoy->subscriptions()->all(new SubscriptionFilter($status, $externalReference, $createdFrom))`.

When a period goes unpaid (its invoice expired, or no invoice could be made within 24 hours) the subscription becomes `past_due` and the API makes a second invoice for that period. Paid in time, it is `active` again; otherwise it is cancelled with `cancelReason` `payment_failed`. The events all carry `$event->subscription`:

- `subscription.invoice_created` and `subscription.past_due`: the period invoice in `$event->invoice` and its `$event->checkoutUrl`; build the link with `(new CheckoutLink())->forEvent($event, $anchor)`. A `past_due` whose invoice could not be made has `$event->invoice` null and the reason in `$event->failure`.
- `subscription.invoice_failed`: the invoice of a period could not be made; `$event->failure` has the `reason`, `message`, `nextAttemptAt` and `givesUpAt`.
- `subscription.recovered` (paid while past due), `subscription.cancelled` and `subscription.ended` (the last period is over).

```php
use Stablevoy\Model\SubscriptionEventType;

if (in_array($event->type, [SubscriptionEventType::INVOICE_CREATED, SubscriptionEventType::PAST_DUE], true) && $event->invoice !== null) {
    $link = (new CheckoutLink())->forEvent($event, $anchor);
    // Send $link->url to the customer $event->subscription?->externalReference.
}
```

Payments of period invoices come as the usual `invoice.*` events; their `$invoice->source` has `kind` `subscription`, the `subscriptionId`, `periodIndex` and `periodAttempt` (1, or 2 for the past-due invoice).

Cancelling needs an explicit choice, there is no default:

```php
$stablevoy->subscriptions()->cancel($id, atPeriodEnd: true);  // no further period; the current invoice can still be paid
$stablevoy->subscriptions()->cancel($id, atPeriodEnd: false); // now, with its open invoices
```

The API refuses with these codes in `ApiException::$errorCode`: `subscription_not_cancellable` (already cancelled or ended), `invalid_interval`, `invalid_subscription_start`, `invalid_subscription_end`, `invalid_payment_window`, `invalid_price` and `subscriptions_unavailable_with_plugin` (the store is connected to a WooCommerce, Easy Digital Downloads or WHMCS plugin, which does not handle subscriptions yet: use a separate store whose webhooks go to your own code).

## Cancel an unpaid invoice

When the order is cancelled before the buyer pays, cancel its invoice. The payment page then tells the buyer not to pay, and the webhook `invoice.cancelled` is sent. Cancelling it again returns it unchanged.

```php
use Stablevoy\Exception\ApiException;

try {
    $invoice = $stablevoy->invoices()->cancel($invoiceId);
} catch (ApiException $e) {
    if ($e->errorCode !== ApiException::INVOICE_NOT_CANCELLABLE) {
        throw $e;
    }
    // A payment has already been seen on chain: fulfil or refund the order instead.
}
```

Money that still arrives after a cancel reaches your payout wallet as always and makes the invoice `paid_late`.

A store can have up to 1,000 invoices awaiting payment at once; over that `create()` fails with `ApiException::OPEN_INVOICE_LIMIT_REACHED`, so cancel the ones you no longer need. `$stablevoy->platform()->limits()` gives this and the other per-store limits.

## Refund a payment

Refund an invoice in full or in part. Stablevoy never holds the money, so a refund is a request: the buyer names a wallet on a refund page (or you pass one you already know), and you send the stablecoins from your payout wallet. Stablevoy sees the transfer on chain and marks the refund completed.

```php
use Stablevoy\Model\CreateRefund;
use Stablevoy\Model\RefundStatus;

// The idempotency key makes a retried request return the same refund instead of a second one.
$created = $stablevoy->refunds()->create($invoiceId, new CreateRefund('12.50', 'EUR', reason: 'Out of stock'), "order-$orderId-refund-1");
// Send refundUrl to the buyer. It is shown only in this answer: null when you passed refundAddress
// and on a repeated request with the same key (make a new one with refunds()->newLink()).
$link = $created->refundUrl;
$waiting = $created->refund->status === RefundStatus::AWAITING_ADDRESS;
```

With no request the whole confirmed amount is refunded. The amount is a decimal string and goes with its currency; `network`, `token` and `refundAddress` pick the payment and the wallet when you know them.

`refunds()->list($invoiceId)` gives the refunds of an invoice and, per network and token, what is still left to refund. `refunds()->get($id)` reads one, `refunds()->cancel($id)` withdraws one whose transfer was not seen yet, so the amount can be refunded again, and `refunds()->newLink($id)` makes a new buyer link when the old one was lost. A refund also tells which wallets paid the invoice (`$paidFrom`: compare them with `$refundAddress` before you send), when the buyer link was last replaced and by which key (`$linkReplacement`), and the last transaction sent from the dashboard (`$sent`, which may still fail; `$transfer` is the one that counts). An invoice also carries `$refundedAmount` and `$fullyRefunded`.

The webhooks `refund.address_provided`, `refund.completed` and `refund.cancelled` carry the refund in `$event->refund`; `$event->invoice` is null for them, read it with `invoices()->get($event->refund->invoiceId)` when you need it. `RefundEventType::isRefundEvent($event->type)` tells them apart.

## Export to CSV

Download the transactions or the invoices of a period of UTC days (both ends included, at most 366 days) as CSV for accounting:

```php
$csv = $stablevoy->exports()->transactions('2026-11-01', '2026-11-30');
// The string has no byte order mark; add one so Excel opens the file as UTF-8.
file_put_contents('stablevoy-2026-11.csv', "\xEF\xBB\xBF" . $csv);

$paid = $stablevoy->exports()->invoices('2026-11-01', '2026-11-30', status: 'paid');
```

The transactions file has one row per confirmed payment and per completed refund, with fees and transaction hashes. The invoices file has one row per invoice and takes the same `status` and `source` filters as `invoices()->list()`.

## Totals for a period

Count the invoices of a period and add up what they brought, instead of walking the list. Pass a ready-made period or your own UTC days; one request covers at most 92 days, so ask for a year in four parts.

```php
use Stablevoy\Model\SummaryPeriod;

$week = $stablevoy->invoices()->summary(period: SummaryPeriod::LAST_7_DAYS);
echo $week->invoiceCount, ' ', $week->invoicesByStatus['paid'], ' ', $week->invoicedUsdCents, ' ', $week->receivedUsdMicros, PHP_EOL;
foreach ($week->byNetwork as $total) {
    echo $total->network, ' ', $total->token, ' ', $total->receivedUsdMicros, PHP_EOL;
}

$october = $stablevoy->invoices()->summary(createdFrom: '2026-10-01', createdTo: '2026-10-31');
```

`invoicedUsdCents` leaves out cancelled and expired invoices. `receivedUsdMicros` (millionths of a dollar, as a string) counts the confirmed payments that passed sanctions screening.

## Where buyers stop on the payment page

The payment page and the widget note which steps the buyer of an invoice reached, once per invoice and without anything about the buyer (no IP address, cookie, device or wallet). The funnel counts them for the invoices created in a range, with the same periods as the summary; the trail lists the steps of one invoice.

```php
use Stablevoy\Model\CheckoutStep;
use Stablevoy\Model\SummaryPeriod;

$funnel = $stablevoy->stores()->checkoutFunnel(period: SummaryPeriod::LAST_30_DAYS);
echo $funnel->invoices, ' ', $funnel->steps[CheckoutStep::OPENED], ' ', $funnel->steps[CheckoutStep::TX_SENT], ' ', $funnel->detected, ' ', $funnel->paid, PHP_EOL;
echo $funnel->openedOn['page'], ' ', $funnel->openedOn['widget'], PHP_EOL;

$trail = $stablevoy->invoices()->checkoutTrail($invoice->id);
foreach ($trail->steps as $step) {
    echo $step->at->format(DATE_ATOM), ' ', $step->step, ' ', $step->surface ?? $step->reason ?? '', PHP_EOL;
}
```

`reason`, `network` and `connection` tell what went wrong in a wallet: on `wallet_failed` the reason (`WalletFailureReason`), the network the buyer was paying on and how the wallet was connected (`WalletConnection`); on `tx_failed`, a transaction that failed on the network, the network and the connection. They are null on every other step and when the payment page did not report them.

Steps, reasons and connections come as strings, so a value added to the API later reaches you by its name; `CheckoutStep` and the two classes above hold the known ones. A buyer who pays from another device or by hand may skip page steps, so read the numbers as a guide, not as a count of visits.

## Unmatched transfers

On Tron the buyer pays your own wallet and the last digits of the amount pick the invoice. A transfer whose amount matched no invoice, usually from an exchange that took its fee out of it, is listed here. Attach it to an invoice in the Stablevoy dashboard; an API key can only read the list.

```php
foreach ($stablevoy->unmatchedTransfers()->list() as $transfer) {
    echo $transfer->amountUsdMicros, ' ', $transfer->fromAddress, ' ', $transfer->explorerTxUrl . preg_replace('/^0x/', '', $transfer->txHash), PHP_EOL;
}
```

Several of your stores can pay out to the same wallet, so each transfer has `sharedWithStores`: how many active stores offer this network and use that wallet. 1 means it is certainly this store's, more means it may belong to any of that many of your stores.

## Check the store before going live

Invoices need a payout wallet for at least one network the store accepts; without one every invoice is refused with `payout_address_not_set`. An EVM payout wallet that is a smart contract wallet or an EIP-7702 delegation must be confirmed in the dashboard, and confirmed again when it changes; until then new invoices leave out the EVM networks, and a store with nothing else is refused with `payout_address_unacknowledged`. Read the store of the key to find out in advance, and tell the merchant about networks buyers will not be offered:

```php
$store = $stablevoy->stores()->current();
if (!$store->canAcceptPayments()) {
    // Hide the payment method: set the payout address in the Stablevoy dashboard first.
}
if ($store->networksWithoutPayout !== []) {
    // These enabled networks have no payout wallet, so buyers do not see them.
}
if ($store->evmPayoutNeedsReview()) {
    // The EVM payout wallet is not confirmed: $store->evmNetworksBlocked are not offered until the merchant reviews it in the dashboard.
}
if (!$store->invoiceRange->contains($orderTotalUsdCents)) {
    // Outside the amounts this store accepts now: hide the payment method for this order.
}
```

`$store->invoiceRange` is the range that applies to the store now: the account bounds (the platform ones, or a higher or lower cap set for the account on request) narrowed by the store minimum and maximum. Use it instead of computing a range from `platform()->limits()`.

`$store->underpaymentTolerance` tells how much less than the amount due the store's new EVM invoices accept (`$percentBps` and `$maxUsdCents`, the smaller applies; both 0 means the exact amount). The merchant sets it in the dashboard; Tron invoices always need the exact amount. A paid invoice accepted below its amount carries the difference in `$invoice->shortfallUsdCents` (0 when paid in full).

## Connect a shop in one click

A shop plugin can get its API key and webhook secret without the merchant copying them: it sends the merchant to the Stablevoy dashboard with a PKCE challenge, gets a code back on its callback URL and redeems it. This call needs no API key, since the shop has none yet. The code works once, so the call is never retried.

```php
use Stablevoy\Connect\ConnectClient;

$connected = ConnectClient::create()->exchange($code, $codeVerifier, 'https://shop.example.com');
// Store $connected->apiKey and $connected->webhookSecret; $connected->storeName is the store the merchant chose.
```

The answer holds the key and the secret in plain text. `print_r()` and `var_dump()` do not show them, `var_export()` and `json_encode()` do, so never log it that way.

When the merchant disconnects the shop, give the key up so it stops working at once. A key that is already revoked answers with `AuthenticationException`, which for a disconnect means the same:

```php
$stablevoy->stores()->revokeCurrentKey();
```

## Verify webhooks

Stablevoy posts an event to your webhook URL when an invoice is paid, overpaid, underpaid, expired, paid late or put on hold. One more, `invoice.payment_flagged`, comes when a later transfer to an invoice that is already paid is flagged by sanctions screening: the invoice keeps its paid status, so this event is not a new payment; the flagged transfer is in `$event->data['payment']`. Another, `store.payout_attention`, comes when the EVM payout wallet this store uses (its own or the account's) becomes unconfirmed and again when it is fine: it carries no invoice, `$event->data['payout']` has the new `status`, its `source` (`store` or `account`), the `blockedNetworks` and a `dashboardUrl`; read `$stablevoy->stores()->current()` again for the current state. Two more carry no invoice either: `api_key.leaked` when GitHub found an API key of the store in public code (the key is already revoked: connect again or create a new key) and `webhook_secret.leaked` for the webhook signing secret (rotate it in the dashboard). The `subscription.*` events are described under [Subscriptions](#subscriptions). Check the signature before you trust it, using the signing secret shown when you set the webhook in the dashboard. Pass the raw body, not decoded JSON.

```php
use Stablevoy\Exception\SignatureException;
use Stablevoy\Webhook\Verifier;

$verifier = Verifier::create($_ENV['STABLEVOY_WEBHOOK_SECRET']);

try {
    $event = $verifier->verify(file_get_contents('php://input'), $_SERVER['HTTP_X_STABLEVOY_SIGNATURE'] ?? '');
} catch (SignatureException $e) {
    http_response_code(401);
    exit;
}

if ($event->invoice !== null && $event->invoice->isPaid()) {
    // $pdo is your database; save what you give in the same transaction.
    $order = $pdo->prepare("UPDATE orders SET status = 'paid' WHERE invoice_id = ? AND amount_usd_cents = ? AND status = 'waiting'");
    $order->execute([$event->invoice->id, $event->invoice->amountUsdCents]);
    if ($order->rowCount() === 1) {
        // Give the goods.
    } else {
        // Done before, or the amount differs: log it.
    }
}
http_response_code(200);
```

Answer 401 when the check fails. A 400 works too, Stablevoy retries both the same way, but with a 401 the delivery log shows at once that the signature was refused.

Give the goods once per invoice, not once per event. One invoice can send several events with a paid status, each with its own `$event->id`: a buyer who sends more after `invoice.paid` causes `invoice.overpaid`, and `invoice.payment_flagged` reports a transfer to an invoice that keeps its paid status. They can also arrive out of order. `$event->id` only recognises a repeated delivery. Save the `id` and `amountUsdCents` of the invoice with the order when you create it and compare both here; never find the order by `externalReference` alone, which is free text and not unique. `isPaid()` is also true for `paid_late`, when the money came after the invoice had ended: decide yourself whether to deliver or refund.

In Laravel the same check is `$verifier->verify($request->getContent(), $request->header('X-Stablevoy-Signature', ''))`.

An endpoint that keeps failing is paused: after 10 failed attempts `$store->webhookHealth->status` is `WebhookHealth::FAILING` and `pausesAt` says when it will be paused; after 24 hours of failures it is `WebhookHealth::PAUSED` and new events wait up to 30 days. The merchant resumes it in the dashboard. Show it in your settings page so the merchant sees it before orders go unconfirmed:

```php
use Stablevoy\Model\WebhookHealth;

$health = $stablevoy->stores()->current()->webhookHealth;
if ($health !== null && $health->status === WebhookHealth::PAUSED) {
    // Webhooks are paused: tell the merchant to fix the endpoint and resume it in the Stablevoy dashboard.
}
```

Check that events reach your server, for example after a connect or a move to another hosting. A firewall, a security plugin or country blocking can refuse them before your code runs, and only a test shows it. Send a test event, wait a few seconds and read what your endpoint answered (10 test events an hour per store):

```php
use Stablevoy\Model\WebhookEventRecord;

$store = $stablevoy->stores()->current();
$eventId = $stablevoy->stores()->sendTestWebhook($store->id);

// A few seconds later:
$event = $stablevoy->stores()->webhookEvent($store->id, $eventId);
if ($event->deliveryStatus !== WebhookEventRecord::DELIVERED && $event->attempts > 0) {
    echo $event->lastError; // for example "Endpoint answered HTTP 403"
}
```

## Check a pasted key

API keys are `svk_live_...` or `svk_test_...` and webhook signing secrets `svwhsec_...`; both end in a checksum. Keys made before this format (`sk_live_`, `sk_test_`, `whsec_`) keep working.

```php
use Stablevoy\Key\KeyCheck;
use Stablevoy\Key\KeyFormat;

if (KeyFormat::checkApiKey($input) === KeyCheck::Mistyped) {
    echo 'A character is wrong or missing: copy the key again from the dashboard.';
}
```

`checkApiKey` and `checkWebhookSecret` answer `Ok`, `Mistyped` or `NotAKey`, without any request.

## Errors and retries

Every exception implements `Stablevoy\Exception\StablevoyException`. API errors are `ApiException` with the HTTP status, a stable `errorCode`, a readable `detail` and a link to the [error catalog](https://stablevoy.com/docs/api/errors/); the ones you may want to handle on their own are `AuthenticationException`, `ValidationException` (with `issues`), `NotFoundException`, `RateLimitedException` and `MaintenanceException`. `TransportException` means no answer at all.

The exceptions, `print_r()`, `var_dump()` and `serialize()` do not give the API key away; for the arguments in a stack trace that needs PHP 8.2, or `zend.exception_ignore_args` on, as it is in the production `php.ini`. `var_export()` of the client or the webhook verifier does, and PHP has no way to close it: never log them that way.

Reads, and creates that carry an idempotency key, are retried on rate limits, maintenance, gateway errors while the API restarts (502, 504, 520 to 524) and failed connections, at most twice and only for waits of up to 10 seconds. Anything longer reaches you with `retryAfterSeconds`, so a request never hangs. Change it with `ClientOptions`:

```php
use Stablevoy\ClientOptions;
use Stablevoy\Http\RetryPolicy;

$stablevoy = Client::create($apiKey, ClientOptions::standard(retries: new RetryPolicy(maxRetries: 3, maxWaitSeconds: 30)));
```

## Timeout

Every attempt is limited to 30 seconds, from connecting to the last byte of the answer, so a server that does not answer cannot hang your checkout. A timed-out attempt is retried where a repeat is safe, otherwise it is a `TransportException`. Set another limit, up to 600 seconds, as the third argument:

```php
$stablevoy = Client::create($apiKey, timeoutSeconds: 10);
```

An answer over 16 MiB, or an export over 256 MiB, is refused with a `TransportException` and not requested again.

## Your own HTTP client

```php
$stablevoy = Client::fromPsr($apiKey, $psr18Client, $requestFactory, $streamFactory);
```

Then the timeout and the largest answer are your client's settings. Set a timeout: Guzzle, for example, waits forever by default (`new GuzzleHttp\Client(['timeout' => 30, 'connect_timeout' => 10])`). The exception of your client holds the request with the API key, so `getPrevious()` gives an `HttpClientException` with its class and message instead.

## Questions and bugs

Ask questions in [GitHub Discussions](https://github.com/orgs/stablevoy/discussions/categories/sdks), category SDKs. Open an issue in this repository for a bug, with the version and the smallest example that shows it. Never paste a key, not even a test one.

## Links

- [API reference](https://stablevoy.com/docs/api/)
- [Docs](https://stablevoy.com/docs/)
- [WooCommerce plugin](https://wordpress.org/plugins/stablevoy-for-woocommerce/)

## License

MIT
