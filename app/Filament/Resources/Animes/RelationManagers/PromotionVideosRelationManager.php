<?php

namespace App\Filament\Resources\Animes\RelationManagers;

use App\Filament\Concerns\ManagesAnimeRecords;
use App\Filament\Concerns\MarksManualRecords;
use App\Filament\Concerns\RecordsOwnerChange;
use App\Models\Anime;
use App\Models\PromotionVideo;
use Closure;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PromotionVideosRelationManager extends RelationManager
{
    use ManagesAnimeRecords;
    use MarksManualRecords;
    use RecordsOwnerChange;

    protected static ?string $modelLabel = 'відео';
    protected static ?string $pluralModelLabel = 'відео';
    protected static string $relationship = 'promotionVideos';
    protected static ?string $title = 'Відео';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('title')
                    ->label('Назва')
                    ->disabledOn('edit')
                    ->required()
                    ->trim()
                    ->maxLength(255)
                    ->columnSpanFull(),
                TextInput::make('video_url')
                    ->label('Посилання на YouTube')
                    ->placeholder('https://www.youtube.com/watch?v=…')
                    ->required()
                    ->trim()
                    ->rule(fn (?PromotionVideo $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        $this->checkVideo((string) $value, $record, $fail);
                    })
                    // The import recognizes a video by its address, so it is saved the way MAL writes it.
                    ->dehydrateStateUsing(static fn (?string $state): string => 'https://www.youtube.com/watch?v=' . PromotionVideo::extractYouTubeId((string) $state))
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('title')
            ->description('На сайті показуються перші чотири відео. Оновлення з MAL змінює лише записи з джерелом «MAL»: видалені з’являться знову. Додані та змінені вами залишаться.')
            ->defaultSort('id')
            ->columns([
                ImageColumn::make('thumbnail')
                    ->label('')
                    ->state(fn (PromotionVideo $record): ?string => $record->getThumbnailUrlAttribute())
                    ->height(54)
                    ->width(96),
                TextColumn::make('title')
                    ->label('Назва')
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('video_url')
                    ->label('Посилання')
                    ->url(fn (PromotionVideo $record): ?string => $record->video_url)
                    ->openUrlInNewTab()
                    ->color('primary'),
                self::originColumn(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Додати відео')
                    ->modalHeading('Додати відео')
                    ->authorize(fn (): bool => $this->canManage())
                    ->mutateDataUsing(self::markAsManual(...)),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalHeading('Змінити відео')
                    ->authorize(fn (): bool => $this->canManage())
                    // The next import replaces MAL records, so a changed one becomes manual.
                    ->mutateDataUsing(self::markAsManual(...)),
                DeleteAction::make()
                    ->modalHeading('Видалити відео?')
                    ->authorize(fn (): bool => $this->canManage()),
            ]);
    }

    /**
     * The same video can have several addresses, so its ID is compared.
     */
    private function checkVideo(string $url, ?PromotionVideo $record, Closure $fail): void
    {
        $videoId = PromotionVideo::extractYouTubeId($url);
        if ($videoId === null) {
            $fail('Вкажіть посилання на відео YouTube.');

            return;
        }

        /** @var Anime $anime */
        $anime = $this->getOwnerRecord();
        if ($anime->promotionVideos()->where('video_id', $videoId)->whereKeyNot($record?->getKey())->exists()) {
            $fail('Таке відео вже є.');
        }
    }
}
