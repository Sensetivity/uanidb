<?php

namespace App\Services\UkrainianData\GlassMoon;

use App\Domain\UkrainianData\Contracts\GlassMoonApi;
use App\Domain\UkrainianData\Enums\UkDataSourceEnum;
use App\Domain\UkrainianData\Exceptions\SourceRequestException;
use App\Domain\UkrainianData\Support\SourceHttpClient;
use Illuminate\Http\Client\Response;

class LaravelGlassMoonApi implements GlassMoonApi
{
    private const string API_URL = 'https://gwean-maslinka.kiev.ua/wp-json/wp/v2';
    private const string FIELDS = 'id,slug,link,modified,title,content,categories';

    public function __construct(private readonly SourceHttpClient $client) {}

    public function categories(): array
    {
        return array_column((array) $this->get('/categories', ['slug' => self::SERIES . ',' . self::FILMS, '_fields' => 'id,slug'])->json(), 'id', 'slug');
    }

    public function page(int|string $idOrSlug): ?array
    {
        try {
            $page = is_int($idOrSlug)
                ? $this->get("/pages/{$idOrSlug}", ['_fields' => self::FIELDS])->json()
                : $this->get('/pages', ['slug' => $idOrSlug, '_fields' => self::FIELDS])->json()[0] ?? null;
        } catch (SourceRequestException $exception) {
            return $exception->status === 404 ? null : throw $exception;
        }

        return is_array($page) && isset($page['id']) ? $page : null;
    }

    public function pages(array $categoryIds, ?string $search = null): iterable
    {
        $number = 1;

        do {
            $response = $this->get('/pages', [
                ...($search === null ? [] : ['search' => $search]),
                'categories' => implode(',', $categoryIds),
                'per_page' => 100,
                'page' => $number,
                '_fields' => self::FIELDS,
            ]);
            $pages = $response->json();

            if (! is_array($pages) || ! array_is_list($pages) || ($pages === [] && $search === null)) {
                throw new SourceRequestException("Unexpected Glass Moon answer for page {$number}");
            }

            yield from $pages;
        } while ($number++ < (int) $response->header('X-WP-TotalPages'));
    }

    /**
     * @param array<string, int|string> $query
     */
    private function get(string $path, array $query): Response
    {
        return $this->client->getResponse(UkDataSourceEnum::GlassMoon, self::API_URL . $path, $query);
    }
}
