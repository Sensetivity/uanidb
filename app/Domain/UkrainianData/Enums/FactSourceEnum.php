<?php

namespace App\Domain\UkrainianData\Enums;

/**
 * Sites that give facts for descriptions, not Ukrainian translations.
 */
enum FactSourceEnum: string
{
    case AnimeNewsNetwork = 'anime-news-network';
    case Wikidata = 'wikidata';
    case Wikipedia = 'wikipedia';
}
