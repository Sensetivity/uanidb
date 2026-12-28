<?php

namespace App\Filament\Actions;

use App\Services\AnimeImport\Actions\DispatchAnimeImportAction;
use App\Services\AnimeImport\MalIdParser;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;

class BatchImportFromMalAction extends Action
{
    private const SHOWN_UNRECOGNIZED = 10;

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
                Textarea::make('mal_ids')
                    ->label('MAL ID або посилання')
                    ->placeholder("52991\nhttps://myanimelist.net/anime/5114")
                    ->helperText('По одному в рядку або через кому')
                    ->rows(6)
                    ->required(),
            ])
            ->action(function (array $data, self $action): void {
                [$ids, $unrecognized] = MalIdParser::parseEntries($data['mal_ids']);

                if ($ids === []) {
                    Notification::make()
                        ->title('Не знайдено жодного MAL ID чи посилання на аніме')
                        ->danger()
                        ->send();

                    $action->halt();
                }

                $count = count($ids);
                $dispatch = app(DispatchAnimeImportAction::class);
                ImportRun::start(
                    "Поставлено в чергу імпорт {$count} аніме",
                    static fn (): int => collect($ids)->filter(
                        static fn (int $malId): bool => $dispatch->handle($malId, translate: true),
                    )->count(),
                    requested: $count,
                );

                if ($unrecognized !== []) {
                    self::notifyUnrecognized($unrecognized);
                }
            });
    }

    /** @param array<string> $entries */
    private static function notifyUnrecognized(array $entries): void
    {
        $shown = array_map(
            fn (string $entry): string => e(Str::limit($entry, 80)),
            array_slice($entries, 0, self::SHOWN_UNRECOGNIZED),
        );
        $hidden = count($entries) - count($shown);

        Notification::make()
            ->title('Не розпізнано й пропущено: ' . count($entries))
            ->body(implode('<br>', $shown) . ($hidden > 0 ? "<br>…і ще {$hidden}" : ''))
            ->warning()
            ->persistent()
            ->send();
    }
}
