<?php

declare(strict_types=1);

namespace Stablevoy\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Stablevoy\Exception\UnexpectedResponseException;
use Stablevoy\Exception\ValidationException;
use Stablevoy\Model\CreateSubscription;
use Stablevoy\Model\SubscriptionFilter;
use Stablevoy\Model\SubscriptionInterval;
use Stablevoy\Model\SubscriptionStatus;
use Stablevoy\Tests\Support\ApiTestCase;
use Stablevoy\Tests\Support\OpenApi;

final class SubscriptionsTest extends ApiTestCase
{
    private const ID = '7a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d';

    public function testSendsEveryFieldAndReadsTheSubscriptionAndItsFirstInvoice(): void
    {
        $answer = OpenApi::example('POST', '/v1/subscriptions', 201);
        $client = $this->client(self::json(201, $answer));
        $request = new CreateSubscription(
            null,
            SubscriptionInterval::WEEK,
            intervalCount: 2,
            startsAt: new \DateTimeImmutable('2027-01-01T02:00:00+02:00'),
            endsAfter: 12,
            paymentWindowMinutes: 4320,
            externalReference: 'customer-77-gold',
            returnUrl: 'https://shop.example/thanks',
            amount: 1850,
            currency: 'EUR',
        );
        $created = $client->subscriptions()->create($request, 'customer-77-gold');
        self::assertSame('POST', $this->http->last()->getMethod());
        self::assertSame('https://api.stablevoy.com/v1/subscriptions', (string) $this->http->last()->getUri());
        self::assertSame('customer-77-gold', $this->http->last()->getHeaderLine('Idempotency-Key'));
        self::assertSame(
            ['amount' => 1850, 'currency' => 'EUR', 'interval' => 'week', 'intervalCount' => 2, 'startsAt' => '2027-01-01T00:00:00.000Z', 'endsAfter' => 12, 'paymentWindowMinutes' => 4320, 'externalReference' => 'customer-77-gold', 'returnUrl' => 'https://shop.example/thanks'],
            json_decode((string) $this->http->last()->getBody(), true),
        );
        $sub = $answer['subscription'];
        self::assertIsArray($sub);
        self::assertSame([$sub['id'], SubscriptionStatus::ACTIVE, 'month', 4320, null], [$created->subscription->id, $created->subscription->status, $created->subscription->interval, $created->subscription->paymentWindowMinutes, $created->subscription->endsAt]);
        self::assertIsString($sub['nextPeriodAt']);
        self::assertEquals(new \DateTimeImmutable($sub['nextPeriodAt']), $created->subscription->nextPeriodAt);
        $invoice = $answer['invoice'];
        self::assertIsArray($invoice);
        self::assertSame($invoice['id'], $created->invoice?->invoice->id);
        self::assertMatchesRegularExpression('#/pay/\?i=#', (string) $created->invoice?->checkoutUrl);
        self::assertSame($answer['replayed'], $created->replayed);
    }

    public function testReadsASubscriptionThatStartsLaterWithoutAnInvoice(): void
    {
        $answer = ['invoice' => null] + OpenApi::example('POST', '/v1/subscriptions', 201);
        $created = $this->client(self::json(201, $answer))->subscriptions()->create(new CreateSubscription(1999, SubscriptionInterval::MONTH, startsAt: new \DateTimeImmutable('2027-01-01T00:00:00Z')));
        self::assertNull($created->invoice);
        self::assertSame(['amountUsdCents' => 1999, 'interval' => 'month', 'startsAt' => '2027-01-01T00:00:00.000Z'], json_decode((string) $this->http->last()->getBody(), true));
    }

    public function testBuildsAPriceInAnotherCurrency(): void
    {
        self::assertSame(['amount' => 1500, 'currency' => 'JPY', 'interval' => 'year'], CreateSubscription::inCurrency(1500, 'JPY', SubscriptionInterval::YEAR)->toArray());
    }

    /** @return iterable<string, array{0: callable(): CreateSubscription}> */
    public static function badRequests(): iterable
    {
        yield 'no price' => [static fn() => new CreateSubscription(null, SubscriptionInterval::MONTH)];
        yield 'both price forms' => [static fn() => new CreateSubscription(100, SubscriptionInterval::MONTH, amount: 100, currency: 'EUR')];
        yield 'an unknown interval' => [static fn() => new CreateSubscription(100, 'fortnight')];
        yield 'a zero count' => [static fn() => new CreateSubscription(100, SubscriptionInterval::MONTH, intervalCount: 0)];
        yield 'a zero window' => [static fn() => new CreateSubscription(100, SubscriptionInterval::MONTH, paymentWindowMinutes: 0)];
        yield 'both ends' => [static fn() => new CreateSubscription(100, SubscriptionInterval::MONTH, endsAfter: 3, endsAt: new \DateTimeImmutable('2027-06-01'))];
    }

