<?php

namespace App\Filament\Actions;

use App\Jobs\ImportAnimeJob;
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
                [$ids, $unrecognized] = self::parseEntries($data['mal_ids']);

                if ($ids === []) {
                    Notification::make()
                        ->title('Не знайдено жодного MAL ID чи посилання на аніме')
                        ->danger()
                        ->send();

                    $action->halt();
                }

                $count = count($ids);
                ImportRun::start("Поставлено в чергу імпорт {$count} аніме", function () use ($ids): void {
                    foreach ($ids as $malId) {
                        (new ImportAnimeJob($malId, translate: true))->dispatchTracked($malId);
                    }
                });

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

    /** @return array{array<int>, array<string>} Unique MAL IDs and the entries that contain none */
    private static function parseEntries(string $input): array
    {
        $ids = [];
        $unrecognized = [];

        foreach (preg_split('/[\s,;]+/u', $input, flags: PREG_SPLIT_NO_EMPTY) ?: [] as $entry) {
            $malId = ImportFromMalAction::parseMalId($entry);

            if ($malId === null) {
                $unrecognized[] = $entry;
            } else {
                $ids[$malId] = $malId;
            }
        }

        return [array_values($ids), $unrecognized];
    }
}
