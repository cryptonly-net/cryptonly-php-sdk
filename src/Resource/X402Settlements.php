<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Resource;

/**
 * x402 payments settled for the account. These routes have no API version
 * and page by number.
 *
 * @phpstan-import-type X402Settlement from \Cryptonly\Sdk\Types
 * @phpstan-import-type X402SettlementList from \Cryptonly\Sdk\Types
 * @phpstan-import-type ListX402SettlementsParams from \Cryptonly\Sdk\Types
 * @phpstan-import-type RequestOptions from \Cryptonly\Sdk\Types
 */
final class X402Settlements extends AbstractResource
{
    /**
     * @param ListX402SettlementsParams $query
     * @param RequestOptions $options
     * @return X402SettlementList
     */
    public function list(array $query = [], array $options = []): array
    {
        /** @var X402SettlementList */
        return $this->getList('/x402/settlements', $query, $options);
    }

    /**
     * @param RequestOptions $options
     * @return X402Settlement
     */
    public function get(string $id, array $options = []): array
    {
        return $this->getOne('/x402/settlements/' . self::id($id), $options);
    }
}
