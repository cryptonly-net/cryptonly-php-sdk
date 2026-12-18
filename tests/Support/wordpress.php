<?php

// A stand-in for the WordPress HTTP API, for WordPressHttpClientTest only. Each call takes the
// next answer from $GLOBALS['cryptonly_wp_answers'] and records its arguments.

declare(strict_types=1);

if (!class_exists('WP_Error')) {
    class WP_Error
    {
        private string $message;

        public function __construct(string $code = '', string $message = '')
        {
            $this->message = $message;
        }

        public function get_error_message(): string
        {
            return $this->message;
        }
    }
}

if (!function_exists('wp_remote_request')) {
    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>|WP_Error
     */
    function wp_remote_request(string $url, array $args = [])
    {
        $GLOBALS['cryptonly_wp_calls'][] = ['url' => $url, 'args' => $args];

        return array_shift($GLOBALS['cryptonly_wp_answers']);
    }

    /**
     * @param mixed $thing
     */
    function is_wp_error($thing): bool
    {
        return $thing instanceof WP_Error;
    }

    /**
     * @param array<string, mixed> $response
     * @return int|string
     */
    function wp_remote_retrieve_response_code($response)
    {
        return $response['response']['code'] ?? '';
    }

    /**
     * @param array<string, mixed> $response
     * @return iterable<string, string|list<string>>
     */
    function wp_remote_retrieve_headers($response)
    {
        return $response['headers'] ?? [];
    }

    /**
     * @param array<string, mixed> $response
     */
    function wp_remote_retrieve_body($response): string
    {
        return $response['body'] ?? '';
    }
}
