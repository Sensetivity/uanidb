<?php

namespace Tests\Feature\Models;

use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Filament\Resources\Animes\Pages\ViewAnime;
use App\Models\Anime;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AnimeBroadcastScheduleTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string|null, AnimeStatusEnum, string|null, array{kyiv: string, japan: string}|null}> */
    public static function schedules(): array
    {
        return [
            'airing uses the current winter offset' => ['Sundays at 17:00 (JST)', AnimeStatusEnum::AIRING, '2026-07-05', ['kyiv' => 'неділя, 10:00', 'japan' => 'неділя, 17:00']],
            'finished in summer time' => ['Sundays at 17:00 (JST)', AnimeStatusEnum::FINISHED, '2008-04-06', ['kyiv' => 'неділя, 11:00', 'japan' => 'неділя, 17:00']],
            'night slot is the previous day in Kyiv' => ['Saturdays at 01:00 (JST)', AnimeStatusEnum::FINISHED, '1998-10-24', ['kyiv' => 'п’ятниця, 19:00', 'japan' => 'субота, 01:00']],
            'no exact slot' => ['Not scheduled once per week', AnimeStatusEnum::AIRING, null, null],
            'missing' => [null, AnimeStatusEnum::AIRING, null, null],
        ];
    }

    public function test_admin_page_shows_kyiv_and_japanese_time(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $anime = Anime::factory()->create(['broadcast' => 'Sundays at 17:00 (JST)', 'status' => AnimeStatusEnum::FINISHED, 'aired_from' => '2008-04-06']);

        Livewire::test(ViewAnime::class, ['record' => $anime->id])
            ->assertSee('неділя, 11:00')
            ->assertSee('Японія: неділя, 17:00');
    }

    /** @param array{kyiv: string, japan: string}|null $expected */
    #[DataProvider('schedules')]
    public function test_broadcast_is_converted_to_kyiv_time(?string $broadcast, AnimeStatusEnum $status, ?string $airedFrom, ?array $expected): void
    {
        $this->travelTo('2026-12-26 12:00:00');
        $anime = new Anime(['broadcast' => $broadcast, 'status' => $status, 'aired_from' => $airedFrom]);

        $actual = $anime->broadcastSchedule();

        $this->assertSame($expected, $actual === null ? null : str_replace("'", '’', $actual));
    }
}
