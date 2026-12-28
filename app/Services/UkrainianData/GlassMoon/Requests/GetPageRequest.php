<?php

namespace App\Services\UkrainianData\GlassMoon\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;

class GetPageRequest extends Request
{
    protected Method $method = Method::GET;

    public function __construct(private readonly int $id) {}

    public function resolveEndpoint(): string
    {
        return "/pages/{$this->id}";
    }

    /**
     * @return array<string, string>
     */
    protected function defaultQuery(): array
    {
        return ['_fields' => GetPagesRequest::FIELDS];
    }
}
