<?php

namespace App\Filament\Resources\Animes\Pages;

use App\Domain\AnimeImport\Actions\ImportAnimeTitlesAction;
use App\Filament\Actions\ReimportAnimeAction;
use App\Filament\Concerns\CountsRelationTabs;
use App\Filament\Concerns\SavesUploadedImage;
use App\Filament\Concerns\ShowsLastChange;
use App\Filament\Resources\Animes\AnimeResource;
use App\Models\Anime;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditAnime extends EditRecord
{
    use CountsRelationTabs;
    use SavesUploadedImage;
    use ShowsLastChange;

    protected static string $resource = AnimeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importFromAniDb')
                ->label('Імпортувати з AniDB')
                ->icon(Heroicon::ArrowDownTray)
                ->visible()
                ->action(function (ImportAnimeTitlesAction $importTitles): void {
                    /** @var Anime $anime */
                    $anime = $this->getRecord();
                    $count = $importTitles->handle($anime);

                    Notification::make()
                        ->title("Імпортовано {$count} назв(и)")
                        ->success()
                        ->send();
                }),
            ReimportAnimeAction::make()->onEditPage(),
            ViewAction::make(),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    protected function imageCollection(): string
    {
        return 'main_poster';
    }
}
