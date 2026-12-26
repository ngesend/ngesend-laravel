<?php

declare(strict_types=1);

namespace Ngesend\Laravel\Exceptions;

use RuntimeException;

final class ApiKeyIsMissing extends RuntimeException
{
    public static function create(): self
    {
        return new self(
            'The ngesend API key is missing. Please set [NGESEND_API_KEY] in your [.env] file.'
        );
    }
}
