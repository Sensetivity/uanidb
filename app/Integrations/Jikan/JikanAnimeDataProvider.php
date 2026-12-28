<?php

namespace App\Integrations\Jikan;

use App\Domain\AnimeImport\Contracts\AnimeDataProvider;
use App\Domain\AnimeImport\Dto\AnimeDto;
use App\Domain\AnimeImport\Dto\CharacterDto;
use App\Domain\AnimeImport\Dto\EpisodeDto;
use App\Domain\AnimeImport\Dto\PersonDto;
use App\Domain\AnimeImport\Dto\ProfileDetailsDto;
use App\Domain\AnimeImport\Dto\PromotionVideoDto;
use App\Domain\AnimeImport\Dto\VoiceActorDto;
use App\Domain\AnimeImport\Exceptions\AnimeDataProviderException;
use App\Domain\AnimeImport\Exceptions\UnreadableAnimeDataException;
use App\Domain\Catalog\Enums\CharacterRoleEnum;
use Carbon\CarbonImmutable;
use Jikan\Exception\ParserException;
use Jikan\Model\Anime\Anime;
use Jikan\Model\Anime\AnimeCharactersAndStaff;
use Jikan\Model\Anime\AnimeEpisode;
use Jikan\Model\Anime\AnimeVideos;
use Jikan\Model\Anime\Episodes;
use Jikan\Model\Character\Character;
use Jikan\Model\Common\MalUrl;
use Jikan\Model\Common\Title;
use Jikan\Model\Common\Url;
use Jikan\Model\Person\Person;
use Jikan\Model\Producer\Producer;
use Jikan\Model\Search\AnimeSearch;
use Jikan\Model\Search\AnimeSearchListItem;
use Jikan\Model\Seasonal\Seasonal;
use Jikan\Model\Seasonal\SeasonalAnime;
use Jikan\Model\Top\TopAnime;
use Jikan\Model\Top\TopAnimeListItem;
use Jikan\MyAnimeList\MalClient;
use Jikan\Request\Anime\AnimeCharactersAndStaffRequest;
use Jikan\Request\Anime\AnimeEpisodeRequest;
use Jikan\Request\Anime\AnimeEpisodesRequest;
use Jikan\Request\Anime\AnimeRequest;
use Jikan\Request\Anime\AnimeVideosRequest;
use Jikan\Request\Character\CharacterRequest;
use Jikan\Request\Person\PersonRequest;
use Jikan\Request\Producer\ProducerRequest;
use Jikan\Request\RequestInterface;
use Jikan\Request\Search\AnimeSearchRequest;
use Jikan\Request\Seasonal\SeasonalRequest;
use Jikan\Request\Top\TopAnimeRequest;

