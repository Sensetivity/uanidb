@use('App\Domain\AnimeDescriptions\Enums\DescriptionStatusEnum', 'Status')
<div @if ($this->isActive()) wire:poll.10s @endif style="display: grid; gap: 1.5rem">
    @if ($this->isInterrupted())
        <x-filament::callout color="warning" icon="heroicon-o-exclamation-triangle" heading="Схоже, роботу перервано"
                             description="Понад 15 хвилин немає змін. Запустіть команду ще раз: готове збережено, робота продовжиться з цього місця.">
            <x-slot name="footer">
                @include('filament.pages.anime-descriptions.command', ['command' => $this->command()])
            </x-slot>
        </x-filament::callout>
    @endif

    <x-filament::section heading="Аніме в партії" :description="$this->isActive() ? 'Стан оновлюється кожні 10 секунд.' : null">
        <div style="display: grid; gap: 1rem">
            @foreach ($this->descriptions as $item)
                <div wire:key="progress-{{ $item->id }}" style="display: flex; flex-wrap: wrap; align-items: center; gap: .5rem 1rem">
                    <div style="flex: 1 1 18rem">
                        <strong>{{ $item->anime->title }}</strong>
                        @if (filled($item->failure_reason))
                            <div>{{ $item->failure_reason }}</div>
                        @endif
                        @if ($item->status === Status::Returned)
                            <div>Зауваження: {{ $item->remark }}</div>
                        @endif
                    </div>
                    @if ($item->status === Status::InProgress && $item->stage)
                        <span>{{ $item->stage->getLabel() }}</span>
                    @endif
                    <x-filament::badge :color="$item->status->getColor()" :icon="$item->status->getIcon()">{{ $item->status->getLabel() }}</x-filament::badge>
                    @if (in_array($item->status, [Status::Queued, Status::InProgress, Status::Returned], true))
                        {{ ($this->removeAction)(['description' => $item->id]) }}
                    @endif
                </div>
            @endforeach
        </div>
    </x-filament::section>

    @if ($this->inStatus(Status::InReview)->isNotEmpty())
        <div>
            <x-filament::button wire:click="$set('step', 'review')">Перевірити готові ({{ $this->inStatus(Status::InReview)->count() }})</x-filament::button>
        </div>
    @endif
</div>
