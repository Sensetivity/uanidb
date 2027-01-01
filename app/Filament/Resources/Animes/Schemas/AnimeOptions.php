<?php

namespace App\Filament\Resources\Animes\Schemas;

use App\Models\Anime;
use App\Models\Builders\AnimeBuilder;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Anime for Select fields: found by any title or MAL ID while the person types.
 */
class AnimeOptions
{
    private const int LIMIT = 25;

    /**
     * @param (Closure(AnimeBuilder): mixed)|null $scope limits both the results and the accepted value
     */
    public static function configure(Select $select, ?Closure $scope = null): Select
    {
        return $select
            ->searchable()
            ->preload(false)
            ->allowHtml()
            ->searchPrompt('Введіть назву або MAL ID')
            ->getSearchResultsUsing(static fn (string $search): array => self::search($search, $scope))
            ->getOptionLabelUsing(static fn (mixed $value): ?string => self::label($value, $scope));
    }

    /**
     * A table filter by one anime. The mark above the table shows its title as plain text.
     *
     * @param (Closure(AnimeBuilder): mixed)|null $scope limits both the results and the accepted value
     */
    public static function configureFilter(SelectFilter $filter, ?Closure $scope = null): SelectFilter
    {
        return $filter
            ->searchable()
            ->modifyFormFieldUsing(static fn (Select $field): Select => self::configure($field, $scope))
            ->indicateUsing(static function (array $data): ?string {
                $anime = self::find($data['value'] ?? null);

                return $anime ? 'Аніме: ' . $anime->displayTitles()[0] : null;
            });
    }

    public static function label(mixed $id, ?Closure $scope = null): ?string
    {
        $anime = self::find($id, $scope);

        return $anime ? self::render($anime) : null;
    }

    /**
     * Scope for attaching: anime that are already in the relationship cannot be chosen again.
     *
     * @param Builder<covariant Model>|Relation<covariant Model, covariant Model, mixed> $attached
     */
    public static function notIn(Builder|Relation $attached): Closure
    {
        return static fn (AnimeBuilder $query): AnimeBuilder => $query
            ->whereNotIn('animes.id', $attached->select('animes.id'));
    }

    /**
     * @return array<int, string>
     */
    public static function search(string $search, ?Closure $scope = null): array
    {
        // The same preparation as in Filament tables: any spaces divide words, and a phrase in quotes stays together.
        $search = trim((string) preg_replace('/(\s|\x{3164}|\x{1160})+/u', ' ', $search));
        $words = array_filter(str_getcsv($search, separator: ' ', escape: '\\'), filled(...));
        $malId = ctype_digit($search) ? $search : null;

        return self::query($scope)
            ->where(static function (AnimeBuilder $query) use ($words, $malId): void {
                $query->where(static function (AnimeBuilder $query) use ($words): void {
                    foreach ($words as $word) {
                        $query->searchAnyTitle($word);
                    }
                });

                if ($malId !== null) {
                    $query->orWhere('mal_id', $malId);
                }
            })
            ->when($malId, static fn (AnimeBuilder $query) => $query->orderByRaw('mal_id = ? desc', [$malId]))
            ->orderByExactTitle(trim($search, '"'))
            ->orderBy('title')
            ->orderBy('id')
            ->limit(self::LIMIT)
            ->get()
            ->mapWithKeys(static fn (Anime $anime): array => [$anime->id => self::render($anime)])
            ->all();
    }

    private static function find(mixed $id, ?Closure $scope = null): ?Anime
    {
        $id = filter_var($id, FILTER_VALIDATE_INT);

        return $id === false ? null : self::query($scope)->find($id);
    }

    private static function query(?Closure $scope): AnimeBuilder
    {
        $query = Anime::query()->with(['media', 'ukrainianTitles']);

        if ($scope) {
            $scope($query);
        }

        return $query;
    }

    private static function render(Anime $anime): string
    {
        return view('filament.animes.option', ['anime' => $anime, 'titles' => $anime->displayTitles()])->render();
    }
}
