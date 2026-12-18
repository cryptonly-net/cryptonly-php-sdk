<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Http;

/**
 * Sends one HTTP request. The SDK ships CurlHttpClient and WordPressHttpClient;
 * implement this to send requests through anything else.
 *
 * Return every response the server gave, whatever its status, and do not
 * follow redirects. Throw TransportException when no complete response
 * arrived (connection, DNS or TLS failure, a timeout, a body cut off): the
 * SDK retries those.
 */
interface HttpClientInterface
{
    /**
     * @throws TransportException
     */
    public function send(Request $request): Response;
}
