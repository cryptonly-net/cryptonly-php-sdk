<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Resource;

/**
 * @phpstan-import-type Account from \Cryptonly\Sdk\Types as AccountData
 * @phpstan-import-type RequestOptions from \Cryptonly\Sdk\Types
 */
final class Account extends AbstractResource
{
    /**
     * The account the API key belongs to, with its fees. Needs no scope.
     *
     * @param RequestOptions $options
     * @return AccountData
     */
    public function get(array $options = []): array
    {
        return $this->getOne('/v2/account', $options);
    }
}
