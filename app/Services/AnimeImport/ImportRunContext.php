<?php

namespace App\Services\AnimeImport;

use App\Domain\AnimeImport\Enums\ImportSourceEnum;
use Closure;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

final class ImportRunContext
{
    /**
     * @template T
     * @param Closure(): T $operation
     * @return T
     */
    public static function forCommand(string $command, Closure $operation): mixed
    {
        $origin = Context::getHidden('import_origin') ?? [];

        return Context::scope($operation, hidden: ['import_origin' => [
            ...$origin,
            'source' => ImportSourceEnum::Console->value,
            'command' => $command,
            'run_id' => self::id(),
        ]]);
    }

    public static function id(): string
    {
        return Context::getHidden('import_origin')['run_id'] ?? (string) Str::uuid();
    }

    /**
     * @param array<string, string> $details Further facts for the logs created by the operation
     */
    public static function within(string $runId, Closure $operation, array $details = []): void
    {
        $origin = Context::getHidden('import_origin') ?? [];
        Context::scope($operation, hidden: ['import_origin' => [...$origin, 'run_id' => $runId, ...$details]]);
    }
}
