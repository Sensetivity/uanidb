<?php

namespace App\Filament\Pages;

use App\Enums\AnimeStatusEnum;
use App\Enums\AnimeTypeEnum;
use App\Enums\CatalogIssueEnum;
use App\Enums\ImportStatusEnum;
use App\Filament\Actions\ImportRun;
use App\Filament\Actions\ReimportAnimeAction;
use App\Filament\Resources\Animes\AnimeResource;
use App\Filament\Resources\ImportLogs\ImportLogResource;
use App\Jobs\FillMissingAnimeDataJob;
use App\Jobs\ImportAniDbTitlesJob;
use App\Jobs\ImportAnimeJob;
use App\Jobs\TranslateAnimeJob;
use App\Models\Anime;
use App\Models\Builders\AnimeBuilder;
use App\Models\ImportLog;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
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
    protected ?string $subheading = 'Оберіть категорію, потім позначте картки для оновлення. Незаповнені картки не входять до підрахунків відсутніх даних.';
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
        $counts = DB::query();

        foreach (CatalogIssueEnum::cases() as $issue) {
            $counts->selectSub(Anime::query()->withCatalogIssue($issue)->selectRaw('count(*)'), $issue->value);
        }

        return array_map('intval', (array) $counts->first());
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): AnimeBuilder => $this->issueQuery()->with('media'))
            ->heading(fn (): string => $this->currentIssue()->label())
            ->description(fn (): string => $this->currentIssue()->description())
            ->defaultSort('id', 'desc')
            ->searchable(['title', 'titles.title', 'mal_id'])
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
                    ->wrap()->sortable(),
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
        return match (true) {
            $record->getAttribute('active_import') !== null => 'У черзі або в роботі',
            $record->mal_id < 1 => 'Немає MAL ID',
            $this->currentIssue() === CatalogIssueEnum::UkrainianTitle && ! $record->anidb_id => 'Немає AniDB ID',
            default => null,
        };
    }

    private function issueQuery(): AnimeBuilder
    {
        return Anime::query()->withCatalogIssue($this->currentIssue())
            ->addSelect(['active_import' => ImportLog::query()
                ->select('id')
                ->whereColumn('import_logs.mal_id', 'animes.mal_id')
                // A killed worker leaves its log running, so ignore runs older than an hour.
                ->where(fn (Builder $logs) => $logs->where('status', ImportStatusEnum::Pending)
                    ->orWhere(fn (Builder $running) => $running->where('status', ImportStatusEnum::Running)
                        ->where('started_at', '>=', now()->subHour())))
                ->limit(1)]);
    }

    /** @param array<int, int|string> $ids */
    private function queueSelected(array $ids): void
    {
        $issue = $this->currentIssue();
        $records = $this->issueQuery()->whereKey($ids)->get()
            ->reject(fn (Anime $record): bool => $this->blockedReason($record) !== null);

        if ($records->isEmpty() || $issue === CatalogIssueEnum::FailedSync) {
            Notification::make()->title('Немає доступних карток для оновлення')->warning()->send();

            return;
        }

        ImportRun::start("Карток у черзі — {$records->count()}", function () use ($records, $issue): void {
            foreach ($records as $record) {
                $job = match ($issue) {
                    CatalogIssueEnum::Placeholder => new ImportAnimeJob($record->mal_id),
                    CatalogIssueEnum::UkrainianTitle => new ImportAniDbTitlesJob($record->id),
                    CatalogIssueEnum::Translation => new TranslateAnimeJob($record->id, withEpisodes: false),
                    default => new FillMissingAnimeDataJob($record->id, $issue),
                };
                $job->dispatchTracked($record->mal_id, $record->id);
            }
        }, $issue);
        $this->flushCachedTableRecords();
    }
}
