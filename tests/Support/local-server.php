<?php

declare(strict_types=1);

// Router for "php -S" in CurlHttpClientTest: real HTTP answers, including misbehaving ones.
$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url(is_string($uri) ? $uri : '/', PHP_URL_PATH);
switch ($path) {
    case '/v1/limits':
        header('Content-Type: application/json');
        echo '{"minInvoiceUsdCents":500,"maxInvoiceUsdCents":1000000,"fileVerifiedMaxInvoiceUsdCents":10000000,"dnsVerifiedMaxInvoiceUsdCents":100000000000,"defaultInvoiceLifetimeMinutes":60,"minInvoiceLifetimeMinutes":15,"maxInvoiceLifetimeMinutes":10080,"apiKeysPerStore":{"plugin":1,"mcp":5,"api":10},"openInvoicesPerStore":1000,"invoicesPerMinutePerStore":60}';
        break;
    case '/echo':
        header('Content-Type: application/json');
        header('X-Twice: a');
        header('X-Twice: b', false);
        echo json_encode(['method' => $_SERVER['REQUEST_METHOD'], 'probe' => $_SERVER['HTTP_X_PROBE'] ?? null, 'body' => file_get_contents('php://input')]);
        break;
    case '/redirect':
        header('Location: https://evil.example/steal', true, 302);
        break;
    case '/drip':
    case '/v1/networks':
        // Headers, then one byte at a time: never silent long enough for an idle timeout.
        header('Content-Length: 1000');
        for ($i = 0; $i < 150; $i++) {
            echo ' ';
            flush();
            usleep(20_000);
        }
        break;
    case '/huge':
    case '/v1/pricing':
        // One byte more than CurlHttpClient takes, without announcing the length.
        for ($i = 0; $i < 256; $i++) {
            echo str_repeat(' ', 1024 * 1024);
            flush();
        }
        echo ' ';
        break;
    default:
        http_response_code(404);
        echo '{"code":"not_found","detail":"No such endpoint"}';
}
