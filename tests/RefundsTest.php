<?php

declare(strict_types=1);

namespace Stablevoy\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Stablevoy\Exception\ApiException;
use Stablevoy\Exception\UnexpectedResponseException;
use Stablevoy\Model\CreateRefund;
use Stablevoy\Model\RefundStatus;
use Stablevoy\Tests\Support\ApiTestCase;
use Stablevoy\Tests\Support\OpenApi;

final class RefundsTest extends ApiTestCase
{
    private const INVOICE_ID = '0b7e2f4c-8d1a-4c3b-9e5f-1a2b3c4d5e6f';
    private const REFUND_ID = '2c4e6a8b-1d3f-4a5b-9c7d-0e2f4a6b8c1d';
    private const USDC = '0x833589fcd6edb6e08f4c7c32d4f71b54bda02913';
    private const BUYER = '0x3f5ce5fbfe3e9af3971dd833d26ba9b5c936f0be';

    public function testSendsEveryFieldWithTheIdempotencyKeyAndReadsTheRefundAndTheBuyerLink(): void
    {
        $answer = OpenApi::example('POST', '/v1/invoices/{invoiceId}/refunds', 201);
        $client = $this->client(self::json(201, $answer));
        $created = $client->refunds()->create(self::INVOICE_ID, new CreateRefund('12.50', 'EUR', 'base', self::USDC, self::BUYER, 'Out of stock'), 'order-1001-refund-1');
        self::assertSame('POST', $this->http->last()->getMethod());
        self::assertSame('https://api.stablevoy.com/v1/invoices/' . self::INVOICE_ID . '/refunds', (string) $this->http->last()->getUri());
        self::assertSame('order-1001-refund-1', $this->http->last()->getHeaderLine('Idempotency-Key'));
        self::assertSame(
            ['amount' => '12.50', 'currency' => 'EUR', 'network' => 'base', 'token' => self::USDC, 'refundAddress' => self::BUYER, 'reason' => 'Out of stock'],
            json_decode((string) $this->http->last()->getBody(), true),
        );
        self::assertSame($answer['refundUrl'], $created->refundUrl);
        $refund = $created->refund;
        self::assertSame([self::REFUND_ID, self::INVOICE_ID, RefundStatus::AWAITING_ADDRESS, 'base', '19990000', null, null, null, 'api_key'], [$refund->id, $refund->invoiceId, $refund->status, $refund->network, $refund->amount, $refund->refundAddress, $refund->addressRefusal, $refund->transfer, $refund->createdVia]);
        self::assertSame(['USDC', self::USDC, 6], [$refund->token->symbol, $refund->token->address, $refund->token->decimals]);
        self::assertEquals(new \DateTimeImmutable('2026-12-12T10:00:00.000Z'), $refund->createdAt);
    }

    public function testReadsWhoPaidTheLastLinkAndTheLastTransactionSent(): void
    {
        $answer = OpenApi::example('POST', '/v1/invoices/{invoiceId}/refunds', 201);
        self::assertIsArray($answer['refund']);
        $refund = $this->client(self::json(200, [
            'paidFrom' => [self::BUYER],
            'linkReplacement' => ['at' => '2026-12-26T09:00:00.000Z', 'apiKeyName' => null],
            'sent' => ['txHash' => '0xabc', 'at' => '2026-12-26T10:00:00.000Z', 'explorerUrl' => 'https://basescan.org/tx/0xabc'],
        ] + $answer['refund']))->refunds()->get(self::REFUND_ID);
        self::assertSame([self::BUYER], $refund->paidFrom);
        self::assertSame(['2026-12-26T09:00:00+00:00', null], [$refund->linkReplacement?->at->format(DATE_ATOM), $refund->linkReplacement?->apiKeyName]);
        self::assertSame(['0xabc', '2026-12-26T10:00:00+00:00', 'https://basescan.org/tx/0xabc'], [$refund->sent?->txHash, $refund->sent?->at->format(DATE_ATOM), $refund->sent?->explorerUrl]);
    }

