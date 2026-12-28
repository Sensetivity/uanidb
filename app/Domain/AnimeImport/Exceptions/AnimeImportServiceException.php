<?php

namespace App\Domain\AnimeImport\Exceptions;

use App\Services\AnimeApi\JikanAnimeApiClientException;
use Exception;
use Illuminate\Support\Facades\Log;
use Throwable;

class AnimeImportServiceException extends Exception
{
    public static function wrap(string $message, Throwable $error): self
    {
        if ($error instanceof JikanAnimeApiClientException) {
            $message .= ' due to API error';
        }

        Log::error($message, ['exception' => $error]);

        return new self("{$message}: {$error->getMessage()}", 0, $error);
    }
}
