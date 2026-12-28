<x-filament-panels::page>
    @php
        $counts = $this->issueCounts();
    @endphp

    <div role="group" aria-label="Категорії якості каталогу"
         style="display: grid; gap: .75rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, max(16rem, 30%)), 1fr))">
        @foreach (\App\Domain\Catalog\Enums\CatalogIssueEnum::displayOrder() as $category)
            @php
                $active = $this->currentIssue() === $category;
            @endphp
            <x-filament::button
                wire:key="quality-{{ $category->value }}"
                wire:click="$set('issue', '{{ $category->value }}')"
                aria-pressed="{{ $active ? 'true' : 'false' }}"
                :color="$active ? 'primary' : 'gray'"
                :badge="$counts[$category->value]"
                :badge-color="$active ? 'gray' : $category->badgeColor()"
                :icon="$category->icon()"
                size="lg"
                style="justify-content: start; min-height: 3.5rem"
            >
                {{ $category->label() }}
            </x-filament::button>
        @endforeach
    </div>

    {{ $this->table }}
</x-filament-panels::page>
