<?php

namespace App\Providers;

use App\Domain\AnimeDescriptions\Jobs\CollectSourcesJob;
use App\Domain\AnimeImport\Events\AnimeImported;
use App\Models\UserAnimeList;
use App\Observers\UserAnimeListObserver;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Event;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event to listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],
    ];

    /**
     * Register any events for your application.
     */
    public function boot(): void
    {
        UserAnimeList::observe(UserAnimeListObserver::class);

        // The modules do not know about each other, so they are connected here.
        Event::listen(static function (AnimeImported $event): void {
            if ($event->anime->sources_collected_at === null && ! $event->anime->sources_deferred) {
                // A saved import must not fail because of this: the anime waits in the database for the next one.
                rescue(static function (): void {
                    CollectSourcesJob::dispatch();
                });
            }
        });
    }

    /**
     * Determine if events and listeners should be automatically discovered.
     */
    public function shouldDiscoverEvents(): bool
    {
        return false;
    }
}
