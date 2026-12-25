<?php

namespace App\Filament\Actions;

use App\Enums\CatalogIssueEnum;
use App\Enums\ImportSourceEnum;
use App\Filament\Resources\ImportLogs\ImportLogResource;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Throwable;

final class ImportRun
{
    public static function start(string $message, Closure $dispatch, ?CatalogIssueEnum $issue = null): void
    {
        $runId = (string) Str::uuid();
        $notification = Notification::make()
            ->duration(15000)
            ->actions([
                Action::make('progress')
                    ->label('Переглянути перебіг')
                    ->button()
                    ->url(ImportLogResource::getUrl('index', ['run' => $runId])),
            ]);

        try {
            Context::scope($dispatch, hidden: [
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

        $notification->title($message)->success()->send();
    }
}
