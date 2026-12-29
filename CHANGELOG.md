# Changelog

## 2.4.1

- The webhook examples in the README answer 401 to a request that fails the signature check, the code the WooCommerce and Easy Digital Downloads plugins use. A 400 works too, so an endpoint that answers 400 needs no change.
- The code of the package is unchanged.

## 2.4.0

- `Stores::sendTestWebhook($storeId)` sends a test event to your webhook URL and returns its id, and `Stores::webhookEvent($storeId, $eventId)` returns the event with every delivery attempt: the HTTP status your endpoint answered, the error and the time it took (`WebhookEventRecord`, `WebhookDeliveryAttempt`). With the API key of the store, so a shop can check by itself that events reach it.
- `ApiException::WEBHOOK_NOT_CONFIGURED`: the store has no webhook URL to test.
- The bundled OpenAPI snapshot is refreshed.
- Dev dependencies: phpunit 12.5.51. Not taken: guzzle 8.9.1, phpunit 12.5.52 and php-code-coverage 12.5.12 (released less than 3 days ago).

## 2.3.0

Security fixes and new refund fields. Updating is recommended for every shop.

- Read this if your webhook handler adds a balance or sends a key: one invoice can send several events with a paid status (`invoice.paid`, then `invoice.overpaid` when the buyer sends more, and `invoice.payment_flagged`), each with its own `$event->id`. Give the goods once per `$event->invoice->id`, not once per event. The README example and the comment of `WebhookEvent` say so and show how.
- `CheckoutLink` reports a Tron network as mismatched when its address is not the payout wallet itself, and throws `PayoutMismatchException` when no other network is left. On Tron the buyer pays that wallet directly, so another address there is never right.
- With your own PSR-18 client, `getPrevious()` of a `TransportException` is now an `HttpClientException` with the class, message and code of your client's exception. That exception itself holds the request with the API key, so an error tracker could store the key.
- An answer whose connection broke inside the headers is a `TransportException`, and is retried where a repeat is safe. It was taken for a complete, empty answer.
- An export without its header row is refused with `UnexpectedResponseException` instead of being returned as an empty string.
- Answers and events are read by one strict rule, the same in the Node, PHP and Python SDKs: counts and amounts are whole and not negative, a date has seconds and a time zone and is a day that exists (an empty date was read as the current time), and a signature in the webhook header is exactly 64 hex characters.
- An answer over 16 MiB is refused. Exports keep their limit of 256 MiB.
- `createdFrom` and `createdTo` with a day that does not exist, such as 2026-02-31, are refused before a request.
- `Refund` gains `$paidFrom`, `$linkReplacement` and `$sent`, the last constructor arguments with null as the default, with the classes `RefundLinkReplacement` and `RefundSending`. They are null in a webhook event recorded before the API sent them.
- The Composer package no longer contains development files.

## 2.2.2

- `KeyFormat::checkApiKey()` and `checkWebhookSecret()` answer `KeyCheck::Mistyped` for an older key or secret (`sk_live_`, `sk_test_`, `whsec_`) with a space, a line break or a character outside printable ASCII inside. They answered `Ok`, although the client and the webhook verifier refuse such a value.
- Dev dependencies unchanged. Not taken: phpunit 12.5.51 (released less than 3 days ago).

## 2.2.1

Security fixes. Updating is recommended for every shop; no code has to change.

- An API key or a webhook secret that is blank, or that has a space, a line break or a character outside printable ASCII, is refused when the client or the verifier is built, and the message never repeats the value. A blank webhook secret used to be accepted. Spaces and line breaks around the value are dropped, so a key read from a file works in every case.
- Keys and secrets no longer show in `print_r()` and `var_dump()` of the client, the webhook verifier and `ConnectedStore`, in the requests the exceptions of the built-in HTTP client carry, or, on PHP 8.2 and newer, in the arguments of a stack trace. A client can no longer be serialized with `serialize()`.
- Ids, idempotency keys, days, rates and wallet addresses with a line break at the end are refused before a request.
- Text that is not valid UTF-8 in a request is an `\InvalidArgumentException` that says so.
- An answer over 256 MiB is refused with a `TransportException` instead of being read whole. With your own PSR-18 client the limit is that client's.
- Dev dependencies unchanged. Not taken: phpunit 12.5.51 (released less than 3 days ago).

