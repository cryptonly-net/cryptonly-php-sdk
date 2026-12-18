<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Resource;

/**
 * @phpstan-import-type Deposit from \Cryptonly\Sdk\Types
 * @phpstan-import-type DepositPage from \Cryptonly\Sdk\Types
 * @phpstan-import-type CreateDepositParams from \Cryptonly\Sdk\Types
 * @phpstan-import-type ListDepositsParams from \Cryptonly\Sdk\Types
 * @phpstan-import-type RequestOptions from \Cryptonly\Sdk\Types
 */
final class Deposits extends AbstractResource
{
    /**
     * Opens an address that receives one asset, without an invoice.
     *
     * @param CreateDepositParams $params
     * @param RequestOptions $options
     * @return Deposit
     */
    public function create(array $params, array $options = []): array
    {
        return $this->postOne('/v2/deposits', $params, $options);
    }

    /**
     * @param RequestOptions $options
     * @return Deposit
     */
    public function get(string $id, array $options = []): array
    {
        return $this->getOne('/v2/deposits/' . self::id($id), $options);
    }

    /**
     * @param ListDepositsParams $params
     * @param RequestOptions $options
     * @return DepositPage
     */
    public function list(array $params = [], array $options = []): array
    {
        /** @var DepositPage */
        return $this->getList('/v2/deposits', $params, $options);
    }

    /**
     * @param ListDepositsParams $params
     * @param RequestOptions $options
     * @return \Generator<int, Deposit, mixed, void>
     */
    public function listAll(array $params = [], array $options = []): \Generator
    {
        return $this->iterate('/v2/deposits', $params, $options);
    }
}
