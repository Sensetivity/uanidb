<?php

namespace App\Services\UkrainianData\Exceptions;

use RuntimeException;
use Throwable;

/**
 * One page could not be downloaded. Other pages of the source may still work.
 */
class SourceRequestException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $status = null, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
