<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Resource;

/**
 * @phpstan-import-type Asset from \Cryptonly\Sdk\Types
 * @phpstan-import-type ListAssetsParams from \Cryptonly\Sdk\Types
 * @phpstan-import-type RequestOptions from \Cryptonly\Sdk\Types
 */
final class Assets extends AbstractResource
{
    /**
     * Crypto assets with the networks they move on, their minimums and fees.
     *
     * @param ListAssetsParams $params
     * @param RequestOptions $options
     * @return list<Asset>
     */
    public function list(array $params = [], array $options = []): array
    {
        return $this->getOne('/v2/assets', $options, $params);
    }
}