    public function testReadsARefundRecordedBeforeTheApiSentThoseFields(): void
    {
        $answer = OpenApi::example('POST', '/v1/invoices/{invoiceId}/refunds', 201);
        self::assertIsArray($answer['refund']);
        $refund = $this->client(self::json(200, array_diff_key($answer['refund'], ['paidFrom' => 1, 'linkReplacement' => 1, 'sent' => 1])))->refunds()->get(self::REFUND_ID);
        self::assertSame([null, null, null], [$refund->paidFrom, $refund->linkReplacement, $refund->sent]);
    }

    public function testSendsAnEmptyBodyForAFullRefund(): void
    {
        $client = $this->client(self::json(201, OpenApi::example('POST', '/v1/invoices/{invoiceId}/refunds', 201)));
        $client->refunds()->create(self::INVOICE_ID);
        self::assertSame('[]', (string) $this->http->last()->getBody());
        self::assertFalse($this->http->last()->hasHeader('Idempotency-Key'));
    }

    /** @return iterable<string, array{0: callable(): CreateRefund}> */
    public static function badRequests(): iterable
    {
        yield 'amount without currency' => [static fn() => new CreateRefund('1')];
        yield 'currency without amount' => [static fn() => new CreateRefund(currency: 'USD')];
        yield 'a comma' => [static fn() => new CreateRefund('1,5', 'USD')];
        yield 'a leading zero' => [static fn() => new CreateRefund('01', 'USD')];
        yield 'a trailing newline' => [static fn() => new CreateRefund("1\n", 'USD')];
        yield 'too long' => [static fn() => new CreateRefund(str_repeat('1', 25), 'USD')];
        yield 'lower case currency' => [static fn() => new CreateRefund('1', 'usd')];
        yield 'empty network' => [static fn() => new CreateRefund(network: '')];
        yield 'long address' => [static fn() => new CreateRefund(refundAddress: str_repeat('x', 65))];
        yield 'address not UTF-8' => [static fn() => new CreateRefund(refundAddress: "\xff")];
        yield 'long reason' => [static fn() => new CreateRefund(reason: str_repeat('x', 201))];
        yield 'empty reason' => [static fn() => new CreateRefund(reason: '')];
    }