    /** @dataProvider badRequests */
    #[DataProvider('badRequests')]
    public function testRefusesARequestOfTheWrongShape(callable $make): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $make();
    }

    public function testRefusesAnIdempotencyKeyWithSpacesBeforeSendingAnything(): void
    {
        $client = $this->client();
        try {
            $client->subscriptions()->create(new CreateSubscription(1999, SubscriptionInterval::MONTH), 'customer 77');
            self::fail('Expected a refusal');
        } catch (\InvalidArgumentException) {
            self::assertSame([], $this->http->requests);
        }
    }

    public function testPassesOnTheCodeOfARefusal(): void
    {
        $client = $this->client(self::json(422, self::problem(422, 'invalid_payment_window', 'The payment window is longer than one period')));
        try {
            $client->subscriptions()->create(new CreateSubscription(1999, SubscriptionInterval::DAY, paymentWindowMinutes: 10080));
            self::fail('Expected a refusal');
        } catch (ValidationException $e) {
            self::assertSame('invalid_payment_window', $e->errorCode);
        }
    }

    public function testRefusesAnAnswerWithoutTheSubscription(): void
    {
        $answer = OpenApi::example('POST', '/v1/subscriptions', 201);
        unset($answer['subscription']);
        $this->expectException(UnexpectedResponseException::class);
        $this->client(self::json(201, $answer))->subscriptions()->create(new CreateSubscription(1999, SubscriptionInterval::MONTH));
    }

    public function testReadsOneSubscriptionWithItsPeriodsAndTheirInvoices(): void
    {
        $answer = OpenApi::example('GET', '/v1/subscriptions/{subscriptionId}', 200);
        $detail = $this->client(self::json(200, $answer))->subscriptions()->get(self::ID);
        self::assertSame('https://api.stablevoy.com/v1/subscriptions/' . self::ID, (string) $this->http->last()->getUri());
        $periods = $answer['periods'];
        self::assertIsArray($periods);
        $period = $periods[0];
        self::assertIsArray($period);
        $first = $detail->periods[0];
        self::assertSame([$period['index'], $period['status'], $period['attempts'], $period['failureReason']], [$first->index, $first->status, $first->attempts, $first->failureReason]);
        self::assertIsString($period['start']);
        self::assertEquals(new \DateTimeImmutable($period['start']), $first->start);
        $invoices = $period['invoices'];
        self::assertIsArray($invoices);
        self::assertCount(count($invoices), $first->invoices);
        self::assertSame($answer['id'], $detail->subscription->id);
    }

    /** @return iterable<string, array{0: string}> */
    public static function badIds(): iterable
    {
        yield 'a path' => ['../invoices'];
        yield 'a short id' => ['7a1b2c3d'];
        yield 'empty' => [''];
    }

    #[DataProvider('badIds')]
    public function testRefusesABadIdBeforeSendingAnything(string $id): void
    {
        $client = $this->client();
        foreach ([static fn() => $client->subscriptions()->get($id), static fn() => $client->subscriptions()->cancel($id, true)] as $call) {
            try {
                $call();
                self::fail('Expected a refusal');
            } catch (\InvalidArgumentException) {
            }
        }
        self::assertSame([], $this->http->requests);
    }

    public function testListsWithFiltersAndWalksEveryPage(): void
    {
        $page = OpenApi::example('GET', '/v1/subscriptions', 200);
        $client = $this->client(self::json(200, ['nextCursor' => self::ID] + $page), self::json(200, $page));
        $ids = [];
        foreach ($client->subscriptions()->all(new SubscriptionFilter(SubscriptionStatus::PAST_DUE, 'customer 77', '2026-11-01'), 20) as $s) {
            $ids[] = $s->id;
        }
        self::assertCount(2, $ids);
        self::assertSame(
            [
                'https://api.stablevoy.com/v1/subscriptions?limit=20&status=past_due&externalReference=customer%2077&createdFrom=2026-11-01',
                'https://api.stablevoy.com/v1/subscriptions?limit=20&cursor=' . self::ID . '&status=past_due&externalReference=customer%2077&createdFrom=2026-11-01',
            ],
            array_map(static fn($r) => (string) $r->getUri(), $this->http->requests),
        );
    }

    public function testListsTheFirstPageWithoutFilters(): void
    {
        $page = OpenApi::example('GET', '/v1/subscriptions', 200);
        $this->client(self::json(200, $page))->subscriptions()->list();
        self::assertSame('https://api.stablevoy.com/v1/subscriptions?limit=50', (string) $this->http->last()->getUri());
    }

    /** @return iterable<string, array{0: callable(\Stablevoy\Client): mixed}> */
    public static function badListOptions(): iterable
    {
        yield 'limit 0' => [static fn(\Stablevoy\Client $c) => $c->subscriptions()->list(0)];
        yield 'limit 101' => [static fn(\Stablevoy\Client $c) => $c->subscriptions()->list(101)];
        yield 'a bad cursor' => [static fn(\Stablevoy\Client $c) => $c->subscriptions()->list(50, 'next')];
        yield 'a bad day' => [static fn(\Stablevoy\Client $c) => new SubscriptionFilter(createdFrom: '1.11.2026')];
        yield 'an empty reference' => [static fn(\Stablevoy\Client $c) => new SubscriptionFilter(externalReference: '')];
        yield 'a long reference' => [static fn(\Stablevoy\Client $c) => new SubscriptionFilter(externalReference: str_repeat('a', 201))];
    }

    #[DataProvider('badListOptions')]
    public function testRefusesBadListOptions(callable $call): void
    {
        $client = $this->client();
        $this->expectException(\InvalidArgumentException::class);
        try {
            $call($client);
        } finally {
            self::assertSame([], $this->http->requests);
        }
    }

    public function testCancelsAtTheEndOfThePeriodOrNowAsAsked(): void
    {
        $answer = OpenApi::example('POST', '/v1/subscriptions/{subscriptionId}/cancel', 200);
        $client = $this->client(self::json(200, $answer), self::json(200, $answer));
        self::assertSame($answer['cancelAtPeriodEnd'], $client->subscriptions()->cancel(self::ID, true)->subscription->cancelAtPeriodEnd);
        self::assertSame('https://api.stablevoy.com/v1/subscriptions/' . self::ID . '/cancel', (string) $this->http->last()->getUri());
        self::assertSame(['atPeriodEnd' => true], json_decode((string) $this->http->last()->getBody(), true));
        $client->subscriptions()->cancel(self::ID, false);
        self::assertSame(['atPeriodEnd' => false], json_decode((string) $this->http->last()->getBody(), true));
    }
}
