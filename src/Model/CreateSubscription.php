<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/**
 * What to bill: the price of each period and the interval. Give the price in US cents ($amountUsdCents), or in your own
 * currency with CreateSubscription::inCurrency() ($amount in its smallest unit plus $currency), converted when each period
 * invoice is made. The shape is checked here; ranges such as interval counts and the payment window are checked by the API,
 * which names the field it refused (invalid_interval, invalid_payment_window and the rest).
 */
final class CreateSubscription
{
    public function __construct(
        public readonly ?int $amountUsdCents,
        /** See SubscriptionInterval. */
        public readonly string $interval,
        /** How many intervals make one period; 1 when null. */
        public readonly ?int $intervalCount = null,
        /** A future start of the first period, at most a year ahead (a free trial); now when null. */
        public readonly ?\DateTimeImmutable $startsAt = null,
        /** End after this many periods. Not together with $endsAt. */
        public readonly ?int $endsAfter = null,
        /** No period starts at or after this moment. Not together with $endsAfter. */
        public readonly ?\DateTimeImmutable $endsAt = null,
        /** Minutes the buyer has to pay each period invoice, 15 to 10080 and shorter than a period; null: the store's payment window. */
        public readonly ?int $paymentWindowMinutes = null,
        /** Your customer or plan id; every period invoice carries it too. */
        public readonly ?string $externalReference = null,
        public readonly ?string $returnUrl = null,
        /** In the smallest unit of $currency. Goes with $currency, instead of $amountUsdCents. */
        public readonly ?int $amount = null,
        /** ISO 4217 code such as 'EUR', or the code of a currency the store added itself, such as 'COINS'. Goes with $amount. */
        public readonly ?string $currency = null,
    ) {
        PriceBody::of($amountUsdCents, $amount, $currency);
        if (!in_array($interval, SubscriptionInterval::ALL, true)) {
            throw new \InvalidArgumentException('interval must be one of ' . implode(', ', SubscriptionInterval::ALL));
        }
        if ($endsAfter !== null && $endsAt !== null) {
            throw new \InvalidArgumentException('Give endsAfter or endsAt, not both');
        }
        foreach (['intervalCount' => $intervalCount, 'endsAfter' => $endsAfter, 'paymentWindowMinutes' => $paymentWindowMinutes] as $name => $value) {
            if ($value !== null && $value < 1) {
                throw new \InvalidArgumentException("$name must be a positive whole number");
            }
        }
    }

    /** A price in your own currency: $amount in its smallest unit (1850 is 18.50 EUR) and the code in $currency. */
    public static function inCurrency(int $amount, string $currency, string $interval): self
    {
        return new self(null, $interval, amount: $amount, currency: $currency);
    }

    /**
     * @return array<string, int|string>
     */
    public function toArray(): array
    {
        $body = PriceBody::of($this->amountUsdCents, $this->amount, $this->currency);
        $body['interval'] = $this->interval;
        $optional = [
            'intervalCount' => $this->intervalCount,
            'startsAt' => $this->startsAt === null ? null : self::utc($this->startsAt),
            'endsAfter' => $this->endsAfter,
            'endsAt' => $this->endsAt === null ? null : self::utc($this->endsAt),
            'paymentWindowMinutes' => $this->paymentWindowMinutes,
            'externalReference' => $this->externalReference,
            'returnUrl' => $this->returnUrl,
        ];
        return $body + array_filter($optional, static fn(int|string|null $v): bool => $v !== null);
    }

    private static function utc(\DateTimeImmutable $moment): string
    {
        return $moment->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }
}
