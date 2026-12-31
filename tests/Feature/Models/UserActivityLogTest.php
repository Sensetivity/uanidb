<?php

namespace Tests\Feature\Models;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class UserActivityLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_and_remember_token_are_never_written_to_the_activity_log(): void
    {
        $user = User::factory()->create()->fresh();
        $user->update(['password' => 'another-password']);
        $user->setRememberToken('another-token');
        $user->save();

        $this->assertSame(['created'], Activity::query()->where('subject_type', User::class)->pluck('event')->all());
        $properties = Activity::query()->sole()->properties->toArray();
        $this->assertSame($user->email, $properties['attributes']['email']);
        $this->assertArrayNotHasKey('password', $properties['attributes']);
        $this->assertArrayNotHasKey('remember_token', $properties['attributes']);
    }

    public function test_profile_changes_are_written_to_the_activity_log(): void
    {
        $user = User::factory()->create(['name' => 'Old name', 'is_admin' => false]);

        $user->update(['name' => 'New name', 'is_admin' => true]);

        $properties = Activity::query()->where('event', 'updated')->sole()->properties->toArray();
        $this->assertEquals(['name' => 'New name', 'is_admin' => true], $properties['attributes']);
        $this->assertEquals(['name' => 'Old name', 'is_admin' => false], $properties['old']);
    }
}