## 2.2.0

- A store can add its own currency in the dashboard (game coins, or a national currency such as TZS), and its code works in `CreateInvoice::inCurrency()`, `CreateSubscription::inCurrency()` and `CreateRefund`. The code check before a request takes 3 to 10 capital letters and digits, the first a letter; it was exactly three letters. Which codes a store can use is still decided by the API.
- `Currency` gains `name` and `custom`: the name the store gave its own currency (null for a listed one) and whether the store added it. Both are the last constructor arguments with null as the default, so an answer without them is read as before.
- README: the networks and tokens in the first paragraph are corrected, USDT is not offered on Base.
- The bundled OpenAPI snapshot is refreshed with the new fields.
- Dev dependencies updated: phpstan 2.4.1, php-http/discovery 1.22.0. Not taken: phpunit 12.5.51 (released less than 3 days ago).

## 2.1.0

- `CheckoutTrailStep` gains `$reason`, `$network` and `$connection`: why a payment from the buyer's wallet failed (on `wallet_failed`), the network the buyer was paying on and how the wallet was connected (on `wallet_failed` and `tx_failed`). Each is a string, or null where it does not belong or was not reported. An answer without one of them is refused with `UnexpectedResponseException` naming the field, like every other field.
- `CheckoutStep::TX_FAILED`: the transaction the wallet sent failed on the network. In the trail and in `CheckoutFunnel::$steps`.
- `WalletFailureReason` and `WalletConnection` hold the known values.
- Code that builds `new CheckoutTrailStep(...)` by hand, for example in its own tests, passes the three values after `$surface`.
- The bundled OpenAPI snapshot is refreshed with the new step and fields.
- Dev dependency updated: phpunit 12.5.50. Not taken: phpstan 2.4.1 and php-http/discovery 1.22.0 (released less than 3 days ago). Runtime dependencies unchanged.

## 2.0.0

Breaking:

- `Invoice` from the API is complete: `$source` (`InvoiceSource`), `$pricing` (`?InvoicePricing`, null when priced in US dollars), `$refundedAmount`, `$fullyRefunded` and `$shortfallUsdCents` are always set and their constructor parameters are required. An answer without one of them is refused with `UnexpectedResponseException` naming the field, like every other required field. Upgrade: drop the `?->` and `?? ...` you used on these properties of invoices read with `Invoices::create()`, `get()`, `list()`, `all()` and `cancel()`; code that builds `new Invoice(...)` by hand passes the five values.
- `WebhookEvent::$invoice` is an `EventInvoice`: the same invoice with these five properties nullable, because a webhook event is stored when it happens and can be redelivered from the dashboard at any time, and an event recorded before a field existed does not carry it. `Invoice` and `EventInvoice` share the abstract `InvoiceFields` (the common properties and `isPaid()`). Upgrade: code that reads `$event->invoice` keeps its null checks for these properties; a parameter typed `Invoice` that receives `$event->invoice` takes `EventInvoice`, or `InvoiceFields` when it receives both.
- `ClientOptions`: the constructor takes `($baseUrl, $retries, $sleeper, $userAgentSuffix)`, all required; `ClientOptions::standard($baseUrl = ClientOptions::API_URL, ?RetryPolicy $retries = null, ?string $userAgentSuffix = null)` gives the options for a server. `Client::create()`, `Client::fromPsr()`, `ConnectClient::create()` and `ConnectClient::fromPsr()` take `?ClientOptions $options = null` and use `ClientOptions::standard()` when it is left out, so `Client::create($apiKey)` is unchanged. Upgrade: `new ClientOptions(baseUrl: ..., retries: ..., userAgentSuffix: ...)` becomes `ClientOptions::standard(...)` with the same named arguments; `new ClientOptions()` is left out.
- `Webhook\Verifier`: the constructor takes `($secret, $toleranceSeconds, $clock)`, all required; `Verifier::create($secret, $toleranceSeconds = 300)` gives the verifier with the system clock. Upgrade: `new Verifier($secret)` becomes `Verifier::create($secret)`, `new Verifier($secret, 600)` becomes `Verifier::create($secret, 600)`; a test with its own clock calls the constructor.

