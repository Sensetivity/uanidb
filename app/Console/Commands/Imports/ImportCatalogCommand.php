<?php

namespace App\Console\Commands\Imports;

use App\Console\Commands\Concerns\DisablesMemoryHogs;
use App\Domain\AnimeImport\Actions\ImportCatalogEntryAction;
use App\Domain\AnimeImport\Actions\ImportCatalogUkrainianTitlesAction;
use App\Domain\AnimeImport\Dto\CatalogEntryDto;
use App\Domain\AnimeImport\Enums\CatalogEntryResultEnum;
use App\Domain\AnimeImport\OfflineCatalog\OfflineCatalogReader;
use App\Models\Anime;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ImportCatalogCommand extends Command
{
    use DisablesMemoryHogs;

    private const int PROGRESS_STEP = 5000;

    /**
     * Results that a person has to look through.
     */
    private const array REPORTED = [
        CatalogEntryResultEnum::SeveralMalIds,
        CatalogEntryResultEnum::HentaiInCatalog,
        CatalogEntryResultEnum::Deleted,
        CatalogEntryResultEnum::UnknownStatus,
    ];

    private const string TITLES = 'anidb/titles-uk.json';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Add anime from the anime-offline-database file and fill what known anime lack';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'import:catalog
        {--dry-run : Show the result without saving}
        {--limit= : Stop after this many new anime}
        {--path=offline-database/anime-offline-database.jsonl : File inside storage/app}';

    /**
     * Execute the console command.
     */
    public function handle(
        OfflineCatalogReader $reader,
        ImportCatalogEntryAction $importEntry,
        ImportCatalogUkrainianTitlesAction $importTitles,
    ): int {
        $limit = $this->option('limit');
        if ($limit !== null && (! ctype_digit($limit) || (int) $limit < 1)) {
            $this->error('--limit must be a positive integer.');

            return self::INVALID;
        }

        $path = Storage::disk('local')->path((string) $this->option('path'));
        $titlesPath = Storage::disk('local')->path(self::TITLES);
        foreach ([$path, $titlesPath] as $file) {
            if (! is_file($file)) {
                $this->error("Cannot read {$file}");

                return self::FAILURE;
            }
        }

        $this->disableMemoryHogs();
        $dryRun = (bool) $this->option('dry-run');
        $this->info('Highest anime ID before the import: ' . (int) Anime::query()->withTrashed()->max('id'));

        $counts = array_fill_keys(array_column(CatalogEntryResultEnum::cases(), 'value'), 0);
        $report = [
            ...array_fill_keys(array_column(self::REPORTED, 'value'), []),
            'errors' => [],
            'ukrainian_title_candidates' => [],
        ];
        $knownTitles = array_flip(array_map(mb_strtolower(...), array_merge(...array_column(File::json($titlesPath, JSON_THROW_ON_ERROR), 'titles'))));

        $hentai = [];
        $isLimitReached = false;

        foreach ($reader->read($path) as $line => $entry) {
            if ($entry instanceof CatalogEntryDto && $entry->isHentai) {
                $hentai += array_fill_keys($entry->malIds, true);
            }
            // The rest of the file is still read: titles below must not be added to hentai.
            if ($isLimitReached) {
                continue;
            }
            if ($line % self::PROGRESS_STEP === 0) {
                $this->line("Read {$line} lines...");
            }

            try {
                if (is_string($entry)) {
                    $report['errors'][] = ['line' => $line, 'message' => $entry];

                    continue;
                }

                $result = $importEntry->handle($entry, $dryRun);
            } catch (Throwable $error) {
                $report['errors'][] = ['line' => $line, 'message' => $error->getMessage()];

                continue;
            }

            $counts[$result->value]++;
            if (in_array($result, self::REPORTED, true)) {
                $report[$result->value][] = ['line' => $line, 'mal_ids' => $entry->malIds, 'title' => $entry->title];
            }
            if (in_array($result, [CatalogEntryResultEnum::Created, CatalogEntryResultEnum::Updated, CatalogEntryResultEnum::Unchanged], true)) {
                array_push($report['ukrainian_title_candidates'], ...$this->titleCandidates($entry, $knownTitles));
            }

            $isLimitReached = $limit !== null && $counts[CatalogEntryResultEnum::Created->value] >= (int) $limit;
        }

        $addedTitles = $importTitles->handle($titlesPath, $dryRun, $hentai);
        $reportPath = dirname($path) . '/report.json';
        File::put($reportPath, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));

        foreach ([...$counts, 'errors' => count($report['errors'])] as $name => $count) {
            $this->line("{$name}: {$count}");
        }
        $this->line("Ukrainian titles added: {$addedTitles}");
        $this->line("Report: {$reportPath}");
        if ($dryRun) {
            $this->warn('Nothing was saved: this was a dry run.');
        }

        return $report['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Synonyms that look Ukrainian and are not in the collected list. The file does not name their language.
     *
     * @param array<string, int> $knownTitles Titles in lower case as keys
     * @return list<array{mal_id: int, title: string, candidate: string}>
     */
    private function titleCandidates(CatalogEntryDto $entry, array $knownTitles): array
    {
        $candidates = [];
        foreach ($entry->synonyms as $synonym) {
            $isUkrainian = preg_match('/[ґєїі]/iu', $synonym) === 1 && preg_match('/[ўыэёъәғқңөұүһ]/iu', $synonym) === 0;
            if ($isUkrainian && ! isset($knownTitles[mb_strtolower($synonym)])) {
                $candidates[] = ['mal_id' => $entry->malIds[0], 'title' => $entry->title, 'candidate' => $synonym];
            }
        }

        return $candidates;
    }
}
