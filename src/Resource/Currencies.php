<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Resource;

/**
 * @phpstan-import-type Currency from \Cryptonly\Sdk\Types
 * @phpstan-import-type RequestOptions from \Cryptonly\Sdk\Types
 */
final class Currencies extends AbstractResource
{
    /**
     * Fiat currencies an invoice can be priced in.
     *
     * @param RequestOptions $options
     * @return list<Currency>
     */
    public function list(array $options = []): array
    {
        return $this->getOne('/v2/currencies', $options);
    }
}
