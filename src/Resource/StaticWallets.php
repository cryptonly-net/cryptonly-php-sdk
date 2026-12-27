<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Resource;

/**
 * Permanent addresses, one per payer and network. Payments to them are deposits.
 *
 * @phpstan-import-type StaticWallet from \Cryptonly\Sdk\Types
 * @phpstan-import-type CreatedStaticWallet from \Cryptonly\Sdk\Types
 * @phpstan-import-type StaticWalletPage from \Cryptonly\Sdk\Types
 * @phpstan-import-type CreateStaticWalletParams from \Cryptonly\Sdk\Types
 * @phpstan-import-type UpdateStaticWalletParams from \Cryptonly\Sdk\Types
 * @phpstan-import-type ListStaticWalletsParams from \Cryptonly\Sdk\Types
 * @phpstan-import-type RequestOptions from \Cryptonly\Sdk\Types
 */
final class StaticWallets extends AbstractResource
{
    /**
     * Returns the wallet in use for this `reference` and `network`, unchanged,
     * or creates one; `isNew` says which. Check `status` before you show the
     * address. A blocked wallet does not count: the call creates a new one.
     * `customerId`, `metadata` and `webhookUrl` only apply to a new wallet, and
     * `customerId` cannot be changed later. `reference` must not start or end
     * with whitespace.
     *
     * The call is safe to repeat, so it takes no `idempotencyKey`: a replayed
     * answer could hold a wallet that was blocked since.
     *
     * @param CreateStaticWalletParams $params
     * @param array{timeout?: int|float} $options
     * @return CreatedStaticWallet
     */
    public function create(array $params, array $options = []): array
    {
        $answer = $this->transport->postRepeatable('/v2/static-wallets', self::body($params), $options);
        /** @var StaticWallet $wallet */
        $wallet = $answer['body']['data'];

        return $wallet + ['isNew' => $answer['status'] === 201];
    }

    /**
     * @param RequestOptions $options
     * @return StaticWallet
     */
    public function get(string $id, array $options = []): array
    {
        return $this->getOne('/v2/static-wallets/' . self::id($id), $options);
    }

    /**
     * One page of static wallets, newest first.
     *
     * @param ListStaticWalletsParams $params
     * @param RequestOptions $options
     * @return StaticWalletPage
     */
    public function list(array $params = [], array $options = []): array
    {
        /** @var StaticWalletPage */
        return $this->getList('/v2/static-wallets', $params, $options);
    }

    /**
     * @param ListStaticWalletsParams $params
     * @param RequestOptions $options
     * @return \Generator<int, StaticWallet, mixed, void>
     */
    public function listAll(array $params = [], array $options = []): \Generator
    {
        return $this->iterate('/v2/static-wallets', $params, $options);
    }

    /**
     * Changes `metadata` and `webhookUrl`, whatever the status. A field you
     * leave out stays as it is. `metadata` replaces what is stored, and
     * `'webhookUrl' => null` goes back to the default set in the dashboard.
     *
     * @param UpdateStaticWalletParams $params
     * @param RequestOptions $options
     * @return StaticWallet
     */
    public function update(string $id, array $params, array $options = []): array
    {
        return $this->patchOne('/v2/static-wallets/' . self::id($id), $params, $options);
    }

    /**
     * Turns the wallet off. Payments are still credited until `creditedUntil`,
     * 8 hours from now; stop showing the address. Repeating it changes nothing.
     *
     * @param RequestOptions $options
     * @return StaticWallet
     */
    public function disable(string $id, array $options = []): array
    {
        return $this->postOne('/v2/static-wallets/' . self::id($id) . '/disable', null, $options);
    }

    /**
     * Turns a disabled wallet on again, with the same address. Payments sent
     * after `creditedUntil` are not credited by this. Refused when the limit is
     * reached (`staticWallet.limitReached`) or the reference or the customer is
     * blocked (`staticWallet.referenceBlocked`, `staticWallet.customerBlocked`).
     *
     * @param RequestOptions $options
     * @return StaticWallet
     */
    public function enable(string $id, array $options = []): array
    {
        return $this->postOne('/v2/static-wallets/' . self::id($id) . '/enable', null, $options);
    }
}
