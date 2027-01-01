<?php

namespace App\Providers;

use App\Domain\UkrainianData\Contracts\GlassMoonApi;
use App\Integrations\GlassMoon\LaravelGlassMoonApi;
use App\Integrations\GlassMoon\SaloonGlassMoonApi;
use Filament\Schemas\Schema;
use Filament\Support\Facades\FilamentTimezone;
use Filament\Tables\Table;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::defaultView('vendor.pagination.tailwind');
        Paginator::defaultSimpleView('vendor.pagination.tailwind');

        // The database keeps UTC, the admin panel shows local time.
        FilamentTimezone::set('Europe/Kyiv');
        Table::configureUsing(static fn (Table $table): Table => $table
            ->defaultDateDisplayFormat('d.m.Y')
            ->defaultDateTimeDisplayFormat('d.m.Y H:i:s'));
        Schema::configureUsing(static fn (Schema $schema): Schema => $schema
            ->defaultDateDisplayFormat('d.m.Y')
            ->defaultDateTimeDisplayFormat('d.m.Y H:i:s'));

        if ($this->app->environment('local')) {
            Model::shouldBeStrict();
        }
    }

    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(GlassMoonApi::class, static fn (Application $app): GlassMoonApi => match ($client = config('services.ukrainian_data.glassmoon_client')) {
            'laravel' => $app->make(LaravelGlassMoonApi::class),
            'saloon' => $app->make(SaloonGlassMoonApi::class),
            default => throw new InvalidArgumentException("Unknown Glass Moon client: {$client}"),
        });
    }
}
