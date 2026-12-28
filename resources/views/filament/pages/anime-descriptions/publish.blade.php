@use('App\Filament\Resources\Animes\AnimeResource')
@use('App\Domain\AnimeDescriptions\Enums\DescriptionStatusEnum', 'Status')
@php
    $new = $this->withoutSynopsis();
    $existing = $this->inStatus(Status::Approved)->diff($new);
    $published = $this->inStatus(Status::Published);
@endphp

@if ($new->isEmpty() && $existing->isEmpty())
    <x-filament::section heading="Немає схвалених описів">
        <p>{{ $this->isActive() || $this->inStatus(Status::InReview)->isNotEmpty() ? 'Спершу схваліть тексти на кроці «Перевірка».' : 'Партію завершено.' }}</p>
    </x-filament::section>
@endif

@if ($new->isNotEmpty())
    <x-filament::section heading="Готові до публікації">
        <div style="display: grid; gap: 1.5rem">
            @foreach ($new as $item)
                <div wire:key="new-{{ $item->id }}" style="display: grid; gap: .5rem">
                    <strong>{{ $item->anime->title }}</strong>
                    <p style="white-space: pre-line">{{ $item->text }}</p>
                    <div>{{ ($this->undoApprovalAction)(['description' => $item->id]) }}</div>
                </div>
            @endforeach
            <div>{{ $this->publishNewAction }}</div>
        </div>
    </x-filament::section>
@endif

@foreach ($existing as $item)
    <x-filament::section wire:key="existing-{{ $item->id }}" :heading="$item->anime->title" description="Аніме вже має опис. Порівняйте тексти.">
        <div style="display: grid; gap: 1.5rem">
            <div style="display: grid; gap: 1.5rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr))">
                <div>
                    <strong>Зараз на сайті</strong>
                    <p style="white-space: pre-line">{{ $item->anime->synopsis_uk }}</p>
                </div>
                <div>
                    <strong>Новий</strong>
                    <p style="white-space: pre-line">{{ $item->text }}</p>
                </div>
            </div>
            <div style="display: flex; flex-wrap: wrap; gap: .75rem">
                {{ ($this->replaceAction)(['description' => $item->id, 'hash' => $this->textHash((string) $item->anime->synopsis_uk)]) }}
                {{ ($this->undoApprovalAction)(['description' => $item->id]) }}
            </div>
        </div>
    </x-filament::section>
@endforeach

@if ($published->isNotEmpty())
    <x-filament::section heading="Опубліковано">
        <ul style="display: grid; gap: .5rem">
            @foreach ($published as $item)
                <li><x-filament::link :href="AnimeResource::getUrl('view', ['record' => $item->anime_id])">{{ $item->anime->title }}</x-filament::link></li>
            @endforeach
        </ul>
    </x-filament::section>
@endif
