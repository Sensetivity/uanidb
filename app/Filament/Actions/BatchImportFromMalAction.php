<?php

namespace App\Filament\Actions;

use App\Jobs\ImportAnimeJob;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

class BatchImportFromMalAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'batch_import_from_mal';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label('Пакетний імпорт з MAL')
            ->icon(Heroicon::OutlinedQueueList)
            ->color('info')
            ->schema([
                TextInput::make('mal_ids')
                    ->label('MAL IDs (через кому)')
                    ->placeholder('1, 5, 21, 1735')
                    ->required()
                    ->helperText('Введіть MAL ID через кому'),
            ])
            ->action(function (array $data): void {
                $ids = array_filter(
                    array_map('trim', explode(',', $data['mal_ids'])),
                    fn (string $id): bool => ctype_digit($id) && (int) $id > 0 && (int) $id <= 4294967295,
                );

                $ids = array_unique(array_map('intval', $ids));

                if (empty($ids)) {
                    Notification::make()
                        ->title('Не знайдено жодного валідного MAL ID')
                        ->danger()
                        ->send();

                    return;
                }

                $count = count($ids);
                ImportRun::start("Поставлено в чергу імпорт {$count} аніме", function () use ($ids): void {
                    foreach ($ids as $malId) {
                        (new ImportAnimeJob($malId, translate: true))->dispatchTracked($malId);
                    }
                });
            });
    }
}
