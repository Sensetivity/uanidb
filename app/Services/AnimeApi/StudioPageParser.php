<?php

namespace App\Services\AnimeApi;

use Jikan\Model\Common\Url;
use Jikan\Parser\Common\UrlParser;
use Jikan\Parser\Producer\ProducerParser;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Jikan drops every studio link when the page has no "Resources" block.
 */
final class StudioPageParser extends ProducerParser
{
    public function __construct(private readonly Crawler $page)
    {
        parent::__construct($page);
    }

    /** @return list<Url> */
    public function getExternalLinks(): array
    {
        return $this->page
            ->filterXPath('//*[@id="content"]/div[1]/div[contains(@class, "user-profile-sns")]/span//a')
            ->each(static fn (Crawler $link): Url => (new UrlParser($link))->getModel());
    }
}
