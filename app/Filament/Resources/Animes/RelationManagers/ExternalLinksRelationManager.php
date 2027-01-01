<?php

namespace App\Filament\Resources\Animes\RelationManagers;

use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Filament\Concerns\ManagesAnimeRecords;
use App\Filament\Concerns\MarksManualRecords;
use App\Filament\Concerns\RecordsOwnerChange;
use App\Models\AnimeExternalLink;
use Closure;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

class ExternalLinksRelationManager extends RelationManager
{
    use ManagesAnimeRecords;
    use MarksManualRecords;
    use RecordsOwnerChange;

    protected static ?string $modelLabel = 'посилання';
    protected static ?string $pluralModelLabel = 'посилання';
    protected static string $relationship = 'externalLinks';
    protected static ?string $title = 'Посилання';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Назва')
                    ->disabledOn('edit')
                    ->datalist(['Official Site', 'Wikipedia', 'YouTube'])
                    ->helperText('Official Site і Wikipedia на сторінці аніме показуються українською.')
                    ->required()
                    ->trim()
                    ->maxLength(255)
                    ->columnSpanFull(),
                TextInput::make('url')
                    ->label('Адреса')
                    ->required()
                    ->trim()
                    ->maxLength(2048)
                    ->rule('url:http,https')
                    ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                        $known = AnimeExternalSiteEnum::match((string) $value);
                        if ($known) {
                            $fail("Для {$known['site']->getLabel()} додайте ID у вкладці «ID на сайтах».");
                        }
                    })
                    ->unique(modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('anime_id', $this->getOwnerRecord()->getKey()))
                    ->validationMessages([
                        'unique' => 'Таке посилання вже є.',
                        'url' => 'Вкажіть повну адресу вебсторінки разом із https.',
                    ])
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->description('Оновлення з MAL змінює лише записи з джерелом «MAL»: видалені з’являться знову. Додані та змінені вами залишаться.')
            ->defaultSort('id')
            ->columns([
                TextColumn::make('name')
                    ->label('Назва')
                    ->formatStateUsing(fn (AnimeExternalLink $record): string => $record->label())
                    ->searchable(),
                TextColumn::make('url')
                    ->label('Адреса')
                    ->limit(70)
                    ->url(fn (AnimeExternalLink $record): string => $record->url)
                    ->openUrlInNewTab()
                    ->color('primary'),
                self::originColumn(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Додати посилання')
                    ->modalHeading('Додати посилання')
                    ->authorize(fn (): bool => $this->canManage())
                    ->mutateDataUsing(self::markAsManual(...)),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalHeading('Змінити посилання')
                    ->authorize(fn (): bool => $this->canManage())
                    // The next import replaces MAL records, so a changed one becomes manual.
                    ->mutateDataUsing(self::markAsManual(...)),
                DeleteAction::make()
                    ->modalHeading('Видалити посилання?')
                    ->authorize(fn (): bool => $this->canManage()),
            ]);
    }
}
