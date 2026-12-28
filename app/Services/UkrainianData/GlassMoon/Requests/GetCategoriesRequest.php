<?php

namespace App\Services\UkrainianData\GlassMoon\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;

class GetCategoriesRequest extends Request
{
    protected Method $method = Method::GET;

    /**
     * @param list<string> $slugs
     */
    public function __construct(private readonly array $slugs) {}

    public function resolveEndpoint(): string
    {
        return '/categories';
    }

    /**
     * @return array<string, string>
     */
    protected function defaultQuery(): array
    {
        return ['slug' => implode(',', $this->slugs), '_fields' => 'id,slug'];
    }
}
