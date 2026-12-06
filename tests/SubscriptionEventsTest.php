<?php

declare(strict_types=1);

namespace Stablevoy\Tests;

use PHPUnit\Framework\TestCase;
use Stablevoy\Checkout\CheckoutLink;
use Stablevoy\Checkout\PayoutAnchor;
use Stablevoy\Exception\PayoutMismatchException;
use Stablevoy\Exception\SignatureException;
use Stablevoy\Exception\UnexpectedResponseException;
use Stablevoy\Model\SubscriptionEventType;
use Stablevoy\Tests\Support\FixedClock;
use Stablevoy\Tests\Support\OpenApi;
use Stablevoy\Webhook\Verifier;
use Stablevoy\Webhook\WebhookEvent;

final class SubscriptionEventsTest extends TestCase
{
    private const SECRET = 'svwhsec_test_subscription_events';
    private const NOW = 1_796_000_000;
    private const CHECKOUT_URL = 'https://stablevoy.com/pay/?i=0b7e2f4c-8d1a-4c3b-9e5f-1a2b3c4d5e6f';
    private const FAILURE = ['reason' => 'networks_unavailable', 'message' => 'No network can take payments right now', 'nextAttemptAt' => '2026-12-06T12:10:00.000Z', 'givesUpAt' => '2026-12-07T12:00:00.000Z'];

    /** @return array<mixed> */
    private static function subscription(): array
    {
        $created = OpenApi::example('POST', '/v1/subscriptions', 201);
        self::assertIsArray($created['subscription']);
        return $created['subscription'];
    }

    /** @return array<mixed> */
    private static function invoice(): array
    {
        return ['checkoutUrl' => self::CHECKOUT_URL] + OpenApi::example('GET', '/v1/invoices/{invoiceId}', 200);
    }

    private static function payout(): string
    {
        $addresses = self::invoice()['depositAddresses'];
        self::assertIsArray($addresses);
        self::assertIsArray($addresses[0]);
        self::assertIsString($addresses[0]['payoutAddress']);
        return $addresses[0]['payoutAddress'];
    }

    private static function invoiceId(): string
    {
        $id = self::invoice()['id'];
        self::assertIsString($id);
        return $id;
    }

    /**
     * Signs a body the way the API signs a delivery.
     *
     * @param array<mixed> $data
     */
    private static function deliver(string $type, array $data): WebhookEvent
    {
        $body = json_encode(['id' => '5c1d2e3f-4a5b-4c6d-8e7f-9a0b1c2d3e4f', 'type' => $type, 'createdAt' => '2026-12-06T12:00:00.000Z', 'data' => $data], JSON_THROW_ON_ERROR);
        $v1 = hash_hmac('sha256', self::NOW . '.' . $body, self::SECRET);
        return (new Verifier(self::SECRET, 300, new FixedClock(self::NOW)))->verify($body, 't=' . self::NOW . ',v1=' . $v1);
    }

    public function testGivesTheSubscriptionThePeriodInvoiceAndItsLinkOfInvoiceCreated(): void
    {
        $event = self::deliver(SubscriptionEventType::INVOICE_CREATED, ['subscription' => self::subscription(), 'invoice' => self::invoice()]);
        self::assertSame(self::subscription()['id'], $event->subscription?->id);
        self::assertSame(self::invoice()['id'], $event->invoice?->id);
        self::assertSame(self::CHECKOUT_URL, $event->checkoutUrl);
        self::assertNull($event->failure);
    }

    public function testGivesTheFailureOfInvoiceFailedAndOfAPastDueWithoutInvoice(): void
    {
        $failed = self::deliver(SubscriptionEventType::INVOICE_FAILED, ['subscription' => self::subscription(), 'failure' => self::FAILURE]);
        self::assertNull($failed->invoice);
        self::assertSame(['networks_unavailable', 'No network can take payments right now'], [$failed->failure?->reason, $failed->failure?->message]);
        self::assertEquals(new \DateTimeImmutable('2026-12-07T12:00:00Z'), $failed->failure?->givesUpAt);
        $pastDue = self::deliver(SubscriptionEventType::PAST_DUE, ['subscription' => ['status' => 'past_due'] + self::subscription(), 'invoice' => null, 'failure' => self::FAILURE]);
        self::assertNull($pastDue->invoice);
        self::assertNull($pastDue->checkoutUrl);
        self::assertSame('networks_unavailable', $pastDue->failure?->reason);
    }

