<?php

namespace App\Filament\Resources\AnimeDescriptionBatches\Pages;

use App\Domain\AnimeDescriptions\Actions\CreateBatchAction;
use App\Domain\AnimeDescriptions\Exceptions\DescriptionException;
use App\Domain\AnimeDescriptions\Jobs\RebuildSourceCountsJob;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Filament\Resources\AnimeDescriptionBatches\AnimeDescriptionBatchResource;
use App\Filament\Resources\AnimeDescriptionBatches\WizardStepEnum;
use App\Filament\Resources\Animes\AnimeResource;
use App\Models\Anime;
use App\Models\AnimeSourceCount;
use App\Models\Builders\AnimeBuilder;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Facades\FilamentTimezone;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;

class CreateDescriptionBatch extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string $resource = AnimeDescriptionBatchResource::class;
    protected static ?string $title = 'Нова партія описів';
    protected string $view = 'filament.pages.anime-descriptions.create';

    public function getMaxContentWidth(): Width
    {
        return Width::Full;
    }

    public function getSubheading(): string
    {
        $countedAt = AnimeSourceCount::query()->max('counted_at');

        return 'Позначте до ' . CreateBatchAction::MAX_SIZE . ' аніме й створіть партію. ' . ($countedAt === null
            ? 'Джерела ще не пораховано: натисніть «Перерахувати джерела».'
            : 'Джерела пораховано ' . Carbon::parse($countedAt)->timezone(FilamentTimezone::get())->format('d.m.Y H:i') . '.');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): AnimeBuilder => Anime::query()
                ->withDescriptionSourceTotal()
                ->with(['media', 'descriptions' => fn ($query) => $query->unfinished()->select(['id', 'anime_id', 'batch_id', 'status'])]))
            ->defaultSort(fn (AnimeBuilder $query) => $query->orderByDesc('description_sources_total')->orderByPopularity()->orderBy('animes.id'))
            ->searchPlaceholder('Назва або MAL ID')
            ->emptyStateHeading('Аніме не знайдено')
            ->emptyStateDescription('Змініть фільтри або перерахуйте джерела.')
            ->recordUrl(fn (Anime $record): string => AnimeResource::getUrl('view', ['record' => $record]), shouldOpenInNewTab: true)
            ->columns([
                ImageColumn::make('poster')
                    ->label('Постер')
                    ->state(fn (Anime $record): ?string => $record->poster_url)
                    ->width(40)->height(56),
                TextColumn::make('title')
                    ->label('Назва')
                    ->description(fn (Anime $record): string => "MAL ID {$record->mal_id}")
                    ->wrap()->sortable()
                    ->searchable(query: fn (AnimeBuilder $query, string $search): AnimeBuilder => $query->searchTitleOrMalId($search)),
                TextColumn::make('aired_from')->label('Рік')->date('Y')->placeholder('Невідомо')->sortable(),
                TextColumn::make('type')->label('Тип')->badge(),
                TextColumn::make('description_sources_total')->label('Джерел')->sortable(),
                TextColumn::make('availability')
                    ->label('Вибір')
                    ->state(fn (Anime $record): string => $this->blockedReason($record) ?? 'Можна вибрати')
                    ->badge()
                    ->color(fn (Anime $record): string => $this->blockedReason($record) === null ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('sources')
                    ->label('Кількість джерел')
                    ->options([1 => 'Одне або більше', 2 => 'Два або більше', 3 => 'Три або більше', 4 => 'Чотири або більше'])
                    ->default(2)
                    ->query(fn (AnimeBuilder $query, array $data) => $query
                        ->when(filled($data['value']), fn (AnimeBuilder $query): AnimeBuilder => $query->whereDescriptionSourcesAtLeast((int) $data['value']))),
                SelectFilter::make('synopsis')
                    ->label('Український опис')
                    ->options(['missing' => 'Ще немає', 'exists' => 'Уже мають опис'])
                    ->default('missing')
                    ->query(fn (AnimeBuilder $query, array $data) => match ($data['value'] ?? null) {
                        'missing' => $query->whereRaw("nullif(trim(synopsis_uk), '') is null"),
                        'exists' => $query->whereRaw("nullif(trim(synopsis_uk), '') is not null"),
                        default => $query,
                    }),
                SelectFilter::make('availability')
                    ->label('Незавершені партії')
                    ->options(['free' => 'Без аніме з партій', 'busy' => 'Лише аніме з партій'])
                    ->default('free')
                    ->query(fn (AnimeBuilder $query, array $data) => match ($data['value'] ?? null) {
                        'free' => $query->whereDoesntHave('descriptions', fn ($query) => $query->unfinished()),
                        'busy' => $query->whereHas('descriptions', fn ($query) => $query->unfinished()),
                        default => $query,
                    }),
                SelectFilter::make('type')->label('Тип')->options(AnimeTypeEnum::class),
            ])
            ->checkIfRecordIsSelectableUsing(fn (Anime $record): bool => $this->blockedReason($record) === null)
            ->selectCurrentPageOnly()
            ->maxSelectableRecords(CreateBatchAction::MAX_SIZE)
            ->toolbarActions([
                BulkAction::make('createBatch')
                    ->label('Створити партію')
                    ->icon(Heroicon::OutlinedSparkles)
                    // Filament leaves out records that became busy meanwhile, so the action gets what the person selected.
                    ->action(function (): void {
                        $this->createBatch(array_values(array_map(intval(...), $this->selectedTableRecords)));
                    })
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('recount')
                ->label('Перерахувати джерела')
                ->color('gray')
                ->icon(Heroicon::OutlinedArrowPath)
                ->action(function (): void {
                    RebuildSourceCountsJob::dispatch();
                    Notification::make()->title('Підрахунок запущено')->body('Оновіть сторінку приблизно за хвилину.')->success()->send();
                }),
        ];
    }

    private function blockedReason(Anime $record): ?string
    {
        // The table query loads only descriptions from unfinished batches.
        $current = $record->descriptions->first();

        return match (true) {
            $current !== null => "Партія № {$current->batch_id}: {$current->status->getLabel()}",
            (int) $record->getAttribute('description_sources_total') === 0 => 'Немає джерел',
            default => null,
        };
    }

    /**
     * @param list<int> $animeIds
     */
    private function createBatch(array $animeIds): void
    {
        /** @var User $user */
        $user = auth()->user();

        try {
            $batch = app(CreateBatchAction::class)->handle($user, $animeIds);
        } catch (DescriptionException $exception) {
            Notification::make()->title('Партію не створено')->body($exception->getMessage())->danger()->send();

            return;
        }

        $this->redirect(AnimeDescriptionBatchResource::getUrl('process', ['record' => $batch, 'step' => WizardStepEnum::Task->value]));
    }
}
