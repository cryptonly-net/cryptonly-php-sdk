<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Http;

use Cryptonly\Sdk\Exception\InvalidArgumentException;

/**
 * Sends requests through the WordPress HTTP API (`wp_remote_request`), which
 * honours the site's proxy and certificate settings. The default inside WordPress.
 */
final class WordPressHttpClient implements HttpClientInterface
{
    public function __construct()
    {
        if (!\function_exists('wp_remote_request')) {
            throw new InvalidArgumentException('WordPressHttpClient needs WordPress to be loaded');
        }
    }

    public function send(Request $request): Response
    {
        $args = [
            'method' => $request->getMethod(),
            'headers' => $request->getHeaders(),
            'timeout' => $request->getTimeout(),
            'redirection' => 0,
            'httpversion' => '1.1',
            'blocking' => true,
        ];
        $body = $request->getBody();
        if ($body !== null) {
            $args['body'] = $body;
        } elseif ($request->getMethod() === 'POST') {
            $args['body'] = '';
        }

        $response = \wp_remote_request($request->getUrl(), $args);
        if (\is_wp_error($response)) {
            $message = $response->get_error_message();

            throw new TransportException(
                'WordPress HTTP error: ' . $message,
                \stripos($message, 'timed out') !== false || \stripos($message, 'timeout') !== false
            );
        }

        $status = (int) \wp_remote_retrieve_response_code($response);
        if ($status === 0) {
            throw new TransportException('WordPress HTTP error: no response');
        }

        $headers = [];
        foreach (\wp_remote_retrieve_headers($response) as $name => $value) {
            $headers[(string) $name] = \is_array($value) ? \implode(', ', $value) : (string) $value;
        }

        return new Response($status, $headers, \wp_remote_retrieve_body($response));
    }
}
