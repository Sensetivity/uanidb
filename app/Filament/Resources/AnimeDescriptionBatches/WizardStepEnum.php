<?php

namespace App\Filament\Resources\AnimeDescriptionBatches;

use BackedEnum;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum WizardStepEnum: string implements HasIcon, HasLabel
{
    case Progress = 'progress';
    case Publish = 'publish';
    case Review = 'review';
    case Select = 'select';
    case Task = 'task';

    /**
     * @return list<self>
     */
    public static function displayOrder(): array
    {
        return [self::Select, self::Task, self::Progress, self::Review, self::Publish];
    }

    public function getIcon(): BackedEnum
    {
        return match ($this) {
            self::Select => Heroicon::OutlinedQueueList,
            self::Task => Heroicon::OutlinedCommandLine,
            self::Progress => Heroicon::OutlinedCog6Tooth,
            self::Review => Heroicon::OutlinedEye,
            self::Publish => Heroicon::OutlinedCheckCircle,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Select => '1. Вибір',
            self::Task => '2. Завдання',
            self::Progress => '3. Виконання',
            self::Review => '4. Перевірка',
            self::Publish => '5. Публікація',
        };
    }
}