Also in this release:

- `Invoice::$shortfallUsdCents`: how much less than the amount due a paid invoice was accepted with under the store's underpayment tolerance, in US cents rounded up; 0 when it was paid in full or is not paid. Read in webhook events too; null only in webhook events created before the underpayment tolerance (a stored event can be redelivered at any time).
- `InvoiceSummary::$shortfallUsdMicros` and `$shortfallInvoiceCount`: the shortfall the paid invoices of the range were accepted with under the underpayment tolerance, in millionths of a dollar as a string, and how many of them.
- `Store::$underpaymentTolerance` (`UnderpaymentTolerance`: `$percentBps`, `$maxUsdCents`, `$capPercentBps`, `$capUsdCents`): how much less than the amount due new EVM invoices of the store accept, the smaller of the two applying. Read only; it is set in the dashboard with a wallet signature. Tron invoices always need the exact amount.
- The bundled OpenAPI snapshot is refreshed with the underpayment tolerance.
- Internal: one `Fields` helper reads every list of objects in an answer (the nested lists and the networks, currencies and unmatched transfers answers); error messages and the public API are unchanged.
- Internal: test coverage is measured in CI and must stay at 100% (`bin/check-coverage`, `composer coverage`); tests added for the payments of an invoice, the system clock and sleeper, a missing PSR-17 factory and an estimate at the integer limit. The unused private constructor of `InvoiceStatus` is removed. Nothing changes for callers.
- Dev dependencies updated: guzzle 8.8.1 with psr7 3.6.2 (security fix GHSA-jxpx-53gf-mvvw, taken before the usual 3 days), phpstan-phpunit 2.1.11. Not taken: phpunit 12.5.50 (released less than 3 days ago). Runtime dependencies unchanged.

## 1.16.0

- Refunds: `refunds()->create($invoiceId, CreateRefund, $idempotencyKey)` asks for a full or partial refund (`amount` with `currency`, `network`, `token`, `refundAddress`, `reason`, all optional) and returns a `CreatedRefund` with the refund and the buyer's `refundUrl` (null when the wallet was passed); `refunds()->list($invoiceId)` gives `InvoiceRefunds` with what is left to refund per network and token; `get($id)`, `cancel($id)` and `newLink($id)`. The input is checked before any request.
- `RefundStatus` and `RefundEventType` hold the known values; `RefundEventType::isRefundEvent($type)`. `WebhookEvent` reads `refund.address_provided`, `refund.completed` and `refund.cancelled`: `$refund`, with `$invoice` null. Other events have `$refund` null.
- `Invoice::$refundedAmount` (a list of `RefundedAmount`, per network and token, in base units) and `Invoice::$fullyRefunded`, null when the API does not send them.
- CSV exports: `exports()->transactions($createdFrom, $createdTo)` and `exports()->invoices($createdFrom, $createdTo, $status, $source)` return the file as a string without the byte order mark. `Transport` gains `getText($path, $query)`; a custom `Transport` implementation must add it.
- `Limits::$fileVerifiedMaxInvoiceUsdCents` and `Limits::$dnsVerifiedMaxInvoiceUsdCents`: the per-invoice caps of a store with a verified website domain.
- `Client` takes `Refunds` and `Exports` as its seventh and eighth constructor arguments; `Client::create()`, `Client::fromPsr()` and `Client::fromTransport()` are unchanged.
- The bundled OpenAPI snapshot is refreshed with the refund and export routes.
- Dev dependencies updated: phpstan 2.4.0, phpstan-phpunit 2.1.10, phpunit 12.5.48. Not taken: guzzle 8.7.0 and phpstan-phpunit 2.1.11 (released less than 3 days ago). Runtime dependencies unchanged.
- Needs the API with refunds and exports (December 2026).

