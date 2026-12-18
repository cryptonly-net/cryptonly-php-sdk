<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Resource;

/**
 * @phpstan-import-type Invoice from \Cryptonly\Sdk\Types
 * @phpstan-import-type InvoicePage from \Cryptonly\Sdk\Types
 * @phpstan-import-type CreateInvoiceParams from \Cryptonly\Sdk\Types
 * @phpstan-import-type ListInvoicesParams from \Cryptonly\Sdk\Types
 * @phpstan-import-type RequestOptions from \Cryptonly\Sdk\Types
 */
final class Invoices extends AbstractResource
{
    /**
     * Creates an invoice priced in a fiat currency. Send the customer to
     * `$invoice['urls']['payment']`, where they pick an asset and pay.
     *
     * @param CreateInvoiceParams $params
     * @param RequestOptions $options
     * @return Invoice
     */
    public function create(array $params, array $options = []): array
    {
        return $this->postOne('/v2/invoices', $params, $options);
    }

    /**
     * @param RequestOptions $options
     * @return Invoice
     */
    public function get(string $id, array $options = []): array
    {
        return $this->getOne('/v2/invoices/' . self::id($id), $options);
    }

    /**
     * One page of invoices, newest first.
     *
     * @param ListInvoicesParams $params
     * @param RequestOptions $options
     * @return InvoicePage
     */
    public function list(array $params = [], array $options = []): array
    {
        /** @var InvoicePage */
        return $this->getList('/v2/invoices', $params, $options);
    }

    /**
     * Every invoice that matches, fetched page by page as you loop.
     *
     * @param ListInvoicesParams $params
     * @param RequestOptions $options
     * @return \Generator<int, Invoice, mixed, void>
     */
    public function listAll(array $params = [], array $options = []): \Generator
    {
        return $this->iterate('/v2/invoices', $params, $options);
    }

    /**
     * The invoice with this reference, or null. References are unique within the account.
     *
     * @param RequestOptions $options
     * @return Invoice|null
     */
    public function findByReference(string $reference, array $options = []): ?array
    {
        $page = $this->list(['reference' => $reference, 'limit' => 1], $options);

        return $page['data'][0] ?? null;
    }

    /**
     * Cancels an invoice nobody has paid yet and returns it. Cancelling a
     * cancelled invoice returns it unchanged; an invoice with a payment is
     * refused with 409 `invoice.cannotCancel`.
     *
     * @param RequestOptions $options
     * @return Invoice
     */
    public function cancel(string $id, array $options = []): array
    {
        return $this->postOne('/v2/invoices/' . self::id($id) . '/cancel', null, $options);
    }
}
