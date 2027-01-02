<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Resource;

use Cryptonly\Sdk\Exception\ApiException;
use Cryptonly\Sdk\Exception\InvalidArgumentException;
use Cryptonly\Sdk\Http\Transport;

/** @internal What the resource clients share. */
abstract class AbstractResource
{
    protected Transport $transport;

    public function __construct(Transport $transport)
    {
        $this->transport = $transport;
    }

    /**
     * @param array<string, mixed> $options
     * @param array<string, mixed> $query
     * @return mixed The `data` of the answer.
     */
    protected function getOne(string $path, array $options = [], array $query = [])
    {
        return $this->transport->request('GET', $path, $query, null, $options)['data'];
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, mixed> $options
     * @return mixed The `data` of the answer.
     */
    protected function postOne(string $path, ?array $body, array $options = [])
    {
        return $this->transport->request('POST', $path, [], self::body($body), $options)['data'];
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, mixed> $options
     * @return mixed The `data` of the answer.
     */
    protected function patchOne(string $path, array $body, array $options = [])
    {
        // An empty array would be sent as a JSON list; the body is an object.
        return $this->transport->request('PATCH', $path, [], $body === [] ? new \stdClass() : self::body($body), $options)['data'];
    }

    /**
     * PHP encodes an empty array as a JSON list; these fields are objects.
     *
     * @param array<string, mixed>|null $body
     * @return array<string, mixed>|null
     */
    protected static function body(?array $body): ?array
    {
        foreach (['metadata', 'urls'] as $field) {
            if (isset($body[$field]) && $body[$field] === []) {
                $body[$field] = new \stdClass();
            }
        }

        return $body;
    }

    /**
     * A list answer as it arrived: `data` with its paging fields beside it.
     *
     * @param array<string, mixed> $query
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    protected function getList(string $path, array $query, array $options = []): array
    {
        return $this->transport->request('GET', $path, $query, null, $options);
    }

    /**
     * Every item of a list, fetched page by page as the loop asks for more.
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $options
     * @return \Generator<int, mixed, mixed, void>
     */
    protected function iterate(string $path, array $params, array $options = []): \Generator
    {
        $cursor = $params['cursor'] ?? null;
        for (;;) {
            $page = $this->getList($path, \array_merge($params, ['cursor' => $cursor]), $options);
            $data = \is_array($page['data']) ? $page['data'] : [];
            foreach ($data as $item) {
                yield $item;
            }
            $pagination = isset($page['pagination']) && \is_array($page['pagination']) ? $page['pagination'] : [];
            $next = $pagination['nextCursor'] ?? null;
            if (empty($pagination['hasMore']) || !\is_string($next) || $next === '') {
                return;
            }
            if ($next === $cursor) {
                // The same page would come back forever. Ending the loop quietly would
                // pass a part of the list off as all of it.
                throw new ApiException('The list returned the same cursor twice', [
                    'status' => 200,
                    'path' => $path,
                    'body' => $page,
                ]);
            }
            $cursor = $next;
        }
    }

    /** Ids go into the path; anything unexpected is encoded. */
    protected static function id(string $id): string
    {
        if ($id === '') {
            throw new InvalidArgumentException('id must be a non-empty string');
        }
        // Encoding leaves these as they are, and a URL resolves them to another path.
        if ($id === '.' || $id === '..') {
            throw new InvalidArgumentException('id must not be "." or ".."');
        }

        return \rawurlencode($id);
    }
}
