<?php

namespace App\Domain\UkrainianData\Dto;

use App\Domain\UkrainianData\Enums\UkDataSourceEnum;

/**
 * A page found in a source listing.
 */
readonly class PageRef
{
    /**
     * @param string|null $version Changes when the page has to be downloaded again; null when unknown
     * @param string|null $listingHtml Listing fragment with data that the page itself does not show
     * @param string|null $html Page content when the listing already contains it
     */
    public function __construct(
        public string $id,
        public UkDataSourceEnum $source,
        public string $url,
        public ?string $section = null,
        public ?string $version = null,
        public ?string $listingHtml = null,
        public ?string $html = null,
    ) {}
}
