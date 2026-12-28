<?php

namespace Tests\Feature\UkrainianData;

use App\Domain\UkrainianData\Dto\AnimeEntry;
use App\Domain\UkrainianData\Dto\RawPage;
use App\Domain\UkrainianData\Dto\SourceRecord;
use App\Domain\UkrainianData\Enums\UkDataSourceEnum;
use App\Domain\UkrainianData\RecordStore;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class RecordStoreTest extends TestCase
{
    public function test_a_broken_override_is_reported_by_file_name(): void
    {
        Storage::fake('local')->put('uk-data/overrides/toloka-7.json', '{broken');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('overrides/toloka-7.json');

        app(RecordStore::class)->overrides();
    }

    public function test_an_identifier_cannot_leave_the_data_directory(): void
    {
        Storage::fake('local');

        $this->expectException(InvalidArgumentException::class);

        app(RecordStore::class)->record('../../.env');
    }

    public function test_every_record_of_a_large_folder_is_listed(): void
    {
        Storage::fake('local');

        foreach (range(1, 60) as $number) {
            Storage::disk('local')->put("uk-data/overrides/toloka-{$number}.json", '{"note": "Перевірка списку файлів у великій папці"}');
        }

        $this->assertCount(60, app(RecordStore::class)->overrides());
    }

    public function test_pages_keep_everything_needed_to_parse_them_again(): void
    {
        Storage::fake('local');
        $store = app(RecordStore::class);
        $page = new RawPage('anitube-5', UkDataSourceEnum::AniTube, 'https://anitube.in.ua/5-x.html', null, 'v1', '<article>', '<html>', '2026-12-28T00:00:00+00:00');

        $store->putPage($page);

        $this->assertEquals($page, $store->page('anitube-5'));
        $this->assertEquals([$page], iterator_to_array($store->pages(), false));
    }

    public function test_rebuilding_anime_removes_stale_files_and_keeps_overrides(): void
    {
        $disk = Storage::fake('local');
        $store = app(RecordStore::class);
        $disk->put('uk-data/overrides/toloka-1.json', '{"fields":{"mal_id":5}}');

        $store->replaceAnime([new AnimeEntry('mal-1'), new AnimeEntry('mal-2')]);
        $store->replaceAnime([new AnimeEntry('mal-2')]);

        $this->assertSame(['uk-data/anime/mal-2.json'], $disk->files('uk-data/anime'));
        $this->assertSame(['toloka-1' => ['fields' => ['mal_id' => 5]]], $store->overrides());
    }

    public function test_rebuilding_anime_writes_only_changed_files(): void
    {
        $disk = Storage::fake('local');
        $store = app(RecordStore::class);
        $store->replaceAnime([new AnimeEntry('mal-1'), new AnimeEntry('mal-2')]);
        touch($disk->path('uk-data/anime/mal-1.json'), 1000);
        touch($disk->path('uk-data/anime/mal-2.json'), 1000);
        clearstatcache();

        $store->replaceAnime([new AnimeEntry('mal-1'), new AnimeEntry('mal-2', malId: 2)]);

        $this->assertSame(1000, $disk->lastModified('uk-data/anime/mal-1.json'));
        $this->assertGreaterThan(1000, $disk->lastModified('uk-data/anime/mal-2.json'));
        $this->assertSame(2, json_decode((string) $disk->get('uk-data/anime/mal-2.json'), true)['mal_id']);
    }

    public function test_records_are_stored_as_readable_json(): void
    {
        $disk = Storage::fake('local');
        $store = app(RecordStore::class);

        $store->putRecord($this->record('toloka-1', 'Назва / так'));

        $json = (string) $disk->get('uk-data/records/toloka-1.json');
        $this->assertStringContainsString('"Назва / так"', $json);
        $this->assertStringContainsString("\n    \"id\": \"toloka-1\"", $json);
        $this->assertSame(['Назва / так'], $store->record('toloka-1')?->titlesUk);
        $this->assertNull($store->record('toloka-2'));
        $this->assertSame(['uk-data/records/toloka-1.json'], $disk->allFiles('uk-data'));
    }

    private function record(string $id, string $title): SourceRecord
    {
        return new SourceRecord($id, UkDataSourceEnum::Toloka, 'https://toloka.to/t1', null, '2026-12-28T00:00:00+00:00', titlesUk: [$title]);
    }
}
