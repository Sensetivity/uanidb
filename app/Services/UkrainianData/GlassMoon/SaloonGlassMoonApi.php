<?php

namespace App\Services\UkrainianData\GlassMoon;

use App\Domain\UkrainianData\Contracts\GlassMoonApi;
use App\Domain\UkrainianData\Enums\UkDataSourceEnum;
use App\Domain\UkrainianData\Exceptions\SourceBlockedException;
use App\Domain\UkrainianData\Exceptions\SourceRequestException;
use App\Services\UkrainianData\GlassMoon\Requests\GetCategoriesRequest;
use App\Services\UkrainianData\GlassMoon\Requests\GetPageRequest;
use App\Services\UkrainianData\GlassMoon\Requests\GetPagesRequest;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Http\Request;
use Saloon\Http\Response;

class SaloonGlassMoonApi implements GlassMoonApi
{
    public function __construct(private readonly GlassMoonConnector $connector) {}

    public function categories(): array
    {
        return array_column((array) $this->decode($this->send(new GetCategoriesRequest([self::SERIES, self::FILMS]))), 'id', 'slug');
    }

    public function page(int|string $idOrSlug): ?array
    {
        try {
            $page = is_int($idOrSlug)
                ? $this->decode($this->send(new GetPageRequest($idOrSlug)))
                : $this->decode($this->send(new GetPagesRequest(['slug' => $idOrSlug])))[0] ?? null;
        } catch (SourceRequestException $exception) {
            return $exception->status === 404 ? null : throw $exception;
        }

        return is_array($page) && isset($page['id']) ? $page : null;
    }

    public function pages(array $categoryIds, ?string $search = null): iterable
    {
        $number = 1;

        do {
            $response = $this->send(new GetPagesRequest([
                ...($search === null ? [] : ['search' => $search]),
                'categories' => implode(',', $categoryIds),
                'per_page' => 100,
                'page' => $number,
            ]));
            $pages = $this->decode($response);

            if (! is_array($pages) || ! array_is_list($pages) || ($pages === [] && $search === null)) {
                throw new SourceRequestException("Unexpected Glass Moon answer for page {$number}");
            }

            yield from $pages;
        } while ($number++ < (int) $response->header('X-WP-TotalPages'));
    }

    /**
     * Saloon throws on malformed JSON, but here such an answer is reported by the caller.
     */
    private function decode(Response $response): mixed
    {
        return json_decode($response->body(), true);
    }

    private function send(Request $request): Response
    {
        $url = $this->connector->resolveBaseUrl() . $request->resolveEndpoint();

        try {
            $response = $this->connector->send($request);
        } catch (FatalRequestException) {
            throw new SourceRequestException("Cannot connect to {$url}");
        }

        if (in_array($response->status(), [403, 429], true)) {
            throw new SourceBlockedException(UkDataSourceEnum::GlassMoon->value . " refused the request ({$response->status()}): {$url}", $response->body());
        }

        if (! $response->successful()) {
            throw new SourceRequestException("Unexpected status {$response->status()}: {$url}", $response->status());
        }

        return $response;
    }
}
