<?php

declare(strict_types=1);

namespace Stablevoy\Model;

use Stablevoy\Exception\UnexpectedResponseException;

/**
 * cents = ceil(amount * usdPerUnit * 100 / 10^exponent), exactly as the API's converter: the rate is read as an exact
 * decimal and the product is computed on decimal digits, never through floating point and without needing bcmath or gmp.
 *
 * @internal Use Currency::estimateUsdCents().
 */
final class UsdCentsEstimate
{
    private const DECIMAL = '/^(\d{1,5})(?:\.(\d{1,10}))?$/D';

    /** @param int<0, max> $amount checked by the caller */
    public static function of(string $code, int $exponent, string $usdPerUnit, int $amount): int
    {
        if (preg_match(self::DECIMAL, $usdPerUnit, $match) !== 1) {
            throw new UnexpectedResponseException("The rate of $code is not a plain decimal: $usdPerUnit");
        }
        $fraction = $match[2] ?? '';
        // amount * scaledRate * 100 / 10^(exponent + fraction digits), rounded up.
        $product = self::multiply((string) $amount, $match[1] . $fraction) . '00';
        $shift = $exponent + strlen($fraction);
        $whole = $shift === 0 ? $product : substr($product, 0, -$shift);
        $rest = $shift === 0 ? '' : substr($product, -$shift);
        $cents = self::toInt(ltrim($whole, '0'));
        if (trim($rest, '0') === '') {
            return $cents;
        }
        if ($cents === PHP_INT_MAX) {
            throw new \InvalidArgumentException('amount is too large');
        }
        return $cents + 1;
    }

    /** The product of two non-negative decimal integers given as digits. */
    private static function multiply(string $a, string $b): string
    {
        $digits = array_fill(0, strlen($a) + strlen($b), 0);
        for ($i = strlen($a) - 1; $i >= 0; $i--) {
            for ($j = strlen($b) - 1; $j >= 0; $j--) {
                $sum = $digits[$i + $j + 1] + (int) $a[$i] * (int) $b[$j];
                $digits[$i + $j + 1] = $sum % 10;
                $digits[$i + $j] += intdiv($sum, 10);
            }
        }
        return implode('', $digits);
    }

    private static function toInt(string $digits): int
    {
        if ($digits === '') {
            return 0;
        }
        $max = (string) PHP_INT_MAX;
        if (strlen($digits) > strlen($max) || strlen($digits) === strlen($max) && strcmp($digits, $max) > 0) {
            throw new \InvalidArgumentException('amount is too large');
        }
        return (int) $digits;
    }
}
