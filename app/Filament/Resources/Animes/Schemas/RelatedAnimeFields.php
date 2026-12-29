<?php

namespace App\Filament\Resources\Animes\Schemas;

use App\Domain\Catalog\Enums\AnimeRelationEnum;
use App\Models\Anime;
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
        $target = Select::make('target')
            ->label('Пов’язане аніме')
            ->placeholder('Назва або MAL ID')
            ->required()
            ->searchable()
            ->allowHtml()
            ->rules(['integer', Rule::exists(Anime::class, 'id')->withoutTrashed()])
            ->getSearchResultsUsing(static function (string $search) use ($owner, $previous): array {
                $query = Anime::query()->with('media');
                if ($owner) {
                    $query->whereKeyNot($owner->id)
                        ->whereNotIn('animes.id', $owner->relatedAnime()->getQuery()
                            ->when($previous, fn (Builder $query, Anime $current) => $query->whereKeyNot($current->id))
                            ->select('animes.id')->toBase());
                }

                return $query->where(static function (Builder $query) use ($search): void {
                    $query->whereLike('title', "%{$search}%")
                        ->orWhereHas('titles', fn (Builder $titles) => $titles->whereLike('title', "%{$search}%"));
                    if (ctype_digit($search)) {
                        $query->orWhere('mal_id', $search);
                    }
                })
                    ->when(ctype_digit($search), fn (Builder $query) => $query->orderByRaw('mal_id = ? desc', [$search]))
                    ->orderBy('title')->orderBy('id')->limit(25)->get()
                    ->mapWithKeys(static fn (Anime $anime): array => [$anime->id => self::label($anime)])->all();
            })
            ->getOptionLabelUsing(static function (mixed $value): ?string {
                $anime = is_numeric($value) ? Anime::query()->with('media')->find((int) $value) : null;

                return $anime ? self::label($anime) : null;
            });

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

    private static function label(Anime $anime): string
    {
        return view('filament.animes.option', ['anime' => $anime])->render();
    }
}
