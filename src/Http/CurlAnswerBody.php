<?php

declare(strict_types=1);

namespace Stablevoy\Http;

/**
 * Collects the body curl hands to CURLOPT_WRITEFUNCTION, up to a limit. Taking 0 bytes of a piece makes curl stop the
 * exchange.
 *
 * @internal
 */
final class CurlAnswerBody
{
    private string $body = '';
    private bool $tooLarge = false;

    public function __construct(private readonly int $maxBytes) {}

    /** Takes one piece as curl gives it and returns how much of it was taken, as curl expects. */
    public function add(string $piece): int
    {
        if (strlen($this->body) + strlen($piece) > $this->maxBytes) {
            $this->tooLarge = true;
            return 0;
        }
        $this->body .= $piece;
        return strlen($piece);
    }

    public function isTooLarge(): bool
    {
        return $this->tooLarge;
    }

    public function body(): string
    {
        return $this->body;
    }
}
