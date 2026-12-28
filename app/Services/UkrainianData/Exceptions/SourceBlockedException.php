<?php

namespace App\Services\UkrainianData\Exceptions;

use RuntimeException;

/**
 * The source refuses requests, so the whole run for this source has to stop.
 */
class SourceBlockedException extends RuntimeException
{
    public function __construct(string $message, public readonly string $body = '')
    {
        parent::__construct($message);
    }
}
