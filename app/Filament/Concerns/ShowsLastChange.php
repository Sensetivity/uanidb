<?php

namespace App\Filament\Concerns;

use Carbon\CarbonInterface;
use Filament\Support\Facades\FilamentTimezone;
use Livewire\Attributes\On;

/**
 * For the page of one record: shows under the title when the record was last changed.
 */
trait ShowsLastChange
{
    public function getSubheading(): ?string
    {
        $changedAt = $this->getRecord()->getAttribute('updated_at');

        return $changedAt instanceof CarbonInterface
            ? 'Остання зміна: ' . $changedAt->copy()->timezone(FilamentTimezone::get())->format('d.m.Y H:i')
            : null;
    }

    /**
     * A tab is a separate component, so it asks the page to show the new time.
     */
    #[On('record-changed')]
    public function refreshLastChange(): void
    {
        $this->getRecord()->refresh();
    }
}
