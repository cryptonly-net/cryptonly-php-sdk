<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Exception;

/** A setting or argument that could never work. Thrown before any request is sent. */
class InvalidArgumentException extends \InvalidArgumentException implements CryptonlyException
{
}
