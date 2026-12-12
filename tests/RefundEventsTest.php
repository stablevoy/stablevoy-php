<?php

declare(strict_types=1);

namespace Stablevoy\Tests;

use PHPUnit\Framework\TestCase;
use Stablevoy\Model\RefundEventType;
use Stablevoy\Model\RefundStatus;
use Stablevoy\Tests\Support\FixedClock;
use Stablevoy\Tests\Support\OpenApi;
use Stablevoy\Webhook\Verifier;
use Stablevoy\Webhook\WebhookEvent;

final class RefundEventsTest extends TestCase
{
    private const SECRET = 'svwhsec_test_refund_events';
    private const NOW = 1_796_000_000;

    /** @param array<mixed> $data */
    private static function deliver(string $type, array $data): WebhookEvent
    {
        $body = json_encode(['id' => '5c1d2e3f-4a5b-4c6d-8e7f-9a0b1c2d3e4f', 'type' => $type, 'createdAt' => '2026-12-12T11:03:05.000Z', 'data' => $data], JSON_THROW_ON_ERROR);
        $v1 = hash_hmac('sha256', self::NOW . '.' . $body, self::SECRET);
        return (new Verifier(self::SECRET, 300, new FixedClock(self::NOW)))->verify($body, 't=' . self::NOW . ',v1=' . $v1);
    }

    public function testGivesTheRefundOfEveryRefundEventAndNoInvoice(): void
    {
        $refund = OpenApi::example('GET', '/v1/refunds/{refundId}', 200);
        foreach ([RefundEventType::ADDRESS_PROVIDED, RefundEventType::COMPLETED, RefundEventType::CANCELLED] as $type) {
            $event = self::deliver($type, ['refund' => $refund]);
            self::assertTrue(RefundEventType::isRefundEvent($event->type));
            self::assertNull($event->invoice);
            self::assertNull($event->subscription);
            self::assertSame([$refund['id'], $refund['invoiceId'], RefundStatus::COMPLETED], [$event->refund?->id, $event->refund?->invoiceId, $event->refund?->status]);
            self::assertSame(['refund' => $refund], $event->data);
        }
    }

    public function testGivesNoRefundOnOtherEvents(): void
    {
        $event = self::deliver('invoice.paid', ['invoice' => OpenApi::example('GET', '/v1/invoices/{invoiceId}', 200)]);
        self::assertNull($event->refund);
        self::assertFalse(RefundEventType::isRefundEvent($event->type));
    }
}
