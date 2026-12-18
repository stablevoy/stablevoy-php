<?php

declare(strict_types=1);

namespace Stablevoy;

use Stablevoy\Http\RetryPolicy;
use Stablevoy\Http\Sleeper;
use Stablevoy\Http\SystemSleeper;

/** How the client talks to the API. ClientOptions::standard() gives what production needs. */
final class ClientOptions
{
    /** The production API. */
    public const API_URL = 'https://api.stablevoy.com';

    public function __construct(
        public readonly string $baseUrl,
        public readonly RetryPolicy $retries,
        public readonly Sleeper $sleeper,
        public readonly ?string $userAgentSuffix,
    ) {}

    /**
     * The options for a server: the production API unless $baseUrl says otherwise, the default retries unless $retries
     * says otherwise, waits between retries on the system clock, and $userAgentSuffix (such as "my-shop/2.1") appended
     * to the User-Agent.
     */
    public static function standard(string $baseUrl = self::API_URL, ?RetryPolicy $retries = null, ?string $userAgentSuffix = null): self
    {
        return new self($baseUrl, $retries ?? new RetryPolicy(), new SystemSleeper(), $userAgentSuffix);
    }
}
