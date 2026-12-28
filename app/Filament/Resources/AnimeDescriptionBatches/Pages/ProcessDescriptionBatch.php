<?php

namespace App\Filament\Resources\AnimeDescriptionBatches\Pages;

use App\Domain\AnimeDescriptions\Actions\PublishDescriptionsAction;
use App\Domain\AnimeDescriptions\Actions\ReviewDescriptionAction;
use App\Domain\AnimeDescriptions\Checks\TextChecker;
use App\Domain\AnimeDescriptions\Dto\DescriptionProblem;
use App\Domain\AnimeDescriptions\Enums\DescriptionStatusEnum;
use App\Domain\AnimeDescriptions\Exceptions\DescriptionException;
use App\Domain\AnimeDescriptions\Franchise\FranchiseFinder;
use App\Filament\Resources\AnimeDescriptionBatches\AnimeDescriptionBatchResource;
use App\Filament\Resources\AnimeDescriptionBatches\WizardStepEnum;
use App\Models\AnimeDescription;
use App\Models\AnimeDescriptionBatch;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * Steps 2-5 of the wizard.
 *
 * @property-read Collection<int, AnimeDescription> $descriptions
 */
class ProcessDescriptionBatch extends Page
{
    use InteractsWithRecord;

    /** After this time without news the work is considered interrupted. */
    private const int SILENCE_MINUTES = 15;

    /** The text shown at the review step. Actions work with it, not with whatever is first at that moment. */
    #[Url]
    public ?int $description = null;

    #[Url]
    public string $step = '';

    protected static string $resource = AnimeDescriptionBatchResource::class;
    protected string $view = 'filament.pages.anime-descriptions.process';

    public function approveAction(): Action
    {
        return Action::make('approve')
            ->label('Схвалити')
            ->icon(Heroicon::OutlinedHandThumbUp)
            ->requiresConfirmation()
            ->modalHidden(fn (): bool => ! $this->currentHasSeriousProblems())
            ->modalHeading('Схвалити попри проблеми?')
            ->modalDescription('У тексті є серйозні проблеми. Схваліть його, лише якщо перевірили їх за джерелами.')
            ->modalSubmitActionLabel('Усе одно схвалити')
            ->action(fn (array $arguments): bool => $this->review(
                fn (ReviewDescriptionAction $review, AnimeDescription $item) => $review->approve($item, $this->user(), (string) ($arguments['version'] ?? ''), confirmed: $this->currentHasSeriousProblems()),
                'Схвалено',
            ));
    }

    public function command(): string
    {
        return "/describe-anime {$this->batch()->id}";
    }

    public function current(): ?AnimeDescription
    {
        return $this->descriptions->firstWhere('id', $this->description);
    }

    /**
     * @return Collection<int, AnimeDescription>
     */
    #[Computed]
    public function descriptions(): Collection
    {
        return app(FranchiseFinder::class)->order($this->batch()->descriptions()->with('anime')->get());
    }

