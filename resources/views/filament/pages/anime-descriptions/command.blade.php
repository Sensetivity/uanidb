{{-- navigator.clipboard works only over HTTPS or on localhost, so there is a fallback. --}}
<div
    x-data="{
        copied: false,
        async copy() {
            const field = this.$refs.command;
            field.focus();
            field.select();
            try {
                await navigator.clipboard.writeText(field.value);
            } catch {
                document.execCommand('copy');
            }
            this.copied = true;
            setTimeout(() => this.copied = false, 2000);
        },
    }"
    style="display: flex; flex-wrap: wrap; align-items: center; gap: .75rem"
>
    <div style="flex: 1 1 16rem; max-width: 28rem">
        <x-filament::input.wrapper>
            <x-filament::input x-ref="command" type="text" readonly value="{{ $command }}" aria-label="Команда для Claude Code" style="font-family: monospace" />
        </x-filament::input.wrapper>
    </div>
    <x-filament::button x-on:click="copy()" icon="heroicon-o-clipboard-document" size="lg">
        <span x-text="copied ? 'Скопійовано' : 'Скопіювати'">Скопіювати</span>
    </x-filament::button>
</div>
