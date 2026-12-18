<?php

declare(strict_types=1);

namespace Stablevoy\Tests;

use PHPUnit\Framework\TestCase;
use Stablevoy\ClientOptions;
use Stablevoy\Http\RetryPolicy;
use Stablevoy\Http\SystemSleeper;
use Stablevoy\Tests\Support\RecordingSleeper;

final class ClientOptionsTest extends TestCase
{
    public function testStandardIsTheProductionApiWithTheDefaultRetriesAndTheSystemSleeper(): void
    {
        $options = ClientOptions::standard();
        self::assertSame(['https://api.stablevoy.com', null], [$options->baseUrl, $options->userAgentSuffix]);
        self::assertEquals(new RetryPolicy(), $options->retries);
        self::assertInstanceOf(SystemSleeper::class, $options->sleeper);
    }

    public function testStandardKeepsWhatItIsGiven(): void
    {
        $retries = RetryPolicy::none();
        $options = ClientOptions::standard('http://localhost:8080', $retries, 'my-shop/2.1');
        self::assertSame(['http://localhost:8080', $retries, 'my-shop/2.1'], [$options->baseUrl, $options->retries, $options->userAgentSuffix]);
    }

    public function testTheConstructorHoldsTheFourValues(): void
    {
        $retries = RetryPolicy::none();
        $sleeper = new RecordingSleeper();
        $options = new ClientOptions(ClientOptions::API_URL, $retries, $sleeper, 'my-shop/2.1');
        self::assertSame([ClientOptions::API_URL, $retries, $sleeper, 'my-shop/2.1'], [$options->baseUrl, $options->retries, $options->sleeper, $options->userAgentSuffix]);
    }
}
