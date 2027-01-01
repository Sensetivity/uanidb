<?php

namespace App\Filament\Concerns;

use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * For actions that change the record in the queue: an open edit form would save the old values over the new ones.
 */
trait LeavesEditForm
{
    protected function leaveEditForm(string $effect): static
    {
        return $this
            ->requiresConfirmation()
            ->modalHeading('Оновити з MAL?')
            ->modalDescription("{$effect} Незбережені зміни у формі пропадуть.")
            ->modalSubmitActionLabel('Оновити')
            ->after(static fn (EditRecord $livewire, Model $record) => $livewire->redirect($livewire::getResource()::getUrl('view', ['record' => $record])));
    }
}
