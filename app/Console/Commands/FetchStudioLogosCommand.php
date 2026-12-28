<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\DisablesMemoryHogs;
use App\Services\AnimeApi\MalStudioLogo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Jikan\MyAnimeList\MalClient;
use Jikan\Request\Producer\ProducerRequest;
use Throwable;

class FetchStudioLogosCommand extends Command
{
    use DisablesMemoryHogs;

    private const SAVE_EVERY = 50;

    protected $description = 'Fetch studio logos from MyAnimeList and update studios.json';
    protected $signature = 'studios:fetch-logos
        {--delay=400 : Delay between requests in ms}
        {--skip-existing : Skip studios that already have source_logo_url}';

    public function handle(MalClient $client): int
    {
        $path = storage_path('app/dump/studios.json');

        if (! File::exists($path)) {
            $this->error('studios.json not found.');

            return self::FAILURE;
        }

        $studios = json_decode(File::get($path), true);
        if (! is_array($studios)) {
            $this->error('studios.json is not valid: ' . json_last_error_msg());

            return self::FAILURE;
        }

        $this->disableMemoryHogs();

        $delay = (int) $this->option('delay');
        $skipExisting = (bool) $this->option('skip-existing');
        $updated = 0;
        $skipped = 0;
        $failed = 0;
        $requested = 0;
        $rateLimited = false;

        $bar = $this->output->createProgressBar(count($studios));
        $bar->start();

        foreach ($studios as $index => $studio) {
            $hasLogo = MalStudioLogo::realUrl($studio['source_logo_url'] ?? null) !== null;
            if (! $hasLogo) {
                unset($studios[$index]['source_logo_url']);
            }

            if ($skipExisting && $hasLogo) {
                $skipped++;
                $bar->advance();

                continue;
            }

            $malId = (int) $studio['id'];

            try {
                usleep($delay * 1000);

                $producer = $client->getProducer(new ProducerRequest($malId));
                $imageUrl = MalStudioLogo::realUrl($producer->getImages()->getJpg()->getImageUrl());
                if ($imageUrl !== null) {
                    $studios[$index]['source_logo_url'] = $imageUrl;
                    $updated++;
                }
            } catch (Throwable $e) {
                $failed++;
                Log::warning("Failed to fetch logo for studio {$malId}: {$e->getMessage()}");

                if ($e->getCode() === 429) {
                    $rateLimited = true;

                    break;
                }
            }

            $bar->advance();

            // A long run can be interrupted, so keep what is already fetched.
            if (++$requested % self::SAVE_EVERY === 0) {
                $this->save($path, $studios);
            }
        }

        $this->save($path, $studios);
        $this->newLine(2);
        $this->info("Done: {$updated} logos fetched, {$skipped} skipped, {$failed} failed.");

        if ($rateLimited) {
            $this->error('Stopped: MyAnimeList limits requests. Continue later with --skip-existing.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /** @param array<int, array<string, mixed>> $studios */
    private function save(string $path, array $studios): void
    {
        File::replace($path, json_encode(
            array_values($studios),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ));
    }
}
