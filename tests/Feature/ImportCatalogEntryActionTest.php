<?php

namespace Tests\Feature;

use App\Domain\AnimeImport\Actions\ImportCatalogEntryAction;
use App\Domain\AnimeImport\Dto\CatalogEntryDto;
use App\Domain\AnimeImport\Enums\CatalogEntryResultEnum;
use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\ExternalIdSourceEnum;
use App\Domain\Catalog\Enums\SeasonOfYearEnum;
use App\Models\Anime;
use App\Models\AnimeExternalId;
use App\Models\Season;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ImportCatalogEntryActionTest extends TestCase
{
    use RefreshDatabase;

    private const string POSTER = 'https://cdn.myanimelist.net/images/anime/1/1.jpg';

    /** @return array<string, array{array<string, mixed>, CatalogEntryResultEnum}> */
    public static function entriesNotToAdd(): array
    {
        return [
            'no MAL ID' => [['malIds' => []], CatalogEntryResultEnum::NoMalId],
            'several MAL IDs' => [['malIds' => [1535, 2994]], CatalogEntryResultEnum::SeveralMalIds],
            'hentai' => [['isHentai' => true], CatalogEntryResultEnum::Hentai],
            'unknown status' => [['status' => null], CatalogEntryResultEnum::UnknownStatus],
        ];
    }

    public function test_adds_an_anime_with_basic_data_that_still_waits_for_mal(): void
    {
        $this->assertSame(CatalogEntryResultEnum::Created, $this->import());

        $anime = Anime::query()->sole();
        $this->assertSame([1535, 'Death Note', AnimeTypeEnum::TV, AnimeStatusEnum::FINISHED, 37, 23, self::POSTER], [
            $anime->mal_id, $anime->title, $anime->type, $anime->status, $anime->episode_count, $anime->duration, $anime->source_image_url,
        ]);
        $this->assertSame([null, null, null], [$anime->last_synced_at, $anime->aired_from, $anime->score]);
        $this->assertSame([2006, SeasonOfYearEnum::Fall], [$anime->premiereSeasons()->sole()->year, $anime->premiereSeasons()->sole()->season_of_year]);
        $this->assertSame(
            [[AnimeExternalSiteEnum::AniDb, '4563', ExternalIdSourceEnum::File], [AnimeExternalSiteEnum::Kitsu, '1376', ExternalIdSourceEnum::File]],
            $anime->externalIds->map(fn (AnimeExternalId $id): array => [$id->site, $id->external_id, $id->source])->all(),
        );
    }

    public function test_deleted_anime_is_not_restored(): void
    {
        $anime = Anime::factory()->create(['mal_id' => 1535, 'episode_count' => null]);
        $anime->delete();

        $this->assertSame(CatalogEntryResultEnum::Deleted, $this->import());

        $this->assertSoftDeleted($anime);
        $this->assertNull($anime->refresh()->episode_count);
        $this->assertFalse($anime->externalIds()->exists());
    }

    public function test_dry_run_reports_the_result_without_saving(): void
    {
        $known = Anime::factory()->recentlySynced()->create(['mal_id' => 1, 'episode_count' => null]);

        $this->assertSame(CatalogEntryResultEnum::Created, $this->import(dryRun: true));
        $this->assertSame(CatalogEntryResultEnum::Updated, $this->import(['malIds' => [1]], dryRun: true));

        $this->assertNull($known->refresh()->episode_count);
        $this->assertDatabaseCount(Anime::class, 1);
        $this->assertDatabaseEmpty(AnimeExternalId::class);
        $this->assertDatabaseEmpty(Season::class);
    }

    public function test_existing_anime_only_gets_missing_data(): void
    {
        $anime = Anime::factory()->recentlySynced()->create([
            'mal_id' => 1535,
            'title' => 'Назва з MAL',
            'type' => AnimeTypeEnum::OVA,
            'status' => AnimeStatusEnum::NOT_YET_AIRED,
            'episode_count' => 12,
            'duration' => null,
            'source_image_url' => 'https://cdn.myanimelist.net/images/anime/2/2.jpg',
        ]);
        $premiere = Season::factory()->create(['year' => 2007, 'season_of_year' => SeasonOfYearEnum::Winter]);
        $anime->seasons()->attach($premiere, ['is_premiere' => true]);

        $this->assertSame(CatalogEntryResultEnum::Updated, $this->import());

        $anime->refresh();
        $this->assertSame(
            ['Назва з MAL', AnimeTypeEnum::OVA, AnimeStatusEnum::NOT_YET_AIRED, 12, 23, 'https://cdn.myanimelist.net/images/anime/2/2.jpg'],
            [$anime->title, $anime->type, $anime->status, $anime->episode_count, $anime->duration, $anime->source_image_url],
        );
        $this->assertTrue($anime->seasons()->sole()->is($premiere));
        $this->assertSame(2, $anime->externalIds()->count());
    }

    public function test_hentai_already_in_the_catalog_is_left_as_is(): void
    {
        $anime = Anime::factory()->create(['mal_id' => 1535, 'episode_count' => null]);

        $this->assertSame(CatalogEntryResultEnum::HentaiInCatalog, $this->import(['isHentai' => true]));

        $this->assertNull($anime->refresh()->episode_count);
        $this->assertFalse($anime->externalIds()->exists());
    }

    public function test_repeated_import_changes_nothing(): void
    {
        $this->import();
        $counts = fn (): array => [Anime::query()->count(), AnimeExternalId::query()->count(), DB::table('anime_season')->count()];
        $before = $counts();

        $this->assertSame(CatalogEntryResultEnum::Unchanged, $this->import());
        $this->assertSame(CatalogEntryResultEnum::Unchanged, $this->import(dryRun: true));
        $this->assertSame($before, $counts());
    }

    public function test_season_deleted_by_an_admin_still_counts_as_the_premiere(): void
    {
        $this->import();
        Season::query()->sole()->delete();

        $this->assertSame(CatalogEntryResultEnum::Unchanged, $this->import(['year' => 2007]));
        $this->assertSame(1, Season::withTrashed()->count());
    }

    #[DataProvider('entriesNotToAdd')]
    public function test_skips_an_entry_that_cannot_be_added(array $data, CatalogEntryResultEnum $expected): void
    {
        $this->assertSame($expected, $this->import($data));

        $this->assertDatabaseEmpty(Anime::class);
        $this->assertDatabaseEmpty(AnimeExternalId::class);
    }

    public function test_title_of_a_deleted_anime_does_not_block_a_new_one(): void
    {
        Anime::factory()->create(['title' => 'Death Note'])->delete();

        $this->assertSame(CatalogEntryResultEnum::Created, $this->import());
    }

    public function test_titles_without_letters_get_their_own_addresses(): void
    {
        $this->import(['malIds' => [1], 'title' => '∞']);
        $this->import(['malIds' => [2], 'title' => '......']);

        $slugs = Anime::query()->pluck('slug');
        $this->assertCount(2, $slugs->filter()->unique());
        $this->get(route('anime.show', Anime::query()->where('mal_id', 1)->sole()->slug))->assertOk();
    }

    public function test_type_and_status_of_an_unfilled_card_are_only_defaults(): void
    {
        $card = Anime::factory()->neverSynced()->create(['mal_id' => 1535, 'type' => AnimeTypeEnum::UNKNOWN, 'status' => AnimeStatusEnum::NOT_YET_AIRED]);

        $this->assertSame(CatalogEntryResultEnum::Updated, $this->import());

        $card->refresh();
        $this->assertSame([AnimeTypeEnum::TV, AnimeStatusEnum::FINISHED, null], [$card->type, $card->status, $card->last_synced_at]);
    }

    /** @param array<string, mixed> $data */
    private function import(array $data = [], bool $dryRun = false): CatalogEntryResultEnum
    {
        return app(ImportCatalogEntryAction::class)->handle(new CatalogEntryDto(...[
            'malIds' => [1535],
            'title' => 'Death Note',
            'type' => AnimeTypeEnum::TV,
            'status' => AnimeStatusEnum::FINISHED,
            'episodeCount' => 37,
            'duration' => 23,
            'imageUrl' => self::POSTER,
            'season' => SeasonOfYearEnum::Fall,
            'year' => 2006,
            'externalIds' => [
                ['site' => AnimeExternalSiteEnum::AniDb, 'id' => '4563'],
                ['site' => AnimeExternalSiteEnum::Kitsu, 'id' => '1376'],
            ],
            'synonyms' => ['DN'],
            'score' => 8.6,
            'isHentai' => false,
            ...$data,
        ]), $dryRun);
    }
}
