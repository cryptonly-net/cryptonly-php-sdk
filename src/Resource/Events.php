<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Resource;

/**
 * @phpstan-import-type EventRecord from \Cryptonly\Sdk\Types
 * @phpstan-import-type EventPage from \Cryptonly\Sdk\Types
 * @phpstan-import-type ListEventsParams from \Cryptonly\Sdk\Types
 * @phpstan-import-type RequestOptions from \Cryptonly\Sdk\Types
 */
final class Events extends AbstractResource
{
    /**
     * Webhook events of the account, newest first, with the state of their
     * delivery. After downtime, list `['status' => 'failed']` and handle or
     * resend what you missed.
     *
     * @param ListEventsParams $params
     * @param RequestOptions $options
     * @return EventPage
     */
    public function list(array $params = [], array $options = []): array
    {
        /** @var EventPage */
        return $this->getList('/v2/events', $params, $options);
    }

    /**
     * @param ListEventsParams $params
     * @param RequestOptions $options
     * @return \Generator<int, EventRecord, mixed, void>
     */
    public function listAll(array $params = [], array $options = []): \Generator
    {
        return $this->iterate('/v2/events', $params, $options);
    }

    /**
     * @param RequestOptions $options
     * @return EventRecord
     */
    public function get(string $id, array $options = []): array
    {
        return $this->getOne('/v2/events/' . self::id($id), $options);
    }

    /**
     * Sends the event to its address once more, now, and returns it with the
     * outcome in `delivery`. The webhook carries the same id and body.
     *
     * @param RequestOptions $options
     * @return EventRecord
     */
    public function resend(string $id, array $options = []): array
    {
        return $this->postOne('/v2/events/' . self::id($id) . '/resend', null, $options);
    }
}
