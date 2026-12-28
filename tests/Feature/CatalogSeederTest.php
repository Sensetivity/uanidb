<?php

namespace Tests\Feature;

use App\Models\Genre;
use App\Models\Studio;
use App\Models\Theme;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_database_gets_ukrainian_names_and_studio_details(): void
    {
        $this->seed(CatalogSeeder::class);

        $this->assertDatabaseHas(Genre::class, ['mal_title' => 'Fantasy', 'name' => 'Фентезі']);
        $this->assertDatabaseHas(Theme::class, ['mal_title' => 'Adult Cast', 'name' => 'Дорослі персонажі']);
        $this->assertNotEmpty(Theme::query()->where('mal_title', 'Adult Cast')->sole()->description);

        $studio = Studio::query()->where('mal_id', 2)->sole();
        $this->assertSame('Kyoto Animation', $studio->name);
        $this->assertSame('kyoto-animation', $studio->slug);
        $this->assertNotNull($studio->established_at);
        $this->assertNotNull($studio->established_precision);
        $this->assertNull($studio->details_synced_at, 'The logo file still has to be downloaded.');
    }

    public function test_existing_records_are_not_changed(): void
    {
        $genre = Genre::factory()->create(['mal_title' => 'Action', 'name' => 'Мій жанр']);
        $theme = Theme::factory()->create(['mal_title' => 'Adult Cast', 'name' => 'Моя тема', 'description' => 'Мій опис']);
        $studio = Studio::factory()->create(['mal_id' => 2, 'name' => 'Моя студія']);
        $studio->delete();

        $this->seed(CatalogSeeder::class);

        $this->assertSame('Мій жанр', $genre->refresh()->name);
        $this->assertSame(['Моя тема', 'Мій опис'], [$theme->refresh()->name, $theme->description]);
        $this->assertSoftDeleted($studio);
        $this->assertSame('Моя студія', Studio::query()->withTrashed()->where('mal_id', 2)->sole()->name);
    }
}
