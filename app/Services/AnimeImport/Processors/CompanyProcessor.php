<?php

namespace App\Services\AnimeImport\Processors;

use App\Domain\AnimeImport\Dto\AnimeFullDto;
use App\Domain\AnimeImport\Dto\MalEntryDto;
use App\Models\Anime;
use App\Models\Studio;

class CompanyProcessor implements RelationProcessor
{
    public function sync(Anime $anime, AnimeFullDto $dto): void
    {
        $this->attachCompanies($anime, $dto->anime->studios, 'studios', [
            'role' => 'studio',
            'is_main' => true,
        ]);

        $this->attachCompanies($anime, $dto->anime->producers, 'producers', [
            'role' => 'producer',
        ]);

        $this->attachCompanies($anime, $dto->anime->licensors, 'licensors', [
            'region' => 'global',
        ]);
    }

    /**
     * @param array<MalEntryDto> $companies
     * @param array<string, mixed> $pivotDefaults
     */
    private function attachCompanies(Anime $anime, array $companies, string $relation, array $pivotDefaults = []): void
    {
        $validCompanies = collect($companies)
            ->filter(static fn (MalEntryDto $entry): bool => $entry->malId > 0 && trim($entry->name) !== '')
            ->values();

        if ($validCompanies->isEmpty()) {
            return;
        }

        $anime->{$relation}()->sync($validCompanies->mapWithKeys(fn (MalEntryDto $entry, int $index): array => [
            $this->findOrCreateCompany($entry)->id => [
                'order' => $index,
                ...$pivotDefaults,
                ...(isset($pivotDefaults['is_main']) ? ['is_main' => $index === 0] : []),
            ],
        ])->all());
    }

    private function findOrCreateCompany(MalEntryDto $entry): Studio
    {
        $company = Studio::query()->withTrashed()->firstOrCreate(
            ['mal_id' => $entry->malId],
            ['name' => $entry->name],
        );

        if ($company->trashed()) {
            $company->name = $entry->name;
            $company->restore();
        }

        return $company;
    }
}
