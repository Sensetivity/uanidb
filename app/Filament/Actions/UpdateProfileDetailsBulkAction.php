<?php

namespace App\Filament\Actions;

use App\Domain\AnimeImport\Jobs\ImportProfileDetailsJob;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Person;
use App\Models\Studio;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;

class UpdateProfileDetailsBulkAction extends BulkAction
{
    public static function getDefaultName(): ?string
    {
        return 'updateSelectedDetails';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label('Оновити з MAL')
            ->icon(Heroicon::OutlinedArrowPath)
            ->requiresConfirmation()
            ->modalHeading('Оновити вибрані записи з MAL?')
            ->modalDescription('Заповняться лише порожні поля. Записи без MAL ID буде пропущено.')
            ->modalSubmitActionLabel('Оновити')
            ->action(function (Collection $records): void {
                /** @var Collection<int, Character|Person|Episode|Studio> $records */
                $available = $records->filter(fn (Character|Person|Episode|Studio $record): bool => ! $record->trashed() && $record->mal_id > 0);

                if ($available->isEmpty()) {
                    Notification::make()->title('Немає доступних записів для оновлення')->warning()->send();

                    return;
                }

                foreach ($available as $record) {
                    ImportProfileDetailsJob::dispatch($record);
                }

                Notification::make()
                    ->title("Записів у черзі — {$available->count()}")
                    ->success()
                    ->send();
            })
            ->deselectRecordsAfterCompletion();
    }
}
