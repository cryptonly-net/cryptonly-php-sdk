<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Resource;

/**
 * @phpstan-import-type Balance from \Cryptonly\Sdk\Types
 * @phpstan-import-type RequestOptions from \Cryptonly\Sdk\Types
 */
final class Balances extends AbstractResource
{
    /**
     * The balance of every asset of the account.
     *
     * @param RequestOptions $options
     * @return list<Balance>
     */
    public function list(array $options = []): array
    {
        return $this->getOne('/v2/balances', $options);
    }
}
