<?php

declare(strict_types=1);

namespace Stablevoy\Tests;

use Stablevoy\Exception\UnexpectedResponseException;
use Stablevoy\Model\PayoutSources;
use Stablevoy\Model\Store;
use Stablevoy\Model\UnderpaymentTolerance;
use Stablevoy\Model\WebhookHealth;
use Stablevoy\Tests\Support\ApiTestCase;
use Stablevoy\Tests\Support\OpenApi;

final class PlatformAndStoresTest extends ApiTestCase
{
    public function testReadsTheStoreOfTheKey(): void
    {
        $example = OpenApi::example('GET', '/v1/store', 200);
        $store = $this->client(self::json(200, $example))->stores()->current();
        self::assertSame('https://api.stablevoy.com/v1/store', (string) $this->http->last()->getUri());
        self::assertSame($example['name'], $store->name);
        self::assertSame($example['enabledNetworks'], $store->enabledNetworks);
        self::assertSame([], $store->networksWithoutPayout);
        self::assertTrue($store->canAcceptPayments());
        self::assertSame($example['connectedPlatform'], $store->connectedPlatform);
        $connected = $this->client(self::json(200, ['connectedPlatform' => 'woocommerce'] + $example))->stores()->current();
        self::assertSame('woocommerce', $connected->connectedPlatform);
    }

    public function testTellsWhetherAnyEnabledNetworkHasAPayoutWallet(): void
    {
        $example = OpenApi::example('GET', '/v1/store', 200);
        $read = fn(array $missing): Store => $this->client(self::json(200, ['enabledNetworks' => ['base', 'tron'], 'networksWithoutPayout' => $missing] + $example))->stores()->current();
        self::assertSame(['tron'], $read(['tron'])->networksWithoutPayout);
        self::assertTrue($read(['tron'])->canAcceptPayments());
        self::assertFalse($read(['base', 'tron'])->canAcceptPayments());
    }

    public function testReadsTheEvmPayoutStatusAndTheNetworksItBlocks(): void
    {
        $example = OpenApi::example('GET', '/v1/store', 200);
        $store = $this->client(self::json(200, $example))->stores()->current();
        self::assertSame($example['evmPayoutStatus'], $store->evmPayoutStatus);
        self::assertSame([], $store->evmNetworksBlocked);
        self::assertFalse($store->evmPayoutNeedsReview());

        $read = fn(array $fields): Store => $this->client(self::json(200, $fields + ['enabledNetworks' => ['base', 'tron'], 'networksWithoutPayout' => []] + $example))->stores()->current();
        $blocked = $read(['evmPayoutStatus' => Store::EVM_PAYOUT_UNACKNOWLEDGED, 'evmNetworksBlocked' => ['base']]);
        self::assertTrue($blocked->evmPayoutNeedsReview());
        self::assertSame(['base'], $blocked->evmNetworksBlocked);
        self::assertTrue($blocked->canAcceptPayments());
        self::assertFalse($read(['evmPayoutStatus' => Store::EVM_PAYOUT_UNACKNOWLEDGED, 'evmNetworksBlocked' => ['base'], 'networksWithoutPayout' => ['tron']])->canAcceptPayments());
        self::assertNull($read(['evmPayoutStatus' => null])->evmPayoutStatus);
    }

    public function testReadsThePayoutAddressesOfTheAccount(): void
    {
        $example = OpenApi::example('GET', '/v1/store', 200);
        $store = $this->client(self::json(200, ['payoutAddresses' => ['evm' => '0x' . str_repeat('ab', 20), 'tron' => null]] + $example))->stores()->current();
        self::assertSame('0x' . str_repeat('ab', 20), $store->payoutAddresses->evm);
        self::assertNull($store->payoutAddresses->tron);
        unset($example['payoutAddresses']);
        $this->expectException(UnexpectedResponseException::class);
        $this->client(self::json(200, $example))->stores()->current();
    }

    public function testReadsWhereEachPayoutWalletComesFromTheAccountWalletsAndTheArchiveDate(): void
    {
        $example = OpenApi::example('GET', '/v1/store', 200);
        $store = $this->client(self::json(200, [
            'payoutSources' => ['evm' => PayoutSources::STORE, 'tron' => null],
            'accountPayoutAddresses' => ['evm' => '0x' . str_repeat('cd', 20), 'tron' => null],
            'archivedAt' => '2026-11-10T10:00:00.000Z',
        ] + $example))->stores()->current();
        self::assertSame(PayoutSources::STORE, $store->payoutSources->evm);
        self::assertNull($store->payoutSources->tron);
        self::assertSame('0x' . str_repeat('cd', 20), $store->accountPayoutAddresses->evm);
        self::assertEquals(new \DateTimeImmutable('2026-11-10T10:00:00.000Z'), $store->archivedAt);
        self::assertNull($this->client(self::json(200, $example))->stores()->current()->archivedAt);
    }

