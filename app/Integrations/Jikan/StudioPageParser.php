<?php

namespace App\Integrations\Jikan;

use Jikan\Helper\JString;
use Jikan\Model\Common\Url;
use Jikan\Parser\Common\UrlParser;
use Jikan\Parser\Producer\ProducerParser;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Jikan drops every studio link when the page has no "Resources" block,
 * and invents the day of a founding date that has only a month or a year.
 */
final class StudioPageParser extends ProducerParser
{
    public function __construct(private readonly Crawler $page)
    {
        parent::__construct($page);
    }

    public function getEstablished(): ?PartialDate
    {
        $label = $this->page->filterXPath('//span[text()="Established:"]');

        return $label->count()
            ? PartialDate::fromMal(JString::cleanse(str_replace($label->text(), '', $label->ancestors()->text())))
            : null;
    }

    /** @return list<Url> */
    public function getExternalLinks(): array
    {
        return $this->page
            ->filterXPath('//*[@id="content"]/div[1]/div[contains(@class, "user-profile-sns")]/span//a')
            ->each(static fn (Crawler $link): Url => (new UrlParser($link))->getModel());
    }
}
