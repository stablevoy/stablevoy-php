<?php

declare(strict_types=1);

namespace Stablevoy\Http;

use Psr\Http\Client\RequestExceptionInterface;
use Psr\Http\Message\RequestInterface;

/** A request that must not be sent again: it has no URL or no method, or its answer is larger than allowed. */
final class CurlRequestException extends \InvalidArgumentException implements RequestExceptionInterface
{
    public function __construct(string $message, private readonly RequestInterface $request)
    {
        parent::__construct($message);
    }

    public function getRequest(): RequestInterface
    {
        return $this->request;
    }
}
