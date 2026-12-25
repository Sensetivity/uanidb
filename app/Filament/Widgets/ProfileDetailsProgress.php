<?php

namespace App\Filament\Widgets;

use App\Models\Character;
use App\Models\Episode;
use App\Models\Person;
use Carbon\Carbon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ProfileDetailsProgress extends StatsOverviewWidget
{
    protected ?string $heading = 'Заповнення деталей з MAL';
    protected ?string $pollingInterval = '60s';
    protected static ?int $sort = 3;

    public static function canView(): bool
    {
        return Character::query()->pendingDetails()->exists()
            || Person::query()->pendingDetails()->withKeyRoles()->exists()
            || Episode::query()->pendingDetails()->exists();
    }

    protected function getDescription(): ?string
    {
        $latest = collect([Character::class, Person::class, Episode::class])
            ->map(fn (string $model): ?string => $model::query()->max('details_synced_at'))
            ->filter()
            ->max();

        return $latest ? 'Останню картку перевірено ' . Carbon::parse($latest)->diffForHumans() . '.' : 'Ще не запускалося.';
    }

    protected function getStats(): array
    {
        return [
            $this->progress('Персонажі', Character::query()->where('mal_id', '>', 0)->count(), Character::query()->pendingDetails()->count()),
            $this->progress('Люди', Person::query()->where('mal_id', '>', 0)->withKeyRoles()->count(), Person::query()->pendingDetails()->withKeyRoles()->count()),
            $this->progress('Епізоди', Episode::query()->where('mal_id', '>', 0)->count(), Episode::query()->pendingDetails()->count()),
        ];
    }

    private function progress(string $label, int $total, int $pending): Stat
    {
        $done = max($total - $pending, 0);
        // Round down so that 100% means finished.
        $percent = $total > 0 ? (int) floor($done / $total * 100) : 100;

        return Stat::make($label, "{$percent}%")
            ->description(number_format($done, thousands_separator: ' ') . ' із ' . number_format($total, thousands_separator: ' '))
            ->color($pending > 0 ? 'info' : 'success');
    }
}