## 1.15.0

- Subscriptions billed by invoice: `subscriptions()->create(CreateSubscription, $idempotencyKey)` returns the subscription and, when it starts now, its first invoice with the `checkoutUrl`; `subscriptions()->get($id)` gives a `SubscriptionDetail` with the last 24 periods and their invoices; `list()` and `all()` filter by status, external reference and created day (`SubscriptionFilter`); `cancel($id, $atPeriodEnd)` cancels at the end of the period or now, with no default. The price is `amountUsdCents` or, with `CreateSubscription::inCurrency()`, an amount and currency, as for invoices.
- `SubscriptionStatus`, `SubscriptionInterval`, `SubscriptionCancelReason`, `SubscriptionPeriodStatus` and `SubscriptionEventType` hold the known values; `SubscriptionEventType::isSubscriptionEvent($type)`.
- `WebhookEvent` reads the six `subscription.*` events: `$subscription`, the period invoice in `$invoice` with `$checkoutUrl` (on `invoice_created` and `past_due`) and `$failure` (on `invoice_failed`, and on a `past_due` whose invoice could not be made). `invoice.*` events read as before and have these fields null.
- `(new CheckoutLink())->forEvent($event, $anchor)`: the anchored payment link of the period invoice of an event, with the same checks as `for()`.
- `InvoiceSource` of a period invoice: kind `InvoiceSource::SUBSCRIPTION`, with `$subscriptionId`, `$periodIndex` and `$periodAttempt` (null for other kinds); `InvoiceFilter` takes `source: InvoiceSource::SUBSCRIPTION`.
- `Currency::estimateUsdCents($amount)`: an amount in another currency as US cents at the rate in `$effective`, rounded up with exact integer math as the API rounds it (no bcmath or gmp needed); null when the currency has no usable rate.
- `Client` takes `Subscriptions` as a sixth constructor argument; `Client::create()`, `Client::fromPsr()` and `Client::fromTransport()` are unchanged.
- The bundled OpenAPI snapshot is refreshed with the subscription routes, events and error codes.
- php-http/discovery 1.21.0 (the only runtime dependency updated); dev dependencies nyholm/psr7 1.8.3, guzzle 8.6.2 with guzzlehttp/promises 3.2.0 and guzzlehttp/psr7 3.6.0, php-cs-fixer 3.95.33.
- Needs the API with subscriptions (December 2026).

## 1.14.0

- Payout wallets in payment links: `PayoutAnchor` (the EVM and Tron wallets your shop confirmed) and `CheckoutLink::for($created, $anchor)`, which returns an `AnchoredLink`: the payment link built from the site and the invoice id with `#payout=...`, and the networks whose wallet the anchor does not name. The Stablevoy payment page then refuses every other wallet, even one a compromised server would name. With no network left it throws `PayoutMismatchException`; a `checkoutUrl` on another site is refused.
- The `store.payout_changed` webhook event (the payout wallet a store uses changed) is documented on `WebhookEvent`.
- The webhook secret is documented as `svwhsec_...`; older `whsec_...` secrets keep working.
- The bundled OpenAPI snapshot lists the new errors `return_url_off_site` and `return_url_without_website` (a return URL must be on the store website) and the key-public sign-in and payout errors.

## 1.13.0

- `Store::$invoiceRange` (`InvoiceRange`): the amounts an invoice of the store may have now, in US cents, with `contains($amountUsdCents)`. It is the account bounds (the platform ones, or a higher or lower cap set for the account on request) narrowed by the store minimum and maximum; use it instead of computing a range from `platform()->limits()`, which shows only the platform default.
- Needs the API with per-account invoice caps (November 2026); an older answer without the field is refused as an unexpected response.

