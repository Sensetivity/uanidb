<x-filament-panels::page>
    @include('filament.pages.anime-descriptions.steps', ['current' => \App\Filament\Resources\AnimeDescriptionBatches\WizardStepEnum::Select, 'hasBatch' => false])

    {{ $this->table }}
</x-filament-panels::page>
