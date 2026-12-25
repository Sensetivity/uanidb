<?php

namespace App\Filament\Resources\ImportLogs\Pages;

use App\Filament\Resources\ImportLogs\ImportLogResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

class ListImportLogs extends ListRecords
{
    #[Url]
    public ?int $malId = null;

    #[Url]
    public ?string $run = null;

    protected static string $resource = ImportLogResource::class;

    public function getSubheading(): ?string
    {
        return match (true) {
            filled($this->run) => 'Лише цей запуск. Кожен рядок показує окремий етап або спробу. Дані оновлюються кожні 5 секунд.',
            $this->malId !== null => "Історія аніме з MAL ID {$this->malId}. Дані оновлюються кожні 5 секунд.",
            default => null,
        };
    }

    public function table(Table $table): Table
    {
        return parent::table($table)
            ->modifyQueryUsing(function (Builder $query): void {
                if (filled($this->run)) {
                    $query->where('metadata->run_id', $this->run);
                } elseif ($this->malId !== null) {
                    $query->where('mal_id', $this->malId);
                }
            })
            ->poll(fn (): ?string => $this->isScoped() ? '5s' : null);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('allImports')
                ->label('Усі імпорти')
                ->icon(Heroicon::OutlinedQueueList)
                ->visible(fn (): bool => $this->isScoped())
                ->url(ImportLogResource::getUrl('index')),
        ];
    }

    private function isScoped(): bool
    {
        return filled($this->run) || $this->malId !== null;
    }
}