## 1.12.0

- `$client->stores()->checkoutFunnel(period: ...)` or `checkoutFunnel(createdFrom: ..., createdTo: ...)` (`CheckoutFunnel`): where buyers stop on the payment page, for the store's invoices created in a range of UTC days. How many opened the page (and where: `openedOn['page']`, `openedOn['widget']`), changed the network or token, copied the payment details, started a wallet, cancelled it or had it fail, sent the transaction, and how many saw a payment (`detected`) and were paid. The same range rules as `invoices()->summary()`.
- `$client->invoices()->checkoutTrail($invoiceId)` (`CheckoutTrail`, `CheckoutTrailStep`): the steps of one invoice, oldest first, each with the time it was first reached, from its creation to the outcome.
- `CheckoutStep` and `CheckoutSurface` hold the known step and surface names; responses keep them as strings, so a new step does not break this version.
- Needs the API with the payment page funnel (November 2026).

## 1.11.0

- Invoices priced in another currency: `CreateInvoice::inCurrency($amount, $currency, ...)` with the amount in the smallest unit of the currency (4999 is 49.99 EUR), or `new CreateInvoice(null, ..., amount: 4999, currency: 'EUR')`. Give `amountUsdCents` or `amount` with `currency`, never both; `$amountUsdCents` is now nullable for that. The API converts the price once, at creation, rounded up to the cent, and keeps the rate.
- `Invoice::$pricing` (`InvoicePricing`): the currency, amount, exponent, `usdPerUnit`, `rateSource` (`ecb` or `merchant`) and `rateAt` of an invoice priced in another currency; null for a USD invoice and on webhook events recorded before 19 November 2026.
- `$client->currencies()->list()`: every supported currency (`Currency`) with its exponent and the market rate in use (`MarketRate`). `$client->currencies()->forStore($storeId)`: the same with the store's own fixed rates (`StoreRate`) and the rate an invoice of the store would use now (`CurrencyRate`). A store's own rate is set in the dashboard only.
- New `ApiException::EXCHANGE_RATE_UNAVAILABLE` and `ApiException::CURRENCY_NOT_SUPPORTED`.
- `Client` takes `Currencies` as a fifth constructor argument; `Client::create()`, `Client::fromPsr()` and `Client::fromTransport()` are unchanged.

## 1.10.0

- `Store::$webhookHealth` (`WebhookHealth`): the state of the store's webhook endpoint, null when the store has no webhook URL. `status` is `WebhookHealth::ACTIVE`, `WebhookHealth::FAILING` (at least 10 failed attempts, `pausesAt` says when it will be paused if it keeps failing) or `WebhookHealth::PAUSED` (failed for 24 hours; new events wait up to 30 days); also `failingSince`, `failedAttempts`, `pausedAt` and `pauseReason`. The merchant resumes a paused endpoint in the dashboard. Needs the API with paused endpoints (November 2026); an older answer without the field is refused as an unexpected response.
- `UnmatchedTransfer::$sharedWithStores` is documented as it is counted: the active stores that offer the network and pay out to the same wallet.

## 1.9.0

- A store can pay out to its own address instead of the account one (set in the dashboard). `Store::$payoutAddresses` are now the addresses this store's new invoices use; `Store::$payoutSources` (`PayoutSources`) says for each family whether it is the store's own (`PayoutSources::STORE`) or the account's (`PayoutSources::ACCOUNT`); `Store::$accountPayoutAddresses` lists the account addresses. `$evmPayoutStatus` and `$evmNetworksBlocked` follow the EVM address the store uses.
- `Store::$archivedAt`: when the store was archived, null while it is not.
- The webhook types `api_key.leaked` and `webhook_secret.leaked` are documented, and `store.payout_attention` carries `payout.source`.
- These need the API with store payout addresses (November 2026); an older answer without the new store fields is refused as an unexpected response.

## 1.8.0

