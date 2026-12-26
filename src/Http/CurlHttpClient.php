<?php

declare(strict_types=1);

namespace Stablevoy\Http;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Stablevoy\Exception\ConfigurationException;

/**
 * The PSR-18 client Client::create() uses: ext-curl with a limit on the whole exchange, so a server that never answers,
 * or answers one byte at a time, cannot hang the caller. Redirects are never followed (they would carry the API key
 * wherever they point), certificates are always verified, and only http(s) is spoken. An answer over
 * MAX_JSON_BYTES, or a CSV file over MAX_ANSWER_BYTES, is refused, and so is one cut inside its headers. The request an
 * exception gives back has no Authorization header, so a dump of the exception does not show the key.
 */
final class CurlHttpClient implements ClientInterface
{
    public const MAX_TIMEOUT_SECONDS = 600;
    /** The largest JSON answer; the longest page of a list is far below it, and PHP itself often stops at 128 MiB. */
    public const MAX_JSON_BYTES = 16 * 1024 * 1024;
    /** The largest CSV file. The API allows an export of 100,000 rows, so a legitimate file stays below it. */
    public const MAX_ANSWER_BYTES = 256 * 1024 * 1024;
    private const CONNECT_TIMEOUT_SECONDS = 10;

    public function __construct(
        private readonly ResponseFactoryInterface $responses,
        private readonly StreamFactoryInterface $streams,
        private readonly float $timeoutSeconds = 30.0,
    ) {
        if (!($timeoutSeconds > 0 && $timeoutSeconds <= self::MAX_TIMEOUT_SECONDS)) {
            throw new ConfigurationException('The timeout must be more than 0 and at most ' . self::MAX_TIMEOUT_SECONDS . ' seconds; got ' . var_export($timeoutSeconds, true));
        }
    }

    public function sendRequest(#[\SensitiveParameter] RequestInterface $request): ResponseInterface
    {
        $url = (string) $request->getUri();
        $method = $request->getMethod();
        if ($url === '' || $method === '') {
            throw new CurlRequestException('A request needs a URL and a method', self::withoutKey($request));
        }
        $headers = ['Expect:'];
        foreach ($request->getHeaders() as $name => $values) {
            $headers[] = $name . ': ' . implode(', ', $values);
        }
        $received = new CurlHeaderLines();
        $maxBytes = $request->getHeaderLine('Accept') === 'text/csv' ? self::MAX_ANSWER_BYTES : self::MAX_JSON_BYTES;
        $collected = new CurlAnswerBody($maxBytes);
        $handle = curl_init();
        curl_setopt_array($handle, [
            CURLOPT_URL => $url,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_TIMEOUT_MS => (int) ceil($this->timeoutSeconds * 1000),
            CURLOPT_CONNECTTIMEOUT_MS => (int) ceil(min($this->timeoutSeconds, self::CONNECT_TIMEOUT_SECONDS) * 1000),
            CURLOPT_HEADERFUNCTION => static fn(\CurlHandle $handle, string $line): int => $received->add($line),
            CURLOPT_WRITEFUNCTION => static fn(\CurlHandle $handle, string $piece): int => $collected->add($piece),
        ]);
        $body = (string) $request->getBody();
        if ($body !== '') {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
        }
        // The handle is freed when it goes out of scope; curl_close() has done nothing since PHP 8.0.
        $complete = curl_exec($handle);
        if ($collected->isTooLarge()) {
            throw new CurlRequestException('The answer has more than ' . $maxBytes . ' bytes', self::withoutKey($request));
        }
        if ($complete === false) {
            throw new CurlNetworkException(curl_error($handle), curl_errno($handle), self::withoutKey($request));
        }
        if (!$received->isComplete()) {
            throw new CurlNetworkException('The connection broke inside the headers of the answer', CURLE_PARTIAL_FILE, self::withoutKey($request));
        }
        $response = $this->responses->createResponse((int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE));
        foreach ($received->headers() as [$name, $value]) {
            $response = $response->withAddedHeader($name, $value);
        }
        return $response->withBody($this->streams->createStream($collected->body()));
    }

    private static function withoutKey(RequestInterface $request): RequestInterface
    {
        return $request->withoutHeader('Authorization');
    }
}
