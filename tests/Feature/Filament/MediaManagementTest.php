<?php

namespace Tests\Feature\Filament;

use App\Enums\AnimeStatusEnum;
use App\Enums\AnimeTypeEnum;
use App\Filament\Resources\Animes\Pages\CreateAnime;
use App\Filament\Resources\Animes\Pages\EditAnime;
use App\Filament\Resources\Animes\Pages\ViewAnime;
use App\Filament\Resources\Characters\Pages\CreateCharacter;
use App\Filament\Resources\Characters\Pages\EditCharacter;
use App\Filament\Resources\People\Pages\CreatePerson;
use App\Filament\Resources\People\Pages\EditPerson;
use App\Models\Anime;
use App\Models\Character;
use App\Models\Person;
use App\Models\Studio;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MediaManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    /** @return array<string, array{class-string<Model>, class-string, class-string, string, string, array<string, mixed>}> */
    public static function imageUploadProvider(): array
    {
        return [
            'anime' => [Anime::class, CreateAnime::class, EditAnime::class, 'main_poster_upload', 'main_poster', [
                'mal_id' => 987654, 'title' => 'Uploaded', 'type' => AnimeTypeEnum::TV, 'status' => AnimeStatusEnum::FINISHED,
            ]],
            'character' => [Character::class, CreateCharacter::class, EditCharacter::class, 'main_image_upload', 'main_image', ['name' => 'Uploaded']],
            'person' => [Person::class, CreatePerson::class, EditPerson::class, 'main_image_upload', 'main_image', ['name' => 'Uploaded']],
        ];
    }

    public function test_anime_create_form_has_poster_upload_field(): void
    {
        Livewire::test(CreateAnime::class)
            ->assertOk()
            ->assertFormFieldExists('main_poster_upload');
    }

    public function test_anime_edit_form_has_poster_upload_field(): void
    {
        $anime = Anime::factory()->create();

        Livewire::test(EditAnime::class, ['record' => $anime->id])
            ->assertOk()
            ->assertFormFieldExists('main_poster_upload');
    }

    public function test_anime_has_media_collections_registered(): void
    {
        $anime = Anime::factory()->create();

        $collections = $anime->getRegisteredMediaCollections();
        $collectionNames = $collections->pluck('name')->toArray();

        $this->assertContains('main_poster', $collectionNames);
        $this->assertContains('posters', $collectionNames);
        $this->assertContains('screenshots', $collectionNames);
    }

    public function test_anime_has_media_conversions_registered(): void
    {
        $anime = Anime::factory()->create();
        $anime->registerAllMediaConversions();

        $conversionNames = collect($anime->mediaConversions)->map(fn ($c) => $c->getName())->toArray();

        $this->assertContains('thumbnail', $conversionNames);
        $this->assertContains('medium', $conversionNames);
        $this->assertContains('large', $conversionNames);
    }

    public function test_anime_main_poster_collection_is_single_file(): void
    {
        $anime = Anime::factory()->create();

        $collections = $anime->getRegisteredMediaCollections();
        $mainPoster = $collections->firstWhere('name', 'main_poster');

        $this->assertTrue($mainPoster->singleFile);
    }

    public function test_anime_poster_url_falls_back_to_source_image_url(): void
    {
        $anime = Anime::factory()->create([
            'source_image_url' => 'https://example.com/poster.jpg',
        ]);

        $this->assertEquals('https://example.com/poster.jpg', $anime->poster_url);
    }

    public function test_anime_poster_url_returns_null_when_no_image(): void
    {
        $anime = Anime::factory()->create([
            'source_image_url' => null,
        ]);

        $this->assertNull($anime->poster_url);
    }

    public function test_anime_view_page_shows_media_section(): void
    {
        $anime = Anime::factory()->create();

        Livewire::test(ViewAnime::class, ['record' => $anime->id])
            ->assertOk()
            ->assertSee('Медіа');
    }

    public function test_character_create_form_has_image_upload_field(): void
    {
        Livewire::test(CreateCharacter::class)
            ->assertOk()
            ->assertFormFieldExists('main_image_upload');
    }

    public function test_character_edit_form_has_image_upload_field(): void
    {
        $character = Character::factory()->create();

        Livewire::test(EditCharacter::class, ['record' => $character->id])
            ->assertOk()
            ->assertFormFieldExists('main_image_upload');
    }

    public function test_character_has_media_collection_registered(): void
    {
        $character = Character::factory()->create();

        $collections = $character->getRegisteredMediaCollections();
        $collectionNames = $collections->pluck('name')->toArray();

        $this->assertContains('main_image', $collectionNames);
    }

    public function test_character_has_media_conversions_registered(): void
    {
        $character = Character::factory()->create();
        $character->registerAllMediaConversions();

        $conversionNames = collect($character->mediaConversions)->map(fn ($c) => $c->getName())->toArray();

        $this->assertContains('thumbnail', $conversionNames);
        $this->assertContains('medium', $conversionNames);
    }

    public function test_character_image_display_url_falls_back_to_source(): void
    {
        $character = Character::factory()->create([
            'source_image_url' => 'https://example.com/char.jpg',
        ]);

        $this->assertEquals('https://example.com/char.jpg', $character->image_display_url);
    }

    public function test_person_create_form_has_image_upload_field(): void
    {
        Livewire::test(CreatePerson::class)
            ->assertOk()
            ->assertFormFieldExists('main_image_upload');
    }

    public function test_person_edit_form_has_image_upload_field(): void
    {
        $person = Person::factory()->create();

        Livewire::test(EditPerson::class, ['record' => $person->id])
            ->assertOk()
            ->assertFormFieldExists('main_image_upload');
    }

    public function test_person_has_media_collection_registered(): void
    {
        $person = Person::factory()->create();

        $collections = $person->getRegisteredMediaCollections();
        $collectionNames = $collections->pluck('name')->toArray();

        $this->assertContains('main_image', $collectionNames);
    }

    public function test_person_has_media_conversions_registered(): void
    {
        $person = Person::factory()->create();
        $person->registerAllMediaConversions();

        $conversionNames = collect($person->mediaConversions)->map(fn ($c) => $c->getName())->toArray();

        $this->assertContains('thumbnail', $conversionNames);
        $this->assertContains('medium', $conversionNames);
    }

    public function test_person_image_display_url_falls_back_to_source(): void
    {
        $person = Person::factory()->create([
            'source_image_url' => 'https://example.com/person.jpg',
        ]);

        $this->assertEquals('https://example.com/person.jpg', $person->image_display_url);
    }

    public function test_studio_has_media_collection_registered(): void
    {
        $studio = Studio::factory()->create();

        $collections = $studio->getRegisteredMediaCollections();
        $collectionNames = $collections->pluck('name')->toArray();

        $this->assertContains('logo', $collectionNames);
    }

    public function test_studio_has_media_conversions_registered(): void
    {
        $studio = Studio::factory()->create();
        $studio->registerAllMediaConversions();

        $conversionNames = collect($studio->mediaConversions)->map(fn ($c) => $c->getName())->toArray();

        $this->assertContains('thumbnail', $conversionNames);
    }

    public function test_studio_logo_collection_is_single_file(): void
    {
        $studio = Studio::factory()->create();

        $collections = $studio->getRegisteredMediaCollections();
        $logo = $collections->firstWhere('name', 'logo');

        $this->assertTrue($logo->singleFile);
    }

    public function test_studio_logo_display_url_falls_back_to_source(): void
    {
        $studio = Studio::factory()->create([
            'source_logo_url' => 'https://example.com/logo.png',
        ]);

        $this->assertEquals('https://example.com/logo.png', $studio->logo_display_url);
    }

    public function test_studio_logo_display_url_ignores_the_mal_placeholder(): void
    {
        $studio = Studio::factory()->create([
            'source_logo_url' => 'https://myanimelist.net/images/company_no_picture.png',
        ]);

        $this->assertNull($studio->logo_display_url);
    }

    /**
     * @param class-string<Model> $model
     * @param class-string $createPage
     * @param class-string $editPage
     * @param array<string, mixed> $attributes
     */
    #[DataProvider('imageUploadProvider')]
    public function test_uploaded_image_is_replaced_on_edit_and_survives_another_save(string $model, string $createPage, string $editPage, string $field, string $collection, array $attributes): void
    {
        Storage::fake('public');
        $record = $model::factory()->create();
        $record->addMedia(UploadedFile::fake()->image('old.jpg'))->toMediaCollection($collection);
        $oldId = $record->getFirstMedia($collection)->id;

        $page = Livewire::test($editPage, ['record' => $record->getRouteKey()])
            ->fillForm([$field => UploadedFile::fake()->image('new.jpg', 300, 400)])
            ->call('save')
            ->assertHasNoFormErrors();

        $newId = $record->refresh()->getFirstMedia($collection)->id;
        $this->assertNotSame($oldId, $newId);

        $page->call('save')->assertHasNoFormErrors();
        $this->assertSame($newId, $record->refresh()->getMedia($collection)->sole()->id);
    }

    /**
     * @param class-string<Model> $model
     * @param class-string $createPage
     * @param class-string $editPage
     * @param array<string, mixed> $attributes
     */
    #[DataProvider('imageUploadProvider')]
    public function test_uploaded_image_is_saved_on_create(string $model, string $createPage, string $editPage, string $field, string $collection, array $attributes): void
    {
        Storage::fake('public');

        Livewire::test($createPage)
            ->fillForm([...$attributes, $field => UploadedFile::fake()->image('new.jpg', 300, 400)])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertNotNull($model::query()->sole()->getFirstMedia($collection));
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }
}
