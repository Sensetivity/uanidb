<?php

namespace Tests\Feature\Controllers;

use App\Domain\Catalog\Services\CharacterService;
use App\Models\Character;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CharacterControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_paginates_results(): void
    {
        Character::factory()->count(35)->create();

        $response = $this->get(route('characters.index'));
        $response->assertOk();

        $characters = $response->viewData('characters');
        $this->assertCount(30, $characters->items());
        $this->assertEquals(35, $characters->total());
    }

    public function test_index_returns_ok(): void
    {
        Character::factory()->count(3)->create();

        $this->get(route('characters.index'))
            ->assertOk()
            ->assertViewHas('characters');
    }

    public function test_index_returns_ok_with_empty_results(): void
    {
        $response = $this->get(route('characters.index'));
        $response->assertOk();

        $this->assertEquals(0, $response->viewData('characters')->total());
    }

    public function test_service_loads_character_with_relations(): void
    {
        $character = Character::factory()->create();

        $service = app(CharacterService::class);
        $result = $service->findBySlug($character->slug);

        $this->assertTrue($result->relationLoaded('animes'));
        $this->assertTrue($result->relationLoaded('voiceActors'));
        $this->assertTrue($result->relationLoaded('media'));
    }

    public function test_service_paginates_list(): void
    {
        Character::factory()->count(5)->create();

        $service = app(CharacterService::class);
        $results = $service->getList(perPage: 3);

        $this->assertEquals(5, $results->total());
        $this->assertCount(3, $results->items());
    }

    public function test_show_returns_404_for_nonexistent_slug(): void
    {
        $this->get(route('characters.show', 'nonexistent-slug'))
            ->assertNotFound();
    }

    public function test_show_returns_character_page(): void
    {
        $character = Character::factory()->create();

        $this->get(route('characters.show', $character->slug))
            ->assertOk();
    }
}