    public function testGivesOnlyTheSubscriptionOfTheOtherTypes(): void
    {
        $cancelled = self::deliver(SubscriptionEventType::CANCELLED, ['subscription' => ['status' => 'cancelled', 'cancelReason' => 'payment_failed', 'cancelledAt' => '2026-12-06T12:00:00.000Z'] + self::subscription()]);
        self::assertSame('payment_failed', $cancelled->subscription?->cancelReason);
        self::assertSame([null, null, null], [$cancelled->invoice, $cancelled->checkoutUrl, $cancelled->failure]);
    }

    public function testRefusesASubscriptionEventWithoutItsSubscription(): void
    {
        try {
            self::deliver(SubscriptionEventType::RECOVERED, []);
            self::fail('Expected a refusal');
        } catch (SignatureException $e) {
            self::assertStringContainsString('subscription is missing', $e->getMessage());
        }
    }

    /** @return iterable<string, array{0: string, 1: array<string, mixed>, 2: string}> */
    public static function missingParts(): iterable
    {
        yield 'invoice_created without invoice' => [SubscriptionEventType::INVOICE_CREATED, [], 'invoice is missing'];
        yield 'invoice_failed without failure' => [SubscriptionEventType::INVOICE_FAILED, [], 'failure is missing'];
        yield 'past_due with null invoice and no failure' => [SubscriptionEventType::PAST_DUE, ['invoice' => null], 'failure is missing'];
        yield 'past_due without invoice' => [SubscriptionEventType::PAST_DUE, [], 'invoice is missing'];
    }

    /** @param array<string, mixed> $extra */
    #[\PHPUnit\Framework\Attributes\DataProvider('missingParts')]
    public function testRefusesAKnownTypeWithoutWhatItAlwaysCarries(string $type, array $extra, string $reason): void
    {
        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage($reason);
        self::deliver($type, ['subscription' => self::subscription()] + $extra);
    }

    public function testReadsASubscriptionTypeAddedLaterAsFarAsItCarriesAnInvoiceAndAFailure(): void
    {
        $event = self::deliver('subscription.paused', ['subscription' => self::subscription(), 'invoice' => self::invoice(), 'failure' => self::FAILURE]);
        self::assertSame([self::invoiceId(), self::CHECKOUT_URL, 'networks_unavailable'], [$event->invoice?->id, $event->checkoutUrl, $event->failure?->reason]);
    }

    public function testLeavesInvoiceEventsAsTheyWere(): void
    {
        $event = self::deliver('invoice.paid', ['invoice' => self::invoice()]);
        self::assertSame([null, null, null], [$event->subscription, $event->checkoutUrl, $event->failure]);
        self::assertSame(self::invoice()['id'], $event->invoice?->id);
    }

    public function testBuildsTheAnchoredLinkOfThePeriodInvoice(): void
    {
        $event = self::deliver(SubscriptionEventType::PAST_DUE, ['subscription' => self::subscription(), 'invoice' => self::invoice()]);
        $link = (new CheckoutLink())->forEvent($event, new PayoutAnchor(self::payout()));
        self::assertSame('https://stablevoy.com/pay/?i=' . self::invoiceId() . '#payout=evm:' . self::payout(), $link->url);
    }

    public function testRefusesALinkOfAnotherSiteAndAWalletTheShopDidNotConfirm(): void
    {
        $foreign = self::deliver(SubscriptionEventType::INVOICE_CREATED, ['subscription' => self::subscription(), 'invoice' => ['checkoutUrl' => 'https://evil.example/pay/?i=1'] + self::invoice()]);
        try {
            (new CheckoutLink())->forEvent($foreign, new PayoutAnchor(self::payout()));
            self::fail('Expected a refusal');
        } catch (UnexpectedResponseException) {
        }
        $event = self::deliver(SubscriptionEventType::INVOICE_CREATED, ['subscription' => self::subscription(), 'invoice' => self::invoice()]);
        $this->expectException(PayoutMismatchException::class);
        (new CheckoutLink())->forEvent($event, new PayoutAnchor('0x' . str_repeat('1', 40)));
    }

    public function testRefusesAnEventThatCarriesNoInvoice(): void
    {
        $event = self::deliver(SubscriptionEventType::PAST_DUE, ['subscription' => self::subscription(), 'invoice' => null, 'failure' => self::FAILURE]);
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('subscription.past_due event carries no invoice');
        (new CheckoutLink())->forEvent($event, new PayoutAnchor(self::payout()));
    }

    public function testTellsSubscriptionEventTypes(): void
    {
        self::assertTrue(SubscriptionEventType::isSubscriptionEvent('subscription.paused'));
        self::assertFalse(SubscriptionEventType::isSubscriptionEvent('invoice.paid'));
    }
}
