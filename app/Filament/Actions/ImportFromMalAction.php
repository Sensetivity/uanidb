<?php

namespace App\Filament\Actions;

use App\Jobs\ImportAnimeJob;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;

class ImportFromMalAction extends Action
{
    private const MAX_MAL_ID = 4294967295;

    public static function getDefaultName(): ?string
    {
        return 'import_from_mal';
    }

    /**
     * Read the MAL ID from a plain number or from the address of an anime page.
     */
    public static function parseMalId(string $input): ?int
    {
        $input = trim($input);

        if (preg_match('~^(?:https?://)?(?:www\.)?myanimelist\.net/anime(?:/|\.php\?id=)(\d+)(?:[/?#&].*)?$~i', $input, $matches)) {
            $input = $matches[1];
        }

        $malId = ctype_digit($input) ? (int) $input : 0;

        return $malId > 0 && $malId <= self::MAX_MAL_ID ? $malId : null;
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
                        if (self::parseMalId((string) $value) === null) {
                            $fail('Введіть MAL ID або посилання на сторінку аніме, наприклад https://myanimelist.net/anime/52991.');
                        }
                    }),
            ])
            ->action(function (array $data): void {
                $malId = (int) self::parseMalId((string) $data['mal_id']);
                ImportRun::start('Імпорт поставлено в чергу', function () use ($malId): void {
                    (new ImportAnimeJob($malId, translate: true))->dispatchTracked($malId);
                });
            });
    }
}