    public function editAction(): Action
    {
        return Action::make('edit')
            ->label('Редагувати')
            ->color('gray')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->modalHeading('Редагувати опис')
            ->modalWidth(Width::FourExtraLarge)
            ->modalSubmitActionLabel('Зберегти')
            ->fillForm(fn (): array => ['text' => $this->current()?->text, 'names' => $this->current()->names ?? []])
            ->schema([
                Textarea::make('text')
                    ->label('Текст')
                    ->rows(8)
                    ->required()
                    ->helperText('Від ' . TextChecker::MIN_LENGTH . ' до ' . TextChecker::MAX_LENGTH . ' знаків. Довжину й збіг із джерелами буде перевірено знову.'),
                Repeater::make('names')
                    ->label('Імена й терміни')
                    ->helperText('Виправлене написання отримають наступні описи цієї франшизи.')
                    ->schema([
                        TextInput::make('use')->label('Як писати')->required(),
                        TextInput::make('who')->label('Хто або що це'),
                        TagsInput::make('variants')->label('Інші написання')->placeholder('Додати')->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->defaultItems(0)
                    ->reorderable(false)
                    ->addActionLabel('Додати імʼя'),
            ])
            ->action(function (array $data, array $arguments, Action $action): void {
                $names = array_values(array_map(static fn (array $name): array => [
                    'use' => trim($name['use']),
                    'who' => (string) ($name['who'] ?? ''),
                    'variants' => array_values($name['variants'] ?? []),
                ], $data['names'] ?? []));

                $saved = $this->review(
                    static fn (ReviewDescriptionAction $review, AnimeDescription $item) => $review->edit($item, $data['text'], $names, (string) ($arguments['version'] ?? '')),
                    'Збережено',
                );

                if (! $saved) {
                    // The window stays open, so that the person can copy what they wrote.
                    $action->halt();
                }
            });
    }

    public function getMaxContentWidth(): Width
    {
        return Width::Full;
    }

    public function getTitle(): string
    {
        return "Партія № {$this->batch()->id}";
    }

    /**
     * @return Collection<int, AnimeDescription>
     */
    public function inStatus(DescriptionStatusEnum ...$statuses): Collection
    {
        return $this->descriptions->whereIn('status', $statuses)->values();
    }

    public function isActive(): bool
    {
        return $this->inStatus(DescriptionStatusEnum::Queued, DescriptionStatusEnum::InProgress, DescriptionStatusEnum::Returned)->isNotEmpty();
    }

    public function isInterrupted(): bool
    {
        return $this->inStatus(DescriptionStatusEnum::InProgress)
            ->contains(static fn (AnimeDescription $item): bool => $item->updated_at?->lt(now()->subMinutes(self::SILENCE_MINUTES)) ?? false);
    }

    public function isOutdated(DescriptionProblem $problem, AnimeDescription $description): bool
    {
        return $problem->textHash !== app(TextChecker::class)->hash((string) $description->text);
    }

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        if (in_array(WizardStepEnum::tryFrom($this->step), [null, WizardStepEnum::Select], true)) {
            $this->step = $this->nextStep()->value;
        }

        $this->showReviewable();
    }

    /**
     * @return list<DescriptionProblem>
     */
    public function problems(AnimeDescription $description): array
    {
        return array_map(DescriptionProblem::fromArray(...), $description->problems ?? []);
    }

    public function publishNewAction(): Action
    {
        return Action::make('publishNew')
            ->label(fn (): string => 'Опублікувати (' . $this->withoutSynopsis()->count() . ')')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->requiresConfirmation()
            ->modalHeading('Опублікувати схвалені описи?')
            ->modalDescription('Тексти зʼявляться на сайті. Аніме, які вже мають опис, не зміняться.')
            ->modalSubmitActionLabel('Опублікувати')
            ->action(fn () => $this->publish(array_values(array_map(intval(...), $this->withoutSynopsis()->modelKeys()))));
    }

    public function rejectAction(): Action
    {
        return Action::make('reject')
            ->label('Відхилити')
            ->color('danger')
            ->icon(Heroicon::OutlinedXCircle)
            ->requiresConfirmation()
            ->modalHeading('Відхилити опис?')
            ->modalDescription('Повернути його буде не можна, але аніме можна взяти в нову партію.')
            ->modalSubmitActionLabel('Відхилити')
            ->action(fn (): bool => $this->review(fn (ReviewDescriptionAction $review, AnimeDescription $item) => $review->reject($item, $this->user()), 'Відхилено'));
    }

    public function removeAction(): Action
    {
        return Action::make('remove')
            ->label('Прибрати з партії')
            ->color('gray')
            ->size('sm')
            ->requiresConfirmation()
            ->modalHeading('Прибрати аніме з партії?')
            ->modalDescription('Опис для нього не буде створено. Аніме можна взяти в нову партію.')
            ->modalSubmitActionLabel('Прибрати')
            ->action(fn (array $arguments): bool => $this->attempt(
                $arguments['description'] ?? null,
                fn (AnimeDescription $item) => app(ReviewDescriptionAction::class)->reject($item, $this->user()),
                'Прибрано',
            ));
    }

    public function replaceAction(): Action
    {
        return Action::make('replace')
            ->label('Замінити наявний опис')
            ->color('warning')
            ->icon(Heroicon::OutlinedArrowPath)
            ->requiresConfirmation()
            ->modalHeading('Замінити наявний опис?')
            ->modalDescription('На сайті буде новий текст. Старий збережеться в історії партії.')
            ->modalSubmitActionLabel('Замінити')
            ->action(function (array $arguments): void {
                $item = $this->descriptions->firstWhere('id', $arguments['description'] ?? null);

                if ($item !== null) {
                    $this->publish([$item->id], [$item->id => (string) ($arguments['hash'] ?? '')]);
                }
            });
    }

    public function returnAction(): Action
    {
        return Action::make('return')
            ->label('Повернути із зауваженням')
            ->color('gray')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->modalHeading('Повернути опис на доопрацювання')
            ->modalSubmitActionLabel('Повернути')
            ->schema([
                Textarea::make('remark')
                    ->label('Що змінити')
                    ->rows(4)
                    ->required()
                    ->helperText('Агент побачить це зауваження разом із попереднім текстом.'),
            ])
            ->action(fn (array $data): bool => $this->review(
                fn (ReviewDescriptionAction $review, AnimeDescription $item) => $review->return($item, $this->user(), $data['remark']),
                'Повернуто. Щоб отримати новий текст, запустіть команду ще раз.',
            ));
    }

    public function show(int $description): void
    {
        $this->description = $description;
        $this->showReviewable();
    }

    public function textHash(string $text): string
    {
        return app(TextChecker::class)->hash($text);
    }

    public function undoApprovalAction(): Action
    {
        return Action::make('undoApproval')
            ->label('Скасувати схвалення')
            ->color('gray')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->action(fn (array $arguments): bool => $this->attempt(
                $arguments['description'] ?? null,
                fn (AnimeDescription $item) => app(ReviewDescriptionAction::class)->undoApproval($item),
                'Опис знову на перевірці',
            ));
    }

    public function updatedStep(): void
    {
        if (in_array(WizardStepEnum::tryFrom($this->step), [null, WizardStepEnum::Select], true)) {
            $this->step = $this->nextStep()->value;
        }

        $this->showReviewable();
    }

    /**
     * @return Collection<int, AnimeDescription>
     */
    public function withoutSynopsis(): Collection
    {
        return $this->inStatus(DescriptionStatusEnum::Approved)->filter(static fn (AnimeDescription $item): bool => blank($item->anime->synopsis_uk));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('allBatches')
                ->label('Усі партії')
                ->color('gray')
                ->icon(Heroicon::OutlinedQueueList)
                ->url(AnimeDescriptionBatchResource::getUrl('index')),
        ];
    }

