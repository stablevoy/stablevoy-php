<?php

declare(strict_types=1);

namespace Stablevoy\Tests;

use Http\Discovery\Psr17FactoryDiscovery;
use PHPUnit\Framework\TestCase;
use Stablevoy\Client;
use Stablevoy\Exception\ConfigurationException;

final class TransportFactoryTest extends TestCase
{
    public function testFailsLoudlyWhenNoPsr17FactoriesAreInstalled(): void
    {
        $strategies = iterator_to_array(Psr17FactoryDiscovery::getStrategies());
        Psr17FactoryDiscovery::setStrategies([]);
        try {
            Client::create('sk_test_key');
            self::fail('Expected a configuration error');
        } catch (ConfigurationException $e) {
            self::assertStringContainsString('No PSR-17 HTTP message factories are installed', $e->getMessage());
        } finally {
            Psr17FactoryDiscovery::setStrategies($strategies);
        }
    }
}
