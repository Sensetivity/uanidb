<?php

namespace App\Filament\Concerns;

use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;

trait CountsRelationTabs
{
    /**
     * @param array<string|int> $except
     * @return array<string|int, Tab>
     */
    #[Unexposed]
    public function getRelationManagerTabComponents(array $except = []): array
    {
        $tabs = parent::getRelationManagerTabComponents($except);
        $relations = [];
        foreach ($this->getCachedRelationManagers() as $key => $manager) {
            if (isset($tabs[$key]) && is_string($manager)) {
                $relations[$key] = $manager::getRelationshipName();
            }
        }

        if ($relations === []) {
            return $tabs;
        }

        $record = $this->getRecord()->loadCount(array_values($relations));
        foreach ($relations as $key => $relation) {
            $count = $record->getAttribute(Str::snake($relation) . '_count');
            $label = $tabs[$key]->getLabel();
            $tabs[$key]->label(($label instanceof Htmlable ? $label->toHtml() : $label) . " ({$count})");
        }

        return $tabs;
    }
}