    public function testReadsTheInvoiceRangeOfTheStore(): void
    {
        $example = OpenApi::example('GET', '/v1/store', 200);
        $range = $this->client(self::json(200, $example))->stores()->current()->invoiceRange;
        self::assertSame(500, $range->minUsdCents);
        self::assertSame(1_000_000, $range->maxUsdCents);
        $raised = $this->client(self::json(200, ['invoiceRange' => ['minUsdCents' => 500, 'maxUsdCents' => 20_000_000]] + $example))->stores()->current()->invoiceRange;
        self::assertTrue($raised->contains(15_000_000));
        self::assertTrue($raised->contains(500));
        self::assertTrue($raised->contains(20_000_000));
        self::assertFalse($raised->contains(499));
        self::assertFalse($raised->contains(20_000_001));
    }

    public function testReadsTheUnderpaymentTolerance(): void
    {
        $example = OpenApi::example('GET', '/v1/store', 200);
        $tolerance = $this->client(self::json(200, ['underpaymentTolerance' => ['percentBps' => 100, 'maxUsdCents' => 500, 'capPercentBps' => 1000, 'capUsdCents' => 1000]] + $example))->stores()->current()->underpaymentTolerance;
        self::assertEquals(new UnderpaymentTolerance(100, 500, 1000, 1000), $tolerance);
    }

    public function testRefusesAStoreWithoutTheUnderpaymentTolerance(): void
    {
        $without = OpenApi::example('GET', '/v1/store', 200);
        unset($without['underpaymentTolerance']);
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('store.underpaymentTolerance is missing');
        $this->client(self::json(200, $without))->stores()->current();
    }

    public function testRefusesAnIncompleteUnderpaymentTolerance(): void
    {
        $example = OpenApi::example('GET', '/v1/store', 200);
        $this->expectException(UnexpectedResponseException::class);
        $this->client(self::json(200, ['underpaymentTolerance' => ['percentBps' => 100]] + $example))->stores()->current();
    }

    public function testRefusesAStoreWithoutAnInvoiceRange(): void
    {
        $example = OpenApi::example('GET', '/v1/store', 200);
        unset($example['invoiceRange']);
        $this->expectException(\Stablevoy\Exception\UnexpectedResponseException::class);
        $this->client(self::json(200, $example))->stores()->current();
    }

    public function testReadsTheStateOfTheWebhookEndpointNullWithoutAWebhookUrl(): void
    {
        $example = OpenApi::example('GET', '/v1/store', 200);
        $store = $this->client(self::json(200, ['webhookHealth' => [
            'status' => WebhookHealth::PAUSED,
            'failingSince' => '2026-11-12T10:00:00.000Z',
            'failedAttempts' => 31,
            'pausesAt' => null,
            'pausedAt' => '2026-11-13T10:00:00.000Z',
            'pauseReason' => 'Endpoint answered HTTP 500',
        ]] + $example))->stores()->current();
        self::assertNotNull($store->webhookHealth);
        self::assertSame(WebhookHealth::PAUSED, $store->webhookHealth->status);
        self::assertEquals(new \DateTimeImmutable('2026-11-12T10:00:00.000Z'), $store->webhookHealth->failingSince);
        self::assertSame(31, $store->webhookHealth->failedAttempts);
        self::assertNull($store->webhookHealth->pausesAt);
        self::assertEquals(new \DateTimeImmutable('2026-11-13T10:00:00.000Z'), $store->webhookHealth->pausedAt);
        self::assertSame('Endpoint answered HTTP 500', $store->webhookHealth->pauseReason);
        $failing = $this->client(self::json(200, ['webhookHealth' => [
            'status' => WebhookHealth::FAILING, 'failingSince' => '2026-11-12T10:00:00.000Z', 'failedAttempts' => 12,
            'pausesAt' => '2026-11-13T10:00:00.000Z', 'pausedAt' => null, 'pauseReason' => null,
        ]] + $example))->stores()->current();
        self::assertEquals(new \DateTimeImmutable('2026-11-13T10:00:00.000Z'), $failing->webhookHealth?->pausesAt);
        self::assertNull($this->client(self::json(200, ['webhookHealth' => null] + $example))->stores()->current()->webhookHealth);
    }

