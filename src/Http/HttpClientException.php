<?php

declare(strict_types=1);

namespace Stablevoy\Http;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\RequestExceptionInterface;
use Psr\Http\Message\RequestInterface;

/**
 * Stands for the exception of a PSR-18 client the shop brought itself. That one holds the request with its Authorization
 * header, so a dump of the chain would show the API key; this one keeps its class, message and code, and the request without
 * the header.
 */
final class HttpClientException extends \RuntimeException implements RequestExceptionInterface
{
    private readonly RequestInterface $request;

    public function __construct(#[\SensitiveParameter] ClientExceptionInterface $original, #[\SensitiveParameter] RequestInterface $request)
    {
        parent::__construct($original::class . ': ' . $original->getMessage(), (int) $original->getCode());
        $this->request = $request->withoutHeader('Authorization');
    }

    public function getRequest(): RequestInterface
    {
        return $this->request;
    }
}
