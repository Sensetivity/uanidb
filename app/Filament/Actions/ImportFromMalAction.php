<?php

namespace App\Filament\Actions;

use App\Services\AnimeImport\Actions\DispatchAnimeImportAction;
use App\Services\AnimeImport\MalIdParser;
use Closure;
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
                    ->label('MAL ID або посилання')
                    ->placeholder('https://myanimelist.net/anime/52991/Sousou_no_Frieren')
                    ->helperText('Номер або адреса сторінки аніме на MyAnimeList')
                    ->required()
                    ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                        if (MalIdParser::parse((string) $value) === null) {
                            $fail('Введіть MAL ID або посилання на сторінку аніме, наприклад https://myanimelist.net/anime/52991.');
                        }
                    }),
            ])
            ->action(function (array $data): void {
                $malId = (int) MalIdParser::parse((string) $data['mal_id']);
                ImportRun::start(
                    'Імпорт поставлено в чергу',
                    static fn (): int => (int) app(DispatchAnimeImportAction::class)->handle($malId, translate: true),
                    requested: 1,
                );
            });
    }
}
