<?php

namespace Tests\Feature\Database;

use App\Models\Anime;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class RemoveSecretsFromActivityLogMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_removes_only_the_secrets_of_users(): void
    {
        $user = $this->activity(User::class, [
            'attributes' => ['name' => 'Admin', 'password' => 'new-hash', 'remember_token' => 'new-token'],
            'old' => ['name' => 'User', 'password' => 'old-hash', 'remember_token' => 'old-token'],
        ]);
        $tokenOnly = $this->activity(User::class, ['attributes' => ['remember_token' => 'new'], 'old' => ['remember_token' => null]]);
        $other = $this->activity(Anime::class, ['attributes' => ['title' => 'Title', 'password' => 'kept']]);

        $migration = require database_path('migrations/2026_12_31_100000_remove_secrets_from_activity_log.php');
        $migration->up();

        $this->assertSame(['attributes' => ['name' => 'Admin'], 'old' => ['name' => 'User']], $user->refresh()->properties->toArray());
        $this->assertSame(['attributes' => [], 'old' => []], $tokenOnly->refresh()->properties->toArray());
        $this->assertSame(['attributes' => ['title' => 'Title', 'password' => 'kept']], $other->refresh()->properties->toArray());
    }

    /** @param array<string, array<string, mixed>> $properties */
    private function activity(string $subject, array $properties): Activity
    {
        return Activity::query()->create([
            'description' => 'updated', 'event' => 'updated', 'subject_type' => $subject, 'subject_id' => 1, 'properties' => $properties,
        ]);
    }
}
