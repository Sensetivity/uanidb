<?php

namespace App\Filament\Widgets;

use App\Enums\ImportStatusEnum;
use App\Filament\Resources\ImportLogs\ImportLogResource;
use App\Models\ImportLog;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ImportStatus extends StatsOverviewWidget
{
    protected ?string $heading = 'Імпорт';
    protected ?string $pollingInterval = '30s';
    protected static ?int $sort = 2;

    protected function getStats(): array
    {
        $dayAgo = now()->subDay();
        $pending = ImportLog::query()->where('status', ImportStatusEnum::Pending)->count();
        // A killed worker leaves its log running, so ignore runs older than an hour.
        $running = ImportLog::query()->where('status', ImportStatusEnum::Running)
            ->where('started_at', '>=', now()->subHour())->count();
        $failed = $this->finishedSince($dayAgo, ImportStatusEnum::Failed);
        $completed = $this->finishedSince($dayAgo, ImportStatusEnum::Completed);

        return [
            Stat::make('Виконується', number_format($running, thousands_separator: ' '))
                ->description('У черзі: ' . number_format($pending, thousands_separator: ' '))
                ->icon(Heroicon::OutlinedArrowPath)
                ->color($running + $pending > 0 ? 'info' : 'gray')
                ->url($this->logsUrl($running > 0 ? ImportStatusEnum::Running : ImportStatusEnum::Pending)),
            Stat::make('Помилки за добу', number_format($failed, thousands_separator: ' '))
                ->description($failed > 0 ? 'Переглянути в журналі' : 'Збоїв не було')
                ->icon(Heroicon::OutlinedExclamationTriangle)
                ->color($failed > 0 ? 'danger' : 'success')
                ->url($this->logsUrl(ImportStatusEnum::Failed)),
            Stat::make('Завершено за добу', number_format($completed, thousands_separator: ' '))
                ->icon(Heroicon::OutlinedCheckCircle)
                ->url($this->logsUrl(ImportStatusEnum::Completed)),
        ];
    }

    private function finishedSince(\DateTimeInterface $since, ImportStatusEnum $status): int
    {
        return ImportLog::query()
            ->where('status', $status)
            ->where('completed_at', '>=', $since)
            ->count();
    }

    private function logsUrl(ImportStatusEnum $status): string
    {
        return ImportLogResource::getUrl('index', ['filters' => ['status' => ['value' => $status->value]]]);
    }
}