final readonly class JikanAnimeDataProvider implements AnimeDataProvider
{
    private const int PAGE_SIZE = 25;
    private const array SOCIAL_HOSTS = ['x.com', 'twitter.com', 'facebook.com', 'instagram.com', 'youtube.com', 'youtu.be', 'tiktok.com', 'weibo.com', 'line.me', 'note.com', 'ameblo.jp', 'wikipedia.org', 'linkedin.com', 'threads.net', 'bsky.app', 'discord.gg', 'pixiv.net', 'twitch.tv', 'vimeo.com', 'bilibili.com'];

    public function __construct(
        private MalClient $client,
        private JikanAnimeMapper $mapper = new JikanAnimeMapper(),
    ) {}

    public function getAnime(int $id): ?AnimeDto
    {
        $request = new AnimeRequest($id);
        try {
            $anime = $this->fetch($request, fn (): Anime => $this->client->getAnime($request));
        } catch (AnimeDataProviderException $error) {
            if ($error->getCode() === 404) {
                return null;
            }

            throw $error;
        }

        preg_match('/^(Winter|Spring|Summer|Fall) (\d{4})$/i', $anime->getPremiered() ?? '', $premiered);
        $relations = [];
        /** @var array<string, list<MalUrl>> $related Jikan groups URLs by relation name. */
        $related = $anime->getRelated();
        foreach ($related as $name => $entries) {
            $relations[] = [
                'relation' => match ($name) {
                    'Parent Story' => 'parent',
                    'Character Story' => 'character',
                    'Alternative Version', 'Alternative Setting' => 'alternative',
                    default => $name,
                },
                'entry' => array_map(static fn (MalUrl $item): array => [
                    'mal_id' => (int) $item->getMalId(),
                    'type' => $item->getType(),
                    'name' => $item->getName(),
                ], $entries),
            ];
        }

        return $this->mapper->map([
            ...$this->summary($anime),
            'synopsis' => $anime->getSynopsis(),
            'status' => $anime->getStatus(),
            'aired' => ['from' => $anime->getAired()->getFrom(), 'to' => $anime->getAired()->getUntil()],
            'duration' => $anime->getDuration(),
            'rating' => $anime->getRating(),
            'rank' => $anime->getRank(),
            'popularity' => $anime->getPopularity(),
            'titles' => array_map(static fn (Title $title): array => [
                'type' => $title->getType(), 'title' => $title->getTitle(),
            ], $anime->getTitles()),
            'genres' => $this->entries($anime->getGenres()),
            'themes' => $this->entries($anime->getThemes()),
            'studios' => $this->entries($anime->getStudios()),
            'producers' => $this->entries($anime->getProducers()),
            'licensors' => $this->entries($anime->getLicensors()),
            'source' => $anime->getSource(),
            'broadcast' => $anime->getBroadcast(),
            'season' => isset($premiered[1]) ? strtolower($premiered[1]) : null,
            'year' => $premiered[2] ?? null,
            'relations' => $relations,
            'external' => array_map(static fn (Url $link): array => [
                'name' => $link->getName(), 'url' => $link->getUrl(),
            ], $anime->getExternalLinks()),
        ]);
    }

    public function getAnimeCharacters(int $id): array
    {
        $characters = [];
        foreach ($this->castAndStaff($id)->getCharacters() as $item) {
            $character = $item->getCharacter();
            $actors = [];
            foreach ($item->getVoiceActors() as $actor) {
                $person = $actor->getPerson();
                $actors[] = new VoiceActorDto($person->getMalId(), $person->getName(), $person->getImages()->getJpg()->getImageUrl(), $actor->getLanguage());
            }

            $characters[] = new CharacterDto(
                $character->getMalId(),
                $character->getName(),
                $character->getImages()->getJpg()->getImageUrl(),
                CharacterRoleEnum::fromString($item->getRole()),
                $actors,
            );
        }

        return $characters;
    }

    public function getAnimeEpisodes(int $id): array
    {
        $episodes = [];
        $page = 1;
        do {
            $request = new AnimeEpisodesRequest($id, $page++);
            $response = $this->fetch($request, fn (): Episodes => $this->client->getAnimeEpisodes($request));
            $results = $response->getResults();
            if ($results === [] && ($episodes !== [] || $response->hasNextPage())) {
                JikanGateway::forget($request->getPath());

                throw new AnimeDataProviderException("Incomplete episode list for MAL ID {$id} at offset {$request->getPage()}.");
            }

            foreach ($results as $episode) {
                $episodes[] = EpisodeDto::fromJikanArray([
                    'mal_id' => $episode->getMalId(),
                    'title' => $episode->getTitle(),
                    'title_japanese' => $episode->getTitleJapanese(),
                    'title_romanji' => $episode->getTitleRomanji(),
                    'aired' => $episode->getAired(),
                    'filler' => $episode->isFiller(),
                    'recap' => $episode->isRecap(),
                    'score' => $episode->getScore(),
                ], $episode->getMalId());
            }
        } while ($response->hasNextPage());

        return $episodes;
    }

    public function getAnimeStaff(int $id): array
    {
        $staff = [];
        foreach ($this->castAndStaff($id)->getStaff() as $item) {
            $person = $item->getPerson();
            $staff[] = new PersonDto($person->getMalId(), $person->getName(), $person->getImages()->getJpg()->getImageUrl(), $item->getPositions());
        }

        return $staff;
    }

    public function getAnimeVideos(int $id): array
    {
        $request = new AnimeVideosRequest($id);
        $response = $this->fetch($request, fn (): AnimeVideos => $this->client->getAnimeVideos($request));
        $videos = [];
        foreach ($response->getPromos() as $promo) {
            $url = $promo->getTrailer()->getUrl();
            if ($url && trim($promo->getTitle()) !== '') {
                $videos[] = new PromotionVideoDto($promo->getTitle(), $url);
            }
        }

        return $videos;
    }

    public function getCharacterDetails(int $id): ?ProfileDetailsDto
    {
        $request = new CharacterRequest($id);
        $character = $this->fetchOrNull($request, fn (): Character => $this->client->getCharacter($request));

        return $character ? new ProfileDetailsDto(
            about: $this->plainText($character->getAbout()),
            japaneseName: $this->plainText($character->getNameKanji()),
        ) : null;
    }

    public function getEpisodeDetails(int $animeId, int $episodeId): ?EpisodeDto
    {
        $request = new AnimeEpisodeRequest($animeId, $episodeId);
        $episode = $this->fetchOrNull($request, fn (): AnimeEpisode => $this->client->getAnimeEpisode($request));

        return $episode ? EpisodeDto::fromJikanArray([
            'mal_id' => $episodeId,
            'title' => $episode->getTitle(),
            'synopsis' => $this->plainText($episode->getSynopsis()),
            'duration' => $episode->getDuration(),
        ], $episodeId) : null;
    }

    public function getPersonDetails(int $id): ?ProfileDetailsDto
    {
        $request = new PersonRequest($id);
        $person = $this->fetchOrNull($request, fn (): Person => $this->client->getPerson($request));
        if (! $person) {
            return null;
        }

        $birthday = $person->getBirthday();

        return new ProfileDetailsDto(
            about: $this->plainText($person->getAbout()),
            japaneseName: $this->plainText($person->getFamilyName() . $person->getGivenName()),
            birthDate: $birthday ? CarbonImmutable::instance($birthday) : null,
        );
    }

    public function getSeasonalAnime(int $year, string $season, int $page = 1): array
    {
        $request = new SeasonalRequest($year, $season);
        $response = $this->fetch($request, fn (): Seasonal => $this->client->getSeasonal($request));
        $items = array_slice($response->getAnime(), ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE);

        return array_map(fn (SeasonalAnime $item): AnimeDto => $this->mapper->map([
            ...$this->summary($item),
            'season' => $season,
            'year' => $year,
            'aired' => ['from' => $item->getAiringStart()],
            'synopsis' => $item->getSynopsis(),
            'source' => $item->getSource(),
            'genres' => $this->entries($item->getGenres()),
            'themes' => $this->entries($item->getThemes()),
            'producers' => $this->entries($item->getProducers()),
        ]), $items);
    }

    public function getStudioDetails(int $id): ?ProfileDetailsDto
    {
        $request = new ProducerRequest($id);
        $studio = $this->fetchOrNull($request, fn (): Producer => $this->client->getProducer($request));
        if (! $studio) {
            return null;
        }

        $established = $studio->getEstablished();
        /** @var array<Title> $titles */
        $titles = $studio->getTitles();
        $japaneseTitle = array_find($titles, static fn (Title $title): bool => $title->getType() === 'Japanese');

        return new ProfileDetailsDto(
            about: $this->plainText($studio->getAbout()),
            japaneseName: $this->plainText($japaneseTitle?->getTitle()),
            establishedAt: $established ? CarbonImmutable::instance($established) : null,
            establishedPrecision: $established instanceof PartialDate ? $established->precision : null,
            logoUrl: MalStudioLogo::realUrl($studio->getImages()->getJpg()->getImageUrl()),
            website: $this->officialSite($studio->getExternalLinks()),
        );
    }

    public function getTopAnime(string $type = 'all', int $page = 1): array
    {
        // @phpstan-ignore argument.type (Jikan documents only null but validates named ranking types in the constructor.)
        $request = new TopAnimeRequest(intdiv($page + 1, 2), $type === 'all' ? null : $type);
        $response = $this->fetch($request, fn (): TopAnime => $this->client->getTopAnime($request));

        return array_map(fn (TopAnimeListItem $item): AnimeDto => $this->mapper->map([
            ...$this->summary($item), 'rank' => $item->getRank(),
        ]), $this->halfPage($response->getResults(), $page));
    }

    public function searchAnime(string $query, int $page = 1): array
    {
        $request = new AnimeSearchRequest($query, intdiv($page + 1, 2));
        $response = $this->fetch($request, fn (): AnimeSearch => $this->client->getAnimeSearch($request));

        return array_map(fn (AnimeSearchListItem $item): AnimeDto => $this->mapper->map([
            ...$this->summary($item),
            'synopsis' => $item->getSynopsis(),
            'aired' => ['from' => $item->getStartDate(), 'to' => $item->getEndDate()],
            'rating' => $item->getRated(),
        ]), $this->halfPage($response->getResults(), $page));
    }

    private function castAndStaff(int $id): AnimeCharactersAndStaff
    {
        $request = new AnimeCharactersAndStaffRequest($id);

        return $this->fetch($request, fn (): AnimeCharactersAndStaff => $this->client->getAnimeCharactersAndStaff($request));
    }

    /**
     * @param array<MalUrl> $items
     * @return array<int, array{mal_id: int, name: string}>
     */
    private function entries(array $items): array
    {
        return array_map(static fn (MalUrl $item): array => [
            'mal_id' => (int) $item->getMalId(), 'name' => $item->getName(),
        ], $items);
    }

    /**
     * @template T of object
     * @param \Closure(): T $fetch
     * @return T
     */
    private function fetch(RequestInterface $request, \Closure $fetch): object
    {
        try {
            return $fetch();
        } catch (\Throwable $error) {
            $message = 'MAL request failed: ' . $error->getMessage();
            if ($error instanceof ParserException) {
                JikanGateway::forget($request->getPath());

                throw new UnreadableAnimeDataException($message, (int) $error->getCode(), $error);
            }

            throw new AnimeDataProviderException($message, (int) $error->getCode(), $error);
        }
    }

    /**
     * @template T of object
     * @param \Closure(): T $fetch
     * @return T|null
     */
    private function fetchOrNull(RequestInterface $request, \Closure $fetch): ?object
    {
        try {
            return $this->fetch($request, $fetch);
        } catch (AnimeDataProviderException $error) {
            if ($error->getCode() === 404) {
                return null;
            }

            throw $error;
        }
    }

    /**
     * MAL returns 50 results per ranking or search page.
     * @template T
     * @param array<T> $items
     * @return list<T>
     */
    private function halfPage(array $items, int $page): array
    {
        return array_values(array_slice($items, (($page - 1) % 2) * self::PAGE_SIZE, self::PAGE_SIZE));
    }

    /**
     * MAL lists official sites and social networks together.
     *
     * @param array<Url> $links
     */
    private function officialSite(array $links): ?string
    {
        $site = array_find($links, static function (Url $link): bool {
            $host = strtolower((string) parse_url($link->getUrl(), PHP_URL_HOST));

            return $host !== ''
                && in_array(parse_url($link->getUrl(), PHP_URL_SCHEME), ['http', 'https'], true)
                && ! array_any(self::SOCIAL_HOSTS, static fn (string $social): bool => $host === $social || str_ends_with($host, ".{$social}"));
        });

        return $site?->getUrl();
    }

    private function plainText(?string $text): ?string
    {
        $text = trim(html_entity_decode($text ?? '', ENT_QUOTES | ENT_HTML5));

        return $text === '' ? null : $text;
    }

    /** @return array<string, mixed> */
    private function summary(Anime|SeasonalAnime|TopAnimeListItem|AnimeSearchListItem $anime): array
    {
        $image = $anime->getImages()->getJpg();

        return [
            'mal_id' => $anime->getMalId(),
            'title' => $anime->getTitle(),
            'type' => $anime->getType(),
            'episodes' => $anime->getEpisodes(),
            'score' => $anime->getScore(),
            'images' => ['jpg' => ['large_image_url' => $image->getLargeImageUrl() ?? $image->getImageUrl()]],
        ];
    }
}
