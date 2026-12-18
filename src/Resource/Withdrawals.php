<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Resource;

/**
 * @phpstan-import-type Withdrawal from \Cryptonly\Sdk\Types
 * @phpstan-import-type WithdrawalPage from \Cryptonly\Sdk\Types
 * @phpstan-import-type WithdrawalQuote from \Cryptonly\Sdk\Types
 * @phpstan-import-type CreateWithdrawalQuoteParams from \Cryptonly\Sdk\Types
 * @phpstan-import-type CreateWithdrawalParams from \Cryptonly\Sdk\Types
 * @phpstan-import-type ListWithdrawalsParams from \Cryptonly\Sdk\Types
 * @phpstan-import-type RequestOptions from \Cryptonly\Sdk\Types
 */
final class Withdrawals extends AbstractResource
{
    /**
     * Prices a withdrawal: the network fee and what leaves each balance. The
     * quote reserves nothing and expires in about a minute; a new quote with
     * the same `reference` replaces it.
     *
     * @param CreateWithdrawalQuoteParams $params
     * @param RequestOptions $options
     * @return WithdrawalQuote
     */
    public function quote(array $params, array $options = []): array
    {
        return $this->postOne('/v2/withdrawal-quotes', $params, $options);
    }

    /**
     * Creates the withdrawal a quote describes and debits the balance.
     *
     * @param CreateWithdrawalParams $params
     * @param RequestOptions $options
     * @return Withdrawal
     */
    public function create(array $params, array $options = []): array
    {
        return $this->postOne('/v2/withdrawals', $params, $options);
    }

    /**
     * @param RequestOptions $options
     * @return Withdrawal
     */
    public function get(string $id, array $options = []): array
    {
        return $this->getOne('/v2/withdrawals/' . self::id($id), $options);
    }

    /**
     * @param ListWithdrawalsParams $params
     * @param RequestOptions $options
     * @return WithdrawalPage
     */
    public function list(array $params = [], array $options = []): array
    {
        /** @var WithdrawalPage */
        return $this->getList('/v2/withdrawals', $params, $options);
    }

    /**
     * @param ListWithdrawalsParams $params
     * @param RequestOptions $options
     * @return \Generator<int, Withdrawal, mixed, void>
     */
    public function listAll(array $params = [], array $options = []): \Generator
    {
        return $this->iterate('/v2/withdrawals', $params, $options);
    }
}