    /** @dataProvider badRequests */
    #[DataProvider('badRequests')]
    public function testRefusesARequestOfTheWrongShape(callable $make): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $make();
    }

    public function testRefusesABadIdOrIdempotencyKeyBeforeSendingAnything(): void
    {
        $client = $this->client();
        $calls = [
            static fn() => $client->refunds()->create('order-1'),
            static fn() => $client->refunds()->create(self::INVOICE_ID, new CreateRefund(), 'has space'),
            static fn() => $client->refunds()->list('1'),
            static fn() => $client->refunds()->get('../stores'),
            static fn() => $client->refunds()->cancel('1'),
            static fn() => $client->refunds()->newLink('1'),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                self::fail('Expected a refusal');
            } catch (\InvalidArgumentException) {
            }
        }
        self::assertSame([], $this->http->requests);
    }

    public function testPassesOnTheCodeOfARefusal(): void
    {
        $client = $this->client(self::json(409, self::problem(409, 'refunds_unavailable_with_plugin', 'Refund this order from the order screen of your shop.')));
        try {
            $client->refunds()->create(self::INVOICE_ID);
            self::fail('Expected a refusal');
        } catch (ApiException $e) {
            self::assertSame([409, 'refunds_unavailable_with_plugin'], [$e->status, $e->errorCode]);
        }
    }

    public function testListsTheRefundsOfAnInvoiceWithWhatIsLeftToRefund(): void
    {
        $list = $this->client(self::json(200, OpenApi::example('GET', '/v1/invoices/{invoiceId}/refunds', 200)))->refunds()->list(self::INVOICE_ID);
        self::assertSame(['GET', 'https://api.stablevoy.com/v1/invoices/' . self::INVOICE_ID . '/refunds'], [$this->http->last()->getMethod(), (string) $this->http->last()->getUri()]);
        self::assertSame([self::REFUND_ID], array_map(static fn($r) => $r->id, $list->refunds));
        $left = $list->refundable[0];
        self::assertSame(['base', self::USDC, 6, '19990000', '0'], [$left->network, $left->token, $left->tokenDecimals, $left->confirmed, $left->remaining]);
    }

    public function testGetsACompletedRefundWithItsTransfer(): void
    {
        $refund = $this->client(self::json(200, OpenApi::example('GET', '/v1/refunds/{refundId}', 200)))->refunds()->get(self::REFUND_ID);
        self::assertSame('https://api.stablevoy.com/v1/refunds/' . self::REFUND_ID, (string) $this->http->last()->getUri());
        self::assertSame([RefundStatus::COMPLETED, 'buyer_link', 'Out of stock', ['0x8ba1f109551bd432803012645ac136ddd64dba72']], [$refund->status, $refund->addressSource, $refund->reason, $refund->senders]);
        self::assertSame(['0x8ba1f109551bd432803012645ac136ddd64dba72', 23456789], [$refund->transfer?->from, $refund->transfer?->blockNumber]);
        self::assertStringStartsWith('https://basescan.org/tx/', (string) $refund->transfer?->explorerUrl);
        self::assertSame((string) $refund->transfer?->txHash, substr((string) $refund->transfer?->explorerUrl, 24));
        self::assertEquals(new \DateTimeImmutable('2026-12-12T11:03:00.000Z'), $refund->completedAt);
        self::assertNull($refund->cancelledAt);
    }

    public function testReadsAnAddressRefusedByScreening(): void
    {
        $answer = ['status' => 'awaiting_address', 'addressRefusal' => ['code' => 'sanctioned_address', 'at' => '2026-12-12T10:10:00.000Z']] + OpenApi::example('GET', '/v1/refunds/{refundId}', 200);
        $refusal = $this->client(self::json(200, $answer))->refunds()->get(self::REFUND_ID)->addressRefusal;
        self::assertNotNull($refusal);
        self::assertSame('sanctioned_address', $refusal->code);
        self::assertEquals(new \DateTimeImmutable('2026-12-12T10:10:00.000Z'), $refusal->at);
    }

    public function testCancelsARefundAndMakesANewBuyerLink(): void
    {
        $link = OpenApi::example('POST', '/v1/refunds/{refundId}/link', 200);
        $client = $this->client(self::json(200, OpenApi::example('POST', '/v1/refunds/{refundId}/cancel', 200)), self::json(200, $link));
        self::assertSame(RefundStatus::CANCELLED, $client->refunds()->cancel(self::REFUND_ID)->status);
        self::assertSame(['POST', 'https://api.stablevoy.com/v1/refunds/' . self::REFUND_ID . '/cancel', '[]'], [$this->http->last()->getMethod(), (string) $this->http->last()->getUri(), (string) $this->http->last()->getBody()]);
        self::assertSame($link['refundUrl'], $client->refunds()->newLink(self::REFUND_ID));
        self::assertSame('https://api.stablevoy.com/v1/refunds/' . self::REFUND_ID . '/link', (string) $this->http->last()->getUri());
    }

    public function testRefusesAnAnswerWithoutTheRefund(): void
    {
        $answer = OpenApi::example('GET', '/v1/refunds/{refundId}', 200);
        unset($answer['token']);
        $this->expectException(UnexpectedResponseException::class);
        $this->client(self::json(200, $answer))->refunds()->get(self::REFUND_ID);
    }

    public function testReadsTheRefundFieldsOfAnInvoice(): void
    {
        $invoice = ['refundedAmount' => [['network' => 'base', 'token' => self::USDC, 'amount' => '5000000']], 'fullyRefunded' => false] + OpenApi::example('GET', '/v1/invoices/{invoiceId}', 200);
        $read = $this->client(self::json(200, $invoice))->invoices()->get(self::INVOICE_ID);
        self::assertSame(['base', self::USDC, '5000000'], [$read->refundedAmount[0]->network ?? null, $read->refundedAmount[0]->token ?? null, $read->refundedAmount[0]->amount ?? null]);
        self::assertFalse($read->fullyRefunded);
    }
}
