<?php

namespace App\Domain\UkrainianData\Dto;

use App\Domain\UkrainianData\Enums\UkDataSourceEnum;

/**
 * A downloaded page, stored so that it can be parsed again without the network.
 */
readonly class RawPage
{
    public function __construct(
        public string $id,
        public UkDataSourceEnum $source,
        public string $url,
        public ?string $section,
        public ?string $version,
        public ?string $listingHtml,
        public string $html,
        public string $fetchedAt,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['id'],
            UkDataSourceEnum::from($data['source']),
            $data['url'],
            $data['section'],
            $data['version'],
            $data['listing_html'],
            $data['html'],
            $data['fetched_at'],
        );
    }

    public static function fromReference(PageRef $reference, string $html): self
    {
        return new self(
            $reference->id,
            $reference->source,
            $reference->url,
            $reference->section,
            $reference->version,
            $reference->listingHtml,
            $html,
            now()->toIso8601String(),
        );
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'source' => $this->source->value,
            'url' => $this->url,
            'section' => $this->section,
            'version' => $this->version,
            'fetched_at' => $this->fetchedAt,
            'listing_html' => $this->listingHtml,
            'html' => $this->html,
        ];
    }
}
