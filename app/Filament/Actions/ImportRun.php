<?php

namespace App\Filament\Actions;

use App\Domain\AnimeImport\Enums\ImportSourceEnum;
use App\Domain\Catalog\Enums\CatalogIssueEnum;
use App\Filament\Resources\ImportLogs\ImportLogResource;
use App\Services\AnimeImport\ImportRunContext;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Context;
use Throwable;

final class ImportRun
{
    public static function start(string $message, Closure $dispatch, ?CatalogIssueEnum $issue = null, ?int $requested = null): void
    {
        $runId = ImportRunContext::id();
        $notification = Notification::make()
            ->duration(15000)
            ->actions([
                Action::make('progress')
                    ->label('Переглянути перебіг')
                    ->button()
                    ->url(ImportLogResource::getUrl('index', ['run' => $runId])),
            ]);

        try {
            $queued = Context::scope($dispatch, hidden: [
                'import_origin' => array_filter([
                    'source' => ImportSourceEnum::Admin->value,
                    'run_id' => $runId,
                    'catalog_issue' => $issue?->value,
                ]),
            ]);
        } catch (Throwable $exception) {
            report($exception);
            $notification->title('Не всі завдання вдалося запустити')->danger()->persistent()->send();

            return;
        }

        if ($requested !== null && is_int($queued) && $queued < $requested) {
            $skipped = $requested - $queued;
            $notification->title("Поставлено в чергу — {$queued}. Пропущено — {$skipped}.")
                ->body($issue
                    ? 'Пропущені картки вже обробляються або більше не відповідають умовам оновлення.'
                    : 'Для пропущених карток імпорт уже в черзі або виконується. Параметри першого запуску збережено.')
                ->warning();
            if ($queued === 0) {
                $notification->actions([]);
            }
            $notification->send();

            return;
        }

        $notification->title($message)->success()->send();
    }
}
