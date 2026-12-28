<?php

namespace App\Filament\Resources\HelpArticles\Schemas;

use App\Filament\Resources\HelpArticles\HelpArticleResource;
use App\Models\HelpArticle;
use App\Models\User;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use Spatie\Activitylog\Models\Activity;

class HelpArticleInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['default' => 1, 'lg' => 12])
                    ->schema([
                        Section::make()
                            ->schema([
                                TextEntry::make('body')
                                    ->hiddenLabel()
                                    ->markdown()
                                    ->prose(),
                            ])
                            ->columnSpan(['default' => 1, 'lg' => 9]),
                        Section::make()
                            ->schema([
                                TextEntry::make('category')
                                    ->label('Категорія')
                                    ->badge(),
                                TextEntry::make('draft')
                                    ->label('Стан')
                                    ->state('Чернетка')
                                    ->badge()
                                    ->color('gray')
                                    ->visible(fn (HelpArticle $record): bool => ! $record->is_published),
                                TextEntry::make('updated_at')
                                    ->label('Оновлено')
                                    ->dateTime('d.m.Y H:i'),
                                TextEntry::make('editor')
                                    ->label('Хто змінив')
                                    ->state(fn (HelpArticle $record): ?string => self::lastEditor($record))
                                    ->placeholder('Система'),
                                TextEntry::make('neighbours')
                                    ->label('Ще в цій категорії')
                                    ->state(fn (HelpArticle $record): array => self::neighbourLinks($record))
                                    ->listWithLineBreaks()
                                    ->placeholder('Інших статей немає'),
                            ])
                            ->columnSpan(['default' => 1, 'lg' => 3]),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    private static function lastEditor(HelpArticle $article): ?string
    {
        $causer = Activity::query()->forSubject($article)->with('causer')->latest('id')->first()?->causer;

        return $causer instanceof User ? $causer->name : null;
    }

    /** @return list<HtmlString> */
    private static function neighbourLinks(HelpArticle $article): array
    {
        return array_values(HelpArticle::query()
            ->where('category', $article->category)
            ->where('is_published', true)
            ->whereKeyNot($article->id)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (HelpArticle $neighbour): HtmlString => new HtmlString(sprintf(
                '<a href="%s" class="fi-link fi-color fi-color-primary fi-text-color-600">%s</a>',
                e(HelpArticleResource::getUrl('view', ['record' => $neighbour])),
                e($neighbour->title),
            )))
            ->all());
    }
}
