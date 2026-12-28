<?php

namespace App\Services\UkrainianData\Support;

use App\Services\UkrainianData\Exceptions\SourceBlockedException;
use App\Services\UkrainianData\Exceptions\SourceRequestException;
use BackedEnum;
use Closure;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use SensitiveParameter;

/**
 * Requests pages one by one, with a pause, and stops as soon as a site refuses.
 */
class SourceHttpClient
{
    /** @var array<int|string, true> */
    private array $contacted = [];

    private CookieJar $cookies;

    public function __construct()
    {
        $this->cookies = new CookieJar();
    }

    public function cookies(): CookieJar
    {
        return $this->cookies;
    }

    /**
     * @param array<string, mixed> $query
     */
    public function get(BackedEnum $source, string $url, array $query = []): string
    {
        return $this->getResponse($source, $url, $query)->body();
    }

    /**
     * @param array<string, mixed> $query
     */
    public function getResponse(BackedEnum $source, string $url, array $query = []): Response
    {
        return $this->send($source, $url, static fn (PendingRequest $request): Response => $request->get($url, $query ?: null));
    }

    /**
     * @param array<string, string> $form
     */
    public function post(BackedEnum $source, string $url, #[SensitiveParameter] array $form): string
    {
        return $this->send($source, $url, static fn (PendingRequest $request): Response => $request->asForm()->post($url, $form))->body();
    }

    public function useCookies(CookieJar $cookies): void
    {
        $this->cookies = $cookies;
    }

    /**
     * @param Closure(PendingRequest): Response $callback
     */
    private function attempt(BackedEnum $source, Closure $callback): Response|ConnectionException
    {
        if (isset($this->contacted[$source->value])) {
            Sleep::for((int) (config('services.ukrainian_data.delay') * 1000))->milliseconds();
        }

        $this->contacted[$source->value] = true;

        try {
            return $callback(
                Http::connectTimeout(10)
                    ->timeout(60)
                    ->withUserAgent('anime-metadata-fetcher/1.0')
                    ->withOptions(['cookies' => $this->cookies]),
            );
        } catch (ConnectionException $exception) {
            return $exception;
        }
    }

    /**
     * @param Closure(PendingRequest): Response $callback
     */
    private function send(BackedEnum $source, string $url, Closure $callback): Response
    {
        $result = $this->attempt($source, $callback);

        if ($result instanceof ConnectionException || $result->serverError()) {
            $result = $this->attempt($source, $callback);
        }

        if ($result instanceof ConnectionException) {
            throw new SourceRequestException("Cannot connect to {$url}");
        }

        if (in_array($result->status(), [403, 429], true)) {
            throw new SourceBlockedException("{$source->value} refused the request ({$result->status()}): {$url}", $result->body());
        }

        if (! $result->successful()) {
            throw new SourceRequestException("Unexpected status {$result->status()}: {$url}", $result->status());
        }

        return $result;
    }
}
