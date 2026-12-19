<?php

declare(strict_types=1);

namespace Cryptonly\Sdk;

/** The version of this SDK. It is sent with every request. */
final class Version
{
    public const VERSION = '1.3.0';

    private function __construct()
    {
    }
}
