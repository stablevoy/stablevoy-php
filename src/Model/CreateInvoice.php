<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/**
 * What to create an invoice for: the amount, your order id and where the buyer returns after paying. Give the amount
 * either in US cents ($amountUsdCents), or in your own currency with CreateInvoice::inCurrency() ($amount in its smallest
 * unit plus $currency, see Currencies::list()): the API converts it once, at creation, and keeps the rate in Invoice::$pricing.
 */
final class CreateInvoice
{
    public function __construct(
        public readonly ?int $amountUsdCents,
        public readonly ?string $externalReference = null,
        public readonly ?string $returnUrl = null,
        /**
         * How long the buyer has to pay, 15 to 10080 minutes (7 days). Null: the store's payment window, else the
         * platform default (Platform::limits() tells it). Use a day or more for an invoice sent by email. The bounds are
         * checked by the API, which answers invalid_invoice_lifetime.
         */
        public readonly ?int $expiresInMinutes = null,
        /** In the smallest unit of $currency: 4999 is 49.99 EUR, 1500 is 1500 JPY. Goes with $currency, instead of $amountUsdCents. */
        public readonly ?int $amount = null,
        /** ISO 4217 code such as 'EUR', or the code of a currency the store added itself, such as 'COINS'. Goes with $amount. */
        public readonly ?string $currency = null,
    ) {
        PriceBody::of($amountUsdCents, $amount, $currency);
    }

    /** A price in your own currency: $amount in its smallest unit (4999 is 49.99 EUR) and the code in $currency. */
    public static function inCurrency(int $amount, string $currency, ?string $externalReference = null, ?string $returnUrl = null, ?int $expiresInMinutes = null): self
    {
        return new self(null, $externalReference, $returnUrl, $expiresInMinutes, $amount, $currency);
    }

    /**
     * @return array{amountUsdCents?: int, amount?: int, currency?: string, externalReference?: string, returnUrl?: string, expiresInMinutes?: int}
     */
    public function toArray(): array
    {
        $body = PriceBody::of($this->amountUsdCents, $this->amount, $this->currency);
        if ($this->externalReference !== null) {
            $body['externalReference'] = $this->externalReference;
        }
        if ($this->returnUrl !== null) {
            $body['returnUrl'] = $this->returnUrl;
        }
        if ($this->expiresInMinutes !== null) {
            $body['expiresInMinutes'] = $this->expiresInMinutes;
        }
        return $body;
    }
}
