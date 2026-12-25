<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** One currency an invoice can be priced in, with its rates (GET /v1/currencies, GET /v1/stores/{id}/currencies). */
final class Currency
{
    public function __construct(
        /** ISO 4217 code, or the code the store gave its own currency, such as COINS. */
        public readonly string $code,
        /** Decimal places of the smallest unit: 2 for EUR (amount 1999 is 19.99), 0 for JPY. */
        public readonly int $exponent,
        /** Null for USD, for the store's own currency and before the first refresh. */
        public readonly ?MarketRate $market,
        /** The store's own rate (store list only); null when the store uses the market rate. */
        public readonly ?StoreRate $store,
        /** The rate an invoice created now would use; null: an invoice in this currency is refused right now. */
        public readonly ?CurrencyRate $effective,
        /** The name the store gave its own currency; null for a listed one, or when the API answered without it. */
        public readonly ?string $name = null,
        /** True for a currency the store added itself: it is in forStore() only, and its rate is the merchant's. Null only when the API answered without it. */
        public readonly ?bool $custom = null,
    ) {}

    public static function fromFields(Fields $f): self
    {
        $market = $f->nullableObject('market');
        $store = $f->nullableObject('store');
        $effective = $f->nullableObject('effective');
        $carried = static fn(string $key): bool => array_key_exists($key, $f->raw());
        return new self(
            $f->string('code'),
            $f->int('exponent'),
            $market === null ? null : MarketRate::fromFields($market),
            $store === null ? null : StoreRate::fromFields($store),
            $effective === null ? null : CurrencyRate::fromFields($effective),
            $carried('name') ? $f->nullableString('name') : null,
            $carried('custom') ? $f->bool('custom') : null,
        );
    }

    /**
     * An amount in this currency's smallest unit as US cents, rounded up as the API rounds it when it creates an invoice, at
     * the rate an invoice created now would use ($effective). Exact integer math, so the result is the API's to the cent.
     * Use it to check a cart total against the store's invoice range before creating the invoice; the API still converts
     * the real price at creation. Returns null when the currency has no usable rate right now ($effective null): an invoice
     * in it would be refused with exchange_rate_unavailable.
     *
     * @param int $amount in the smallest unit, 0 or more: 4999 is 49.99 EUR
     */
    public function estimateUsdCents(int $amount): ?int
    {
        if ($amount < 0) {
            throw new \InvalidArgumentException('amount must be a whole number of the smallest unit of the currency, 0 or more, for example 4999 for 49.99 EUR');
        }
        return $this->effective === null ? null : UsdCentsEstimate::of($this->code, $this->exponent, $this->effective->usdPerUnit, $amount);
    }
}
