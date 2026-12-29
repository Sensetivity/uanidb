<?php

namespace App\Domain\AnimeDescriptions\Enums;

use BackedEnum;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum DescriptionStatusEnum: int implements HasColor, HasIcon, HasLabel
{
    case Approved = 6;
    case InProgress = 2;
    case InReview = 3;
    case InsufficientData = 4;
    case Published = 8;
    case Queued = 1;
    case Rejected = 7;
    case Returned = 5;

    public function canBecome(self $next): bool
    {
        return in_array($next, $this->next(), true);
    }

    /**
     * @return list<self>
     */
    public static function final(): array
    {
        return array_values(array_filter(self::cases(), static fn (self $status): bool => $status->isFinal()));
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Queued => 'gray',
            self::InProgress => 'info',
            self::InReview => 'violet',
            self::InsufficientData => 'warning',
            self::Returned => 'orange',
            self::Approved => 'teal',
            self::Published => 'success',
            self::Rejected => 'slate',
        };
    }

    public function getIcon(): BackedEnum
    {
        return match ($this) {
            self::Queued => Heroicon::OutlinedClock,
            self::InProgress => Heroicon::OutlinedPencilSquare,
            self::InReview => Heroicon::OutlinedEye,
            self::InsufficientData => Heroicon::OutlinedQuestionMarkCircle,
            self::Returned => Heroicon::OutlinedArrowUturnLeft,
            self::Approved => Heroicon::OutlinedHandThumbUp,
            self::Published => Heroicon::OutlinedCheckCircle,
            self::Rejected => Heroicon::OutlinedXCircle,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Queued => 'У черзі',
            self::InProgress => 'У роботі',
            self::InReview => 'На перевірці',
            self::InsufficientData => 'Бракує даних',
            self::Returned => 'Повернуто',
            self::Approved => 'Схвалено',
            self::Published => 'Опубліковано',
            self::Rejected => 'Відхилено',
        };
    }

    public function isFinal(): bool
    {
        return $this->next() === [];
    }

    /**
     * An interrupted run starts again, so "in progress" may follow itself.
     *
     * @return list<self>
     */
    private function next(): array
    {
        return match ($this) {
            self::Queued, self::Returned => [self::InProgress, self::Rejected],
            self::InProgress => [self::InProgress, self::InReview, self::InsufficientData, self::Queued, self::Rejected],
            self::InReview => [self::Approved, self::Returned, self::Rejected],
            self::Approved => [self::InReview, self::Published, self::Rejected],
            self::InsufficientData, self::Published, self::Rejected => [],
        };
    }
}
