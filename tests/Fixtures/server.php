<?php

// Router of the PHP built-in server CurlHttpClientTest sends real requests to.

declare(strict_types=1);

$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

// A base URL can end in /echo or /status/NNN: the API path follows it.
if ($path === '/echo' || strncmp($path, '/echo/', 6) === 0) {
    $headers = [];
    foreach ($_SERVER as $name => $value) {
        if (strncmp((string) $name, 'HTTP_', 5) === 0) {
            $headers[strtolower(str_replace('_', '-', substr((string) $name, 5)))] = $value;
        }
    }
    if (isset($_SERVER['CONTENT_TYPE'])) {
        $headers['content-type'] = $_SERVER['CONTENT_TYPE'];
    }
    if (isset($_SERVER['CONTENT_LENGTH'])) {
        $headers['content-length'] = $_SERVER['CONTENT_LENGTH'];
    }
    header('Content-Type: application/json');
    header('X-Request-Id: req_echo');
    header('Set-Cookie: a=1');
    header('Set-Cookie: b=2', false);
    echo json_encode([
        'data' => [
            'method' => $_SERVER['REQUEST_METHOD'],
            'uri' => $_SERVER['REQUEST_URI'],
            'headers' => $headers,
            'body' => file_get_contents('php://input'),
        ],
    ]);

    return true;
}

if (preg_match('#^/status/(\d{3})(/|$)#', $path, $m) === 1) {
    http_response_code((int) $m[1]);
    header('Content-Type: application/json');
    header('Retry-After: 0');
    echo json_encode(['error' => ['code' => 'test.status', 'message' => 'Status ' . $m[1]]]);

    return true;
}

if ($path === '/slow') {
    usleep(1500000);
    echo json_encode(['data' => 'late']);

    return true;
}

if ($path === '/redirect') {
    header('Location: /echo', true, 302);

    return true;
}

if ($path === '/empty') {
    http_response_code(204);

    return true;
}

http_response_code(404);
echo 'not found';

return true;
