<?php

namespace App\Filament\Widgets;

use App\Domain\Catalog\Enums\CatalogIssueEnum;
use App\Filament\Pages\CatalogQuality;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class NeedsAttention extends StatsOverviewWidget
{
    protected ?string $description = 'Натисніть, щоб відкрити список у центрі якості.';
    protected ?string $heading = 'Потребує уваги';
    protected ?string $pollingInterval = null;
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $counts = CatalogQuality::issueCounts();
        $stats = [];

        foreach (CatalogIssueEnum::displayOrder() as $issue) {
            if ($counts[$issue->value] > 0) {
                $stats[] = Stat::make($issue->label(), number_format($counts[$issue->value], thousands_separator: ' '))
                    ->icon($issue->icon())
                    ->color($issue->badgeColor())
                    ->url(CatalogQuality::getUrl(['issue' => $issue->value]));
            }
        }

        return $stats ?: [
            Stat::make('Каталог', 'Усе гаразд')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success'),
        ];
    }
}
