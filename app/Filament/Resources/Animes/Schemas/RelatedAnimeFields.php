<?php

namespace App\Filament\Resources\Animes\Schemas;

use App\Domain\Catalog\Enums\AnimeRelationEnum;
use App\Models\Anime;
use App\Models\Builders\AnimeBuilder;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class RelatedAnimeFields
{
    /** @return list<Select|Checkbox> */
    public static function make(?Anime $owner = null, ?Anime $previous = null): array
    {
        $scope = $owner ? static fn (AnimeBuilder $query): AnimeBuilder => $query
            ->whereKeyNot($owner->id)
            ->whereNotIn('animes.id', $owner->relatedAnime()->getQuery()
                ->when($previous, fn (Builder $query, Anime $current) => $query->whereKeyNot($current->id))
                ->select('animes.id')->toBase()) : null;

        $target = AnimeOptions::configure(Select::make('target'), $scope)
            ->label('Пов’язане аніме')
            ->placeholder('Назва або MAL ID')
            ->required()
            ->rules(['integer', Rule::exists(Anime::class, 'id')->withoutTrashed()])
            // An anime that is already linked gets a clearer message from AnimeRelations.
            ->getOptionLabelUsing(static fn (mixed $value): ?string => AnimeOptions::label($value));

        if (! $owner) {
            $target->disableOptionsWhenSelectedInSiblingRepeaterItems();
        }

        $oldInverse = $previous ? AnimeRelationEnum::from($previous->getRelation('pivot')->relation_type)->inverse() : null;

        return [
            $target,
            Select::make('relation_type')
                ->label('Тип зв’язку')
                ->options(AnimeRelationEnum::class)
                ->required()
                ->live(),
            Checkbox::make('inverse')
                ->label('Оновити зворотний зв’язок')
                ->default(true)
                ->visible(static fn (Get $get): bool => $oldInverse || self::inverse($get))
                ->helperText(static function (Get $get) use ($owner): string {
                    $inverse = self::inverse($get);
                    if (! $inverse) {
                        return 'Попередній парний зв’язок буде видалено.';
                    }

                    $title = $owner->title ?? $get('../../title') ?? 'Поточне аніме';

                    return "У картці пов’язаного аніме «{$title}» матиме тип «{$inverse->getLabel()}».";
                })
                ->columnSpanFull(),
        ];
    }

    private static function inverse(Get $get): ?AnimeRelationEnum
    {
        $type = $get('relation_type');

        return ($type instanceof AnimeRelationEnum ? $type : AnimeRelationEnum::tryFrom((int) $type))?->inverse();
    }
}
