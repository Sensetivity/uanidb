<?php

namespace App\Integrations\Jikan;

use Jikan\Exception\ParserException;
use Jikan\Model\Producer\Producer;
use Jikan\MyAnimeList\MalClient;
use Jikan\Request\Producer\ProducerRequest;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class CachedMalClient extends MalClient
{
    public function __construct(HttpClientInterface $httpClient)
    {
        $this->httpClient = $httpClient;
        $this->httpClientWrapper = new JikanGateway($httpClient);
    }

    public function getProducer(ProducerRequest $request): Producer
    {
        $page = $this->httpClientWrapper->request('GET', $request->getPath());

        try {
            return (new StudioPageParser($page))->getModel();
        } catch (\Exception $error) {
            throw ParserException::fromRequest($request, $error);
        }
    }
}
