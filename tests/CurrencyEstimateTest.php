<?php

declare(strict_types=1);

namespace Stablevoy\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Stablevoy\Exception\UnexpectedResponseException;
use Stablevoy\Model\Currency;
use Stablevoy\Model\CurrencyRate;

final class CurrencyEstimateTest extends TestCase
{
    private static function currency(string $code, int $exponent, ?string $usdPerUnit): Currency
    {
        return new Currency($code, $exponent, null, null, $usdPerUnit === null ? null : new CurrencyRate($usdPerUnit, 'ecb'));
    }

    public function testRoundsUpToTheCentAsTheApiDoes(): void
    {
        self::assertSame(5495, self::currency('EUR', 2, '1.0992')->estimateUsdCents(4999));
        self::assertSame(990, self::currency('JPY', 0, '0.0066')->estimateUsdCents(1500));
        self::assertSame(991, self::currency('JPY', 0, '0.0066')->estimateUsdCents(1501));
        self::assertSame(1999, self::currency('USD', 2, '1')->estimateUsdCents(1999));
        self::assertSame(0, self::currency('EUR', 2, '1.0992')->estimateUsdCents(0));
    }

    public function testIsExactWhereFloatingPointIsACentOff(): void
    {
        // 0.50 EUR at 1.1 is exactly 55 cents; ceil(50 * 1.1) in floating point gives 56.
        self::assertSame(55, self::currency('EUR', 2, '1.1')->estimateUsdCents(50));
        self::assertSame(7, self::currency('XXX', 2, '0.07')->estimateUsdCents(100));
    }

    public function testReadsARateWithTenDecimalPlaces(): void
    {
        self::assertSame(6850, self::currency('KRW', 0, '0.0006849315')->estimateUsdCents(100000));
    }

    public function testWorksPastTheRangeOfAFloatWithoutBigIntegerExtensions(): void
    {
        // 9007199254740993 * 10000000001 * 100 does not fit in 64 bits on the way; the result does (checked with exact integers).
        self::assertSame(900719925564172, self::currency('XXX', 3, '1.0000000001')->estimateUsdCents(9007199254740993));
    }

    public function testGivesNullWhenNoInvoiceInTheCurrencyCanBeMadeNow(): void
    {
        self::assertNull(self::currency('EUR', 2, null)->estimateUsdCents(4999));
    }

    public function testRefusesANegativeAmountAndAResultPastTheIntegerRange(): void
    {
        foreach ([[-1, '1.0992'], [PHP_INT_MAX, '99999.9']] as [$amount, $rate]) {
            try {
                self::currency('EUR', 0, $rate)->estimateUsdCents($amount);
                self::fail('Expected a refusal');
            } catch (\InvalidArgumentException) {
            }
        }
        $this->expectNotToPerformAssertions();
    }

    public function testRefusesAResultThatRoundsUpPastTheIntegerRange(): void
    {
        // 7094901566811366006 * 1.3 USD / 100 is PHP_INT_MAX cents and a fraction: rounding up would pass the range.
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('amount is too large');
        self::currency('EUR', 2, '1.3')->estimateUsdCents(7094901566811366006);
    }

    /** @return iterable<string, array{0: string}> */
    public static function badRates(): iterable
    {
        foreach (['1e3', '-1.1', '1.12345678901', '', ' 1.1', '123456.1'] as $rate) {
            yield $rate === '' ? 'empty' : $rate => [$rate];
        }
    }

    #[DataProvider('badRates')]
    public function testRefusesARateThatIsNotAPlainDecimal(string $rate): void
    {
        $this->expectException(UnexpectedResponseException::class);
        self::currency('EUR', 2, $rate)->estimateUsdCents(100);
    }
}