- Stablevoy is moving to its own key formats: API keys `svk_live_...` / `svk_test_...` and webhook signing secrets `svwhsec_...`, each ending in a checksum. The SDK accepts them and the older `sk_live_` / `sk_test_` / `whsec_` in connect answers; older keys keep working.
- `KeyFormat::checkApiKey($value)` and `KeyFormat::checkWebhookSecret($value)` return a `KeyCheck`: `Ok`, `Mistyped` (a new-format key whose checksum does not match, so a character is wrong or missing) or `NotAKey`.

## 1.7.0

- `Invoices::summary(period: ...)` or `Invoices::summary(createdFrom: ..., createdTo: ...)`: totals of the invoices created in a range of UTC days (`InvoiceSummary`), with the count per status, the invoiced amount and the money received, also per network and token (`NetworkTotal`). Periods are in `SummaryPeriod`; one request covers at most 92 days, and a longer range is refused with `ApiException::INVALID_INVOICE_FILTER`.
- `Client::unmatchedTransfers()->list()`: transfers to the payout wallet that matched no invoice, on the networks of the key's store (`UnmatchedTransfer`), each with `sharedWithStores`. Read only; they are attached to an invoice in the dashboard.
- `Limits` carries `apiKeysPerStore` (`ApiKeysPerStore` with `plugin`, `mcp`, `api`), `openInvoicesPerStore` and `invoicesPerMinutePerStore`. New `ApiException::OPEN_INVOICE_LIMIT_REACHED`. These need the API of 7 November 2026; an older answer without them is refused as an unexpected response.
- The `Client` constructor takes `UnmatchedTransfers` as a fourth argument; `Client::create()`, `fromPsr()` and `fromTransport()` are unchanged.

## 1.6.0

- `Invoices::cancel($id)` cancels an invoice that is still waiting for its first payment: the payment page tells the buyer not to pay and the webhook `invoice.cancelled` is sent. Cancelling it again returns it unchanged. Once a payment has been seen the API refuses with `ApiException::INVOICE_NOT_CANCELLABLE`; money that still arrives after a cancel makes the invoice `paid_late`. New status `InvoiceStatus::CANCELLED` and webhook type `invoice.cancelled`.
- `CreateInvoice` takes `expiresInMinutes`: how long the buyer has to pay this invoice, 15 to 10080 minutes (7 days). Outside the bounds the API answers `ApiException::INVALID_INVOICE_LIFETIME`.
- `Store::$invoiceLifetimeMinutes`: the store's payment window, null for the platform default. `Limits` carries `defaultInvoiceLifetimeMinutes`, `minInvoiceLifetimeMinutes` and `maxInvoiceLifetimeMinutes`.
- `Store::$payoutAddresses` (`PayoutAddresses` with `evm` and `tron`): the account's payout wallets per network family, null when not set. Read only; they are changed in the dashboard with a wallet signature.
- These fields need the API of 6 November 2026; an older answer without them is refused as an unexpected response.

## 1.5.0

- `Store` carries `evmPayoutStatus` (`plain`, `acknowledged`, `unacknowledged`, `unchecked`, or null without an EVM payout wallet, with `Store::EVM_PAYOUT_*` constants) and `evmNetworksBlocked`: the enabled EVM networks new invoices leave out while the EVM payout wallet is not confirmed in the dashboard. `Store::evmPayoutNeedsReview()` tells it.
- `Store::canAcceptPayments()` also counts the blocked EVM networks, so it is false for a store whose only networks are blocked.
- `ApiException::PAYOUT_ADDRESS_UNACKNOWLEDGED` names the error code an invoice gets when the EVM payout wallet is not confirmed and the store has no other network.
- New webhook type `store.payout_attention`: the EVM payout wallet of the account became unconfirmed, or is fine again. It carries no invoice; the data has `store` and `payout` (status, blocked networks, dashboard link).

## 1.4.0