    /**
     * @param callable(AnimeDescription): void $action
     */
    private function attempt(int|string|null $id, callable $action, string $success): bool
    {
        $item = $this->descriptions->firstWhere('id', $id);

        if ($item === null) {
            return false;
        }

        try {
            $action($item);
            Notification::make()->title($success)->success()->send();
        } catch (DescriptionException $exception) {
            Notification::make()->title('Не вдалося')->body($exception->getMessage())->danger()->send();

            return false;
        } finally {
            unset($this->descriptions);
        }

        return true;
    }

    private function batch(): AnimeDescriptionBatch
    {
        $record = $this->getRecord();
        assert($record instanceof AnimeDescriptionBatch);

        return $record;
    }

    private function currentHasSeriousProblems(): bool
    {
        return DescriptionProblem::hasSerious($this->current()->problems ?? []);
    }

    private function nextStep(): WizardStepEnum
    {
        return match (true) {
            $this->inStatus(DescriptionStatusEnum::InReview)->isNotEmpty() => WizardStepEnum::Review,
            $this->isActive() => WizardStepEnum::Task,
            default => WizardStepEnum::Publish,
        };
    }

    /**
     * @param list<int> $ids
     * @param array<int, string> $hashes
     */
    private function publish(array $ids, array $hashes = []): void
    {
        $result = app(PublishDescriptionsAction::class)->handle($ids, $hashes);
        unset($this->descriptions);

        if ($result['published'] !== []) {
            Notification::make()->title('Опубліковано: ' . count($result['published']))->success()->send();
        }

        if ($result['skipped'] !== []) {
            Notification::make()->title('Не опубліковано')->body(e(implode(' ', $result['skipped'])))->warning()->persistent()->send();
        }
    }

    /**
     * @param callable(ReviewDescriptionAction, AnimeDescription): void $action
     */
    private function review(callable $action, string $success): bool
    {
        $done = $this->attempt($this->description, static fn (AnimeDescription $item) => $action(app(ReviewDescriptionAction::class), $item), $success);

        if ($done && $this->inStatus(DescriptionStatusEnum::InReview)->isEmpty()) {
            $this->step = $this->nextStep()->value;
        }

        $this->showReviewable();

        return $done;
    }

    /**
     * Keep the chosen text while it waits for review, otherwise take the first one that does.
     */
    private function showReviewable(): void
    {
        $waiting = $this->inStatus(DescriptionStatusEnum::InReview);
        $this->description = ($waiting->firstWhere('id', $this->description) ?? $waiting->first())?->id;
    }

    private function user(): User
    {
        $user = auth()->user();
        assert($user instanceof User);

        return $user;
    }
}
