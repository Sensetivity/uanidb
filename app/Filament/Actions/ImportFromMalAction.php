<?php

namespace App\Filament\Actions;

use App\Jobs\ImportAnimeJob;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;

class ImportFromMalAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'import_from_mal';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label('Імпорт з MAL')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->schema([
                TextInput::make('mal_id')
                    ->label('MAL ID')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(4294967295)
                    ->required(),
            ])
            ->action(function (array $data): void {
                $malId = (int) $data['mal_id'];
                ImportRun::start('Імпорт поставлено в чергу', function () use ($malId): void {
                    (new ImportAnimeJob($malId, translate: true))->dispatchTracked($malId);
                });
            });
    }
}
