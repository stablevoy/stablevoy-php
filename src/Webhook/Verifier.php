<?php

declare(strict_types=1);

namespace Stablevoy\Webhook;

use Stablevoy\Exception\SignatureException;
use Stablevoy\Exception\UnexpectedResponseException;
use Stablevoy\Key\SecretText;
use Stablevoy\Model\Fields;
use Stablevoy\Time\Clock;
use Stablevoy\Time\SystemClock;

/**
 * Checks the X-Stablevoy-Signature header of a webhook (t=<unix>,v1=<hex hmac-sha256(secret, t + "." + raw body)>)
 * and returns the event. Pass the raw request body exactly as received, before any JSON decoding.
 */
final class Verifier
{
    /** The two parts of the header that count, each whole: a part of another form is passed over, as a future version may add one. */
    private const TIMESTAMP_PART = '/^[ \t]*t=([0-9]{1,12})[ \t]*$/D';
    private const SIGNATURE_PART = '/^[ \t]*v1=([0-9a-f]{64})[ \t]*$/D';

    private readonly SecretText $secret;

    /**
     * @param string $secret the webhook signing secret of the store (svwhsec_...; older whsec_... secrets keep working)
     * @param int $toleranceSeconds how old a signature may be, against replays
     * @param Clock $clock the time to compare the signature with; Verifier::create() passes the system clock
     */
    public function __construct(
        #[\SensitiveParameter]
        string $secret,
        private readonly int $toleranceSeconds,
        private readonly Clock $clock,
    ) {
        $text = SecretText::tryFrom($secret);
        if ($text === null) {
            throw new \InvalidArgumentException('The webhook signing secret is empty or has a space, a line break or another character a secret never has. It is shown once when you set the webhook URL in the dashboard.');
        }
        if ($toleranceSeconds < 1) {
            throw new \InvalidArgumentException('toleranceSeconds must be at least 1');
        }
        $this->secret = $text;
    }

    /** The verifier for a server: the system clock, signatures up to $toleranceSeconds (300 by default) old. */
    public static function create(#[\SensitiveParameter] string $secret, int $toleranceSeconds = 300): self
    {
        return new self($secret, $toleranceSeconds, new SystemClock());
    }

    public function verify(string $rawBody, string $signatureHeader): WebhookEvent
    {
        [$timestamp, $signatures] = self::parse($signatureHeader);
        if (abs($this->clock->now() - $timestamp) > $this->toleranceSeconds) {
            throw new SignatureException('The webhook signature is too old or from the future; check the server clock');
        }
        $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, $this->secret->reveal());
        $matches = array_filter($signatures, static fn(string $signature): bool => hash_equals($expected, $signature));
        if ($matches === []) {
            throw new SignatureException('The webhook signature does not match: wrong secret, or the body was changed');
        }
        try {
            $event = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
            return WebhookEvent::fromFields(Fields::of($event, 'event'));
        } catch (\JsonException | UnexpectedResponseException $e) {
            throw new SignatureException('The webhook is signed but its body is not a Stablevoy event: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @return array{int, list<string>} the timestamp and every v1 signature in the header
     */
    private static function parse(string $header): array
    {
        if (trim($header) === '') {
            throw new SignatureException('The X-Stablevoy-Signature header is missing');
        }
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            if (preg_match(self::TIMESTAMP_PART, $part, $time) === 1) {
                $timestamp = (int) $time[1];
            } elseif (preg_match(self::SIGNATURE_PART, $part, $signature) === 1) {
                $signatures[] = $signature[1];
            }
        }
        if ($timestamp === null || $signatures === []) {
            throw new SignatureException('The X-Stablevoy-Signature header is malformed');
        }
        return [$timestamp, $signatures];
    }
}
