<?php

namespace App\Services\UkrainianData\GlassMoon\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;

class GetPagesRequest extends Request
{
    public const string FIELDS = 'id,slug,link,modified,title,content,categories';

    protected Method $method = Method::GET;

    /**
     * @param array<string, int|string> $filters
     */
    public function __construct(private readonly array $filters) {}

    public function resolveEndpoint(): string
    {
        return '/pages';
    }

    /**
     * @return array<string, int|string>
     */
    protected function defaultQuery(): array
    {
        return [...$this->filters, '_fields' => self::FIELDS];
    }
}
