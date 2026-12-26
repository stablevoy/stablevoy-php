<?php

declare(strict_types=1);

// Raw socket answers for CurlHttpClientTest that "php -S" cannot give: a connection closed inside the headers, and a whole answer.
$server = stream_socket_server('tcp://127.0.0.1:0');
if ($server === false) {
    exit(1);
}
echo stream_socket_get_name($server, false), "\n";
while (($connection = stream_socket_accept($server, 60)) !== false) {
    $first = (string) fgets($connection);
    while (!in_array(fgets($connection), ["\r\n", false], true)) {
    }
    fwrite($connection, str_contains($first, '/cut') ? "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\n" : "HTTP/1.1 200 OK\r\nContent-Length: 2\r\n\r\n[]");
    fclose($connection);
}
