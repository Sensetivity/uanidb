<?php

namespace App\Services\AnimeApi;

use Jikan\MyAnimeList\MalClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class CachedMalClient extends MalClient
{
    public function __construct(HttpClientInterface $httpClient)
    {
        $this->httpClient = $httpClient;
        $this->httpClientWrapper = new JikanGateway($httpClient);
    }
}
