@php
    use App\Domain\AnimeDescriptions\Enums\DescriptionStatusEnum as Status;
    use App\Filament\Resources\AnimeDescriptionBatches\WizardStepEnum as Step;

    $step = Step::from($this->step);
    $returned = $this->inStatus(Status::Returned)->count();
@endphp

<x-filament-panels::page>
    @include('filament.pages.anime-descriptions.steps', ['current' => $step, 'hasBatch' => true])

    @if ($step === Step::Task)
        @include('filament.pages.anime-descriptions.task')
    @elseif ($step === Step::Progress)
        @include('filament.pages.anime-descriptions.progress')
    @elseif ($step === Step::Review)
        @include('filament.pages.anime-descriptions.review')
    @else
        @include('filament.pages.anime-descriptions.publish')
    @endif
</x-filament-panels::page>
