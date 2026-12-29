@use(App\Domain\Catalog\Enums\AnimeRelationEnum)
@use(App\Filament\Resources\Animes\AnimeResource)
@use(Filament\Support\Icons\Heroicon)

@php($isDiagram = isset($parts))

<div class="anime-links">
    <div class="anime-links__modes" role="group" aria-label="Вигляд пов’язаних аніме">
        <x-filament::button
            :icon="Heroicon::OutlinedArrowsRightLeft"
            :color="$isDiagram ? 'gray' : 'primary'"
            aria-pressed="{{ $isDiagram ? 'false' : 'true' }}"
            wire:click="$set('showRelationDiagram', false)"
            wire:loading.attr="disabled"
        >Хронологія</x-filament::button>
        <x-filament::button
            :icon="Heroicon::OutlinedShare"
            :color="$isDiagram ? 'primary' : 'gray'"
            aria-pressed="{{ $isDiagram ? 'true' : 'false' }}"
            wire:click="$set('showRelationDiagram', true)"
            wire:loading.attr="disabled"
        >Діаграма</x-filament::button>
    </div>

    @if (! $total)
        <p>Пов’язаних аніме ще немає.</p>
    @elseif ($isDiagram)
        @include('filament.animes.diagram', ['root' => $getRecord()])
    @else
        @if ($timeline)
            <div class="anime-links__timeline">
                @foreach ($timeline as $anime)
                    @if (! $loop->first)
                        <x-filament::icon :icon="Heroicon::OutlinedArrowLongRight" class="anime-links__arrow" />
                    @endif
                    @php($current = $anime->is($getRecord()))
                    <a @if (! $current) href="{{ AnimeResource::getUrl('view', ['record' => $anime]) }}" @else aria-current="page" @endif
                       class="anime-links__card">
                        @if ($anime->poster_url)
                            <img src="{{ $anime->poster_url }}" width="60" height="88" alt="" loading="lazy">
                        @else
                            <div class="anime-links__placeholder"><x-filament::icon :icon="Heroicon::OutlinedFilm" /></div>
                        @endif
                        <div class="anime-links__caption">
                            @php($relation = $current ? null : AnimeRelationEnum::from($anime->pivot->relation_type))
                            <x-filament::badge :color="$relation?->getColor() ?? 'primary'">
                                {{ $relation?->getLabel() ?? 'Поточне аніме' }}
                            </x-filament::badge>
                            <strong title="{{ $anime->title }}">{{ $anime->title }}</strong>
                            <small>{{ $anime->type->getLabel() }} · {{ $anime->aired_from?->year ?? '—' }}</small>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif

        @if ($others)
            <div class="anime-links__list">
                @foreach ($others as $anime)
                    <a class="anime-links__row" href="{{ AnimeResource::getUrl('view', ['record' => $anime]) }}">
                        @include('filament.animes.option', ['anime' => $anime])
                        @php($relation = AnimeRelationEnum::from($anime->pivot->relation_type))
                        <x-filament::badge :color="$relation->getColor()">{{ $relation->getLabel() }}</x-filament::badge>
                    </a>
                @endforeach
            </div>
        @endif
    @endif
</div>

@once
    <style>
        .anime-links { display:grid; grid-template-columns:minmax(0, 1fr); gap:1rem; font-size:.9rem; overflow-wrap:anywhere; container-type:inline-size }
        .anime-links__modes { display:flex; gap:.5rem; flex-wrap:wrap; align-items:center }
        .anime-links__timeline, .anime-links__row { display:flex; align-items:center; gap:1rem }
        .anime-links__timeline { justify-content:center; gap:.65rem }
        .anime-links__list { display:grid; grid-template-columns:repeat(2, minmax(0, 1fr)); column-gap:2rem }
        .anime-links__row { justify-content:space-between; gap:.5rem; border-top:1px solid #8883; padding:.6rem 0 }
        .anime-links__row img { flex:none }
        @container (max-width: 58rem) {
            .anime-links__list { grid-template-columns:minmax(0, 1fr) }
        }
        @container (max-width: 28rem) {
            .anime-links__row { flex-direction:column; align-items:start; gap:.25rem }
            .anime-links__row:has(img) > .fi-badge { margin-left:calc(34px + .65rem) }
        }
        .anime-links__arrow { flex:none; width:1.25rem; height:1.25rem; opacity:.55 }
        .anime-links__card {
            display:flex; align-items:center; gap:.8rem; flex:1; min-width:0; max-width:24rem; align-self:stretch;
            padding:.65rem; border:1px solid #8884; border-radius:.75rem
        }
        .anime-links__card[aria-current] { background:color-mix(in srgb, var(--primary-500, #f59e0b) 6%, transparent) }
        .anime-links__card[aria-current], .anime-links__card:any-link:hover { border-color:var(--primary-500, #f59e0b) }
        .anime-links__row:hover strong, .anime-links__card:any-link:hover strong { text-decoration:underline }
        .anime-links__card img, .anime-links__placeholder { width:3.75rem; height:5.5rem; flex:none; border-radius:.45rem; object-fit:cover }
        .anime-links__placeholder { display:grid; place-items:center; background:#8881 }
        .anime-links__caption { display:grid; justify-items:start; min-width:0; gap:.3rem; line-height:1.3 }
        .anime-links__caption strong { display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; font-weight:600 }
        .anime-links__caption small { opacity:.72; font-size:.8rem }
        @container (max-width: 49rem) {
            .anime-links__timeline { flex-direction:column; gap:.2rem }
            .anime-links__card { max-width:none; padding:.55rem }
            .anime-links__card img, .anime-links__placeholder { width:3rem; height:4.375rem }
            .anime-links__arrow { transform:rotate(90deg) }
        }
    </style>
@endonce
