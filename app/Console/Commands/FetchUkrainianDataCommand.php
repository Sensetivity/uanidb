<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\DisablesMemoryHogs;
use App\Domain\UkrainianData\Dto\FetchResult;
use App\Domain\UkrainianData\Dto\SourceRecord;
use App\Domain\UkrainianData\Enums\UkDataSourceEnum;
use App\Domain\UkrainianData\UkrainianDataService;
use Illuminate\Console\Command;
use InvalidArgumentException;

class FetchUkrainianDataCommand extends Command
{
    use DisablesMemoryHogs;

    protected $description = 'Collect Ukrainian anime titles, descriptions, episodes, dubs and subtitles into JSON files';
    protected $signature = 'uk-data:fetch
                            {source? : toloka, glassmoon or anitube; all sources by default}
                            {--query= : Collect only pages found by this title}
                            {--id=* : Collect only these pages (number, record ID or address)}
                            {--limit= : Maximum pages to download per source}
                            {--refresh : Download pages even when they have not changed}';

    public function handle(UkrainianDataService $service): int
    {
        $source = $this->argument('source');
        $expected = $source === null ? null : UkDataSourceEnum::tryFrom($source);
        $query = trim((string) $this->option('query')) ?: null;
        $limit = $this->option('limit');
        $ids = array_values(array_unique(array_filter($this->option('id'))));

        if ($source !== null && $expected === null) {
            return $this->reject('Unknown source. Use: ' . implode(', ', array_column(UkDataSourceEnum::cases(), 'value')));
        }

        if ($limit !== null && (! ctype_digit($limit) || (int) $limit < 1)) {
            return $this->reject('--limit must be a positive integer.');
        }

        if ($ids !== [] && $query !== null) {
            return $this->reject('Use either --id or --query.');
        }

        try {
            $idsBySource = [];

            foreach ($ids as $id) {
                $idsBySource[$service->sourceOf($id, $expected)->value][] = $id;
            }
        } catch (InvalidArgumentException $exception) {
            return $this->reject($exception->getMessage());
        }

        $this->disableMemoryHogs();
        $this->raiseMemoryLimit();

        $results = [];
        $sources = match (true) {
            $ids !== [] => array_map(UkDataSourceEnum::from(...), array_keys($idsBySource)),
            $expected !== null => [$expected],
            default => UkDataSourceEnum::cases(),
        };

        foreach ($sources as $current) {
            $result = $service->fetch(
                $current,
                $query,
                $idsBySource[$current->value] ?? [],
                $limit === null ? null : (int) $limit,
                (bool) $this->option('refresh'),
                fn (SourceRecord $record) => $this->line('  ' . $this->describe($record)),
            );
            $this->showResult($service, $result, $query !== null);
            $results[] = $result;
        }

        $report = $service->build($results);
        $this->info("Built {$report['anime']} anime file(s), " . count($report['review']) . ' warning(s) to review. See storage/app/uk-data/report.json');

        return array_any($results, static fn (FetchResult $result): bool => $result->stopped !== null) ? self::FAILURE : self::SUCCESS;
    }

    private function describe(SourceRecord $record): string
    {
        return "[{$record->id}] " . implode(' / ', [...$record->titlesUk, ...$record->titlesOriginal]);
    }

    private function reject(string $message): int
    {
        $this->error($message);

        return self::INVALID;
    }

    private function showResult(UkrainianDataService $service, FetchResult $result, bool $isSearch): void
    {
        $this->info("{$result->source->value}: {$result->downloaded} downloaded, {$result->unchanged} unchanged, " . count($result->errors) . ' failed');

        if ($isSearch) {
            foreach ($result->found as $id) {
                if ($record = $service->record($id)) {
                    $this->line("  found {$this->describe($record)} {$record->url}");
                }
            }
        }

        foreach ($result->errors as $error) {
            $this->warn(trim("  {$error['id']} {$error['message']}"));
        }

        if ($result->notice !== null) {
            $this->warn("  {$result->notice}");
        }

        if ($result->stopped !== null) {
            $this->error("  {$result->stopped}. The next run will continue.");
        }
    }
}
