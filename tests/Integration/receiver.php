<?php

// Webhook receiver for the live check: the PHP built-in server runs it, and it stores every
// request it gets as a JSON file in CRYPTONLY_IT_INBOX, the body base64-encoded, byte for byte.

declare(strict_types=1);

$inbox = (string) getenv('CRYPTONLY_IT_INBOX');
$headers = [];
foreach ($_SERVER as $name => $value) {
    if (strncmp((string) $name, 'HTTP_', 5) === 0) {
        $headers[strtolower(str_replace('_', '-', substr((string) $name, 5)))] = $value;
    }
}

$file = $inbox . '/' . sprintf('%.6F', microtime(true)) . '-' . bin2hex(random_bytes(3)) . '.json';
file_put_contents($file, json_encode([
    'method' => $_SERVER['REQUEST_METHOD'] ?? '',
    'uri' => $_SERVER['REQUEST_URI'] ?? '',
    'headers' => $headers,
    'bodyBase64' => base64_encode((string) file_get_contents('php://input')),
]));

http_response_code(200);
echo 'ok';

return true;
