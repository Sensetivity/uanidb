<?php

namespace Tests\Feature\Models;

use App\Models\Anime;
use App\Models\Comment;
use App\Models\Review;
use App\Models\User;
use App\Models\UserAnimeList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModelDeletionSemanticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_comment_delete_is_recoverable(): void
    {
        $user = User::factory()->create();
        $anime = Anime::factory()->create();
        $comment = Comment::query()->create([
            'user_id' => $user->id,
            'commentable_id' => $anime->id,
            'commentable_type' => $anime->getMorphClass(),
            'content' => 'Recoverable comment',
        ]);

        $comment->delete();

        $this->assertSoftDeleted($comment);
        $this->assertSame($comment->id, Comment::withTrashed()->sole()->id);
    }

    public function test_review_delete_is_recoverable(): void
    {
        $user = User::factory()->create();
        $anime = Anime::factory()->create();
        $review = Review::query()->create([
            'user_id' => $user->id,
            'reviewable_id' => $anime->id,
            'reviewable_type' => $anime->getMorphClass(),
            'content' => 'Recoverable review',
        ]);

        $review->delete();

        $this->assertSoftDeleted($review);
        $this->assertSame($review->id, Review::withTrashed()->sole()->id);
    }

    public function test_watchlist_delete_is_physical_and_allows_recreation(): void
    {
        $user = User::factory()->create();
        $anime = Anime::factory()->create();
        $entry = UserAnimeList::factory()->create([
            'user_id' => $user->id,
            'anime_id' => $anime->id,
        ]);

        $entry->delete();

        $this->assertDatabaseMissing('user_anime_lists', ['id' => $entry->id]);

        $replacement = UserAnimeList::factory()->create([
            'user_id' => $user->id,
            'anime_id' => $anime->id,
        ]);

        $this->assertModelExists($replacement);
    }
}
