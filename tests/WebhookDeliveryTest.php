<?php

declare(strict_types=1);

namespace Stablevoy\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Stablevoy\Client;
use Stablevoy\Exception\ApiException;
use Stablevoy\Exception\RateLimitedException;
use Stablevoy\Exception\UnexpectedResponseException;
use Stablevoy\Model\WebhookDeliveryAttempt;
use Stablevoy\Model\WebhookEventRecord;
use Stablevoy\Tests\Support\ApiTestCase;
use Stablevoy\Tests\Support\OpenApi;

final class WebhookDeliveryTest extends ApiTestCase
{
    private const STORE = '7c3360b5-e8cc-4775-8a13-7324d4f1296e';
    private const EVENT = '7a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d';

    public function testSendsATestEventAndReturnsItsId(): void
    {
        $example = OpenApi::example('POST', '/v1/stores/{storeId}/webhook/test', 202);
        self::assertSame($example['eventId'], $this->client(self::json(202, $example))->stores()->sendTestWebhook(self::STORE));
        self::assertSame('POST', $this->http->last()->getMethod());
        self::assertSame('https://api.stablevoy.com/v1/stores/' . self::STORE . '/webhook/test', (string) $this->http->last()->getUri());
    }

    public function testNamesAStoreWithoutAWebhookUrl(): void
    {
        $client = $this->client(self::json(409, self::problem(409, 'webhook_not_configured', 'The store has no webhook URL')));
        try {
            $client->stores()->sendTestWebhook(self::STORE);
            self::fail('The API refused the test event');
        } catch (ApiException $e) {
            self::assertSame(ApiException::WEBHOOK_NOT_CONFIGURED, $e->errorCode);
        }
    }

    public function testDoesNotRepeatATestEventOverTheAllowance(): void
    {
        $client = $this->client(self::json(429, self::problem(429, 'rate_limited', 'Too many test events')));
        try {
            $client->stores()->sendTestWebhook(self::STORE);
            self::fail('The API refused the test event');
        } catch (RateLimitedException) {
            self::assertCount(1, $this->http->requests);
        }
    }

    public function testReadsADeliveredEvent(): void
    {
        $event = $this->client(self::json(200, OpenApi::example('GET', '/v1/stores/{storeId}/webhook-events/{eventId}', 200)))->stores()->webhookEvent(self::STORE, self::EVENT);
        self::assertSame('https://api.stablevoy.com/v1/stores/' . self::STORE . '/webhook-events/' . self::EVENT, (string) $this->http->last()->getUri());
        self::assertSame([WebhookEventRecord::DELIVERED, 1, null], [$event->deliveryStatus, $event->attempts, $event->lastError]);
        self::assertEquals([new WebhookDeliveryAttempt(1, 200, null, 182, new \DateTimeImmutable('2026-10-16T12:00:01.000Z'))], $event->deliveries);
    }

    public function testReadsWhatTheEndpointAnsweredToARefusedEvent(): void
    {
        $event = $this->client(self::json(200, [
            'id' => self::EVENT,
            'type' => 'webhook.test',
            'deliveryStatus' => 'pending',
            'attempts' => 2,
            'nextAttemptAt' => '2026-10-16T12:02:31.000Z',
            'lastError' => 'Timed out',
            'createdAt' => '2026-10-16T12:00:00.000Z',
            'deliveries' => [
                ['attempt' => 1, 'statusCode' => 403, 'error' => 'Endpoint answered HTTP 403', 'durationMs' => 95, 'attemptedAt' => '2026-10-16T12:00:01.000Z'],
                ['attempt' => 2, 'statusCode' => null, 'error' => 'Timed out', 'durationMs' => 10000, 'attemptedAt' => '2026-10-16T12:00:31.000Z'],
            ],
        ]))->stores()->webhookEvent(self::STORE, self::EVENT);
        self::assertEquals(new WebhookEventRecord(
            self::EVENT,
            'webhook.test',
            WebhookEventRecord::PENDING,
            2,
            new \DateTimeImmutable('2026-10-16T12:02:31.000Z'),
            'Timed out',
            new \DateTimeImmutable('2026-10-16T12:00:00.000Z'),
            [
                new WebhookDeliveryAttempt(1, 403, 'Endpoint answered HTTP 403', 95, new \DateTimeImmutable('2026-10-16T12:00:01.000Z')),
                new WebhookDeliveryAttempt(2, null, 'Timed out', 10000, new \DateTimeImmutable('2026-10-16T12:00:31.000Z')),
            ],
        ), $event);
    }

    public function testRefusesAnEventWithoutItsDeliveries(): void
    {
        $example = OpenApi::example('GET', '/v1/stores/{storeId}/webhook-events/{eventId}', 200);
        unset($example['deliveries']);
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('webhook event.deliveries is missing');
        $this->client(self::json(200, $example))->stores()->webhookEvent(self::STORE, self::EVENT);
    }

    /** @return iterable<string, array{callable(Client): mixed, non-empty-string}> */
    public static function wrongIds(): iterable
    {
        yield 'store of a test event' => [static fn(Client $c): string => $c->stores()->sendTestWebhook('..'), 'A store id is a UUID'];
        yield 'store of an event' => [static fn(Client $c): WebhookEventRecord => $c->stores()->webhookEvent('..', self::EVENT), 'A store id is a UUID'];
        yield 'event' => [static fn(Client $c): WebhookEventRecord => $c->stores()->webhookEvent(self::STORE, '../secret'), 'An event id is a UUID'];
        yield 'event with a line break' => [static fn(Client $c): WebhookEventRecord => $c->stores()->webhookEvent(self::STORE, self::EVENT . "\n"), 'An event id is a UUID'];
    }

    /**
     * @param callable(Client): mixed $call
     * @param non-empty-string $message
     */
    #[DataProvider('wrongIds')]
    public function testRefusesAnIdThatIsNotAUuidBeforeARequest(callable $call, string $message): void
    {
        $client = $this->client();
        try {
            $call($client);
            self::fail('The id is not a UUID');
        } catch (\InvalidArgumentException $e) {
            self::assertStringStartsWith($message, $e->getMessage());
            self::assertSame([], $this->http->requests);
        }
    }
}
