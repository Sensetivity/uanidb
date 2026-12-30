@use('App\Domain\AnimeDescriptions\Enums\DescriptionStatusEnum', 'Status')
@use('App\Domain\AnimeDescriptions\Enums\FactPartEnum')
@php
    $item = $this->current();
@endphp

@if ($returned > 0)
    <x-filament::callout color="info" icon="heroicon-o-arrow-uturn-left" heading="Повернуто на доопрацювання: {{ $returned }}"
                         description="Щоб отримати нові тексти, запустіть команду ще раз.">
        <x-slot name="footer">
            @include('filament.pages.anime-descriptions.command', ['command' => $this->command()])
        </x-slot>
    </x-filament::callout>
@endif

@if ($item === null)
    <x-filament::section heading="Немає текстів для перевірки">
        <p>Щойно агент закінчить перше аніме, його текст зʼявиться тут.</p>
    </x-filament::section>
@else
    @if ($this->inStatus(Status::InReview)->count() > 1)
        <div role="group" aria-label="Тексти на перевірці" style="display: flex; flex-wrap: wrap; gap: .5rem">
            @foreach ($this->inStatus(Status::InReview) as $waiting)
                <x-filament::button
                    wire:key="review-{{ $waiting->id }}"
                    wire:click="show({{ $waiting->id }})"
                    aria-pressed="{{ $waiting->is($item) ? 'true' : 'false' }}"
                    :color="$waiting->is($item) ? 'primary' : 'gray'"
                    size="sm"
                >
                    {{ $waiting->anime->title }}
                </x-filament::button>
            @endforeach
        </div>
    @endif

    <div wire:key="text-{{ $item->id }}" style="display: grid; gap: 1.5rem; align-items: start; grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr))">
        <x-filament::section :heading="$item->anime->title" :description="mb_strlen((string) $item->text) . ' знаків'">
            <div style="display: grid; gap: 1.5rem">
                <p style="white-space: pre-line; line-height: 1.7">{{ $item->text }}</p>

                @foreach ($this->problems($item) as $problem)
                    @if ($problem->applied)
                        <x-filament::callout color="success" icon="heroicon-o-check-circle" heading="Виправлено автоматично">
                            <x-slot name="description">
                                <div>«{{ $problem->quote }}» → «{{ $problem->replacement }}»</div>
                                <div>{{ $problem->comment }}</div>
                            </x-slot>
                        </x-filament::callout>
                        @continue
                    @endif

                    <x-filament::callout
                        :color="$problem->serious ? 'danger' : 'warning'"
                        icon="heroicon-o-exclamation-triangle"
                        :heading="$problem->type->getLabel() . ($problem->serious ? ' (серйозна проблема)' : '')"
                    >
                        <x-slot name="description">
                            @if ($problem->quote !== '')
                                <div>«{{ $problem->quote }}»</div>
                            @endif
                            <div>{{ $problem->comment }}</div>
                            @if ($problem->fix !== '')
                                <div>Порада: {{ $problem->fix }}</div>
                            @endif
                            @if ($this->isOutdated($problem, $item))
                                <div><em>стосується попередньої версії</em></div>
                            @endif
                        </x-slot>
                    </x-filament::callout>
                @endforeach

                <div style="display: flex; flex-wrap: wrap; gap: .75rem">
                    {{ ($this->approveAction)(['version' => $item->version()]) }}
                    {{ ($this->editAction)(['version' => $item->version()]) }}
                    {{ $this->returnAction }}
                    {{ $this->rejectAction }}
                </div>
            </div>
        </x-filament::section>

        <x-filament::section heading="На чому ґрунтується">
            <div style="display: grid; gap: 1.25rem">
                <ul style="list-style: disc; padding-inline-start: 1.25rem; display: grid; gap: .5rem">
                    @foreach ($item->facts ?? [] as $fact)
                        <li>
                            {{ $fact['text'] }}
                            @if (($fact['part'] ?? null) === FactPartEnum::Before->value)
                                <small style="opacity: .75">— передісторія</small>
                            @endif
                            <small style="opacity: .75">({{ collect($fact['sources'])->map(fn (int $number): string => $item->sources[$number - 1]['label'] ?? '?')->unique()->implode(', ') }})</small>
                        </li>
                    @endforeach
                </ul>

                @if (filled($item->names))
                    <div>
                        <strong>Імена й терміни</strong>
                        <ul style="list-style: disc; padding-inline-start: 1.25rem">
                            @foreach ($item->names as $name)
                                <li>
                                    {{ $name['use'] }}@if (filled($name['who'])): {{ $name['who'] }}@endif
                                    @if ($name['variants'] !== [])
                                        <small style="opacity: .75">(також: {{ implode(', ', $name['variants']) }})</small>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if (filled($item->conflicts))
                    <div>
                        <strong>Розбіжності між джерелами</strong>
                        <ul style="list-style: disc; padding-inline-start: 1.25rem">
                            @foreach ($item->conflicts as $conflict)
                                <li>{{ $conflict }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        </x-filament::section>
    </div>

    <x-filament::section heading="Повні тексти джерел ({{ count($item->sources) }})" collapsible collapsed wire:key="sources-{{ $item->id }}">
        <div style="display: grid; gap: 1.5rem">
            @foreach ($item->sources as $source)
                <div>
                    <strong>[{{ $loop->iteration }}] {{ $source['label'] }}</strong> ({{ $source['language'] }})
                    @if (\Illuminate\Support\Str::isUrl($source['url'] ?? '', ['http', 'https']))
                        <x-filament::link :href="$source['url']" target="_blank" rel="noopener noreferrer">Відкрити</x-filament::link>
                    @endif
                    <p style="white-space: pre-line">{{ $source['text'] }}</p>
                </div>
            @endforeach
        </div>
    </x-filament::section>
@endif
