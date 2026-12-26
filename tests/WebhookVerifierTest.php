<?php

declare(strict_types=1);

namespace Stablevoy\Tests;

use PHPUnit\Framework\TestCase;
use Stablevoy\Exception\SignatureException;
use Stablevoy\Tests\Support\FixedClock;
use Stablevoy\Tests\Support\OpenApi;
use Stablevoy\Tests\Support\Vectors;
use Stablevoy\Webhook\Verifier;

/** The vectors in tests/Fixtures/webhook-vectors.json were signed by the API's own TypeScript signer. */
final class WebhookVerifierTest extends TestCase
{
    /** @var array{secret: string, cases: list<array{name: string, timestamp: int, body: string, header: string}>} */
    private array $vectors;

    protected function setUp(): void
    {
        /** @var array{secret: string, cases: list<array{name: string, timestamp: int, body: string, header: string}>} $vectors */
        $vectors = json_decode((string) file_get_contents(__DIR__ . '/Fixtures/webhook-vectors.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->vectors = $vectors;
    }

    public function testAcceptsWhatTheApiSigned(): void
    {
        foreach ($this->vectors['cases'] as $case) {
            $verifier = new Verifier($this->vectors['secret'], 300, new FixedClock($case['timestamp'] + 10));
            $event = $verifier->verify($case['body'], $case['header']);
            $body = json_decode($case['body'], true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($body);
            self::assertSame($body['id'], $event->id, $case['name']);
            self::assertSame($body['type'], $event->type, $case['name']);
        }
    }

    public function testGivesTheInvoiceOfAnInvoiceEventAndTheDataOfOthers(): void
    {
        [$paid, $test] = $this->vectors['cases'];
        $verifier = new Verifier($this->vectors['secret'], 300, new FixedClock($paid['timestamp']));
        $event = $verifier->verify($paid['body'], $paid['header']);
        self::assertNotNull($event->invoice);
        self::assertSame('2026-10-25T10:00:00+00:00', $event->createdAt->format(DATE_ATOM));

        $verifier = new Verifier($this->vectors['secret'], 300, new FixedClock($test['timestamp']));
        $event = $verifier->verify($test['body'], $test['header']);
        self::assertNull($event->invoice);
        self::assertSame('Test event from Stablevoy, café', $event->data['message']);
    }

    public function testGivesTheDataOfAPayoutAttentionEventWithoutAnInvoice(): void
    {
        $case = $this->vectors['cases'][3];
        self::assertSame('store.payout_attention', $case['name']);
        $event = (new Verifier($this->vectors['secret'], 300, new FixedClock($case['timestamp'])))->verify($case['body'], $case['header']);
        self::assertSame('store.payout_attention', $event->type);
        self::assertNull($event->invoice);
        $payout = $event->data['payout'];
        self::assertIsArray($payout);
        self::assertSame('unacknowledged', $payout['status']);
        self::assertSame(['base', 'arbitrum'], $payout['blockedNetworks']);
        self::assertSame('https://stablevoy.com/app/', $payout['dashboardUrl']);
    }

    public function testReadsTheSourceOfAnInvoiceEventAndAcceptsAnOlderEventWithoutIt(): void
    {
        [$old, , $current] = $this->vectors['cases'];
        $verifier = new Verifier($this->vectors['secret'], 300, new FixedClock($current['timestamp']));
        $source = $verifier->verify($current['body'], $current['header'])->invoice?->source;
        self::assertSame(['plugin', 'woocommerce', '2f6a8c1e-4b3d-4e5f-9a7b-8c9d0e1f2a3b'], [$source?->kind, $source?->platform, $source?->apiKeyId]);

        $verifier = new Verifier($this->vectors['secret'], 300, new FixedClock($old['timestamp']));
        self::assertNull($verifier->verify($old['body'], $old['header'])->invoice?->source);
    }

    public function testAcceptsAStoredInvoiceEventRecordedBeforeTheLateInvoiceFieldsWithoutThem(): void
    {
        [$old] = $this->vectors['cases'];
        $invoice = (new Verifier($this->vectors['secret'], 300, new FixedClock($old['timestamp'])))->verify($old['body'], $old['header'])->invoice;
        self::assertNotNull($invoice);
        self::assertSame([null, null, null, null, null], [$invoice->source, $invoice->pricing, $invoice->refundedAmount, $invoice->fullyRefunded, $invoice->shortfallUsdCents]);
    }

    public function testReadsEveryLateInvoiceFieldAnEventCarries(): void
    {
        $invoice = ['shortfallUsdCents' => 80, 'fullyRefunded' => true] + OpenApi::example('GET', '/v1/invoices/{invoiceId}', 200);
        $body = json_encode(['id' => 'e2a5c1d4-3b6f-4e8a-9c7d-1f2e3a4b5c6d', 'type' => 'invoice.paid', 'createdAt' => '2026-12-18T10:00:00.000Z', 'data' => ['invoice' => $invoice]], JSON_THROW_ON_ERROR);
        $read = (new Verifier($this->vectors['secret'], 300, new FixedClock(1000)))->verify($body, 't=1000,v1=' . hash_hmac('sha256', '1000.' . $body, $this->vectors['secret']))->invoice;
        self::assertNotNull($read);
        self::assertSame(['plugin', null, [], true, 80], [$read->source?->kind, $read->pricing, $read->refundedAmount, $read->fullyRefunded, $read->shortfallUsdCents]);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function tampered(): iterable
    {
        yield 'changed body' => ['body', '', 'does not match'];
        yield 'wrong secret' => ['secret', '', 'does not match'];
        yield 'missing header' => ['header', '', 'header is missing'];
        yield 'no timestamp' => ['header', 'v1=abc', 'malformed'];
        yield 'no signature' => ['header', 't=1792900000', 'malformed'];
        yield 'too old' => ['clock', '301', 'too old'];
        yield 'from the future' => ['clock', '-301', 'too old'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('tampered')]
    public function testRefusesWhatWasNotSignedByStablevoy(string $what, string $value, string $reason): void
    {
        $case = $this->vectors['cases'][0];
        $body = $what === 'body' ? str_replace('paid', 'pa1d', $case['body']) : $case['body'];
        $header = $what === 'header' ? $value : $case['header'];
        $secret = $what === 'secret' ? 'whsec_other' : $this->vectors['secret'];
        $now = $case['timestamp'] + ($what === 'clock' ? (int) $value : 0);
        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage($reason);
        (new Verifier($secret, 300, new FixedClock($now)))->verify($body, $header);
    }

    public function testReadsTheHeaderByTheRuleOfEverySdk(): void
    {
        $case = $this->vectors['cases'][0];
        $verifier = new Verifier($this->vectors['secret'], 300, new FixedClock($case['timestamp']));
        foreach (Vectors::texts('headers', 'accepted') as $header) {
            self::assertSame('invoice.paid', $verifier->verify($case['body'], $header)->type, $header);
        }
        foreach (Vectors::texts('headers', 'refused') as $header) {
            try {
                $verifier->verify($case['body'], $header);
            } catch (SignatureException) {
                continue;
            }
            self::fail('Accepted: ' . $header);
        }
    }

    public function testRefusesASignedBodyThatIsNotStrictJson(): void
    {
        $bodies = Vectors::section('bodies')['refusedBase64'];
        self::assertIsArray($bodies);
        self::assertNotSame([], $bodies);
        $verifier = new Verifier($this->vectors['secret'], 300, new FixedClock(1000));
        foreach ($bodies as $name => $encoded) {
            self::assertIsString($encoded);
            $body = (string) base64_decode($encoded, true);
            try {
                $verifier->verify($body, 't=1000,v1=' . hash_hmac('sha256', '1000.' . $body, $this->vectors['secret']));
            } catch (SignatureException) {
                continue;
            }
            self::fail('Accepted: ' . $name);
        }
    }

    public function testAcceptsAnyOfSeveralSignatures(): void
    {
        $case = $this->vectors['cases'][0];
        $header = str_replace(',v1=', ',v1=' . str_repeat('0', 64) . ',v1=', $case['header']);
        $event = (new Verifier($this->vectors['secret'], 300, new FixedClock($case['timestamp'])))->verify($case['body'], $header);
        self::assertSame('invoice.paid', $event->type);
    }

    public function testRefusesASignedBodyThatIsNoEvent(): void
    {
        $secret = $this->vectors['secret'];
        $body = '{"hello":"world"}';
        $header = 't=1000,v1=' . hash_hmac('sha256', '1000.' . $body, $secret);
        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage('is not a Stablevoy event');
        (new Verifier($secret, 300, new FixedClock(1000)))->verify($body, $header);
    }

    public function testAcceptsASecretReadFromAFileWithALineBreakAtTheEnd(): void
    {
        $case = $this->vectors['cases'][0];
        self::assertSame('invoice.paid', (new Verifier($this->vectors['secret'] . "\n", 300, new FixedClock($case['timestamp'])))->verify($case['body'], $case['header'])->type);
    }

    public function testNeedsASecretAndAPositiveTolerance(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Verifier('', 300, new FixedClock(0));
    }

    public function testNeedsAPositiveTolerance(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Verifier('whsec_x', 0, new FixedClock(0));
    }

    public function testCreateChecksTheSecretToo(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Verifier::create('');
    }

    public function testCreateUsesTheSystemClockSoAnOldVectorIsRefused(): void
    {
        $paid = $this->vectors['cases'][0];
        $this->expectExceptionMessage('too old');
        Verifier::create($this->vectors['secret'])->verify($paid['body'], $paid['header']);
    }

    public function testCreateTakes300SecondsByDefaultAndTheToleranceItIsGiven(): void
    {
        $paid = $this->vectors['cases'][0];
        $sign = fn(int $at): string => 't=' . $at . ',v1=' . hash_hmac('sha256', $at . '.' . $paid['body'], $this->vectors['secret']);
        $tenMinutesAgo = $sign(time() - 600);
        self::assertSame('invoice.paid', Verifier::create($this->vectors['secret'], 900)->verify($paid['body'], $tenMinutesAgo)->type);
        self::assertSame('invoice.paid', Verifier::create($this->vectors['secret'])->verify($paid['body'], $sign(time() - 60))->type);
        $this->expectExceptionMessage('too old');
        Verifier::create($this->vectors['secret'])->verify($paid['body'], $tenMinutesAgo);
    }
}
