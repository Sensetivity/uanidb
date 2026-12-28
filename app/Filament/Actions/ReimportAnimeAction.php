<?php

namespace App\Filament\Actions;

use App\Models\Anime;
use App\Services\AnimeImport\Actions\DispatchAnimeImportAction;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

class ReimportAnimeAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'reimport';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label('Оновити з MAL')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('warning')
            ->visible(fn (Anime $record): bool => ! $record->trashed() && $record->mal_id > 0)
            ->requiresConfirmation()
            ->modalHeading(fn (Anime $record): string => "Оновити «{$record->title}» з MAL?")
            ->modalDescription(fn (Anime $record): string => $record->type->supportsEpisodes()
                ? 'Імпорт може перезаписати ручні правки. Після основних даних оновляться епізоди, персонажі, персонал, відео та зображення.'
                : 'Імпорт може перезаписати ручні правки. Після основних даних оновляться персонажі, персонал, відео та зображення.')
            ->modalSubmitActionLabel('Оновити')
            ->action(function (Anime $record): void {
                ImportRun::start(
                    'Оновлення з MAL поставлено в чергу',
                    static fn (): int => (int) app(DispatchAnimeImportAction::class)->handle($record->mal_id, forceUpdate: true),
                    requested: 1,
                );
            });
    }
}
