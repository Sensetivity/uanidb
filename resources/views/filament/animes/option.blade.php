<div style="display:flex;align-items:center;gap:.65rem;white-space:normal">
    @if ($anime->poster_url)
        <img src="{{ $anime->poster_url }}" alt="" width="34" height="48" loading="lazy" style="width:34px;height:48px;object-fit:cover;border-radius:5px">
    @endif
    <div>
        <strong>{{ $anime->title }}</strong>
        <div style="font-size:.8rem;opacity:.8">{{ $anime->type->getLabel() }} · {{ $anime->aired_from?->year ?? '—' }} · MAL {{ $anime->mal_id }}</div>
    </div>
</div>
