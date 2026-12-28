<x-filament::section heading="Передайте партію в Claude Code">
    @if ($this->isActive())
        <div style="display: grid; gap: 1rem">
            <ol style="list-style: decimal; padding-inline-start: 1.25rem; display: grid; gap: .25rem">
                <li>Відкрийте Claude Code у папці проєкту.</li>
                <li>Вставте команду й натисніть Enter.</li>
                <li>Поверніться на крок «Виконання», щоб бачити, що готово.</li>
            </ol>
            @include('filament.pages.anime-descriptions.command', ['command' => $this->command()])
            <p>Сторінку можна закрити: партія збережена. Якщо роботу перервано, запустіть ту саму команду ще раз.</p>
            <div>
                <x-filament::button color="gray" wire:click="$set('step', 'progress')">До виконання</x-filament::button>
            </div>
        </div>
    @else
        <p>У цій партії більше нічого писати.</p>
    @endif
</x-filament::section>
