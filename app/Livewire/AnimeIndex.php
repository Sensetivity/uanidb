<?php

namespace App\Livewire;

use App\Domain\Catalog\Dto\AnimeFilterDto;
use App\Domain\Catalog\Enums\AnimeSortEnum;
use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Services\AnimeService;
use App\Models\Genre;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class AnimeIndex extends Component
{
    use WithPagination;

    #[Url(as: 'genre')]
    public string $genre = '';

    #[Url(as: 'score')]
    public string $score = '';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'sort')]
    public string $sort = '';

    #[Url(as: 'status')]
    public string $status = '';

    #[Url(as: 'type')]
    public string $type = '';

    #[Url(as: 'view')]
    public string $view = 'grid';

    #[Url(as: 'year_from')]
    public string $yearFrom = '';

    #[Url(as: 'year_to')]
    public string $yearTo = '';

    public function mount(): void
    {
        if ($this->sort !== '') {
            $this->sort = AnimeSortEnum::fromQuery($this->sort)->value;
        }

        $legacyYear = request()->query('year');
        if ($this->yearFrom === '' && is_string($legacyYear) && ctype_digit($legacyYear)) {
            $this->yearFrom = $legacyYear;
        }
    }

    public function render(AnimeService $animeService): View
    {
        $filterDto = AnimeFilterDto::fromQueryString([
            'q' => $this->search,
            'type' => $this->type,
            'status' => $this->status,
            'genre' => $this->genre,
            'year_from' => $this->yearFrom,
            'year_to' => $this->yearTo,
            'score' => $this->score,
            'sort' => $this->sort,
        ]);

        $animes = $animeService->getByFilters($filterDto, 24);
        $genres = Genre::query()->orderBy('name')->get();

        return view('livewire.anime-index', [
            'animes' => $animes,
            'genres' => $genres,
            'sortEnum' => $filterDto->sort,
            'typeOptions' => array_filter(
                AnimeTypeEnum::cases(),
                fn (AnimeTypeEnum $t): bool => $t !== AnimeTypeEnum::UNKNOWN,
            ),
            'statusOptions' => AnimeStatusEnum::cases(),
            'sortOptions' => AnimeSortEnum::cases(),
            'hasFilters' => $filterDto->hasFilters(),
        ])->layout('components.layouts.app', [
            'title' => 'Каталог аніме - УкрАніме',
            'activeNav' => 'anime',
        ]);
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'type', 'status', 'genre', 'yearFrom', 'yearTo', 'score', 'sort']);
        $this->resetPage();
    }

    public function toggleGenre(string $slug): void
    {
        $this->genre = $this->toggleCommaSeparated($this->genre, $slug);
        $this->resetPage();
    }

    public function toggleStatus(string $slug): void
    {
        $this->status = $this->toggleCommaSeparated($this->status, $slug);
        $this->resetPage();
    }

    public function toggleType(string $slug): void
    {
        $this->type = $this->toggleCommaSeparated($this->type, $slug);
        $this->resetPage();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'type', 'status', 'genre', 'yearFrom', 'yearTo', 'score', 'sort'], true)) {
            $this->resetPage();
        }
    }

    private function toggleCommaSeparated(string $current, string $value): string
    {
        $items = collect(explode(',', $current))->filter()->uniqueStrict();

        return $items->containsStrict($value)
            ? $items->reject(fn (string $slug): bool => $slug === $value)->implode(',')
            : $items->concat([$value])->implode(',');
    }
}
