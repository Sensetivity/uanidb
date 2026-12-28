<?php

namespace App\Services\UkrainianData\GlassMoon;

use Illuminate\Support\Sleep;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Exceptions\Request\RequestException;
use Saloon\Http\Connector;
use Saloon\Http\PendingRequest;
use Saloon\Http\Request;
use Saloon\Traits\Plugins\HasTimeout;

/**
 * Sends requests one by one, with a pause, and repeats a request once after a temporary failure.
 */
class GlassMoonConnector extends Connector
{
    use HasTimeout;

    public ?bool $throwOnMaxTries = false;
    public ?int $tries = 2;
    protected int $connectTimeout = 10;
    protected int $requestTimeout = 60;
    private bool $isContacted = false;

    /**
     * Runs before every attempt, so the pause also separates a request from its repetition.
     */
    public function boot(PendingRequest $pendingRequest): void
    {
        if ($this->isContacted) {
            Sleep::for((int) (config('services.ukrainian_data.delay') * 1000))->milliseconds();
        }

        $this->isContacted = true;
    }

    public function handleRetry(FatalRequestException|RequestException $exception, Request $request): bool
    {
        return $exception instanceof FatalRequestException || $exception->getResponse()->serverError();
    }

    public function resolveBaseUrl(): string
    {
        return 'https://gwean-maslinka.kiev.ua/wp-json/wp/v2';
    }

    /**
     * @return array<string, string>
     */
    protected function defaultHeaders(): array
    {
        return ['User-Agent' => 'anime-metadata-fetcher/1.0'];
    }
}
