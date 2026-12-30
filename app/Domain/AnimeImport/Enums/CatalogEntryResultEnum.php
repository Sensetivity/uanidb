<?php

namespace App\Domain\AnimeImport\Enums;

enum CatalogEntryResultEnum: string
{
    case Created = 'created';
    case Deleted = 'deleted';
    case Hentai = 'hentai';
    case HentaiInCatalog = 'hentai_in_catalog';
    case NoMalId = 'no_mal_id';
    case SeveralMalIds = 'several_mal_ids';
    case Unchanged = 'unchanged';
    case UnknownStatus = 'unknown_status';
    case Updated = 'updated';
}