- New webhook type `invoice.payment_flagged`: a payment of an invoice that is already paid, overpaid or paid late was flagged by sanctions screening. The invoice keeps its status; the flagged payment is in the event data under `payment`.
- The curl client keeps only the headers of the final answer. Behind an HTTPS proxy, or after a 1xx answer, it used to add the headers of those answers too, so two Retry-After values could merge and be read as none.
- `Store::$connectedPlatform`: the plugin connected to the store in one click, or null. `Network` carries `forwarderImplementation`, `explorerAddressUrl` and `rpcUrl`. `ApiException::$limitUsdCents` gives the limit an amount was refused for. All three were sent by the API and dropped.
- `Invoices::create()` checks the idempotency key before sending: 1 to 255 printable ASCII characters without spaces, as the API requires. Before, a key with a line break or a non-ASCII letter failed inside the HTTP library with an exception outside `StablevoyException`.
- `InvoiceFilter` counted the search length in bytes, so a search of 101 to 200 Cyrillic letters was refused although the API accepts it. It now counts as the API does (UTF-16 units: one per letter, two per emoji), and refuses text that is not UTF-8.
- Webhook events now carry `source` on their invoice, as the API answers do. Events recorded before 3 November 2026 have none, and still verify.
- One-click connect: `ConnectClient::exchange()` redeems a connect code for the shop's API key and webhook secret (`ConnectedStore`). It needs no API key and is never retried, since the code works once.
- `Stores::revokeCurrentKey()` revokes the key of the client, for a shop that disconnects. It is retried like a read.
- `Transport` has `delete()`. Your own implementation of `Transport` needs it too.
- Reads, and creates that carry an idempotency key, are also retried on the gateway errors 502, 504 and 520 to 524. nginx and Cloudflare answer with them for the few seconds the API restarts, so a call made then no longer fails at once. A 500 is still not retried.

## 1.3.0

- `Store` carries `networksWithoutPayout`: the enabled networks with no payout wallet for their family (EVM or Tron) on the account. Buyers are not offered them.
- `Store::canAcceptPayments()` is false when no enabled network has a payout wallet, so every invoice would be refused. Check it before offering the payment method.
- `ApiException::PAYOUT_ADDRESS_NOT_SET` names the error code an invoice gets in that case.

## 1.2.0

- `Invoices::list()` and `all()` take an `InvoiceFilter`: status, source (payment link, WooCommerce, Easy Digital Downloads, WHMCS, an API key made by hand, or not recorded), created between two UTC days, and a search by invoice id or the start of the external reference. The `$status` argument still works.
- Invoices carry `source` (`InvoiceSource`): how the invoice was made and, for a key, which one, on `list()`, `all()`, `get()` and `create()`.

## 1.1.0

- `Client::create()` now talks over ext-curl with a timeout: every attempt is limited to 30 seconds from connecting to the last byte (`timeoutSeconds`, at most 600). Before, it used whatever PSR-18 client was installed, and Guzzle, for one, has no timeout by default, so a server that never answered could hang a request forever. A timed-out attempt is retried where a repeat is safe, otherwise reported as a `TransportException`.
- Requires ext-curl. A PSR-18 client is no longer needed for `Client::create()`, only PSR-17 message factories (Guzzle and Symfony projects have them, or `nyholm/psr7`). `Client::fromPsr()` is unchanged; set the timeout on the client you pass.
- Security review of the new client: redirects are never followed, certificates and host names are always verified, only http and https are spoken (so a `file://` URL cannot be read), and curl error messages never carry the API key.

## 1.0.1

Security hardening:

- The base URL must be https and only a host (an optional port is fine); plain http is accepted only for localhost, and URLs with credentials, a path or a query are refused, so the API key is never sent unencrypted or to an unexpected place.
- Invoice ids must be UUIDs. Before, an id such as `..` produced a request to another path of the API with your key.
- CI actions are pinned to commits.

## 1.0.0

First release: invoices (create with an idempotency key, read, list and walk all pages), the store of the API key, limits, pricing and networks, typed errors with retries where a repeat is safe, and webhook signature verification.
