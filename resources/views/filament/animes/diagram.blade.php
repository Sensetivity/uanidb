@use(App\Domain\Catalog\Enums\AnimeRelationEnum)
@use(App\Filament\Resources\Animes\AnimeResource)
@use(Filament\Support\Icons\Heroicon)

<div class="anime-diagram">
    @if (count($parts) > 1)
        <div class="anime-diagram__heading">
            <strong>Основна лінія</strong>
            <span>Згори вниз за зв’язками «Передісторія» та «Продовження»</span>
        </div>
    @endif

    <ol>
        @foreach ($parts as ['anime' => $part, 'extras' => $extras, 'branching' => $branching])
            @php($current = $part->is($root))
            <li class="anime-diagram__step" data-part="{{ $part->id }}" wire:key="anime-step-{{ $part->id }}">
                <span class="anime-diagram__number" aria-hidden="true">{{ $loop->iteration }}</span>
                <a class="anime-diagram__part"
                   @if ($current) aria-current="page" @else href="{{ AnimeResource::getUrl('view', ['record' => $part, 'diagram' => 1]) }}#anime-links" @endif>
                    @if ($part->poster_url)
                        <img src="{{ $part->poster_url }}" width="38" height="54" alt="" loading="lazy">
                    @else
                        <span class="anime-diagram__poster"><x-filament::icon :icon="Heroicon::OutlinedFilm" /></span>
                    @endif
                    <span>
                        <strong>{{ $part->title }}</strong>
                        <span class="anime-diagram__meta">
                            {{ $part->aired_from?->year ?? '—' }} · {{ $part->type->getLabel() }}
                            @if ($current)
                                <x-filament::badge color="primary">Поточне аніме</x-filament::badge>
                            @endif
                        </span>
                    </span>
                </a>

                @if ($extras)
                    <details class="anime-diagram__extras" @if ($branching || count($parts) === 1) open @endif>
                        <summary>
                            <x-filament::icon :icon="Heroicon::OutlinedChevronRight" />
                            <span>
                                @foreach ($extras as $type => $group)
                                    @php($relation = AnimeRelationEnum::from($type))
                                    <x-filament::badge :color="$relation->getColor()">
                                        {{ $relation->getLabel() }} · {{ count($group) }}
                                    </x-filament::badge>
                                @endforeach
                            </span>
                        </summary>
                        @foreach ($extras as $type => $group)
                            <div class="anime-diagram__group">
                                <strong>{{ AnimeRelationEnum::from($type)->getLabel() }}</strong>
                                @foreach ($group as $extra)
                                    <a href="{{ AnimeResource::getUrl('view', ['record' => $extra, 'diagram' => 1]) }}#anime-links">
                                        @include('filament.animes.option', ['anime' => $extra])
                                    </a>
                                @endforeach
                            </div>
                        @endforeach
                    </details>
                @endif
            </li>
        @endforeach
    </ol>
</div>

@once
    <style>
        .anime-diagram { --line:#8887; --accent:var(--primary-500, #f59e0b); line-height:1.35 }
        .anime-diagram__heading { display:flex; gap:.25rem 1rem; align-items:baseline; flex-wrap:wrap; margin-bottom:.85rem }
        .anime-diagram__heading span, .anime-diagram__meta { font-size:.8rem; opacity:.8 }
        .anime-diagram__step {
            position:relative; display:grid; align-items:start; grid-template-columns:2rem minmax(0, 1.25fr) minmax(0, 1fr);
            column-gap:.75rem; padding-bottom:1rem
        }
        .anime-diagram__step:last-child { padding-bottom:0 }
        .anime-diagram__number {
            margin-top:1.15rem; border:1px solid var(--line); border-radius:50%; width:2rem; height:2rem;
            display:grid; place-items:center; font-weight:600; font-variant-numeric:tabular-nums
        }
        .anime-diagram__step:not(:last-child)::before, .anime-diagram__step:not(:last-child)::after {
            content:""; position:absolute; left:1rem; bottom:-.8rem; border-left:2px solid var(--line)
        }
        .anime-diagram__step:not(:last-child)::before { top:3.35rem; transform:translateX(-50%) }
        .anime-diagram__step:not(:last-child)::after {
            width:.55rem; height:.55rem; border-bottom:2px solid var(--line); transform:translateX(-50%) rotate(-45deg)
        }
        .anime-diagram__part {
            display:flex; align-items:center; gap:.75rem; min-height:4.4rem; padding:.45rem .65rem;
            border:1px solid #8884; border-radius:.7rem
        }
        .anime-diagram__part img, .anime-diagram__poster { flex:none; width:38px; height:54px; border-radius:.35rem; object-fit:cover }
        .anime-diagram__poster { display:grid; place-items:center; background:#8881 }
        .anime-diagram__part strong { font-weight:600 }
        .anime-diagram__meta { display:flex; gap:.25rem .6rem; align-items:center; flex-wrap:wrap; margin-top:.2rem }
        .anime-diagram__part[aria-current], .anime-diagram__step:has([aria-current]) .anime-diagram__number {
            border-color:var(--accent); background:color-mix(in srgb, var(--accent) 9%, transparent)
        }
        .anime-diagram__part:any-link:hover { border-color:var(--accent) }
        .anime-diagram a:any-link:hover strong { text-decoration:underline }
        .anime-diagram__extras { position:relative; margin:.8rem 0 0 1rem; font-size:.8rem }
        .anime-diagram__extras::before {
            content:""; position:absolute; top:1.4rem; right:100%; width:1.75rem; border-top:1px dashed var(--line)
        }
        .anime-diagram__extras summary {
            cursor:pointer; list-style:none; display:flex; gap:.55rem; align-items:center;
            background:#8881; border-radius:.5rem; min-height:2.8rem; padding:.5rem .7rem
        }
        .anime-diagram__extras summary::-webkit-details-marker { display:none }
        .anime-diagram__extras summary:hover { background:#8882 }
        .anime-diagram__extras summary > span { display:flex; flex-wrap:wrap; gap:.35rem; min-width:0 }
        .anime-diagram__extras .fi-badge { white-space:normal; font-variant-numeric:tabular-nums }
        .anime-diagram__extras summary svg { flex:none; width:1rem; height:1rem }
        .anime-diagram__extras:open summary svg { transform:rotate(90deg) }
        .anime-diagram__group { margin:.65rem 0 0 1.2rem; padding-left:.85rem; border-left:1px solid var(--line) }
        .anime-diagram__group > strong { opacity:.75; font-weight:500 }
        .anime-diagram__group > a { display:block; padding:.35rem 0 }
        .anime-diagram__group img { flex:none }
        @container (max-width: 48rem) {
            .anime-diagram__step { grid-template-columns:2rem minmax(0, 1fr); column-gap:.5rem }
            .anime-diagram__extras { grid-column:2; margin:.65rem 0 0 }
            .anime-diagram__extras::before { top:-.65rem; left:1.2rem; height:.65rem; border:0; border-left:1px dashed var(--line) }
        }
    </style>
@endonce
