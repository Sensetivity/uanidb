<?php

namespace App\Filament\Widgets;

use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Models\Anime;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Person;
use App\Models\Studio;
use App\Models\User;
use Carbon\Carbon;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Cache;

class StatsOverview extends StatsOverviewWidget
{
    protected ?string $heading = 'Каталог';
    protected ?string $pollingInterval = null;
    protected static ?int $sort = 4;

    protected function getStats(): array
    {
        $weekAgo = Carbon::now()->subWeek();

        $animeCount = Cache::remember('stats.catalog_anime_count', 300, fn () => Anime::query()->withoutPlaceholders()->count());
        $airingCount = Cache::remember('stats.catalog_airing', 300, fn () => Anime::query()->where('status', AnimeStatusEnum::AIRING)->count());
        $animeWeek = Cache::remember('stats.catalog_anime_week', 300, fn () => Anime::query()->withoutPlaceholders()->where('created_at', '>=', $weekAgo)->count());

        $episodeCount = Cache::remember('stats.episode_count', 300, fn () => Episode::query()->count());
        $episodeWeek = Cache::remember('stats.episode_week', 300, fn () => Episode::query()->where('created_at', '>=', $weekAgo)->count());

        $characterCount = Cache::remember('stats.character_count', 300, fn () => Character::query()->count());
        $characterWeek = Cache::remember('stats.character_week', 300, fn () => Character::query()->where('created_at', '>=', $weekAgo)->count());

        $personCount = Cache::remember('stats.person_count', 300, fn () => Person::query()->count());
        $studioCount = Cache::remember('stats.studio_count', 300, fn () => Studio::query()->count());
        $userCount = Cache::remember('stats.user_count', 300, fn () => User::query()->count());

        return [
            Stat::make('Аніме', number_format($animeCount, thousands_separator: ' '))
                ->description("+{$animeWeek} за тиждень · зараз виходить {$airingCount}")
                ->descriptionIcon(Heroicon::ArrowTrendingUp)
                ->color('primary'),
            Stat::make('Епізоди', number_format($episodeCount, thousands_separator: ' '))
                ->description("+{$episodeWeek} за тиждень")
                ->descriptionIcon(Heroicon::ArrowTrendingUp)
                ->color('success'),
            Stat::make('Персонажі', number_format($characterCount, thousands_separator: ' '))
                ->description("+{$characterWeek} за тиждень")
                ->descriptionIcon(Heroicon::ArrowTrendingUp)
                ->color('info'),
            Stat::make('Люди', number_format($personCount, thousands_separator: ' ')),
            Stat::make('Студії', number_format($studioCount, thousands_separator: ' ')),
            Stat::make('Користувачі', number_format($userCount, thousands_separator: ' ')),
        ];
    }
}
