<?php

namespace App\Filament\Resources\Animes\Pages;

use App\Filament\Concerns\CountsRelationTabs;
use App\Filament\Concerns\SavesUploadedImage;
use App\Filament\Resources\Animes\AnimeResource;
use App\Models\Anime;
use App\Services\TitleImport\TitleImportService;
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

    protected static string $resource = AnimeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importFromAniDb')
                ->label('Імпортувати з AniDB')
                ->icon(Heroicon::ArrowDownTray)
                ->visible()
                ->action(function (TitleImportService $service): void {
                    /** @var Anime $anime */
                    $anime = $this->getRecord();
                    $count = $service->importAnime($anime);

                    Notification::make()
                        ->title("Імпортовано {$count} назв(и)")
                        ->success()
                        ->send();
                }),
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
