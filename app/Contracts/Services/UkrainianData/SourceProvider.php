<?php

namespace App\Contracts\Services\UkrainianData;

use App\Enums\UkDataSourceEnum;
use App\Services\UkrainianData\Dto\PageRef;
use App\Services\UkrainianData\Dto\RawPage;
use App\Services\UkrainianData\Dto\SourceRecord;

interface SourceProvider
{
    public function download(PageRef $reference): RawPage;

    /**
     * List every anime page of the source.
     *
     * @return iterable<PageRef>
     */
    public function pages(): iterable;

    public function parse(RawPage $page): SourceRecord;

    /**
     * Build a reference from a page number, a record identifier or a page address.
     */
    public function reference(string $idOrUrl): PageRef;

    /**
     * Search on the site.
     *
     * @return iterable<PageRef>|null Null when the site has no search that may be used
     */
    public function search(string $query): ?iterable;

    public function source(): UkDataSourceEnum;
}
