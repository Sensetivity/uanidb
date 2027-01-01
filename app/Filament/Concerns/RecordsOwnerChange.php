<?php

namespace App\Filament\Concerns;

use Filament\Actions\Action;

/**
 * For tabs: a change in a tab is also a change of the record it belongs to.
 */
trait RecordsOwnerChange
{
    protected function afterActionCalled(Action $action): void
    {
        parent::afterActionCalled($action);

        $this->getOwnerRecord()->touchQuietly();
        $this->dispatch('record-changed');
    }
}
