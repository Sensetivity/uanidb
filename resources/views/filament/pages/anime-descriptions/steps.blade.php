<div role="group" aria-label="Кроки"
     style="display: grid; gap: .75rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 11rem), 1fr))">
    @foreach (\App\Filament\Resources\AnimeDescriptionBatches\WizardStepEnum::displayOrder() as $item)
        @php
            $active = $item === $current;
            $available = $active || ($hasBatch && $item !== \App\Filament\Resources\AnimeDescriptionBatches\WizardStepEnum::Select);
        @endphp
        <x-filament::button
            wire:key="step-{{ $item->value }}"
            wire:click="$set('step', '{{ $item->value }}')"
            aria-pressed="{{ $active ? 'true' : 'false' }}"
            :color="$active ? 'primary' : 'gray'"
            :icon="$item->getIcon()"
            :disabled="! $available"
            size="lg"
            style="justify-content: start; min-height: 3.25rem"
        >
            {{ $item->getLabel() }}
        </x-filament::button>
    @endforeach
</div>
