<?php

declare(strict_types=1);

namespace Stablevoy\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Stablevoy\Checkout\PayoutAnchor;
use Stablevoy\Client;
use Stablevoy\Exception\UnexpectedResponseException;
use Stablevoy\Key\KeyCheck;
use Stablevoy\Key\KeyFormat;
use Stablevoy\Model\CreateInvoice;
use Stablevoy\Model\CreateSubscription;
use Stablevoy\Model\InvoiceFilter;
use Stablevoy\Model\SubscriptionFilter;
use Stablevoy\Model\SubscriptionInterval;
use Stablevoy\Model\UsdCentsEstimate;
use Stablevoy\Tests\Support\ApiTestCase;

/** "$" in a pattern also matches before a line break at the end, so every checked value is tried with one. */
final class TrailingLineBreakTest extends ApiTestCase
{
    private const ID = "7c3360b5-e8cc-4775-8a13-7324d4f1296e\n";

    /** @return iterable<string, array{callable(Client): mixed}> */
    public static function calls(): iterable
    {
        yield 'invoice id' => [static fn(Client $c): mixed => $c->invoices()->get(self::ID)];
        yield 'invoice idempotency key' => [static fn(Client $c): mixed => $c->invoices()->create(new CreateInvoice(500), "order-1\n")];
        yield 'invoice filter day' => [static fn(): mixed => new InvoiceFilter(createdFrom: "2026-12-01\n")];
        yield 'summary day' => [static fn(Client $c): mixed => $c->invoices()->summary(null, "2026-12-01\n", '2026-12-02')];
        yield 'subscription id' => [static fn(Client $c): mixed => $c->subscriptions()->get(self::ID)];
        yield 'subscription idempotency key' => [static fn(Client $c): mixed => $c->subscriptions()->create(CreateSubscription::inCurrency(1500, 'JPY', SubscriptionInterval::YEAR), "order-1\n")];
        yield 'subscription filter day' => [static fn(): mixed => new SubscriptionFilter(createdFrom: "2026-12-01\n")];
        yield 'store id' => [static fn(Client $c): mixed => $c->currencies()->forStore(self::ID)];
        yield 'EVM wallet' => [static fn(): mixed => new PayoutAnchor(evm: '0x' . str_repeat('a', 40) . "\n")];
        yield 'Tron wallet' => [static fn(): mixed => new PayoutAnchor(tron: 'T' . str_repeat('a', 33) . "\n")];
    }

    #[DataProvider('calls')]
    public function testRefusesAValueWithALineBreakAtTheEndBeforeSendingAnything(callable $call): void
    {
        $client = $this->client();
        try {
            $call($client);
            self::fail('The value was accepted');
        } catch (\InvalidArgumentException) {
            self::assertSame([], $this->http->requests);
        }
    }

    public function testRefusesARateWithALineBreakAtTheEnd(): void
    {
        $this->expectException(UnexpectedResponseException::class);
        UsdCentsEstimate::of('EUR', 2, "1.1\n", 100);
    }

    public function testTakesAKeyWithALineBreakAtTheEndForAMistypedOne(): void
    {
        self::assertSame(KeyCheck::Mistyped, KeyFormat::checkApiKey('svk_live_' . str_repeat('a', 36) . "\n"));
    }

    public function testNamesTextThatIsNotUtf8InARequest(): void
    {
        $client = $this->client();
        try {
            $client->invoices()->create(new CreateInvoice(500, externalReference: "order-\xff"));
            self::fail('The request was sent');
        } catch (\InvalidArgumentException $e) {
            self::assertSame('The request has text that is not valid UTF-8', $e->getMessage());
            self::assertInstanceOf(\JsonException::class, $e->getPrevious());
            self::assertSame([], $this->http->requests);
        }
    }
}
