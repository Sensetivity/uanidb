<?php

namespace Tests\Feature\Filament;

use App\Domain\AnimeImport\Enums\ImportJobTypeEnum;
use App\Domain\AnimeImport\Enums\ImportStatusEnum;
use App\Domain\Catalog\Enums\AnimeRelationEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\CatalogIssueEnum;
use App\Domain\Catalog\Enums\VoiceLanguageEnum;
use App\Filament\Pages\CatalogQuality;
use App\Filament\Resources\ImportLogs\Pages\ListImportLogs;
use App\Filament\Widgets\ImportStatus;
use App\Filament\Widgets\NeedsAttention;
use App\Filament\Widgets\ProfileDetailsProgress;
use App\Filament\Widgets\RecentActivityWidget;
use App\Filament\Widgets\RecentlyImportedAnime;
use App\Filament\Widgets\StatsOverview;
use App\Filament\Widgets\TranslationProgress;
use App\Models\Anime;
use App\Models\Character;
use App\Models\ImportLog;
use App\Models\Person;
use App\Models\User;
use Filament\Pages\Dashboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    public function test_attention_links_only_to_categories_with_problems(): void
    {
        Anime::factory()->recentlySynced()->create(['synopsis' => null, 'failed_sync_count' => 0]);

        Livewire::test(NeedsAttention::class)
            ->assertSee(CatalogQuality::getUrl(['issue' => CatalogIssueEnum::Synopsis->value]))
            ->assertDontSee(CatalogIssueEnum::FailedSync->label());
    }

    public function test_attention_reports_a_clean_catalog(): void
    {
        Livewire::test(NeedsAttention::class)->assertSee('Усе гаразд');
    }

    public function test_dashboard_page_renders(): void
    {
        $this->get(Dashboard::getUrl())->assertOk();
    }

    public function test_import_status_counts_recent_logs_and_ignores_stuck_ones(): void
    {
        $log = fn (ImportStatusEnum $status, array $dates = []): ImportLog => ImportLog::query()->create([
            'job_type' => ImportJobTypeEnum::ImportAnime, 'mal_id' => 1, 'status' => $status, ...$dates,
        ]);
        $log(ImportStatusEnum::Running, ['started_at' => now()->subMinute()]);
        $log(ImportStatusEnum::Running, ['started_at' => now()->subHours(2)]);
        $log(ImportStatusEnum::Failed, ['completed_at' => now()->subHour()]);
        $log(ImportStatusEnum::Failed, ['completed_at' => now()->subHour()]);
        $log(ImportStatusEnum::Failed, ['completed_at' => now()->subDays(2)]);

        Livewire::test(ImportStatus::class)
            ->assertSeeTextInOrder(['Виконується', '1', 'У черзі: 0', 'Помилки за добу', '2', 'Завершено за добу', '0']);

        $failed = ImportLog::query()->where('status', ImportStatusEnum::Failed)->get();
        Livewire::withQueryParams(['filters' => ['status' => ['value' => ImportStatusEnum::Failed->value]]])
            ->test(ListImportLogs::class)
            ->assertCanSeeTableRecords($failed)
            ->assertCountTableRecords(3);
    }

    public function test_placeholders_are_excluded_from_catalog_figures(): void
    {
        $anime = Anime::factory()->create(['synopsis_uk' => 'Опис']);
        $placeholder = Anime::factory()->create([
            'type' => AnimeTypeEnum::UNKNOWN, 'synopsis' => null, 'source_image_url' => null, 'episode_count' => null,
        ]);
        $anime->relatedAnime()->attach($placeholder, ['relation_type' => AnimeRelationEnum::SEQUEL]);

        Livewire::test(StatsOverview::class)->assertSeeTextInOrder(['Аніме', '1', '+1 за тиждень']);
        Livewire::test(TranslationProgress::class)->assertSeeText('1 / 1');
        Livewire::test(RecentlyImportedAnime::class)
            ->assertCanSeeTableRecords([$anime])
            ->assertCanNotSeeTableRecords([$placeholder]);
    }

    public function test_profile_details_progress_is_shown_until_everything_is_checked(): void
    {
        Character::factory()->count(2)->create(['details_synced_at' => now()]);
        $pending = Character::factory()->create();

        $this->assertTrue(ProfileDetailsProgress::canView());
        Livewire::test(ProfileDetailsProgress::class)->assertSeeTextInOrder(['Персонажі', '66%', '2 із 3']);

        $pending->update(['details_synced_at' => now()]);
        $this->assertFalse(ProfileDetailsProgress::canView());
    }

    public function test_profile_progress_counts_each_eligible_person_once_across_voice_and_staff_roles(): void
    {
        $anime = Anime::factory()->create();
        $character = Character::factory()->create();
        $voice = ['anime_id' => $anime->id, 'language' => VoiceLanguageEnum::Japanese->value];
        $both = Person::factory()->create(['details_synced_at' => now()]);
        $anime->people()->attach($both, ['role' => 'Director']);
        $anime->people()->attach($both, ['role' => 'Script']);
        $anime->people()->attach(Person::factory()->create(), ['role' => 'Music']);
        $character->voiceActors()->attach($both, $voice);
        $character->voiceActors()->attach(Person::factory()->create(), $voice);

        $character->voiceActors()->attach(Person::factory()->create(), [
            'anime_id' => $anime->id, 'language' => VoiceLanguageEnum::English->value,
        ]);
        $character->voiceActors()->attach(Person::factory()->trashed()->create(), $voice);
        $anime->people()->attach(Person::factory()->create(['mal_id' => null]), ['role' => 'Director']);
        $anime->people()->attach(Person::factory()->create(), ['role' => 'Key Animation']);
        Anime::factory()->trashed()->create()->people()->attach(Person::factory()->create(), ['role' => 'Director']);
        Character::factory()->trashed()->create()->voiceActors()->attach(Person::factory()->create(), $voice);

        Livewire::test(ProfileDetailsProgress::class)->assertSeeTextInOrder(['Люди', '33%', '1 із 3']);
    }

    public function test_recent_activity_shows_only_user_actions(): void
    {
        activity()->causedByAnonymous()->log('system import');
        activity()->causedBy($this->admin)->log('manual edit');

        Livewire::test(RecentActivityWidget::class)
            ->assertSee('manual edit')
            ->assertDontSee('system import');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }
}
