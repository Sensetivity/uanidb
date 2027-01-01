<?php

namespace App\Filament\Resources\Animes\Pages;

use App\Filament\Actions\ReimportAnimeAction;
use App\Filament\Concerns\CountsRelationTabs;
use App\Filament\Concerns\FullWidthPage;
use App\Filament\Concerns\ShowsLastChange;
use App\Filament\Resources\Animes\AnimeResource;
use App\Filament\Resources\ImportLogs\ImportLogResource;
use App\Models\Anime;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Url;

class ViewAnime extends ViewRecord
{
    use CountsRelationTabs;
    use FullWidthPage;
    use ShowsLastChange;

    #[Url(as: 'diagram')]
    public bool $showRelationDiagram = false;

    protected static string $resource = AnimeResource::class;
    protected string $view = 'filament.pages.view-record-with-content';

    public function resolveRecord(int|string $key): Model
    {
        return parent::resolveRecord($key)->loadMissing([
            'genres',
            'themes',
            'studios',
            'titles',
            'media',
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importHistory')
                ->label('Історія імпорту')
                ->icon(Heroicon::OutlinedClock)
                ->color('gray')
                ->visible(fn (Anime $record): bool => $record->mal_id > 0)
                ->url(fn (Anime $record): string => ImportLogResource::getUrl('index', ['malId' => $record->mal_id])),
            ReimportAnimeAction::make(),
            EditAction::make(),
        ];
    }
}
