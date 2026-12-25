<?php

declare(strict_types=1);

namespace Stablevoy;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Stablevoy\Http\Transport;
use Stablevoy\Http\TransportFactory;
use Stablevoy\Resource\Currencies;
use Stablevoy\Resource\Exports;
use Stablevoy\Resource\Invoices;
use Stablevoy\Resource\Platform;
use Stablevoy\Resource\Refunds;
use Stablevoy\Resource\Stores;
use Stablevoy\Resource\Subscriptions;
use Stablevoy\Resource\UnmatchedTransfers;

/**
 * The Stablevoy API. Build it with Client::create('sk_live_...'), which talks over ext-curl with a timeout, or with
 * Client::fromPsr() to pass your own PSR-18 client (then its timeout is yours to set).
 */
final class Client
{
    public const VERSION = '2.2.2';

    public function __construct(
        private readonly Invoices $invoices,
        private readonly Stores $stores,
        private readonly Platform $platform,
        private readonly UnmatchedTransfers $unmatchedTransfers,
        private readonly Currencies $currencies,
        private readonly Subscriptions $subscriptions,
        private readonly Refunds $refunds,
        private readonly Exports $exports,
    ) {}

    /**
     * Talks over ext-curl; every attempt is limited to $timeoutSeconds (30 by default, at most 600) from connecting to
     * the last byte. Finds installed PSR-17 factories for the messages and fails loudly when there are none.
     */
    public static function create(#[\SensitiveParameter] string $apiKey, ?ClientOptions $options = null, float $timeoutSeconds = 30.0): self
    {
        return self::fromTransport(TransportFactory::overCurl($apiKey, $options ?? ClientOptions::standard(), $timeoutSeconds));
    }

    public static function fromPsr(#[\SensitiveParameter] string $apiKey, ClientInterface $http, RequestFactoryInterface $requests, StreamFactoryInterface $streams, ?ClientOptions $options = null): self
    {
        return self::fromTransport(TransportFactory::overPsr($apiKey, $http, $requests, $streams, $options ?? ClientOptions::standard()));
    }

    public static function fromTransport(Transport $transport): self
    {
        return new self(new Invoices($transport), new Stores($transport), new Platform($transport), new UnmatchedTransfers($transport), new Currencies($transport), new Subscriptions($transport), new Refunds($transport), new Exports($transport));
    }

    public function invoices(): Invoices
    {
        return $this->invoices;
    }

    public function stores(): Stores
    {
        return $this->stores;
    }

    public function platform(): Platform
    {
        return $this->platform;
    }

    public function unmatchedTransfers(): UnmatchedTransfers
    {
        return $this->unmatchedTransfers;
    }

    public function currencies(): Currencies
    {
        return $this->currencies;
    }

    public function subscriptions(): Subscriptions
    {
        return $this->subscriptions;
    }

    public function refunds(): Refunds
    {
        return $this->refunds;
    }

    public function exports(): Exports
    {
        return $this->exports;
    }
}
