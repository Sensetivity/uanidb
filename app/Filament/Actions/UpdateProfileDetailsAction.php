<?php

namespace App\Filament\Actions;

use App\Domain\AnimeImport\Jobs\ImportProfileDetailsJob;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Person;
use App\Models\Studio;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

class UpdateProfileDetailsAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'updateDetails';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label('Оновити з MAL')
            ->tooltip('Заповнити порожні поля даними з MAL')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('gray')
            ->visible(fn (Character|Person|Episode|Studio $record): bool => ! $record->trashed() && $record->mal_id > 0)
            ->action(function (Character|Person|Episode|Studio $record): void {
                ImportProfileDetailsJob::dispatch($record);

                Notification::make()
                    ->title('Оновлення з MAL поставлено в чергу')
                    ->body('Заповняться лише порожні поля.')
                    ->success()
                    ->send();
            });
    }
}