    public function testRefusesAWebhookHealthWithAWrongField(): void
    {
        $example = OpenApi::example('GET', '/v1/store', 200);
        $this->expectException(UnexpectedResponseException::class);
        $this->client(self::json(200, ['webhookHealth' => ['status' => 'failing', 'failingSince' => null, 'failedAttempts' => 'many', 'pausesAt' => null, 'pausedAt' => null, 'pauseReason' => null]] + $example))->stores()->current();
    }

    /** @return iterable<string, array{string}> */
    public static function newStoreFields(): iterable
    {
        yield 'webhookHealth' => ['webhookHealth'];
        yield 'payoutSources' => ['payoutSources'];
        yield 'accountPayoutAddresses' => ['accountPayoutAddresses'];
        yield 'archivedAt' => ['archivedAt'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('newStoreFields')]
    public function testRefusesAStoreWithoutTheNewPayoutFields(string $field): void
    {
        $example = OpenApi::example('GET', '/v1/store', 200);
        unset($example[$field]);
        $this->expectException(UnexpectedResponseException::class);
        $this->client(self::json(200, $example))->stores()->current();
    }

    public function testReadsThePaymentWindowOfTheStoreNullForThePlatformDefault(): void
    {
        $example = OpenApi::example('GET', '/v1/store', 200);
        self::assertNull($this->client(self::json(200, $example))->stores()->current()->invoiceLifetimeMinutes);
        self::assertSame(1440, $this->client(self::json(200, ['invoiceLifetimeMinutes' => 1440] + $example))->stores()->current()->invoiceLifetimeMinutes);
        unset($example['invoiceLifetimeMinutes']);
        $this->expectException(UnexpectedResponseException::class);
        $this->client(self::json(200, $example))->stores()->current();
    }

    public function testReadsTheInvoiceLifetimeFromTheLimits(): void
    {
        $example = OpenApi::example('GET', '/v1/limits', 200);
        $limits = $this->client(self::json(200, $example))->platform()->limits();
        self::assertSame([$example['defaultInvoiceLifetimeMinutes'], $example['minInvoiceLifetimeMinutes'], $example['maxInvoiceLifetimeMinutes']], [$limits->defaultInvoiceLifetimeMinutes, $limits->minInvoiceLifetimeMinutes, $limits->maxInvoiceLifetimeMinutes]);
        self::assertSame([$example['fileVerifiedMaxInvoiceUsdCents'], $example['dnsVerifiedMaxInvoiceUsdCents']], [$limits->fileVerifiedMaxInvoiceUsdCents, $limits->dnsVerifiedMaxInvoiceUsdCents]);
    }

    public function testRefusesAStoreWithoutTheEvmPayoutFields(): void
    {
        $example = OpenApi::example('GET', '/v1/store', 200);
        unset($example['evmNetworksBlocked']);
        $this->expectException(UnexpectedResponseException::class);
        $this->client(self::json(200, $example))->stores()->current();
    }

    public function testRefusesAStoreWithoutThePayoutField(): void
    {
        $example = OpenApi::example('GET', '/v1/store', 200);
        unset($example['networksWithoutPayout']);
        $this->expectException(UnexpectedResponseException::class);
        $this->client(self::json(200, $example))->stores()->current();
    }

    public function testReadsLimitsPricingAndNetworks(): void
    {
        $client = $this->client(
            self::json(200, OpenApi::example('GET', '/v1/limits', 200)),
            self::json(200, OpenApi::example('GET', '/v1/pricing', 200)),
            self::json(200, OpenApi::example('GET', '/v1/networks', 200)),
        );
        self::assertGreaterThan(0, $client->platform()->limits()->maxInvoiceUsdCents);
        self::assertGreaterThanOrEqual(0, $client->platform()->pricing()->feeBps);
        $networks = $client->platform()->networks();
        self::assertNotEmpty($networks);
        self::assertNotEmpty($networks[0]->tokens);
        $example = OpenApi::example('GET', '/v1/networks', 200)[0];
        self::assertIsArray($example);
        self::assertSame([$example['forwarderImplementation'], $example['explorerAddressUrl'], $example['rpcUrl']], [$networks[0]->forwarderImplementation, $networks[0]->explorerAddressUrl, $networks[0]->rpcUrl]);
    }

    public function testRefusesNetworksThatAreNotAList(): void
    {
        $this->expectException(UnexpectedResponseException::class);
        $this->client(self::json(200, ['key' => 'base']))->platform()->networks();
    }
}
