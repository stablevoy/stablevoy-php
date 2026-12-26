<?php

declare(strict_types=1);

namespace Stablevoy\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhp;
use Psr\Http\Client\ClientExceptionInterface;
use Stablevoy\Exception\TransportException;
use Stablevoy\Http\HttpClientException;
use Stablevoy\Http\RetryPolicy;
use Stablevoy\Tests\Support\ApiTestCase;
use Stablevoy\Tests\Support\FakeClientException;
use Stablevoy\Tests\Support\FakeNetworkException;

/** The exception of a PSR-18 client the shop brought holds the request, and with it the API key. */
final class ForeignClientExceptionTest extends ApiTestCase
{
    /** @return iterable<string, array{ClientExceptionInterface, string}> */
    public static function exceptions(): iterable
    {
        $request = (new Psr17Factory())->createRequest('GET', 'https://api.stablevoy.com/v1/limits')->withHeader('Authorization', 'Bearer sk_test_key');
        yield 'network' => [new FakeNetworkException($request), FakeNetworkException::class . ': Connection refused'];
        yield 'request' => [new FakeClientException('Bad request', 7), FakeClientException::class . ': Bad request'];
    }

    #[DataProvider('exceptions')]
    public function testIsReplacedByOneWithoutTheKey(ClientExceptionInterface $original, string $message): void
    {
        $previous = $this->replacementOf($original);
        self::assertSame([$message, $original->getCode(), null], [$previous->getMessage(), $previous->getCode(), $previous->getPrevious()]);
        self::assertSame('https://api.stablevoy.com/v1/limits', (string) $previous->getRequest()->getUri());
        self::assertFalse($previous->getRequest()->hasHeader('Authorization'));
    }

    /** PHP 8.1 has no #[\SensitiveParameter] yet. */
    #[RequiresPhp('>= 8.2.0')]
    #[DataProvider('exceptions')]
    public function testItsStackTraceShowsNoKey(ClientExceptionInterface $original, string $message): void
    {
        $before = ini_set('zend.exception_ignore_args', '0');
        try {
            $previous = $this->replacementOf($original);
        } finally {
            ini_set('zend.exception_ignore_args', (string) $before);
        }
        self::assertSame($message, $previous->getMessage());
        $own = array_filter($previous->getTrace(), static fn(array $frame): bool => str_starts_with($frame['class'] ?? '', 'Stablevoy\\Http\\'));
        $arguments = array_column($own, 'args');
        self::assertNotSame([], $arguments);
        self::assertStringNotContainsString('sk_test_key', print_r($arguments, true));
    }

    private function replacementOf(ClientExceptionInterface $original): HttpClientException
    {
        try {
            $this->clientWith(RetryPolicy::none(), $original)->platform()->limits();
        } catch (TransportException $e) {
            $previous = $e->getPrevious();
            self::assertInstanceOf(HttpClientException::class, $previous);
            return $previous;
        }
        self::fail('Expected a transport error');
    }
}
