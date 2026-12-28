<?php

namespace App\Domain\AnimeDescriptions\Actions;

use App\Domain\AnimeDescriptions\Checks\TextChecker;
use App\Domain\AnimeDescriptions\DescriptionState;
use App\Domain\AnimeDescriptions\Dto\DescriptionProblem;
use App\Domain\AnimeDescriptions\Dto\SourceText;
use App\Domain\AnimeDescriptions\Enums\DescriptionStatusEnum;
use App\Domain\AnimeDescriptions\Enums\ProblemOriginEnum;
use App\Domain\AnimeDescriptions\Exceptions\DescriptionException;
use App\Models\AnimeDescription;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What a person can do with a text of the agent.
 */
class ReviewDescriptionAction
{
    public function __construct(private readonly TextChecker $checker) {}

    /**
     * @param string $version what the person saw, see AnimeDescription::version()
     * @param bool $confirmed the person has seen the serious problems and still wants this text
     */
    public function approve(AnimeDescription $description, User $user, string $version, bool $confirmed = false): void
    {
        DB::transaction(static function () use ($description, $user, $version, $confirmed): void {
            $current = AnimeDescription::query()->whereKey($description->getKey())->lockForUpdate()->firstOrFail();
            self::ensureSeen($current, $version);

            if (! $confirmed && DescriptionProblem::hasSerious($current->problems ?? [])) {
                throw new DescriptionException('У тексті є серйозні проблеми. Підтвердьте, що схвалюєте його попри них.');
            }

            DescriptionState::move($description, DescriptionStatusEnum::Approved, ['reviewed_by' => $user->id]);
        });
    }

    /**
     * Problems found by the agent stay, marked with the hash of the text they belong to.
     *
     * @param list<array{use: string, who: string, variants: list<string>}> $names
     * @param string $version what the person saw, see AnimeDescription::version()
     */
    public function edit(AnimeDescription $description, string $text, array $names, string $version): void
    {
        $text = trim($text);

        if ($text === '') {
            throw new DescriptionException('Текст не може бути порожнім.');
        }

        DB::transaction(function () use ($description, $text, $names, $version): void {
            $current = AnimeDescription::query()->whereKey($description->getKey())->lockForUpdate()->firstOrFail();

            if ($current->status !== DescriptionStatusEnum::InReview) {
                throw new DescriptionException("Опис у стані «{$current->status->getLabel()}» не можна редагувати.");
            }

            self::ensureSeen($current, $version);
            $agent = array_filter($current->problems ?? [], static fn (array $problem): bool => $problem['origin'] === ProblemOriginEnum::Agent->value);
            $automatic = $this->checker->check($text, array_map(SourceText::fromArray(...), $current->sources), $names);

            $current->update([
                'text' => $text,
                'names' => $names,
                'problems' => [...$agent, ...array_map(static fn (DescriptionProblem $problem): array => $problem->toArray(), $automatic)],
            ]);
        });

        $description->refresh();
    }

    /**
     * Also removes from the batch an anime that has no text yet.
     */
    public function reject(AnimeDescription $description, User $user): void
    {
        DescriptionState::move($description, DescriptionStatusEnum::Rejected, ['stage' => null, 'reviewed_by' => $user->id]);
    }

    public function return(AnimeDescription $description, User $user, string $remark): void
    {
        $remark = trim($remark);

        if ($remark === '') {
            throw new DescriptionException('Напишіть, що треба змінити.');
        }

        DB::transaction(static function () use ($description, $user, $remark): void {
            DescriptionState::move($description, DescriptionStatusEnum::Returned, ['reviewed_by' => $user->id, 'remark' => $remark]);
            $description->increment('rounds');
        });
    }

    public function undoApproval(AnimeDescription $description): void
    {
        DescriptionState::move($description, DescriptionStatusEnum::InReview, ['reviewed_by' => null]);
    }

    /**
     * The agent or another person may have changed the text while the page was open.
     */
    private static function ensureSeen(AnimeDescription $current, string $version): void
    {
        if (! hash_equals($current->version(), $version)) {
            throw new DescriptionException('Текст змінився, відколи ви його відкрили. Перегляньте його ще раз.');
        }
    }
}
