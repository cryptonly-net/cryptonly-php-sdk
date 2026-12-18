<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Http;

use Cryptonly\Sdk\Exception\InvalidArgumentException;

/** Sends requests with the cURL extension. The default outside WordPress. */
final class CurlHttpClient implements HttpClientInterface
{
    /** CURLE_OPERATION_TIMEDOUT; named here because its PHP constant changed names. */
    private const CURL_TIMEOUT_ERROR = 28;

    public function __construct()
    {
        if (!\function_exists('curl_init')) {
            throw new InvalidArgumentException('The cURL extension is not loaded; pass another httpClient');
        }
    }

    public function send(Request $request): Response
    {
        $handle = \curl_init();
        if ($handle === false) {
            throw new TransportException('Could not start a cURL request');
        }

        $lines = [];
        foreach ($request->getHeaders() as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        // Without this cURL waits for "100 Continue" before sending a larger body.
        $lines[] = 'Expect:';

        $headers = [];
        $timeoutMs = (int) \ceil($request->getTimeout() * 1000);
        $body = $request->getBody();
        if ($body === null && $request->getMethod() === 'POST') {
            // A POST without a body still says so: some proxies refuse one without Content-Length.
            $body = '';
        }

        $options = [
            \CURLOPT_URL => $request->getUrl(),
            \CURLOPT_CUSTOMREQUEST => $request->getMethod(),
            \CURLOPT_HTTPHEADER => $lines,
            \CURLOPT_RETURNTRANSFER => true,
            \CURLOPT_FOLLOWLOCATION => false,
            \CURLOPT_PROTOCOLS => \CURLPROTO_HTTP | \CURLPROTO_HTTPS,
            \CURLOPT_TIMEOUT_MS => $timeoutMs,
            \CURLOPT_CONNECTTIMEOUT_MS => $timeoutMs,
            // Timeouts under a second need it on builds that resolve names with signals.
            \CURLOPT_NOSIGNAL => true,
            \CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$headers): int {
                $trimmed = \trim($line);
                if (\strncmp($trimmed, 'HTTP/', 5) === 0) {
                    // A new status line: the headers of an interim response (100 Continue) are dropped.
                    $headers = [];
                } elseif (\strpos($trimmed, ':') !== false) {
                    [$name, $value] = \explode(':', $trimmed, 2);
                    $name = \strtolower(\trim($name));
                    $value = \trim($value);
                    $headers[$name] = isset($headers[$name]) ? $headers[$name] . ', ' . $value : $value;
                }

                return \strlen($line);
            },
        ];
        if ($body !== null) {
            $options[\CURLOPT_POSTFIELDS] = $body;
        }
        \curl_setopt_array($handle, $options);

        $text = \curl_exec($handle);
        $status = (int) \curl_getinfo($handle, \CURLINFO_RESPONSE_CODE);
        $errno = \curl_errno($handle);
        $error = \curl_error($handle);
        if (\PHP_VERSION_ID < 80000) {
            // Since PHP 8 the handle is freed with its last reference, and curl_close() is deprecated.
            \curl_close($handle);
        }

        if (!\is_string($text) || $errno !== 0 || $status === 0) {
            throw new TransportException(
                'cURL error ' . $errno . ': ' . ($error !== '' ? $error : 'no response'),
                $errno === self::CURL_TIMEOUT_ERROR
            );
        }

        return new Response($status, $headers, $text);
    }
}
