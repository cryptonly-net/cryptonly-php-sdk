<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Resource;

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
        // PHP encodes an empty array as a JSON list; these fields are objects.
        foreach (['metadata', 'urls'] as $field) {
            if (isset($body[$field]) && $body[$field] === []) {
                $body[$field] = new \stdClass();
            }
        }

        return $this->transport->request('POST', $path, [], $body, $options)['data'];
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
            $cursor = $next;
        }
    }

    /** Ids go into the path; anything unexpected is encoded. */
    protected static function id(string $id): string
    {
        if ($id === '') {
            throw new InvalidArgumentException('id must be a non-empty string');
        }

        return \rawurlencode($id);
    }
}
