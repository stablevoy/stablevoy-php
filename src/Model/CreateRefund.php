<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/**
 * What to refund. Leave $amount and $currency out to refund everything still refundable; give both for a partial refund.
 * The shape is checked here; the API checks the amount against what is left and names the field it refused.
 */
final class CreateRefund
{
    private const ADDRESS_MAX = 64;
    private const REASON_MAX = 200;

    public function __construct(
        /** A plain decimal string such as '12.50', in $currency. Never a float. */
        public readonly ?string $amount = null,
        /** 'USD', or the currency the invoice was priced in. Goes with $amount. */
        public readonly ?string $currency = null,
        /** Needed only when the invoice was paid on more than one network. */
        public readonly ?string $network = null,
        /** Token contract address; needed only when the invoice was paid in more than one token on the network. */
        public readonly ?string $token = null,
        /** The buyer's wallet, when you already have it. Left out: the answer carries refundUrl for the buyer. */
        public readonly ?string $refundAddress = null,
        /** One line, at most 200 characters, shown to you and sent in the webhooks; never shown to the buyer. */
        public readonly ?string $reason = null,
    ) {
        if (($amount === null) !== ($currency === null)) {
            throw new \InvalidArgumentException('amount and currency go together: give both, or neither for a full refund');
        }
        if ($amount !== null && (strlen($amount) > 24 || preg_match('/^(0|[1-9][0-9]*)(\.[0-9]+)?$/D', $amount) !== 1)) {
            throw new \InvalidArgumentException('amount must be a plain decimal string such as "12.50", at most 24 characters');
        }
        if ($currency !== null && preg_match('/^[A-Z]{3}$/D', $currency) !== 1) {
            throw new \InvalidArgumentException('currency must be an ISO 4217 code such as "USD"');
        }
        foreach (['network' => $network, 'token' => $token, 'refundAddress' => $refundAddress] as $name => $value) {
            $length = $value === null ? null : Utf16::length($value);
            if ($value !== null && ($length === null || $length === 0 || $length > self::ADDRESS_MAX)) {
                throw new \InvalidArgumentException(sprintf('%s must be 1 to %d characters', $name, self::ADDRESS_MAX));
            }
        }
        $length = $reason === null ? null : Utf16::length($reason);
        if ($reason !== null && ($length === null || $length === 0 || $length > self::REASON_MAX)) {
            throw new \InvalidArgumentException(sprintf('reason must be 1 to %d characters', self::REASON_MAX));
        }
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return array_filter(
            ['amount' => $this->amount, 'currency' => $this->currency, 'network' => $this->network, 'token' => $this->token, 'refundAddress' => $this->refundAddress, 'reason' => $this->reason],
            static fn(?string $value): bool => $value !== null,
        );
    }
}
