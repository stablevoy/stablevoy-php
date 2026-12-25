<?php

declare(strict_types=1);

namespace Stablevoy\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhp;
use PHPUnit\Framework\TestCase;
use Stablevoy\Client;
use Stablevoy\ClientOptions;
use Stablevoy\Exception\TransportException;
use Stablevoy\Http\RetryPolicy;
use Stablevoy\Key\SecretText;
use Stablevoy\Model\ConnectedStore;
use Stablevoy\Tests\Support\FakeHttpClient;
use Stablevoy\Webhook\Verifier;

/** What a key or a secret may look like, and that it stays out of dumps and stack traces. */
final class SecretTextTest extends TestCase
{
    private const KEY = 'sk_live_hidden';

    /** @return iterable<string, array{string}> */
    public static function surrounded(): iterable
    {
        yield 'as it is' => ['sk_live_abc'];
        yield 'a line break' => ["sk_live_abc\n"];
        yield 'a Windows line break' => ["sk_live_abc\r\n"];
        yield 'spaces and tabs' => [" \t sk_live_abc \t "];
    }

    #[DataProvider('surrounded')]
    public function testDropsWhatSurroundsAKey(string $value): void
    {
        self::assertSame('sk_live_abc', SecretText::tryFrom($value)?->reveal());
    }

    /** @return iterable<string, array{string}> */
    public static function unusable(): iterable
    {
        yield 'nothing' => [''];
        yield 'a space' => [' '];
        yield 'a line break' => ["\n"];
        yield 'a line break inside' => ["sk_live_first\nsecond"];
        yield 'a space inside' => ['sk_live_first second'];
        yield 'a letter outside ASCII' => ['sk_live_é'];
        yield 'a null byte' => ["sk_live_first\0"];
    }

    #[DataProvider('unusable')]
    public function testRefusesAnUnusableKeyWithoutRepeatingIt(string $value): void
    {
        $factory = new Psr17Factory();
        try {
            Client::fromPsr($value, new FakeHttpClient(), $factory, $factory);
            self::fail('The key was accepted');
        } catch (\InvalidArgumentException $e) {
            self::assertStringStartsWith('The API key is empty or has a space', $e->getMessage());
            self::assertDoesNotMatchRegularExpression('/first|second/', $e->getMessage());
        }
    }

    #[DataProvider('unusable')]
    public function testRefusesAnUnusableWebhookSecretWithoutRepeatingIt(string $value): void
    {
        try {
            Verifier::create($value);
            self::fail('The secret was accepted');
        } catch (\InvalidArgumentException $e) {
            self::assertStringStartsWith('The webhook signing secret is empty or has a space', $e->getMessage());
            self::assertDoesNotMatchRegularExpression('/first|second/', $e->getMessage());
        }
    }

    public function testDumpsShowNoKey(): void
    {
        $client = Client::create(self::KEY);
        foreach ([$client, $client->invoices(), Verifier::create(self::KEY), new ConnectedStore(self::KEY, self::KEY, 'store-1', 'My shop')] as $object) {
            ob_start();
            var_dump($object);
            $dump = ob_get_clean() . print_r($object, true);
            self::assertStringNotContainsString(self::KEY, $dump);
        }
        self::assertStringContainsString('My shop', $dump);
    }

    public function testCannotBeSerialized(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('cannot be serialized');
        serialize(Client::create(self::KEY));
    }

    /** PHP 8.1 has no #[\SensitiveParameter] yet. */
    #[RequiresPhp('>= 8.2.0')]
    public function testAStackTraceShowsNoKey(): void
    {
        $before = ini_set('zend.exception_ignore_args', '0');
        try {
            Client::create('sk_live_hidden', ClientOptions::standard('http://127.0.0.1:9', RetryPolicy::none()), 2.0)->platform()->limits();
            self::fail('Nothing listens there');
        } catch (TransportException $e) {
            self::assertStringNotContainsString(self::KEY, self::argumentsOfTheSdk($e) . self::argumentsOfTheSdk($e->getPrevious()));
        }
        try {
            Verifier::create('whsec_hidden and more');
            self::fail('The secret was accepted');
        } catch (\InvalidArgumentException $e) {
            self::assertStringNotContainsString('whsec_hidden', self::argumentsOfTheSdk($e));
        } finally {
            ini_set('zend.exception_ignore_args', (string) $before);
        }
    }

    private static function argumentsOfTheSdk(?\Throwable $e): string
    {
        self::assertNotNull($e);
        $frames = array_filter($e->getTrace(), static fn(array $frame): bool => preg_match('/^Stablevoy\\\\(?!Tests)/', $frame['class'] ?? '') === 1);
        self::assertNotSame([], $frames);
        self::assertNotSame([], array_filter(array_column($frames, 'args')));
        return print_r(array_column($frames, 'args'), true);
    }
}
