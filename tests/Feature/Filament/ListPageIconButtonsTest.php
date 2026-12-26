<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Filament\Resources\Animes\Pages\ListAnimes;
use App\Filament\Resources\Characters\Pages\ListCharacters;
use App\Filament\Resources\Episodes\Pages\ListEpisodes;
use App\Filament\Resources\Genres\Pages\ListGenres;
use App\Filament\Resources\ImportLogs\Pages\ListImportLogs;
use App\Filament\Resources\People\Pages\ListPeople;
use App\Filament\Resources\Seasons\Pages\ListSeasons;
use App\Filament\Resources\Studios\Pages\ListStudios;
use App\Filament\Resources\Themes\Pages\ListThemes;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use Filament\Actions\Action;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ListPageIconButtonsTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{class-string}> */
    public static function listPages(): array
    {
        return [
            'activity log' => [ListActivityLogs::class],
            'anime' => [ListAnimes::class],
            'characters' => [ListCharacters::class],
            'episodes' => [ListEpisodes::class],
            'genres' => [ListGenres::class],
            'import log' => [ListImportLogs::class],
            'people' => [ListPeople::class],
            'seasons' => [ListSeasons::class],
            'studios' => [ListStudios::class],
            'themes' => [ListThemes::class],
            'users' => [ListUsers::class],
        ];
    }

    /** @param class-string $page */
    #[DataProvider('listPages')]
    public function test_row_buttons_are_icons_with_tooltips_and_header_buttons_keep_text(string $page): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $component = Livewire::test($page)->assertOk()->instance();
        $rowActions = $component->getTable()->getRecordActions();

        $this->assertNotEmpty($rowActions);
        foreach ($rowActions as $action) {
            // Filament adds default icons, such as the eye of ViewAction, only to table buttons.
            $defaultIcon = $action instanceof Action ? $action->getTableIcon() : null;
            $name = $action->getLabel();
            $this->assertTrue($action->isIconButton(), "«{$name}» is not an icon button");
            $this->assertNotNull($action->getIcon($defaultIcon), "«{$name}» has no icon");
            $this->assertNotEmpty($action->getTooltip(), "«{$name}» has no tooltip");
        }

        foreach ($component->getCachedHeaderActions() as $action) {
            $this->assertFalse($action->isIconButton(), "«{$action->getLabel()}» has no text");
        }
    }
}
