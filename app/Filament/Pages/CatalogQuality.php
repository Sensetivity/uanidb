<?php

namespace App\Filament\Pages;

use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\CatalogIssueEnum;
use App\Domain\Catalog\Quality\Actions\ResolveCatalogIssueAction;
use App\Domain\Catalog\Quality\Queries\CatalogIssuesQuery;
use App\Filament\Actions\ImportRun;
use App\Filament\Actions\ReimportAnimeAction;
use App\Filament\Resources\Animes\AnimeResource;
use App\Filament\Resources\ImportLogs\ImportLogResource;
use App\Models\Anime;
use App\Models\Builders\AnimeBuilder;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Url;
use UnitEnum;

class CatalogQuality extends Page implements HasTable
{
    use InteractsWithTable;

    #[Url]
    public string $issue = CatalogIssueEnum::Placeholder->value;

    protected static string|UnitEnum|null $navigationGroup = 'Контент';
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;
    protected static ?int $navigationSort = 2;
    protected ?string $subheading = 'Оберіть категорію, потім позначте картки для оновлення. Спочатку йдуть аніме, які виходять зараз, далі — найпопулярніші. Незаповнені картки не входять до підрахунків відсутніх даних.';
    protected static ?string $title = 'Центр якості';
    protected string $view = 'filament.pages.catalog-quality';

    public function currentIssue(): CatalogIssueEnum
    {
        return CatalogIssueEnum::tryFrom($this->issue) ?? CatalogIssueEnum::Placeholder;
    }

    public function getMaxContentWidth(): Width
    {
        return Width::Full;
    }

    /** @return array<string, int> */
    public static function issueCounts(): array
    {
        return app(CatalogIssuesQuery::class)->counts();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): AnimeBuilder => app(CatalogIssuesQuery::class)->forIssue($this->currentIssue())->with('media'))
            ->heading(fn (): string => $this->currentIssue()->label())
            ->description(fn (): string => $this->currentIssue()->description())
            ->defaultSort(fn (AnimeBuilder $query): AnimeBuilder => $query->orderByWorkPriority())
            ->searchPlaceholder('Назва або MAL ID')
            ->emptyStateHeading('Карток не знайдено')
            ->emptyStateDescription('Перевірте іншу категорію або змініть умови пошуку.')
            ->recordUrl(fn (Anime $record): string => AnimeResource::getUrl('view', ['record' => $record]))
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
                TextColumn::make('type')->label('Тип')->badge()->sortable()
                    ->hidden(fn (): bool => $this->currentIssue() === CatalogIssueEnum::Placeholder),
                TextColumn::make('status')->label('Статус')->badge()
                    ->hidden(fn (): bool => $this->currentIssue() === CatalogIssueEnum::Placeholder),
                TextColumn::make('failed_sync_count')->label('Невдалі спроби')->sortable()
                    ->visible(fn (): bool => $this->currentIssue() === CatalogIssueEnum::FailedSync),
                TextColumn::make('availability')
                    ->label('Оновлення')
                    ->state(fn (Anime $record): string => $this->blockedReason($record) ?? 'Можна запустити')
                    ->badge()
                    ->color(fn (Anime $record): string => $this->blockedReason($record) ? 'gray' : 'success')
                    ->hidden(fn (): bool => $this->currentIssue() === CatalogIssueEnum::FailedSync),
            ])
            ->filters([
                SelectFilter::make('type')->label('Тип')->options(AnimeTypeEnum::class),
                SelectFilter::make('status')->label('Статус')->options(AnimeStatusEnum::class),
            ])
            ->checkIfRecordIsSelectableUsing(fn (Anime $record): bool => $this->blockedReason($record) === null)
            ->selectCurrentPageOnly()
            ->recordActions([
                Action::make('fill')
                    ->label(fn (): string => $this->currentIssue()->actionLabel())
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->hidden(fn (): bool => $this->currentIssue() === CatalogIssueEnum::FailedSync)
                    ->disabled(fn (Anime $record): bool => $this->blockedReason($record) !== null)
                    ->requiresConfirmation()
                    ->modalHeading(fn (Anime $record): string => $this->currentIssue()->actionLabel() . " для «{$record->title}»?")
                    ->modalDescription(fn (): string => $this->currentIssue()->description())
                    ->modalSubmitActionLabel('Запустити')
                    ->action(function (Anime $record): void {
                        $this->queueSelected([$record->id]);
                    }),
                ReimportAnimeAction::make()
                    ->hidden(fn (): bool => $this->currentIssue() !== CatalogIssueEnum::FailedSync)
                    ->disabled(fn (Anime $record): bool => $this->blockedReason($record) !== null),
                Action::make('history')
                    ->label('Історія імпорту')->icon(Heroicon::OutlinedClock)->iconButton()
                    ->tooltip('Історія імпорту')
                    ->url(fn (Anime $record): string => ImportLogResource::getUrl('index', ['malId' => $record->mal_id])),
                Action::make('edit')
                    ->label('Редагувати')->icon(Heroicon::OutlinedPencilSquare)->iconButton()
                    ->tooltip('Редагувати картку')
                    ->url(fn (Anime $record): string => AnimeResource::getUrl('edit', ['record' => $record])),
            ])
            ->toolbarActions([
                BulkAction::make('fillSelected')
                    ->label(fn (): string => $this->currentIssue()->actionLabel())
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->hidden(fn (): bool => $this->currentIssue() === CatalogIssueEnum::FailedSync)
                    ->requiresConfirmation()
                    ->modalHeading(fn (Collection $records): string => $this->currentIssue()->actionLabel() . ' для вибраних карток (' . $records->count() . ')?')
                    ->modalDescription(fn (): string => $this->currentIssue()->description())
                    ->modalSubmitActionLabel('Запустити')
                    ->action(function (Collection $records): void {
                        $this->queueSelected($records->modelKeys());
                    })
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    public function updatedIssue(): void
    {
        $this->selectedTableRecords = [];
        $this->deselectAllTableRecords();
        $this->resetTable();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('refresh')
                ->label('Оновити дані')
                ->color('gray')
                ->icon(Heroicon::OutlinedArrowPath)
                ->action(function (): void {
                    $this->flushCachedTableRecords();
                }),
            Action::make('logs')
                ->label('Журнал імпорту')
                ->icon(Heroicon::OutlinedQueueList)
                ->url(ImportLogResource::getUrl('index')),
        ];
    }

    private function blockedReason(Anime $record): ?string
    {
        return app(CatalogIssuesQuery::class)->blockedReason($this->currentIssue(), $record);
    }

    /** @param array<int, int|string> $ids */
    private function queueSelected(array $ids): void
    {
        $issue = $this->currentIssue();
        $requested = count($ids);
        ImportRun::start(
            "Карток у черзі — {$requested}",
            static fn (): int => app(ResolveCatalogIssueAction::class)->handle($issue, $ids),
            $issue,
            $requested,
        );
        $this->flushCachedTableRecords();
    }
}
